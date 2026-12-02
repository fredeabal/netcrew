<?php

namespace App\Libraries;

use App\Models\DeviceModel;

/**
 * Módulo profundo para resolver el estado online en tiempo real de nodos Nebula
 * combinando telemetría del Lighthouse, sondeo ICMP y persistencia throttled de `last_seen`.
 */
class PeerStatusResolver
{
    private const LAST_SEEN_THROTTLE_SECONDS = 300;

    private DeviceModel $deviceModel;

    public function __construct(?DeviceModel $deviceModel = null)
    {
        $this->deviceModel = $deviceModel ?? new DeviceModel();
    }

    /**
     * Resuelve el estado en vivo de un dispositivo individual.
     */
    public function resolveForDevice(object $device): ?array
    {
        $telemetry = NebulaService::getLighthousePeerTelemetry();
        $fp        = NebulaService::normalizeFingerprint((string) ($device->public_key ?? ''));
        $ip        = (string) ($device->ip_address ?? '');

        $peer = $telemetry['by_fp'][$fp] ?? $telemetry['by_ip'][$ip] ?? null;
        if (! $peer) {
            return null;
        }

        $probedReachable = false;
        if ((int) ($device->active ?? 0) === 1 && $ip !== '') {
            $reachable = NebulaService::probeReachableIps([$ip]);
            if ($reachable !== null) {
                $probedReachable   = isset($reachable[$ip]);
                $peer['connected'] = $probedReachable;
            }
        }

        $effectiveTs = ! empty($peer['latest_handshake']) ? (int) $peer['latest_handshake'] : 0;
        if ($probedReachable) {
            $effectiveTs = max($effectiveTs, time());
        }
        if ($effectiveTs > 0) {
            $this->updateLastSeenFromHandshake($device, $effectiveTs);
        }

        return $peer;
    }

    /**
     * Resuelve el mapa de estado en tiempo real de todos los dispositivos de una red.
     *
     * @param object[] $devices
     * @return array<string, array{connected: bool, endpoint: string, last_seen_date: ?string, last_seen_time: ?string}>
     */
    public function resolveForNetwork(array $devices): array
    {
        $telemetry = NebulaService::getLighthousePeerTelemetry();
        $activeIps = [];
        foreach ($devices as $dev) {
            if ((int) ($dev->active ?? 0) === 1 && ! empty($dev->ip_address)) {
                $activeIps[] = (string) $dev->ip_address;
            }
        }
        $reachable = NebulaService::probeReachableIps($activeIps);
        $peers     = [];

        foreach ($devices as $dev) {
            $fp   = NebulaService::normalizeFingerprint((string) ($dev->public_key ?? ''));
            $ip   = (string) ($dev->ip_address ?? '');
            $peer = $telemetry['by_fp'][$fp] ?? $telemetry['by_ip'][$ip] ?? null;

            $probedReachable = false;
            $isConnected     = $peer ? (bool) ($peer['connected'] ?? false) : false;
            if ($reachable !== null && (int) ($dev->active ?? 0) === 1) {
                $probedReachable = isset($reachable[$ip]);
                $isConnected     = $probedReachable;
            }

            if ($peer || $isConnected) {
                $ts = $peer ? (int) ($peer['latest_handshake'] ?? 0) : 0;
                if ($probedReachable) {
                    $ts = max($ts, time());
                }
                if ($ts > 0) {
                    $this->updateLastSeenFromHandshake($dev, $ts);
                }
                $peers[(string) $dev->public_key] = [
                    'connected'      => $isConnected,
                    'endpoint'       => $peer ? (string) ($peer['endpoint'] ?? '') : '',
                    'last_seen_date' => $ts > 0 ? date('d/m/Y', $ts) : null,
                    'last_seen_time' => $ts > 0 ? date('H:i', $ts) : null,
                ];
            }
        }

        return $peers;
    }

    /**
     * Persiste `last_seen` con throttle de 300s para evitar contención en SQLite.
     */
    public function updateLastSeenFromHandshake(object $device, int $handshake): ?string
    {
        if ($handshake <= 0) {
            return $device->last_seen ?? null;
        }

        $lastSeen        = date('Y-m-d H:i:s', $handshake);
        $currentLastSeen = ! empty($device->last_seen) ? strtotime((string) $device->last_seen) : 0;

        if (abs($handshake - $currentLastSeen) >= self::LAST_SEEN_THROTTLE_SECONDS) {
            try {
                $this->deviceModel->update($device->id, ['last_seen' => $lastSeen]);
                $device->last_seen = $lastSeen;
            } catch (\Throwable $e) {
                log_message('warning', 'Aviso no bloqueante: no se pudo persistir last_seen del nodo ' . $device->id . ' en SQLite: ' . $e->getMessage());
            }
        }

        return $device->last_seen ?? $lastSeen;
    }
}
