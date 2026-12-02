<?php

namespace App\Libraries;

use App\Models\DeviceModel;
use App\Models\NetworkModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Módulo profundo para la máquina de estados de enlaces temporales (device_share_tokens: 0 -> 1 -> 2)
 * y la construcción/validación de payloads de aprovisionamiento Nebula.
 */
class ShareTokenProvisioner
{
    private const BOT_PATTERN = '/(facebookexternalhit|Twitterbot|Slackbot|TelegramBot|WhatsApp|Discordbot|SkypeUriPreview|Google-Read-Aloud|meta-externalagent)/i';

    private BaseConnection $db;
    private DeviceModel $deviceModel;
    private NetworkModel $networkModel;

    public function __construct(
        ?BaseConnection $db = null,
        ?DeviceModel $deviceModel = null,
        ?NetworkModel $networkModel = null
    ) {
        $this->db           = $db ?? \Config\Database::connect();
        $this->deviceModel  = $deviceModel ?? new DeviceModel($this->db);
        $this->networkModel = $networkModel ?? new NetworkModel($this->db);
    }

    public function isPreviewBot(string $userAgent): bool
    {
        return preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    /**
     * Verifica si un dispositivo y su red están activos y vigentes para compartir/aprovisionar.
     */
    public function isActiveAndValid(object $network, object $device, ?int $now = null): bool
    {
        $now = $now ?? time();

        if (empty($network->active) || empty($device->active)) {
            return false;
        }

        if (! empty($device->expires_at) && strtotime((string) $device->expires_at) < $now) {
            return false;
        }

        return true;
    }

    /**
     * Genera un nuevo token de 48 hex chars (limpiando los anteriores del mismo nodo).
     *
     * @return array{token: string, expires_at: string}
     */
    public function issue(int $deviceId, int $ttlMinutes = 60): array
    {
        $token     = bin2hex(random_bytes(24));
        $expiresAt = date('Y-m-d H:i:s', time() + ($ttlMinutes * 60));

        $this->db->table('device_share_tokens')
            ->where('device_id', $deviceId)
            ->delete();

        $this->db->table('device_share_tokens')->insert([
            'device_id'  => $deviceId,
            'token'      => $token,
            'expires_at' => $expiresAt,
            'used'       => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return [
            'token'      => $token,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Descifra la llave del dispositivo y construye el YAML Nebula listo para aprovisionamiento.
     *
     * @return array{content: string, filename: string, extension: string}
     */
    public function buildConfigPayload(object $network, object $device): array
    {
        $slug         = url_title((string) $device->name, '-', true) ?: 'device';
        $decryptedKey = $this->deviceModel->decryptKey((string) ($device->nebula_key ?? ''));
        $usesGlobalCa = NebulaService::usesGlobalCa($network);
        if (empty($device->nebula_crt) || $decryptedKey === '' || (! $usesGlobalCa && empty($network->nebula_ca_crt))) {
            throw new RuntimeException('No se pudo desencriptar el certificado o la llave privada Nebula del nodo.');
        }

        return [
            'content'   => NebulaService::buildClientConfig($network, $device, (string) $device->nebula_crt, $decryptedKey),
            'filename'  => $slug . '.yml',
            'extension' => 'yml',
        ];
    }

    /**
     * Consume atómicamente el token en la vista pública (used: 0 -> 1).
     *
     * @return array{ok: bool, status: int, error?: string, device?: object, network?: object, config?: string}
     */
    public function consumeForView(string $token): array
    {
        $row = $this->db->table('device_share_tokens')
            ->where('token', $token)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->where('used', 0)
            ->get()
            ->getRow();

        if (! $row) {
            return ['ok' => false, 'status' => 404, 'error' => 'El enlace de conexión ha expirado o ya ha sido utilizado.'];
        }

        $device = $this->deviceModel->find($row->device_id);
        if (! $device) {
            return ['ok' => false, 'status' => 404, 'error' => 'Dispositivo no encontrado.'];
        }

        $network = $this->networkModel->find($device->network_id);
        if (! $network) {
            return ['ok' => false, 'status' => 404, 'error' => 'Red no encontrada.'];
        }

        if (! $this->isActiveAndValid($network, $device)) {
            return ['ok' => false, 'status' => 404, 'error' => 'El dispositivo o la red están inactivos o han expirado.'];
        }

        $this->db->table('device_share_tokens')
            ->where('id', $row->id)
            ->where('used', 0)
            ->update(['used' => 1]);

        if ($this->db->affectedRows() !== 1) {
            return ['ok' => false, 'status' => 404, 'error' => 'El enlace de conexión ya ha sido utilizado.'];
        }

        try {
            $payload = $this->buildConfigPayload($network, $device);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'status' => 404, 'error' => $e->getMessage()];
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'device'  => $device,
            'network' => $network,
            'config'  => $payload['content'],
        ];
    }

    /**
     * Consume atómicamente el token para descarga (used: 0|1 -> 2), construye el paquete
     * de plataforma y aplica las guardas de seguridad YAML (UTF-8 + límite de 256 KB).
     *
     * @return array{ok: bool, status: int, error?: string, bundle?: array{filename: string, contentType: string, body: string}}
     */
    public function consumeForDownload(string $token, string $platform = 'yml'): array
    {
        $row = $this->db->table('device_share_tokens')
            ->where('token', $token)
            ->whereIn('used', [0, 1])
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->get()
            ->getRow();

        if (! $row) {
            return ['ok' => false, 'status' => 404, 'error' => 'El enlace de conexión ha expirado o no es válido.'];
        }

        $this->db->table('device_share_tokens')
            ->where('id', $row->id)
            ->whereIn('used', [0, 1])
            ->update(['used' => 2]);

        if ($this->db->affectedRows() !== 1) {
            return ['ok' => false, 'status' => 404, 'error' => 'El enlace de descarga ya ha sido utilizado.'];
        }

        $device = $this->deviceModel->find($row->device_id);
        if (! $device) {
            return ['ok' => false, 'status' => 404, 'error' => 'Dispositivo no encontrado.'];
        }

        $network = $this->networkModel->find($device->network_id);
        if (! $network) {
            return ['ok' => false, 'status' => 404, 'error' => 'Red no encontrada.'];
        }

        if (! $this->isActiveAndValid($network, $device)) {
            return ['ok' => false, 'status' => 404, 'error' => 'El dispositivo o la red están inactivos o han expirado.'];
        }

        try {
            $payload = $this->buildConfigPayload($network, $device);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'status' => 404, 'error' => $e->getMessage()];
        }

        $platform = strtolower(trim($platform ?: 'yml'));
        $slug     = url_title((string) $device->name, '-', true) ?: 'nodo-' . $device->id;
        $bundle   = NebulaInstallerService::buildForPlatform($platform, $slug, $payload['content']);

        if (! in_array($platform, ['mac', 'macos', 'darwin', 'mac-sh', 'windows', 'win', 'win-ps1', 'linux'], true)) {
            $body = (string) $bundle['body'];
            if (! mb_check_encoding($body, 'UTF-8')) {
                $body = mb_convert_encoding($body, 'UTF-8');
            }

            $maxBytes = config('NetCrewClient')->maxYmlBytes;
            if (strlen($body) > $maxBytes) {
                log_message('error', "YAML de aprovisionamiento excede {$maxBytes} bytes para dispositivo ID {$device->id}");

                return [
                    'ok'     => false,
                    'status' => 413,
                    'error'  => 'El archivo de configuración supera el tamaño máximo permitido (256 KB).',
                ];
            }

            $bundle['contentType'] = 'application/yaml; charset=utf-8';
            $bundle['body']        = $body;
        }

        return [
            'ok'     => true,
            'status' => 200,
            'bundle' => $bundle,
        ];
    }
}
