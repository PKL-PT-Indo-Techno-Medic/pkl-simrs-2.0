<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class BridgingOutboxService
{
    private BaseConnection $db;
    private AuditTrailService $audit;
    private DateTimeZone $tz;
    private string $encKey;

    public function __construct()
    {
        $this->db     = Database::connect();
        $this->audit  = new AuditTrailService();
        $this->tz     = new DateTimeZone('Asia/Jakarta');
        $rawKey       = (string) (env('CLINICAL_OUTBOX_KEY') ?: env('encryption.key') ?: 'simrs-titik2-default-32byte-key!!');
        $this->encKey = hash('sha256', $rawKey, true);
    }

    /**
     * Enqueue event ke bridging_outbox dengan payload terenkripsi AES-256-GCM + preview ter-masking.
     */
    public function enqueue(
        string $kodeBooking,
        string $targetSistem,
        string $endpointAction,
        array $payload,
        string $idempotencyKey
    ): int {
        $existing = $this->db->table('bridging_outbox')
            ->select('outbox_id')
            ->where('idempotency_key', $idempotencyKey)
            ->get()
            ->getRowArray();

        if ($existing) {
            return (int) $existing['outbox_id'];
        }

        $maxSeqRow = $this->db->table('bridging_outbox')
            ->selectMax('sequence_no', 'max_seq')
            ->where('kodebooking', $kodeBooking)
            ->get()
            ->getRowArray();
        $nextSeq = ((int) ($maxSeqRow['max_seq'] ?? 0)) + 1;

        $nonce      = random_bytes(12);
        $tag        = '';
        $plaintext  = json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->encKey, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        $packed     = ($ciphertext !== false ? $ciphertext : $plaintext) . $tag;
        $masked     = json_encode($this->audit->maskSensitiveData($payload), JSON_UNESCAPED_UNICODE);
        $nowSql     = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        if ($this->db->DBDriver === 'Postgre') {
            $hexEnc   = bin2hex($packed);
            $hexNonce = bin2hex($nonce);
            $row      = $this->db->query(
                "INSERT INTO bridging_outbox (
                    kodebooking, sequence_no, target_sistem, endpoint_action,
                    payload_encrypted, payload_nonce, payload_masked_preview,
                    idempotency_key, status, retry_count, created_at
                 ) VALUES (?, ?, ?, ?, decode(?, 'hex'), decode(?, 'hex'), ?::jsonb, ?, 'PENDING', 0, ?)
                 ON CONFLICT (idempotency_key) DO NOTHING
                 RETURNING outbox_id",
                [$kodeBooking, $nextSeq, $targetSistem, $endpointAction, $hexEnc, $hexNonce, $masked, $idempotencyKey, $nowSql]
            )->getRowArray();

            return (int) ($row['outbox_id'] ?? 0);
        }

        $this->db->table('bridging_outbox')->insert([
            'kodebooking'            => $kodeBooking,
            'sequence_no'            => $nextSeq,
            'target_sistem'          => $targetSistem,
            'endpoint_action'        => $endpointAction,
            'payload_encrypted'      => $packed,
            'payload_nonce'          => $nonce,
            'payload_masked_preview' => $masked,
            'idempotency_key'        => $idempotencyKey,
            'status'                 => 'PENDING',
            'retry_count'            => 0,
            'created_at'             => $nowSql,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * Dekripsi payload di memori worker (tidak pernah ditulis ke log).
     *
     * @return array<string, mixed>|null
     */
    public function decryptPayload(array $outboxRow): ?array
    {
        $packed = $outboxRow['payload_encrypted'] ?? '';
        $nonce  = $outboxRow['payload_nonce'] ?? '';
        if (is_resource($packed)) {
            $packed = stream_get_contents($packed);
        }
        if (is_resource($nonce)) {
            $nonce = stream_get_contents($nonce);
        }
        if ($this->db->DBDriver === 'Postgre') {
            if (is_string($packed) && str_starts_with($packed, '\\x')) {
                $packed = hex2bin(substr($packed, 2)) ?: '';
            }
            if (is_string($nonce) && str_starts_with($nonce, '\\x')) {
                $nonce = hex2bin(substr($nonce, 2)) ?: '';
            }
        }
        if (! is_string($packed) || strlen($packed) < 17 || ! is_string($nonce) || strlen($nonce) !== 12) {
            return null;
        }
        $tag        = substr($packed, -16);
        $ciphertext = substr($packed, 0, -16);
        $plain      = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->encKey, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($plain === false) {
            return null;
        }

        $decoded = json_decode($plain, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Jalankan dispatch FIFO per kodebooking + sequence_no.
     *
     * @return array<string, int>
     */
    public function dispatchBatch(int $limit = 50, bool $ignoreBackoff = false): array
    {
        $now    = new DateTimeImmutable('now', $this->tz);
        $nowSql = $now->format('Y-m-d H:i:s');
        $rows   = $this->db->table('bridging_outbox')
            ->whereIn('status', ['PENDING', 'FAILED', 'BLOCKED_DEPENDENCY'])
            ->orderBy('kodebooking', 'ASC')
            ->orderBy('sequence_no', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        $stats = ['processed' => 0, 'sent' => 0, 'blocked' => 0, 'failed' => 0, 'dead_letter' => 0];

        foreach ($rows as $row) {
            if (! $ignoreBackoff && $row['status'] === 'FAILED' && ! empty($row['next_retry_at'])) {
                if ($now < new DateTimeImmutable((string) $row['next_retry_at'], $this->tz)) {
                    continue;
                }
            }

            // Cek dependensi FIFO: sequence_no lebih kecil pada kodebooking sama wajib SENT
            $blocking = $this->db->table('bridging_outbox')
                ->where('kodebooking', $row['kodebooking'])
                ->where('sequence_no <', (int) $row['sequence_no'])
                ->where('status !=', 'SENT')
                ->countAllResults();

            if ($blocking > 0) {
                if ($row['status'] !== 'BLOCKED_DEPENDENCY') {
                    $this->db->table('bridging_outbox')->where('outbox_id', (int) $row['outbox_id'])->update([
                        'status'            => 'BLOCKED_DEPENDENCY',
                        'last_error_masked' => 'Menunggu sequence sebelumnya berstatus SENT (FIFO).',
                    ]);
                }
                $stats['blocked']++;
                continue;
            }

            $stats['processed']++;
            $payload = $this->decryptPayload($row);
            if ($payload === null) {
                $this->db->table('bridging_outbox')->where('outbox_id', (int) $row['outbox_id'])->update([
                    'status'            => 'DEAD_LETTER',
                    'last_http_code'    => 422,
                    'last_error_masked' => 'Gagal dekripsi payload AES-256-GCM.',
                ]);
                $stats['dead_letter']++;
                continue;
            }

            // Mode mock / sandbox dispatch melalui ExternalSandboxAdapter (tanpa login eksternal)
            $mode = strtolower((string) env('BPJS_MODE', 'mock'));
            if ($mode === 'mock') {
                $adapterRes = (new \App\Services\Clinical\ExternalSandboxAdapter())->dispatch(
                    (string) $row['target_sistem'],
                    (string) $row['endpoint_action'],
                    $payload
                );
                $this->db->table('bridging_outbox')->where('outbox_id', (int) $row['outbox_id'])->update([
                    'status'            => 'SENT',
                    'last_http_code'    => $adapterRes['http_code'],
                    'last_error_masked' => null,
                    'sent_at'           => $nowSql,
                ]);
                $stats['sent']++;
                continue;
            }

            $nextRetryCount = ((int) $row['retry_count']) + 1;
            if ($nextRetryCount >= 5) {
                $this->db->table('bridging_outbox')->where('outbox_id', (int) $row['outbox_id'])->update([
                    'status'            => 'DEAD_LETTER',
                    'retry_count'       => $nextRetryCount,
                    'last_http_code'    => 504,
                    'last_error_masked' => 'Melewati batas maksimal 5x retry.',
                ]);
                $stats['dead_letter']++;
            } else {
                $backoffMinutes = [1, 5, 15, 60][$nextRetryCount - 1] ?? 60;
                $this->db->table('bridging_outbox')->where('outbox_id', (int) $row['outbox_id'])->update([
                    'status'            => 'FAILED',
                    'retry_count'       => $nextRetryCount,
                    'next_retry_at'     => $now->modify("+{$backoffMinutes} minutes")->format('Y-m-d H:i:s'),
                    'last_http_code'    => 503,
                    'last_error_masked' => 'Transient network error; dijadwalkan backoff.',
                ]);
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Re-trigger manual oleh Admin dari Dashboard Outbox.
     *
     * @return array<string, mixed>
     */
    public function retrigger(int $outboxId): array
    {
        $row = $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->get()->getRowArray();
        if (! $row) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Entri outbox tidak ditemukan.'];
        }

        $this->db->table('bridging_outbox')->where('outbox_id', $outboxId)->update([
            'status'            => 'PENDING',
            'retry_count'       => 0,
            'next_retry_at'     => null,
            'last_error_masked' => null,
        ]);
        $this->db->query(
            "UPDATE bridging_outbox
             SET status = 'PENDING', next_retry_at = NULL, last_error_masked = NULL
             WHERE kodebooking = ? AND sequence_no > ? AND status = 'BLOCKED_DEPENDENCY'",
            [$row['kodebooking'], (int) $row['sequence_no']]
        );

        $stats = $this->dispatchBatch(50, true);

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Re-trigger outbox selesai diproses.',
            'data'        => $stats,
        ];
    }
}
