<?php

namespace App\Libraries\Nebula;

/**
 * Adapter determinista en memoria para tests (sin binario `nebula-cert`, SSH ni systemd).
 */
class FakeHostExecutor implements HostExecutorInterface
{
    public string $logs = '';
    /** @var array<string, bool>|null */
    public ?array $reachableIps = null;
    public bool $lighthouseRunning = true;
    public bool $writeResult = true;
    /** @var string[] */
    public array $syncedYamls = [];

    private int $sequence = 0;

    public function testAvailability(): array
    {
        return [
            'local'      => true,
            'remote'     => false,
            'binaryPath' => '/fake/nebula-cert',
            'message'    => 'nebula-cert disponible localmente (fake-test).',
        ];
    }

    public function createCa(string $safeName, string $duration): array
    {
        $this->sequence++;
        $issuer  = hash('sha256', 'ca:' . $safeName . ':' . $this->sequence . ':' . random_bytes(8));
        $payload = [
            'fingerprint' => $issuer,
            'details'     => [
                'name'      => $safeName,
                'isCa'      => true,
                'notBefore' => gmdate('c'),
                'notAfter'  => gmdate('c', time() + $this->parseDurationSeconds($duration)),
            ],
        ];

        $crt = $this->encodePem('NEBULA CERTIFICATE', $payload);
        $key = $this->encodePem('NEBULA ED25519 PRIVATE KEY', ['ca' => $safeName, 'seq' => $this->sequence, 'nonce' => bin2hex(random_bytes(8))]);

        return ['crt' => $crt, 'key' => $key];
    }

    public function signCert(
        string $caCrt,
        string $caKey,
        string $safeName,
        string $ipCidr,
        string $groupsArg,
        string $duration
    ): array {
        $this->sequence++;
        $caDecoded = $this->inspectCert($caCrt);
        $issuerFp  = (string) ($caDecoded['fingerprint'] ?? hash('sha256', $caCrt));
        $groups    = array_values(array_filter(array_map('trim', explode(',', $groupsArg))));

        $seed        = $issuerFp . '|' . $safeName . '|' . $ipCidr . '|' . $groupsArg . '|' . $this->sequence . '|' . bin2hex(random_bytes(8));
        $fingerprint = hash('sha256', $seed);

        $payload = [
            'fingerprint' => $fingerprint,
            'details'     => [
                'name'      => $safeName,
                'ips'       => [$ipCidr],
                'networks'  => [$ipCidr],
                'groups'    => $groups,
                'issuer'    => $issuerFp,
                'isCa'      => false,
                'notBefore' => gmdate('c'),
                'notAfter'  => gmdate('c', time() + $this->parseDurationSeconds($duration)),
            ],
        ];

        $crt = $this->encodePem('NEBULA CERTIFICATE', $payload);
        $key = $this->encodePem('NEBULA X25519 PRIVATE KEY', ['node' => $safeName, 'fp' => $fingerprint]);

        return [
            'crt'         => $crt,
            'key'         => $key,
            'fingerprint' => $fingerprint,
        ];
    }

    public function extractFingerprint(string $crtPem): string
    {
        $decoded = $this->inspectCert($crtPem);
        if (! is_array($decoded)) {
            return '';
        }

        $fp = strtolower((string) ($decoded['fingerprint'] ?? ''));

        return preg_match('/^[a-f0-9]{64}$/', $fp) === 1 ? $fp : '';
    }

    public function inspectCert(string $crtPem): ?array
    {
        $crtPem = trim($crtPem);
        if ($crtPem === '') {
            return null;
        }

        if (preg_match('/-----BEGIN NEBULA CERTIFICATE-----\R([A-Za-z0-9+\/=\r\n]+)-----END NEBULA CERTIFICATE-----/', $crtPem, $m) !== 1) {
            return null;
        }

        $raw     = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    public function readLighthouseLogs(): string
    {
        return $this->logs;
    }

    public function probeReachableIps(array $validIps): ?array
    {
        if ($this->reachableIps === null) {
            return null;
        }

        $result = [];
        foreach ($validIps as $ip) {
            if (! empty($this->reachableIps[$ip])) {
                $result[$ip] = true;
            }
        }

        return $result;
    }

    public function isLighthouseRunning(): bool
    {
        return $this->lighthouseRunning;
    }

    public function writeAndRestartLighthouse(string $yaml): bool
    {
        $this->syncedYamls[] = $yaml;

        return $this->writeResult;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encodePem(string $label, array $payload): string
    {
        $encoded = chunk_split(base64_encode((string) json_encode($payload)), 64, "\n");

        return "-----BEGIN {$label}-----\n{$encoded}-----END {$label}-----\n";
    }

    private function parseDurationSeconds(string $duration): int
    {
        if (preg_match('/^(\d+)h$/i', trim($duration), $m) === 1) {
            return max(3600, ((int) $m[1]) * 3600);
        }

        return 365 * 86400;
    }
}
