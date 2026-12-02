<?php

namespace App\Libraries;

use App\Libraries\Nebula\HostExecutorInterface;
use App\Libraries\Nebula\SystemHostExecutor;
use App\Models\NetworkModel;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

/**
 * Módulo profundo de control plane para redes P2P basadas en Nebula.
 *
 * Propietario de:
 * - Resolución de CA (global multitenant vs. legacy por red) y contexto de firma.
 * - Emisión/revocación de certificados, blocklists y construcción de YAML (cliente y Lighthouse).
 * - Parseo de telemetría de handshakes y sincronización del Lighthouse.
 *
 * Delega toda la ejecución de host (binario `nebula-cert`, SSH, logs, ICMP, systemd)
 * tras el seam `HostExecutorInterface`.
 */
class NebulaService
{
    public const DEFAULT_PORT = 4242;

    protected static ?HostExecutorInterface $executor = null;

    /**
     * Caché en memoria por petición para la telemetría del Lighthouse.
     */
    protected static ?array $telemetryCache = null;

    public static function setExecutor(?HostExecutorInterface $executor): void
    {
        self::$executor       = $executor;
        self::$telemetryCache = null;
    }

    public static function getExecutor(): HostExecutorInterface
    {
        if (self::$executor === null) {
            self::$executor = new SystemHostExecutor();
        }

        return self::$executor;
    }

    public static function resetState(): void
    {
        self::$executor       = null;
        self::$telemetryCache = null;
    }

    public static function clearTelemetryCache(): void
    {
        self::$telemetryCache = null;
    }

    public static function isConfigured(): bool
    {
        $endpoint = self::resolveLighthouseEndpoint();

        return $endpoint['host'] !== '';
    }

    public static function isSshConfigured(): bool
    {
        $settings = service('settings');

        return ! empty($settings->get('Nebula.sshHost')) && ! empty($settings->get('Nebula.sshUser'));
    }

    public static function sshFromSettings(int $timeout = 8): SSH2
    {
        $executor = self::getExecutor();
        if ($executor instanceof SystemHostExecutor) {
            return $executor->sshFromSettings($timeout);
        }

        return (new SystemHostExecutor())->sshFromSettings($timeout);
    }

    protected static function decryptSetting(string $encrypted): string
    {
        try {
            return (string) \Config\Services::encrypter()->decrypt(base64_decode($encrypted));
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo desencriptar la credencial guardada.', 0, $e);
        }
    }

    /**
     * @return array{host: string, port: int}
     */
    public static function resolveLighthouseEndpoint(): array
    {
        $settings = service('settings');
        $host     = trim((string) $settings->get('Nebula.lighthouseHost'));
        $port     = (int) ($settings->get('Nebula.lighthousePort') ?: self::DEFAULT_PORT);

        if ($host === '') {
            $host = trim((string) $settings->get('Nebula.sshHost'));
        }

        if ($port < 1 || $port > 65535) {
            $port = self::DEFAULT_PORT;
        }

        return [
            'host' => $host,
            'port' => $port,
        ];
    }

    public static function getNetworkGroupName(int $networkId): string
    {
        return 'net_' . $networkId;
    }

    public static function getGlobalLighthouseVpnIp(): string
    {
        return '10.0.0.1';
    }

    /**
     * @return array{crt: string, key: string}|null
     */
    public static function getGlobalCa(): ?array
    {
        $settings = service('settings');
        $crt      = trim((string) ($settings->get('Nebula.globalCaCrt') ?? ''));
        $encKey   = (string) ($settings->get('Nebula.globalCaKey') ?? '');
        $key      = $encKey !== '' ? self::decryptSetting($encKey) : '';

        if ($crt === '' || $key === '') {
            return null;
        }

        return ['crt' => $crt, 'key' => $key];
    }

    /**
     * @return array{crt: string, key: string}
     */
    public static function getOrCreateGlobalCa(): array
    {
        $existing = self::getGlobalCa();
        if ($existing !== null) {
            return $existing;
        }

        $ca       = self::createCa('NetCrew-Global');
        $settings = service('settings');
        $encKey   = base64_encode(\Config\Services::encrypter()->encrypt($ca['key']));

        $settings->set('Nebula.globalCaCrt', $ca['crt']);
        $settings->set('Nebula.globalCaKey', $encKey);

        return $ca;
    }

