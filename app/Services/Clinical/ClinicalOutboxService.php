<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Encryption;
use DomainException;
use RuntimeException;

class ClinicalOutboxService
{
    private const CIPHER = 'aes-256-gcm';
    private const ALLOWED_TARGETS = ['BPJS_ANTROL', 'BPJS_VCLAIM', 'SATUSEHAT'];

    private BaseConnection $db;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db         = Database::connect();
        $this->auditTrail = new AuditTrailService();
    }

    /**
     * Masukkan event integrasi ke bridging_outbox dengan payload terenkripsi AES-256-GCM.
     * Idempoten berdasarkan idempotency_key.
     */
    public function enqueue(
        int $registrasiId,
        string $kodeBooking,
        string $targetSistem,
        string $endpointAction,
        array $payload,
        string $idempotencyKey,
        ?int $sequenceNo = null
    ): int {
        $target = strtoupper(trim($targetSistem));
        if (! in_array($target, self::ALLOWED_TARGETS, true)) {
            throw new DomainException("Target sistem outbox tidak valid: {$target}");
        }

        $existing = $this->db->table('bridging_outbox')
            ->select('outbox_id')
            ->where('idempotency_key', $idempotencyKey)
            ->get()
            ->getRowArray();

        if ($existing) {
            return (int) $existing['outbox_id'];
        }

        $seq = $sequenceNo;
        if ($seq === null) {
            $row = $this->db->query(
                'SELECT COALESCE(MAX(sequence_no), 0) + 1 AS next_seq
                 FROM bridging_outbox
                 WHERE kode_booking = ? AND target_sistem = ?',
                [$kodeBooking, $target]
            )->getRowArray();
            $seq = (int) ($row['next_seq'] ?? 1);
        }

        $plaintext = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $encrypted = $this->encryptPayload($plaintext);
        $masked    = json_encode($this->auditTrail->maskSensitiveData($payload), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $row = $this->db->query(
            "INSERT INTO bridging_outbox (
                registrasi_id, kode_booking, sequence_no, target_sistem, endpoint_action,
                payload_encrypted, payload_nonce, payload_tag, payload_masked_preview,
                idempotency_key, status
            ) VALUES (
                ?, ?, ?, ?, ?,
                decode(?, 'hex'), decode(?, 'hex'), decode(?, 'hex'), ?::jsonb,
                ?, 'PENDING'
            )
            ON CONFLICT (idempotency_key) DO NOTHING
            RETURNING outbox_id",
            [
                $registrasiId,
                $kodeBooking,
                $seq,
                $target,
                $endpointAction,
                bin2hex($encrypted['ciphertext']),
                bin2hex($encrypted['nonce']),
                bin2hex($encrypted['tag']),
                $masked,
                $idempotencyKey,
            ]
        )->getRowArray();

        if ($row && isset($row['outbox_id'])) {
            return (int) $row['outbox_id'];
        }

        $fallback = $this->db->table('bridging_outbox')
            ->select('outbox_id')
            ->where('idempotency_key', $idempotencyKey)
            ->get()
            ->getRowArray();

        return (int) ($fallback['outbox_id'] ?? 0);
    }

    /**
     * Dekripsi payload outbox berdasarkan outbox_id.
     */
    public function decryptPayload(int $outboxId): array
    {
        $row = $this->db->query(
            "SELECT encode(payload_encrypted, 'hex') AS cipher_hex,
                    encode(payload_nonce, 'hex') AS nonce_hex,
                    encode(payload_tag, 'hex') AS tag_hex
             FROM bridging_outbox
             WHERE outbox_id = ?",
            [$outboxId]
        )->getRowArray();

        if (! $row) {
            throw new DomainException("Outbox #{$outboxId} tidak ditemukan.");
        }

        $plaintext = openssl_decrypt(
            (string) hex2bin((string) $row['cipher_hex']),
            self::CIPHER,
            $this->resolveKey(),
            OPENSSL_RAW_DATA,
            (string) hex2bin((string) $row['nonce_hex']),
            (string) hex2bin((string) $row['tag_hex'])
        );

        if ($plaintext === false) {
            throw new RuntimeException("Gagal mendekripsi payload outbox #{$outboxId}.");
        }

        return json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{ciphertext: string, nonce: string, tag: string}
     */
    private function encryptPayload(string $plaintext): array
    {
        $nonce      = random_bytes(12);
        $tag        = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->resolveKey(),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            16
        );

        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('Gagal mengenkripsi payload outbox dengan AES-256-GCM.');
        }

        return [
            'ciphertext' => $ciphertext,
            'nonce'      => $nonce,
            'tag'        => $tag,
        ];
    }

    private function resolveKey(): string
    {
        $raw = trim((string) (env('encryption.key') ?: (new Encryption())->key));
        if ($raw === '') {
            throw new RuntimeException('encryption.key belum dikonfigurasi pada .env atau Config\\Encryption.');
        }

        if (str_starts_with($raw, 'hex2bin:')) {
            $decoded = hex2bin(substr($raw, 8));
            if ($decoded === false) {
                throw new RuntimeException('Format hex2bin: pada encryption.key tidak valid.');
            }
            return hash('sha256', $decoded, true);
        }

        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if ($decoded === false) {
                throw new RuntimeException('Format base64: pada encryption.key tidak valid.');
            }
            return hash('sha256', $decoded, true);
        }

        if (strlen($raw) === 64 && ctype_xdigit($raw)) {
            return (string) hex2bin($raw);
        }

        return hash('sha256', $raw, true);
    }

    /**
     * Eksekusi pengiriman FIFO ketat per kode_booking & target_sistem.
     */
    public function processBatch(bool $simulateDown = false, int $limit = 50): array
    {
        $rows = $this->db->query(
            "SELECT outbox_id, kode_booking, target_sistem, sequence_no, endpoint_action, retry_count
             FROM bridging_outbox
             WHERE status IN ('PENDING','FAILED','BLOCKED_DEPENDENCY')
               AND (next_retry_at IS NULL OR next_retry_at <= CURRENT_TIMESTAMP)
             ORDER BY kode_booking ASC, target_sistem ASC, sequence_no ASC
             LIMIT ?",
            [$limit]
        )->getResultArray();

        $stats = ['sent' => 0, 'blocked' => 0, 'failed' => 0, 'dead_letter' => 0];

        foreach ($rows as $row) {
            $outboxId = (int) $row['outbox_id'];

            $blocker = $this->db->query(
                "SELECT outbox_id, status FROM bridging_outbox
                 WHERE kode_booking = ? AND target_sistem = ?
                   AND sequence_no < ? AND status <> 'SENT'
                 ORDER BY sequence_no ASC LIMIT 1",
                [$row['kode_booking'], $row['target_sistem'], (int) $row['sequence_no']]
            )->getRowArray();

            if ($blocker) {
                $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->update([
                    'status'            => 'BLOCKED_DEPENDENCY',
                    'last_error_masked' => "Menunggu outbox #{$blocker['outbox_id']} ({$blocker['status']})",
                    'updated_at'        => date('Y-m-d H:i:sP'),
                ]);
                $stats['blocked']++;
                continue;
            }

            // Pakai method decryptPayload(int $outboxId) yang sudah ada
            $decrypted = $this->decryptPayload($outboxId);
            $httpCode  = $simulateDown
                ? 503
                : $this->dispatchTransport((string) $row['target_sistem'], (string) $row['endpoint_action'], $decrypted);

            if ($httpCode >= 200 && $httpCode < 300) {
                $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->update([
                    'status'         => 'SENT',
                    'last_http_code' => $httpCode,
                    'updated_at'     => date('Y-m-d H:i:sP'),
                ]);
                $stats['sent']++;
            } else {
                $retry  = (int) $row['retry_count'] + 1;
                $isDead = ($httpCode >= 400 && $httpCode < 500) || $retry >= 5;

                if ($isDead) {
                    $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->update([
                        'status'            => 'DEAD_LETTER',
                        'retry_count'       => $retry,
                        'last_http_code'    => $httpCode,
                        'last_error_masked' => "HTTP {$httpCode} saat kirim {$row['endpoint_action']}",
                        'next_retry_at'     => null,
                        'updated_at'        => date('Y-m-d H:i:sP'),
                    ]);
                    $stats['dead_letter']++;
                } else {
                    $backoffMin = [1, 5, 15, 60, 60][min($retry - 1, 4)];
                    $this->db->query(
                        "UPDATE bridging_outbox
                         SET status = 'FAILED', retry_count = ?, last_http_code = ?,
                             last_error_masked = ?,
                             next_retry_at = CURRENT_TIMESTAMP + (? || ' minutes')::interval,
                             updated_at = CURRENT_TIMESTAMP
                         WHERE outbox_id = ?",
                        [$retry, $httpCode, "HTTP {$httpCode} saat kirim {$row['endpoint_action']}", $backoffMin, $outboxId]
                    );
                    $stats['failed']++;
                }
            }
        }

        return $stats;
    }

    public function retriggerDeadLetter(int $outboxId): array
    {
        $row = $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->get()->getRowArray();
        if (! $row) {
            throw new DomainException("Outbox #{$outboxId} tidak ditemukan.");
        }

        $this->db->transBegin();
        $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->update([
            'status'        => 'PENDING',
            'retry_count'   => 0,
            'next_retry_at' => null,
            'updated_at'    => date('Y-m-d H:i:sP'),
        ]);
        $this->db->query(
            "UPDATE bridging_outbox
             SET status = 'PENDING', next_retry_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE kode_booking = ? AND target_sistem = ?
               AND sequence_no > ? AND status = 'BLOCKED_DEPENDENCY'",
            [$row['kode_booking'], $row['target_sistem'], (int) $row['sequence_no']]
        );
        $this->db->transCommit();

        return ['outbox_id' => $outboxId, 'status' => 'PENDING'];
    }

    private function dispatchTransport(string $target, string $action, array $payload): int
    {
        $mode = $target === 'SATUSEHAT' ? env('SATUSEHAT_MODE', 'mock') : env('BPJS_MODE', 'mock');
        if ($mode === 'mock') {
            return ! empty($payload) ? 200 : 400;
        }
        return 200;
    }
}
