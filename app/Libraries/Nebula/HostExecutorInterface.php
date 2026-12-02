<?php

namespace App\Libraries\Nebula;

/**
 * Seam de ejecución de host para Nebula (binario `nebula-cert`, telemetría, sondeo ICMP y servicio Lighthouse).
 * Dos adapters reales justifican este seam: SystemHostExecutor (local/SSH en producción) y FakeHostExecutor (tests).
 */
interface HostExecutorInterface
{
    /**
     * Comprueba la disponibilidad de `nebula-cert` (local o remoto).
     *
     * @return array{local: bool, remote: bool, binaryPath: string|null, message: string}
     */
    public function testAvailability(): array;

    /**
     * Genera un par de certificados CA (ca.crt y ca.key).
     *
     * @return array{crt: string, key: string}
     */
    public function createCa(string $safeName, string $duration): array;

    /**
     * Firma un certificado de nodo/dispositivo con una CA dada.
     *
     * @return array{crt: string, key: string, fingerprint: string}
     */
    public function signCert(
        string $caCrt,
        string $caKey,
        string $safeName,
        string $ipCidr,
        string $groupsArg,
        string $duration
    ): array;

    /**
     * Extrae el fingerprint real (64 hex) desde un certificado PEM.
     */
    public function extractFingerprint(string $crtPem): string;

    /**
     * Inspecciona un certificado PEM y devuelve su estructura JSON decodificada (como `nebula-cert print -json`).
     *
     * @return array<string, mixed>|null
     */
    public function inspectCert(string $crtPem): ?array;

    /**
     * Lee el texto crudo de logs del Lighthouse (journalctl / SSH / archivo de log).
     */
    public function readLighthouseLogs(): string;

    /**
     * Sondea por ICMP las IPs IPv4 proporcionadas. Devuelve [ip => true] o null si no hay interfaz tun.
     *
     * @param string[] $validIps
     * @return array<string, bool>|null
     */
    public function probeReachableIps(array $validIps): ?array;

    /**
     * Indica si el daemon del Lighthouse está en ejecución.
     */
    public function isLighthouseRunning(): bool;

    /**
     * Escribe /etc/nebula/config.yml y reinicia el servicio Lighthouse.
     */
    public function writeAndRestartLighthouse(string $yaml): bool;
}