    public static function usesGlobalCa(object $network): bool
    {
        $global = self::getGlobalCa();
        if ($global === null) {
            return false;
        }

        $netCrt = trim((string) ($network->nebula_ca_crt ?? ''));

        return $netCrt === '' || $netCrt === trim($global['crt']);
    }

    /**
     * Resuelve la CA, máscara CIDR y grupos Nebula para firmar certificados de nodos de una red.
     *
     * @return array{ca_crt: string, ca_key: string, mask: string, groups: string, is_global: bool}
     */
    public static function resolveSigningContext(object $network, ?string $legacyGroups = null, ?NetworkModel $networkModel = null): array
    {
        if (self::usesGlobalCa($network)) {
            $globalCa = self::getGlobalCa();
            if ($globalCa !== null) {
                return [
                    'ca_crt'    => $globalCa['crt'],
                    'ca_key'    => $globalCa['key'],
                    'mask'      => '/8',
                    'groups'    => self::getNetworkGroupName((int) $network->id),
                    'is_global' => true,
                ];
            }
        } elseif (empty($network->nebula_ca_crt) && empty($network->nebula_ca_key)) {
            $globalCa = self::getOrCreateGlobalCa();

            return [
                'ca_crt'    => $globalCa['crt'],
                'ca_key'    => $globalCa['key'],
                'mask'      => '/8',
                'groups'    => self::getNetworkGroupName((int) $network->id),
                'is_global' => true,
            ];
        }

        $model = $networkModel ?? new NetworkModel();
        $caKey = $model->decryptCaKey((string) ($network->nebula_ca_key ?? ''));
        if (empty($network->nebula_ca_crt) || $caKey === '') {
            throw new RuntimeException('La CA de Nebula de esta red no es válida o no se pudo descifrar.');
        }

        return [
            'ca_crt'    => (string) $network->nebula_ca_crt,
            'ca_key'    => $caKey,
            'mask'      => '/24',
            'groups'    => ($legacyGroups ?: 'devices'),
            'is_global' => false,
        ];
    }

    public static function getLighthouseVpnIp(string $cidr): string
    {
        $ipPart = explode('/', $cidr)[0];
        $octets = explode('.', $ipPart);
        if (count($octets) === 4) {
            $octets[3] = '1';

            return implode('.', $octets);
        }

        return '10.10.10.1';
    }

    public static function findLocalBinary(): ?string
    {
        $executor = self::getExecutor();
        if ($executor instanceof SystemHostExecutor) {
            return $executor->findLocalBinary();
        }

        $status = $executor->testAvailability();

        return $status['local'] ? $status['binaryPath'] : null;
    }

    /**
     * @return array{local: bool, remote: bool, binaryPath: string|null, message: string}
     */
    public static function testAvailability(): array
    {
        return self::getExecutor()->testAvailability();
    }

    /**
     * @return array{crt: string, key: string}
     */
    public static function createCa(string $networkName, int $durationDays = 3650): array
    {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $networkName) ?: 'NetCrew';
        $hours    = max(24, $durationDays * 24) . 'h';

