<?php

namespace App\Libraries\Nebula;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

/**
 * Adapter de producción: ejecuta `nebula-cert`, lectura de logs, sondeo ICMP y sync del Lighthouse
 * en el host local o vía SSH2 cuando está configurado.
 */
class SystemHostExecutor implements HostExecutorInterface
{
    private ?SSH2 $sharedSsh = null;

    public function isSshConfigured(): bool
    {
        $settings = service('settings');

        return ! empty($settings->get('Nebula.sshHost')) && ! empty($settings->get('Nebula.sshUser'));
    }

    public function sshFromSettings(int $timeout = 8): SSH2
    {
        if ($this->sharedSsh !== null && $this->sharedSsh->isConnected() && $this->sharedSsh->isAuthenticated()) {
            return $this->sharedSsh;
        }

        $settings = service('settings');
        $host     = (string) $settings->get('Nebula.sshHost');
        $user     = (string) $settings->get('Nebula.sshUser');
        $port     = (int) ($settings->get('Nebula.sshPort') ?: 22);
        $authType = (string) ($settings->get('Nebula.sshAuthType') ?: 'password');

        if ($host === '' || $user === '') {
            throw new RuntimeException('La configuración SSH de Nebula está incompleta.');
        }

        if ($authType === 'key') {
            $encKey = (string) $settings->get('Nebula.sshPrivateKey');
            $cred   = $encKey !== '' ? $this->decryptSetting($encKey) : '';
            if ($cred === '') {
                throw new RuntimeException('No se ha configurado ninguna llave privada SSH.');
            }
            $loginCred = PublicKeyLoader::load($cred);
        } else {
            $encPass   = (string) $settings->get('Nebula.sshPassword');
            $loginCred = $encPass !== '' ? $this->decryptSetting($encPass) : '';
        }

        $ssh = new SSH2($host, $port, $timeout);
        if (! $ssh->login($user, $loginCred)) {
            throw new RuntimeException('Fallo de autenticación SSH.');
        }

        $this->sharedSsh = $ssh;

        return $ssh;
    }

