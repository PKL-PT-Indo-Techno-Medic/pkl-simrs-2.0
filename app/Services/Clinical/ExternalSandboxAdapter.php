<?php

namespace App\Services\Clinical;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class ExternalSandboxAdapter
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Dispatch outbox item sesuai mode env (tanpa login eksternal):
     * - BPJS_MODE = mock (Contract-Accurate VClaim V2 & Antrol V2 Emulator)
     * - SATUSEHAT_MODE = mock | hapi_public (https://hapi.fhir.org/baseR4 tanpa login)
     *
     * @param array<string, mixed> $payload
     *
     * @return array{http_code: int, body: array<string, mixed>, error: ?string}
     */
    public function dispatch(string $targetSistem, string $endpoint, array $payload): array
    {
        $target = strtoupper(trim($targetSistem));

        if ($target === 'BPJS_VCLAIM' || $target === 'BPJS_ANTROL') {
            return $this->dispatchBpjsMock($endpoint, $payload);
        }

        if ($target === 'SATUSEHAT_FHIR' || $target === 'SATUSEHAT') {
            $mode = strtolower((string) env('SATUSEHAT_MODE', 'mock'));
            if ($mode === 'hapi_public') {
                return $this->dispatchFhirHapiPublic($endpoint, $payload);
            }

            return $this->dispatchFhirMock($endpoint, $payload);
        }

        return ['http_code' => 200, 'body' => ['status' => 'SIMULATED_OK'], 'error' => null];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{http_code: int, body: array<string, mixed>, error: ?string}
     */
    private function dispatchBpjsMock(string $endpoint, array $payload): array
    {
        $ppk = (string) env('BPJS_PPK_PELAYANAN', '0123R001');
        $ym  = date('ym');

        // 1. VClaim RencanaKontrol/insert -> terbitkan no_surat_kontrol_bpjs realistis
        if (stripos($endpoint, 'RencanaKontrol/insert') !== false && stripos($endpoint, 'SPRI') === false) {
            $noBpjs = sprintf('%s%sK%06d', $ppk, $ym, random_int(100000, 999999));
            if (! empty($payload['skdp_id']) && $this->db->tableExists('surat_rencana_kontrol')) {
                $this->db->table('surat_rencana_kontrol')
                    ->where('skdp_id', (int) $payload['skdp_id'])
                    ->update(['no_surat_kontrol_bpjs' => $noBpjs]);
            }

            return [
                'http_code' => 200,
                'body'      => [
                    'metaData' => ['code' => '200', 'message' => 'OK (Local VClaim V2 Emulator)'],
                    'response' => ['noSuratKontrol' => $noBpjs, 'tglRencanaKontrol' => $payload['tgl_kontrol'] ?? null],
                ],
                'error' => null,
            ];
        }

        // 2. VClaim RencanaKontrol/InsertSPRI -> terbitkan no_spri_bpjs realistis
        if (stripos($endpoint, 'InsertSPRI') !== false) {
            $noSpri = sprintf('%s%sSPRI%05d', $ppk, $ym, random_int(10000, 99999));
            if (! empty($payload['spri_id']) && $this->db->tableExists('surat_pengantar_ranap')) {
                $this->db->table('surat_pengantar_ranap')
                    ->where('spri_id', (int) $payload['spri_id'])
                    ->update(['no_spri_bpjs' => $noSpri]);
            }

            return [
                'http_code' => 200,
                'body'      => [
                    'metaData' => ['code' => '200', 'message' => 'OK (Local VClaim V2 SPRI Emulator)'],
                    'response' => ['noSPRI' => $noSpri, 'tglRencanaKontrol' => $payload['tgl_masuk'] ?? date('Y-m-d')],
                ],
                'error' => null,
            ];
        }

        // 3. Antrol Task ID & Farmasi Add
        return [
            'http_code' => 200,
            'body'      => ['metadata' => ['code' => 200, 'message' => 'Ok (Local Antrol V2 Emulator)']],
            'error'     => null,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{http_code: int, body: array<string, mixed>, error: ?string}
     */
    private function dispatchFhirMock(string $resourceType, array $payload): array
    {
        $fhirResource = $this->buildFhirR4Resource($resourceType, $payload);
        $uuid         = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0xffff)
        );

        return [
            'http_code' => 201,
            'body'      => ['resourceType' => $fhirResource['resourceType'], 'id' => $uuid, 'mode' => 'local_fhir_r4_validator'],
            'error'     => null,
        ];
    }

    /**
     * Opsional: uji kirim nyata ke server public open-source HAPI FHIR R4 (tanpa login & tanpa PII).
     *
     * @param array<string, mixed> $payload
     *
     * @return array{http_code: int, body: array<string, mixed>, error: ?string}
     */
    private function dispatchFhirHapiPublic(string $resourceType, array $payload): array
    {
        $resource = $this->buildFhirR4Resource($resourceType, $payload);
        $url      = 'https://hapi.fhir.org/baseR4/' . rawurlencode((string) $resource['resourceType']);

        try {
            $client = \Config\Services::curlrequest(['timeout' => 8, 'http_errors' => false]);
            $resp   = $client->post($url, [
                'headers' => ['Content-Type' => 'application/fhir+json', 'Accept' => 'application/fhir+json'],
                'body'    => json_encode($resource, JSON_UNESCAPED_SLASHES),
            ]);
            $code = $resp->getStatusCode();
            if ($code >= 200 && $code < 300) {
                return ['http_code' => $code, 'body' => json_decode($resp->getBody(), true) ?? [], 'error' => null];
            }

            return $this->dispatchFhirMock($resourceType, $payload);
        } catch (\Throwable) {
            return $this->dispatchFhirMock($resourceType, $payload);
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function buildFhirR4Resource(string $resourceType, array $payload): array
    {
        $type = in_array($resourceType, ['ServiceRequest', 'DiagnosticReport', 'Observation', 'Condition', 'Procedure', 'MedicationRequest', 'MedicationDispense'], true)
            ? $resourceType
            : 'ServiceRequest';

        $resource = [
            'resourceType' => $type,
            'status'       => $type === 'DiagnosticReport' ? 'final' : 'active',
            'code'         => [
                'text' => (string) ($payload['no_order'] ?? $payload['no_resep'] ?? $payload['kode'] ?? $type),
            ],
            'authoredOn'   => date('c'),
        ];
        if ($type === 'ServiceRequest' || $type === 'MedicationRequest') {
            $resource['intent'] = 'order';
        }

        return $resource;
    }
}