        return self::getExecutor()->createCa($safeName, $hours);
    }

    /**
     * @return array{crt: string, key: string, fingerprint: string}
     */
    public static function signDeviceCert(
        string $caCrt,
        string $caKey,
        string $deviceName,
        string $ipCidr,
        string $groups = 'devices',
        ?string $expiresAt = null
    ): array {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '-', $deviceName) ?: 'node';

        $durationHours = 43800;
        if (! empty($expiresAt)) {
            $expiresTs = strtotime($expiresAt);
            if ($expiresTs === false || $expiresTs <= time()) {
                throw new RuntimeException('La fecha de expiración del dispositivo ya ha vencido.');
            }
            $diffSeconds   = max(3600, $expiresTs - time());
            $durationHours = (int) ceil($diffSeconds / 3600);
        }
        $duration = $durationHours . 'h';

        $cleanGroups = array_filter(array_map(static function ($g) {
            return preg_replace('/[^a-zA-Z0-9_-]/', '', trim($g));
        }, explode(',', $groups)));
        $groupsArg = ! empty($cleanGroups) ? implode(',', $cleanGroups) : 'devices';

        return self::getExecutor()->signCert($caCrt, $caKey, $safeName, $ipCidr, $groupsArg, $duration);
    }

    public static function buildClientConfig(object $network, object $device, string $decryptedCrt, string $decryptedKey): string
    {
        $settings        = service('settings');
        $endpoint        = self::resolveLighthouseEndpoint();
        $lighthouseHost  = $endpoint['host'] !== '' ? $endpoint['host'] : 'YOUR_LIGHTHOUSE_PUBLIC_IP';
        $lighthousePort  = $endpoint['port'];
        $usesGlobal      = self::usesGlobalCa($network);
        $globalCa        = $usesGlobal ? self::getGlobalCa() : null;
        $lighthouseVpnIp = $usesGlobal
            ? self::getGlobalLighthouseVpnIp()
            : self::getLighthouseVpnIp($network->cidr);
        $relayEnabled    = (bool) ($settings->get('Nebula.relayEnabled') ?? true);
        $cipher          = (string) ($settings->get('Nebula.cipher') ?: 'aes');
        if (! in_array($cipher, ['aes', 'chacha20'], true)) {
            $cipher = 'aes';
        }

        $caCrtPem = $globalCa !== null ? $globalCa['crt'] : (string) $network->nebula_ca_crt;
        $caBlock  = self::indentPem($caCrtPem, 4);
        $crtBlock = self::indentPem($decryptedCrt, 4);
        $keyBlock = self::indentPem($decryptedKey, 4);

        $netGroup      = self::getNetworkGroupName((int) ($network->id ?? 0));
        $deviceGroups  = array_filter(array_map('trim', explode(',', (string) ($device->nebula_groups ?? ''))));
        $isolatedGroup = in_array($netGroup, $deviceGroups, true) ? $netGroup : 'devices';

        $safeNetworkName = self::sanitizeYamlComment((string) $network->name);
        $safeDeviceName  = self::sanitizeYamlComment((string) $device->name);
        $safeHost        = self::sanitizeYamlScalar($lighthouseHost);

        $relayConfig = $relayEnabled
            ? "relay:\n  relays:\n    - {$lighthouseVpnIp}\n  am_relay: false\n  use_relays: true\n"
            : "relay:\n  am_relay: false\n  use_relays: false\n";

        return <<<YAML
# Configuración Nebula P2P Mesh generada por NetCrew
# Red: {$safeNetworkName} ({$network->cidr})
# Nodo: {$safeDeviceName} ({$device->ip_address})

pki:
  ca: |
{$caBlock}
  cert: |
{$crtBlock}
  key: |
{$keyBlock}

static_host_map:
  "{$lighthouseVpnIp}": ["{$safeHost}:{$lighthousePort}"]

lighthouse:
  am_lighthouse: false
  interval: 60
  hosts:
    - "{$lighthouseVpnIp}"

listen:
  host: 0.0.0.0
  port: 0

punchy:
  punch: true
  respond: true

{$relayConfig}
tun:
  disabled: false
  drop_local_broadcast: false
  drop_multicast: false
  mtu: 1300

cipher: {$cipher}

logging:
  level: info
  format: text

firewall:
  outbound_action: drop
  inbound_action: drop
  outbound:
    - port: any
      proto: any
      host: any
  inbound:
    - port: any
      proto: icmp
      group: {$isolatedGroup}
    - port: any
      proto: icmp
      group: lighthouse
    - port: any
      proto: any
      group: {$isolatedGroup}

YAML;
    }

    public static function extractFingerprintFromCert(string $crtPem): string
    {
        return self::getExecutor()->extractFingerprint($crtPem);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function inspectCert(string $crtPem): ?array
    {
        return self::getExecutor()->inspectCert($crtPem);
    }

    public static function normalizeFingerprint(string $fingerprint): string
    {
        $fp = strtolower(trim($fingerprint));
        if (str_starts_with($fp, 'nebula-')) {
            $fp = substr($fp, 7);
        }

        return preg_match('/^[a-f0-9]{64}$/', $fp) === 1 ? $fp : '';
    }

    /**
     * @return string[]
     */
    public static function getBlocklist(int $networkId): array
    {
        $raw = service('settings')->get('Nebula.blocklist_' . $networkId);
        if (! is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $fp) {
            if (! is_string($fp)) {
                continue;
            }
            $fp = self::normalizeFingerprint($fp);
            if ($fp !== '') {
                $clean[$fp] = true;
            }
        }

        return array_keys($clean);
    }

    public static function revokeFingerprint(int $networkId, string $fingerprint, ?string $crtPem = null): void
    {
        if ($networkId <= 0) {
            return;
        }

        $candidates = [];
        $norm       = self::normalizeFingerprint($fingerprint);
        if ($norm !== '') {
            $candidates[] = $norm;
        }

        if ($crtPem !== null && $crtPem !== '') {
            $realFp = self::extractFingerprintFromCert($crtPem);
            if ($realFp !== '') {
                $candidates[] = $realFp;
            }
        }

        if (empty($candidates)) {
            return;
        }

        $list    = self::getBlocklist($networkId);
        $changed = false;
        foreach (array_unique($candidates) as $fp) {
            if (! in_array($fp, $list, true)) {
                $list[]  = $fp;
                $changed = true;
            }
        }

        if ($changed) {
            service('settings')->set('Nebula.blocklist_' . $networkId, $list);
        }
    }

    public static function unrevokeFingerprint(int $networkId, string $fingerprint, ?string $crtPem = null): void
    {
        if ($networkId <= 0) {
            return;
        }

        $toRemove = [];
        $norm     = self::normalizeFingerprint($fingerprint);
        if ($norm !== '') {
            $toRemove[$norm] = true;
        }
        if ($crtPem !== null && $crtPem !== '') {
            $realFp = self::extractFingerprintFromCert($crtPem);
            if ($realFp !== '') {
                $toRemove[$realFp] = true;
            }
        }

        if (empty($toRemove)) {
            return;
        }

        $list     = self::getBlocklist($networkId);
        $filtered = array_values(array_filter($list, static fn ($fp) => ! isset($toRemove[$fp])));
        if (count($filtered) !== count($list)) {
            service('settings')->set('Nebula.blocklist_' . $networkId, $filtered);
        }
    }

    /**
     * @param string[] $blocklist
     */
    public static function buildLighthouseConfig(object $network, string $lighthouseCrt, string $lighthouseKey, array $blocklist = []): string
    {
        $settings     = service('settings');
        $endpoint     = self::resolveLighthouseEndpoint();
        $port         = $endpoint['port'];
        $relayEnabled = (bool) ($settings->get('Nebula.relayEnabled') ?? true);
        $cipher       = (string) ($settings->get('Nebula.cipher') ?: 'aes');
        if (! in_array($cipher, ['aes', 'chacha20'], true)) {
            $cipher = 'aes';
        }

        $usesGlobal      = self::usesGlobalCa($network);
        $globalCa        = $usesGlobal ? self::getGlobalCa() : null;
        $caCrtPem        = $globalCa !== null ? $globalCa['crt'] : (string) ($network->nebula_ca_crt ?? '');
        $caBlock         = self::indentPem($caCrtPem, 4);
        $crtBlock        = self::indentPem($lighthouseCrt, 4);
        $keyBlock        = self::indentPem($lighthouseKey, 4);
        $amRelay         = $relayEnabled ? 'true' : 'false';
        $safeNetworkName = self::sanitizeYamlComment((string) ($network->name ?? 'NetCrew'));
        $safeCidr        = self::sanitizeYamlComment((string) ($network->cidr ?? '10.0.0.0/8'));

        $blocklistYaml  = '';
        $validBlocklist = [];
        foreach ($blocklist as $fp) {
            if (is_string($fp)) {
                $fp = strtolower(trim($fp));
                if ($fp !== '' && preg_match('/^[a-f0-9]{64}$/', $fp) === 1) {
                    $validBlocklist[$fp] = true;
                }
            }
        }
        if ($validBlocklist !== []) {
            $blocklistYaml = "\n  blocklist:";
            foreach (array_keys($validBlocklist) as $fp) {
                $blocklistYaml .= "\n    - \"{$fp}\"";
            }
        }

        return <<<YAML
# Configuración de Servidor Lighthouse Nebula generada por NetCrew
# Red: {$safeNetworkName} ({$safeCidr})

pki:
  ca: |
{$caBlock}
  cert: |
{$crtBlock}
  key: |
{$keyBlock}{$blocklistYaml}

static_host_map: {}

lighthouse:
  am_lighthouse: true

listen:
  host: 0.0.0.0
  port: {$port}

punchy:
  punch: true
  respond: true

relay:
  am_relay: {$amRelay}
  use_relays: false

tunnels:
  drop_inactive: true
  inactivity_timeout: 3m

tun:
  disabled: false
  dev: nebula1
  mtu: 1300

cipher: {$cipher}

logging:
  level: info
  format: text

firewall:
  outbound_action: drop
  inbound_action: drop
  outbound:
    - port: any
      proto: any
      host: any
  inbound:
    - port: any
      proto: icmp
      host: any
    - port: any
      proto: any
      group: lighthouse

YAML;
    }

    /**
     * @return array{by_ip: array<string, array>, by_fp: array<string, array>}
     */
    public static function getLighthousePeerTelemetry(): array
    {
        if (self::$telemetryCache !== null) {
            return self::$telemetryCache;
        }

        $raw                  = self::getExecutor()->readLighthouseLogs();
        self::$telemetryCache = self::parseLighthouseTelemetryLogs($raw);

        return self::$telemetryCache;
    }

    /**
     * Parsea logs crudos del Lighthouse (handshakes, cierres de túnel y reinicios) en un mapa por IP y fingerprint.
     *
     * @return array{by_ip: array<string, array>, by_fp: array<string, array>}
     */
    public static function parseLighthouseTelemetryLogs(string $raw, ?int $now = null): array
    {
        if ($raw === '') {
            return ['by_ip' => [], 'by_fp' => []];
        }

        $now           = $now ?? time();
        $byIp          = [];
        $byFp          = [];
        $closed        = ['by_ip' => [], 'by_fp' => []];
        $lastRestartTs = 0;

        foreach (preg_split("/\r\n|\n|\r/", $raw) as $line) {
            if (! preg_match('/time="?([^"\s]+)"?/', $line, $mTime)) {
                continue;
            }
            $ts = strtotime($mTime[1]);
            if (! $ts) {
                continue;
            }

            if (strpos($line, 'Nebula interface is active') !== false) {
                if ($ts > $lastRestartTs) {
                    $lastRestartTs = $ts;
                }
                continue;
            }

            $vpnIp = preg_match('/vpnIp=([0-9.]+)/', $line, $mIp) ? $mIp[1] : '';
            $fp    = preg_match('/fingerprint=([a-f0-9]+)/i', $line, $mFp) ? strtolower($mFp[1]) : '';

            if (stripos($line, 'Close tunnel') !== false || stripos($line, 'Closing tunnel') !== false || stripos($line, 'Goodbye') !== false) {
                if ($vpnIp !== '' && $ts >= ($closed['by_ip'][$vpnIp] ?? 0)) {
                    $closed['by_ip'][$vpnIp] = $ts;
                }
                if ($fp !== '' && $ts >= ($closed['by_fp'][$fp] ?? 0)) {
                    $closed['by_fp'][$fp] = $ts;
                }
                continue;
            }

            if (strpos($line, 'Handshake message') === false) {
                continue;
            }

            $addr = preg_match('/udpAddr="([^"]+)"/', $line, $mAddr) ? $mAddr[1] : '';

            $publicIp = '';
            $port     = '';
            if ($addr !== '' && strpos($addr, ':') !== false) {
                $lastColon = strrpos($addr, ':');
                $publicIp  = substr($addr, 0, $lastColon);
                $port      = substr($addr, $lastColon + 1);
            }

            $entry = [
                'connected'        => ($now - $ts) <= 86400,
                'endpoint'         => $addr,
                'public_ip'        => $publicIp,
                'port'             => $port,
                'latest_handshake' => $ts,
                'rx_bytes'         => 0,
                'tx_bytes'         => 0,
                'remote_time'      => $now,
            ];

            if ($vpnIp !== '' && (! isset($byIp[$vpnIp]) || $ts >= $byIp[$vpnIp]['latest_handshake'])) {
                $byIp[$vpnIp] = $entry;
            }
            if ($fp !== '' && (! isset($byFp[$fp]) || $ts >= $byFp[$fp]['latest_handshake'])) {
                $byFp[$fp] = $entry;
            }
        }

        foreach ($byIp as $ip => &$entry) {
            if ($entry['latest_handshake'] < $lastRestartTs || ($closed['by_ip'][$ip] ?? 0) >= $entry['latest_handshake']) {
                $entry['connected'] = false;
            }
        }
        unset($entry);

        foreach ($byFp as $fp => &$entry) {
            if ($entry['latest_handshake'] < $lastRestartTs || ($closed['by_fp'][$fp] ?? 0) >= $entry['latest_handshake']) {
                $entry['connected'] = false;
            }
        }
        unset($entry);

        return ['by_ip' => $byIp, 'by_fp' => $byFp];
    }

    /**
     * @param string[] $ips
     * @return array<string, bool>|null
     */
    public static function probeReachableIps(array $ips): ?array
    {
        $validIps = [];
        foreach ($ips as $ip) {
            $ip = trim((string) $ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $validIps[] = $ip;
            }
        }
        $validIps = array_values(array_unique($validIps));
        if (empty($validIps)) {
            return [];
        }

        return self::getExecutor()->probeReachableIps($validIps);
    }

    public static function isLighthouseRunning(): bool
    {
        if (self::getExecutor()->isLighthouseRunning()) {
            return true;
        }

        return self::isConfigured();
    }

    /**
     * @return string[]
     */
    public static function getAllBlocklists(): array
    {
        $combined = [];
        try {
            $db   = \Config\Database::connect();
            $rows = $db->table('networks')->select('id')->get()->getResult();
            foreach ($rows as $row) {
                foreach (self::getBlocklist((int) $row->id) as $fp) {
                    $combined[$fp] = true;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', 'No se pudieron consolidar blocklists globales: ' . $e->getMessage());
        }

        return array_keys($combined);
    }

    /**
     * Genera el YAML completo de Lighthouse para una red (CA global o legacy) firmando su certificado.
     */
    public static function generateLighthouseYamlForNetwork(object $network, ?NetworkModel $networkModel = null): string
    {
        if (self::usesGlobalCa($network)) {
            $globalCa = self::getGlobalCa();
            if ($globalCa === null) {
                throw new RuntimeException('La CA global de Nebula no está configurada.');
            }

            $lighthouseIp = self::getGlobalLighthouseVpnIp() . '/8';
            $cert         = self::signDeviceCert(
                $globalCa['crt'],
                $globalCa['key'],
                'netcrew-lighthouse-global',
                $lighthouseIp,
                'lighthouse'
            );

            $lhNetwork                = clone $network;
            $lhNetwork->nebula_ca_crt = $globalCa['crt'];

            return self::buildLighthouseConfig(
                $lhNetwork,
                $cert['crt'],
                $cert['key'],
                self::getAllBlocklists()
            );
        }

        if (empty($network->nebula_ca_crt)) {
            throw new RuntimeException('Esta red no tiene una CA de Nebula configurada.');
        }

        $model = $networkModel ?? new NetworkModel();
        $caKey = $model->decryptCaKey((string) ($network->nebula_ca_key ?? ''));
        if ($caKey === '') {
            throw new RuntimeException('No se pudo descifrar la CA de Nebula de esta red.');
        }

        $lighthouseIp = self::getLighthouseVpnIp((string) $network->cidr) . '/24';
        $cert         = self::signDeviceCert(
            (string) $network->nebula_ca_crt,
            $caKey,
            'lighthouse-' . $network->id,
            $lighthouseIp,
            'lighthouse,devices'
        );

        return self::buildLighthouseConfig(
            $network,
            $cert['crt'],
            $cert['key'],
            self::getBlocklist((int) $network->id)
        );
    }

    /**
     * Sincroniza el Lighthouse usando la CA global si existe, o la red legacy indicada / primera activa.
     */
    public static function syncLighthouse(?object $network = null, ?NetworkModel $networkModel = null): bool
    {
        if ($network !== null && empty($network->active)) {
            return false;
        }

        if (self::getGlobalCa() !== null) {
            return self::syncGlobalLighthouse();
        }

        $model = $networkModel ?? new NetworkModel();
        $target = $network ?? $model->where('active', 1)->orderBy('id', 'ASC')->first();
        if (! $target || empty($target->nebula_ca_crt) || empty($target->nebula_ca_key)) {
            return false;
        }

        $caKey = $model->decryptCaKey((string) $target->nebula_ca_key);
        if ($caKey === '') {
            return false;
        }

        return self::syncLocalLighthouse($target, $caKey);
    }

    public static function syncGlobalLighthouse(): bool
    {
        $globalCa = self::getGlobalCa();
        if ($globalCa === null) {
            return false;
        }

        $virtualNetwork = (object) [
            'id'            => 0,
            'name'          => 'NetCrew Global Multitenant',
            'cidr'          => '10.0.0.0/8',
            'nebula_ca_crt' => $globalCa['crt'],
        ];

        try {
            $lighthouseIp = self::getGlobalLighthouseVpnIp() . '/8';
            $cert         = self::signDeviceCert(
                $globalCa['crt'],
                $globalCa['key'],
                'netcrew-lighthouse-global',
                $lighthouseIp,
                'lighthouse'
            );
            $yaml = self::buildLighthouseConfig(
                $virtualNetwork,
                $cert['crt'],
                $cert['key'],
                self::getAllBlocklists()
            );
        } catch (Throwable $e) {
            log_message('warning', 'No se pudo generar config Lighthouse global: ' . $e->getMessage());

            return false;
        }

        return self::writeAndRestartLocalLighthouse($yaml);
    }

    public static function syncLocalLighthouse(object $network, string $caKey): bool
    {
        if (self::getGlobalCa() !== null) {
            return self::syncGlobalLighthouse();
        }

        if (empty($network->nebula_ca_crt) || $caKey === '' || empty($network->cidr)) {
            return false;
        }

        try {
            $lighthouseIp = self::getLighthouseVpnIp($network->cidr) . '/24';
            $cert         = self::signDeviceCert(
                $network->nebula_ca_crt,
                $caKey,
                'lighthouse-' . $network->id,
                $lighthouseIp,
                'lighthouse,devices'
            );
            $yaml = self::buildLighthouseConfig(
                $network,
                $cert['crt'],
                $cert['key'],
                self::getBlocklist((int) $network->id)
            );
        } catch (Throwable $e) {
            log_message('warning', 'No se pudo generar config Lighthouse local: ' . $e->getMessage());

            return false;
        }

        return self::writeAndRestartLocalLighthouse($yaml);
    }

    protected static function writeAndRestartLocalLighthouse(string $yaml): bool
    {
        return self::getExecutor()->writeAndRestartLighthouse($yaml);
    }

    protected static function indentPem(string $pem, int $spaces = 4): string
    {
        $pad   = str_repeat(' ', $spaces);
        $lines = preg_split("/\r\n|\n|\r/", trim($pem));

        return implode("\n", array_map(static fn ($line) => $pad . $line, $lines));
    }

    protected static function sanitizeYamlComment(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
    }

    protected static function sanitizeYamlScalar(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F"\'\\\\]+/', '', $value));
    }
}