    public function findLocalBinary(): ?string
    {
        $candidates = [
            '/usr/local/bin/nebula-cert',
            '/usr/bin/nebula-cert',
            '/bin/nebula-cert',
            '/usr/sbin/nebula-cert',
            '/sbin/nebula-cert',
            '/opt/homebrew/bin/nebula-cert',
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        if (function_exists('exec')) {
            $out = [];
            @exec('PATH=/usr/local/bin:/usr/bin:/bin:/opt/homebrew/bin command -v nebula-cert 2>/dev/null', $out, $code);
            $which = isset($out[0]) ? trim((string) $out[0]) : '';
            if ($code === 0 && $which !== '' && is_file($which) && is_executable($which)) {
                return $which;
            }
        }

        return null;
    }

    public function testAvailability(): array
    {
        $localBin = $this->findLocalBinary();
        if ($localBin !== null) {
            $out = [];
            @exec(escapeshellarg($localBin) . ' -version 2>&1', $out);
            $version = trim(implode(' ', $out));

            return [
                'local'      => true,
                'remote'     => false,
                'binaryPath' => $localBin,
                'message'    => 'nebula-cert disponible localmente (' . ($version ?: $localBin) . ').',
            ];
        }

        if ($this->isSshConfigured()) {
            try {
                $ssh = $this->sshFromSettings(5);
                $out = trim((string) $ssh->exec('command -v nebula-cert || ls /usr/local/bin/nebula-cert 2>/dev/null'));
                if ($out !== '' && $ssh->getExitStatus() === 0) {
                    $ver = trim((string) $ssh->exec(escapeshellarg($out) . ' -version 2>&1'));

                    return [
                        'local'      => false,
                        'remote'     => true,
                        'binaryPath' => $out,
                        'message'    => 'nebula-cert disponible vía SSH (' . ($ver ?: $out) . ').',
                    ];
                }
            } catch (Throwable $e) {
                return [
                    'local'      => false,
                    'remote'     => false,
                    'binaryPath' => null,
                    'message'    => 'No se encontró nebula-cert localmente y falló la comprobación SSH: ' . $e->getMessage(),
                ];
            }
        }

        return [
            'local'      => false,
            'remote'     => false,
            'binaryPath' => null,
            'message'    => 'No se encontró el binario nebula-cert ni en el servidor local ni vía SSH. Instálalo (ej. apt install nebula / brew install nebula) para generar certificados.',
        ];
    }

    public function createCa(string $safeName, string $duration): array
    {
        $localBin = $this->findLocalBinary();
        if ($localBin !== null) {
            $tmpDir = sys_get_temp_dir() . '/nc_nebula_ca_' . bin2hex(random_bytes(8));
            if (! mkdir($tmpDir, 0700, true) && ! is_dir($tmpDir)) {
                throw new RuntimeException('No se pudo crear el directorio temporal para la CA de Nebula.');
            }

            try {
                $crtPath = $tmpDir . '/ca.crt';
                $keyPath = $tmpDir . '/ca.key';
                $cmd     = sprintf(
                    '%s ca -name %s -duration %s -out-crt %s -out-key %s 2>&1',
                    escapeshellarg($localBin),
                    escapeshellarg($safeName),
                    escapeshellarg($duration),
                    escapeshellarg($crtPath),
                    escapeshellarg($keyPath)
                );

                exec($cmd, $output, $code);
                if ($code !== 0 || ! is_file($crtPath) || ! is_file($keyPath)) {
                    throw new RuntimeException('Error al generar la CA de Nebula: ' . implode("\n", $output));
                }

                return [
                    'crt' => (string) file_get_contents($crtPath),
                    'key' => (string) file_get_contents($keyPath),
                ];
            } finally {
                @unlink($tmpDir . '/ca.crt');
                @unlink($tmpDir . '/ca.key');
                @rmdir($tmpDir);
            }
        }

        if ($this->isSshConfigured()) {
            $ssh       = $this->sshFromSettings(10);
            $remoteBin = trim((string) $ssh->exec('command -v nebula-cert || echo ""'));
            if ($remoteBin === '') {
                throw new RuntimeException('No se encontró nebula-cert ni localmente ni en el servidor SSH.');
            }

            $remoteDir = '/tmp/nc_nebula_ca_' . bin2hex(random_bytes(8));
            try {
                $cmd = sprintf(
                    'mkdir -p %s && chmod 700 %s && %s ca -name %s -duration %s -out-crt %s/ca.crt -out-key %s/ca.key && cat %s/ca.crt && echo "---NC_SPLIT---" && cat %s/ca.key',
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteBin),
                    escapeshellarg($safeName),
                    escapeshellarg($duration),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir)
                );
                $out = (string) $ssh->exec($cmd);
                if ($ssh->getExitStatus() !== 0 || strpos($out, '---NC_SPLIT---') === false) {
                    throw new RuntimeException('Error generando la CA de Nebula por SSH: ' . $out);
                }
                [$crt, $key] = explode('---NC_SPLIT---', $out, 2);

                return [
                    'crt' => trim($crt) . "\n",
                    'key' => trim($key) . "\n",
                ];
            } finally {
                $ssh->exec('rm -rf ' . escapeshellarg($remoteDir));
            }
        }

