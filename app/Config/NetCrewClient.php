<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Configuración centralizada de enlaces públicos y avisos de NetCrew Client.
 */
class NetCrewClient extends BaseConfig
{
    /**
     * Repositorio público de releases en GitHub.
     */
    public string $releasesRepo = 'fredeabal/netcrew-app-releases';

    /**
     * URL a la última release pública en GitHub.
     */
    public string $latestReleaseUrl = 'https://github.com/fredeabal/netcrew-app-releases/releases/latest';

    /**
     * URLs directas a los instaladores más recientes (/releases/latest/download/...).
     *
     * @var array<string, string>
     */
    public array $downloads = [
        'macos_dmg'      => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-macOS.dmg',
        'windows_exe'    => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Windows-Setup.exe',
        'windows_msi'    => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Windows.msi',
        'linux_deb'      => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Linux-amd64.deb',
        'linux_appimage' => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Linux-amd64.AppImage',
        'linux_rpm'      => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Linux-x86_64.rpm',
        'android_apk'    => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/NetCrew-Client-Android.apk',
        'sha256sums'     => 'https://github.com/fredeabal/netcrew-app-releases/releases/latest/download/SHA256SUMS.txt',
    ];

    /**
     * Tamaño máximo permitido (en bytes) para el YAML de aprovisionamiento (256 KB).
     */
    public int $maxYmlBytes = 262144;

    /**
     * Construye el deep link netcrew:// para un token de aprovisionamiento.
     * En netcrew.es usa el formato corto netcrew://connect/{token};
     * en otros dominios o subdominios usa netcrew://import?url={url_https}.
     */
    public function buildDeepLink(string $token, string $shareUrl): string
    {
        $host = strtolower((string) parse_url($shareUrl, PHP_URL_HOST));

        if ($host === 'netcrew.es' || $host === 'www.netcrew.es') {
            return 'netcrew://connect/' . rawurlencode($token);
        }

        return 'netcrew://import?url=' . rawurlencode($shareUrl);
    }
}