        throw new RuntimeException('El binario nebula-cert no está instalado en este servidor ni configurado vía SSH.');
    }

    public function signCert(
        string $caCrt,
        string $caKey,
        string $safeName,
        string $ipCidr,
        string $groupsArg,
        string $duration
    ): array {
        $localBin = $this->findLocalBinary();
        if ($localBin !== null) {
            $tmpDir = sys_get_temp_dir() . '/nc_nebula_sign_' . bin2hex(random_bytes(8));
            if (! mkdir($tmpDir, 0700, true) && ! is_dir($tmpDir)) {
                throw new RuntimeException('No se pudo crear directorio temporal para firmar el certificado Nebula.');
            }

            try {
                $caCrtPath = $tmpDir . '/ca.crt';
                $caKeyPath = $tmpDir . '/ca.key';
                $crtPath   = $tmpDir . '/node.crt';
                $keyPath   = $tmpDir . '/node.key';

                file_put_contents($caCrtPath, $caCrt);
                file_put_contents($caKeyPath, $caKey);
                chmod($caKeyPath, 0600);

                $cmd = sprintf(
                    '%s sign -ca-crt %s -ca-key %s -name %s -ip %s -groups %s -duration %s -out-crt %s -out-key %s 2>&1',
                    escapeshellarg($localBin),
                    escapeshellarg($caCrtPath),
                    escapeshellarg($caKeyPath),
                    escapeshellarg($safeName),
                    escapeshellarg($ipCidr),
                    escapeshellarg($groupsArg),
                    escapeshellarg($duration),
                    escapeshellarg($crtPath),
                    escapeshellarg($keyPath)
                );

                exec($cmd, $output, $code);
                if ($code !== 0 || ! is_file($crtPath) || ! is_file($keyPath)) {
                    throw new RuntimeException('Error al firmar certificado Nebula: ' . implode("\n", $output));
                }

                $crt = (string) file_get_contents($crtPath);
                $key = (string) file_get_contents($keyPath);

                $fpOut = [];
                @exec(sprintf('%s print -json -path %s 2>/dev/null', escapeshellarg($localBin), escapeshellarg($crtPath)), $fpOut, $fpCode);
                $fp = '';
                if ($fpCode === 0 && ! empty($fpOut)) {
                    $decoded = json_decode(implode("\n", $fpOut), true);
                    $fp      = strtolower((string) ($decoded[0]['fingerprint'] ?? $decoded['fingerprint'] ?? ''));
                }
                if (! preg_match('/^[a-f0-9]{64}$/', $fp)) {
                    $fp = hash('sha256', $crt);
                }

                return [
                    'crt'         => $crt,
                    'key'         => $key,
                    'fingerprint' => $fp,
                ];
            } finally {
                @unlink($tmpDir . '/ca.crt');
                @unlink($tmpDir . '/ca.key');
                @unlink($tmpDir . '/node.crt');
                @unlink($tmpDir . '/node.key');
                @rmdir($tmpDir);
            }
        }

        if ($this->isSshConfigured()) {
            $ssh       = $this->sshFromSettings(10);
            $remoteBin = trim((string) $ssh->exec('command -v nebula-cert || echo ""'));
            if ($remoteBin === '') {
                throw new RuntimeException('No se encontró nebula-cert ni localmente ni en el servidor SSH.');
            }

            $remoteDir = '/tmp/nc_nebula_sign_' . bin2hex(random_bytes(8));
            try {
                $caCrtB64 = base64_encode($caCrt);
                $caKeyB64 = base64_encode($caKey);

                $cmd = sprintf(
                    'mkdir -p %s && chmod 700 %s && echo %s | base64 -d > %s/ca.crt && echo %s | base64 -d > %s/ca.key && chmod 600 %s/ca.key && %s sign -ca-crt %s/ca.crt -ca-key %s/ca.key -name %s -ip %s -groups %s -duration %s -out-crt %s/node.crt -out-key %s/node.key && cat %s/node.crt && echo "---NC_SPLIT---" && cat %s/node.key && echo "---NC_FP---" && %s print -json -path %s/node.crt 2>/dev/null',
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($caCrtB64),
                    escapeshellarg($remoteDir),
                    escapeshellarg($caKeyB64),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteBin),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($safeName),
                    escapeshellarg($ipCidr),
                    escapeshellarg($groupsArg),
                    escapeshellarg($duration),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteDir),
                    escapeshellarg($remoteBin),
                    escapeshellarg($remoteDir)
                );

                $out = (string) $ssh->exec($cmd);
                if ($ssh->getExitStatus() !== 0 || strpos($out, '---NC_SPLIT---') === false) {
                    throw new RuntimeException('Error firmando certificado Nebula por SSH: ' . $out);
                }

                [$crt, $rest] = explode('---NC_SPLIT---', $out, 2);
                $fpRaw        = '';
                if (strpos($rest, '---NC_FP---') !== false) {
                    [$key, $fpRaw] = explode('---NC_FP---', $rest, 2);
                } else {
                    $key = $rest;
                }
                $crt = trim($crt) . "\n";
                $key = trim($key) . "\n";

                $fp = '';
                if (trim($fpRaw) !== '') {
                    $decoded = json_decode(trim($fpRaw), true);
                    $fp      = strtolower((string) ($decoded[0]['fingerprint'] ?? $decoded['fingerprint'] ?? ''));
                }
                if (! preg_match('/^[a-f0-9]{64}$/', $fp)) {
                    $fp = hash('sha256', $crt);
                }

                return [
                    'crt'         => $crt,
                    'key'         => $key,
                    'fingerprint' => $fp,
                ];
            } finally {
                $ssh->exec('rm -rf ' . escapeshellarg($remoteDir));
            }
        }

        throw new RuntimeException('El binario nebula-cert no está instalado en este servidor ni configurado vía SSH.');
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

        $localBin = $this->findLocalBinary();
        if ($localBin === null) {
            return null;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'nc_fp_');
        if ($tmpFile === false) {
            return null;
        }

        try {
            file_put_contents($tmpFile, $crtPem . "\n");
            $out = [];
            @exec(sprintf('%s print -json -path %s 2>/dev/null', escapeshellarg($localBin), escapeshellarg($tmpFile)), $out, $code);
            if ($code === 0 && ! empty($out)) {
                $decoded = json_decode(implode("\n", $out), true);
                if (is_array($decoded)) {
                    return $decoded[0] ?? $decoded;
                }
            }
        } finally {
            @unlink($tmpFile);
        }

        return null;
    }

    public function readLighthouseLogs(): string
    {
        $raw = '';

        if (is_executable('/usr/bin/journalctl') || is_executable('/bin/journalctl')) {
            @exec('journalctl -u nebula -n 1000 --no-pager 2>/dev/null', $lines, $code);
            if ($code === 0 && ! empty($lines)) {
                $raw = implode("\n", $lines);
            }
        }

        if ($raw === '' && $this->isSshConfigured()) {
            try {
                $ssh = $this->sshFromSettings(6);
                $raw = (string) $ssh->exec('journalctl -u nebula -n 1000 --no-pager 2>/dev/null');
            } catch (Throwable $e) {
                log_message('warning', 'No se pudo leer telemetría Nebula por SSH: ' . $e->getMessage());
            }
        }

        if ($raw === '') {
            $logCandidates = array_filter([
                (string) (getenv('NEBULA_LOG_FILE') ?: ''),
                '/var/log/nebula/nebula.log',
                '/var/log/nebula.log',
            ]);
            foreach ($logCandidates as $logFile) {
                if (is_file($logFile) && is_readable($logFile)) {
                    @exec('tail -n 1000 ' . escapeshellarg($logFile) . ' 2>/dev/null', $tailLines, $tailCode);
                    if ($tailCode === 0 && ! empty($tailLines)) {
                        $raw = implode("\n", $tailLines);
                        break;
                    }
                }
            }
        }

        return $raw;
    }

    public function probeReachableIps(array $validIps): ?array
    {
        if (empty($validIps)) {
            return [];
        }

        $escapedList = implode(' ', array_map('escapeshellarg', $validIps));
        $linuxProbe  = 'sh -c ' . escapeshellarg("for ip in {$escapedList}; do (ping -c 2 -i 0.2 -W 2 \"\$ip\" >/dev/null 2>&1 && echo \"\$ip\") & done; wait");
        $hasTunCmd   = 'test -d /sys/class/net/nebula1 || PATH="$PATH:/sbin:/usr/sbin" ip link show nebula1 >/dev/null 2>&1';

        @exec($hasTunCmd, $tunOut, $tunCode);
        if ($tunCode === 0) {
            @exec($linuxProbe, $out);

            return $this->parseReachableIpLines($out);
        }

        if ($this->isSshConfigured()) {
            try {
                $ssh    = $this->sshFromSettings(6);
                $hasTun = trim((string) $ssh->exec($hasTunCmd . ' && echo UP || echo DOWN'));
                if ($hasTun === 'UP') {
                    $raw = (string) $ssh->exec($linuxProbe);

                    return $this->parseReachableIpLines(preg_split("/\r\n|\n|\r/", $raw) ?: []);
                }
            } catch (Throwable $e) {
                log_message('warning', 'No se pudo sondear IPs Nebula por SSH: ' . $e->getMessage());
            }
        }

        if (PHP_OS_FAMILY === 'Darwin' && $this->hasLocalDarwinNebulaSubnet($validIps)) {
            $darwinProbe = 'sh -c ' . escapeshellarg("for ip in {$escapedList}; do (ping -c 2 -i 0.2 -W 1500 \"\$ip\" >/dev/null 2>&1 && echo \"\$ip\") & done; wait");
            @exec($darwinProbe, $out);

            return $this->parseReachableIpLines($out);
        }

        return null;
    }

    public function isLighthouseRunning(): bool
    {
        @exec('systemctl is-active --quiet nebula 2>/dev/null', $out, $code);
        if ($code === 0) {
            return true;
        }

        @exec('pgrep -x nebula >/dev/null 2>&1', $pgOut, $pgCode);

        return $pgCode === 0;
    }

    public function writeAndRestartLighthouse(string $yaml): bool
    {
        $isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
        if ($isRoot) {
            if (! is_dir('/etc/nebula')) {
                @mkdir('/etc/nebula', 0700, true);
            }
            $tunOk = false;
            $fh    = @fopen('/dev/net/tun', 'r+');
            if (is_resource($fh)) {
                $tunOk = true;
                fclose($fh);
            }
            if (! $tunOk) {
                $yaml = preg_replace('/(^tun:\R\s+disabled:\s*)false/m', '$1true', $yaml) ?? $yaml;
            }
            if (@file_put_contents('/etc/nebula/config.yml', $yaml) === false) {
                return false;
            }
            @chmod('/etc/nebula/config.yml', 0600);
            @exec('systemctl enable nebula >/dev/null 2>&1 || true');
            @exec('systemctl restart nebula >/dev/null 2>&1', $out, $code);

            return $code === 0;
        }

        $helper = '/usr/local/sbin/netcrew-lighthouse';
        if (! is_file($helper)) {
            return false;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open('sudo -n ' . escapeshellarg($helper), $descriptors, $pipes);
        if (! is_resource($proc)) {
            return false;
        }

        fwrite($pipes[0], $yaml);
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        if ($exit !== 0) {
            log_message('warning', 'netcrew-lighthouse falló (exit ' . $exit . '): ' . trim((string) $err));

            return false;
        }

        return true;
    }

    private function decryptSetting(string $encrypted): string
    {
        try {
            return (string) \Config\Services::encrypter()->decrypt(base64_decode($encrypted));
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo desencriptar la credencial SSH guardada.', 0, $e);
        }
    }

    /**
     * @param string[] $lines
     * @return array<string, bool>
     */
    private function parseReachableIpLines(array $lines): array
    {
        $reachable = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if (filter_var($line, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $reachable[$line] = true;
            }
        }

        return $reachable;
    }

    /**
     * @param string[] $ips
     */
    private function hasLocalDarwinNebulaSubnet(array $ips): bool
    {
        $prefixes = [];
        foreach ($ips as $ip) {
            $parts = explode('.', $ip);
            if (count($parts) === 4) {
                $prefixes[$parts[0] . '.' . $parts[1] . '.' . $parts[2]] = true;
            }
        }
        if (empty($prefixes)) {
            return false;
        }

        @exec('ifconfig 2>/dev/null', $lines, $code);
        if ($code !== 0 || empty($lines)) {
            return false;
        }

        $inUtun = false;
        foreach ($lines as $line) {
            if (preg_match('/^([a-z0-9]+):/i', $line, $m)) {
                $inUtun = str_starts_with(strtolower($m[1]), 'utun');
                continue;
            }
            if ($inUtun && preg_match('/^\s+inet\s+([0-9.]+)/', $line, $m)) {
                $parts = explode('.', $m[1]);
                if (count($parts) === 4 && isset($prefixes[$parts[0] . '.' . $parts[1] . '.' . $parts[2]])) {
                    return true;
                }
            }
        }

        return false;
    }
}
