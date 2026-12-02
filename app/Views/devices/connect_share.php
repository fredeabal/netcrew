<?php
  $clientConfig = $clientConfig ?? config('NetCrewClient');
  $downloads    = $clientConfig->downloads;
  $shareUrl     = $shareUrl ?? site_url('connect/' . $token);
  $downloadUrl  = $downloadUrl ?? site_url('connect/' . $token . '/download');
  $deepLinkUrl  = $deepLinkUrl ?? $clientConfig->buildDeepLink($token, $shareUrl);
?>
<!DOCTYPE html>
<html lang="es" dir="ltr" data-bs-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <title>Conectar a VPN - <?= esc($device->name) ?> | NetCrew</title>
  <link rel="shortcut icon" type="image/png" href="<?= base_url('assets/images/logos/favicon.png') ?>" />
  <link rel="stylesheet" href="<?= base_url('assets/css/styles.css') ?>" />
  <link rel="stylesheet" href="<?= base_url('assets/css/custom.css') ?>" />
</head>
<body class="connect-page">

  <div class="connect-card p-4 p-md-5 text-center">
    <div class="mb-4">
      <img src="<?= base_url('assets/images/logos/light-logo.svg') ?>" alt="NetCrew" height="38" />
    </div>

    <h4 class="fw-semibold text-white mb-2"><?= esc($device->name) ?></h4>
    <p class="text-muted small mb-4">
      Abre este perfil directamente en <strong>NetCrew Client</strong> o descarga el archivo <code>.yml</code> para conectarte.
    </p>

    <div class="bg-dark p-3 rounded-3 text-start small mb-4 border border-secondary border-opacity-25">
      <div class="d-flex justify-content-between mb-1">
        <span class="text-muted">Red:</span>
        <span class="text-white fw-semibold"><?= esc($network->name) ?></span>
      </div>
      <div class="d-flex justify-content-between">
        <span class="text-muted">IP asignada:</span>
        <span class="net-mono"><?= esc($device->ip_address) ?></span>
      </div>
    </div>

    <div class="text-start mb-3">
      <label for="sharePlatformSelect" class="form-label small fw-semibold text-muted">Tu dispositivo</label>
      <select id="sharePlatformSelect" class="form-select">
        <option value="desktop">macOS / Windows / Linux (NetCrew Client)</option>
        <option value="linux-cli">Linux Servidor / Headless (Terminal)</option>
        <option value="mobile">Android (NetCrew Client) / iOS (Nebula)</option>
      </select>
    </div>

    <div id="shareDesktopSection" class="text-start mb-3">
      <div class="d-grid gap-2">
        <a href="<?= esc($deepLinkUrl, 'attr') ?>" class="btn btn-primary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-plug-connected"></i>
          <span>Abrir en NetCrew Client</span>
        </a>
        <a href="<?= esc($downloadUrl . '?platform=yml', 'attr') ?>" class="btn btn-outline-primary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-download"></i>
          <span>Descargar archivo (.yml)</span>
        </a>
        <button type="button" id="btnCopyAppLink" class="btn btn-outline-secondary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-copy"></i>
          <span>Copiar enlace temporal</span>
        </button>
      </div>

      <div class="mt-3 p-3 rounded-3 bg-dark border border-secondary border-opacity-25">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <small class="text-muted fw-semibold">¿Aún no tienes NetCrew Client?</small>
          <a href="<?= esc($clientConfig->latestReleaseUrl, 'attr') ?>" target="_blank" rel="noopener" class="small text-primary text-decoration-none fw-semibold">
            Ver release <i class="ti ti-external-link"></i>
          </a>
        </div>
        <div class="d-flex flex-wrap gap-1">
          <a href="<?= esc($downloads['macos_dmg'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">macOS (.dmg)</a>
          <a href="<?= esc($downloads['windows_exe'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">Windows (.exe)</a>
          <a href="<?= esc($downloads['windows_msi'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">Windows (.msi)</a>
          <a href="<?= esc($downloads['linux_deb'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">Linux (.deb)</a>
          <a href="<?= esc($downloads['linux_appimage'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">AppImage</a>
          <a href="<?= esc($downloads['linux_rpm'], 'attr') ?>" class="btn btn-sm btn-outline-light border-secondary border-opacity-50 py-1 px-2 fs-2">Linux (.rpm)</a>
        </div>
        <div class="mt-2">
          <a href="<?= esc($downloads['sha256sums'], 'attr') ?>" target="_blank" rel="noopener" class="small text-muted text-decoration-none">
            <i class="ti ti-shield-check"></i> Checksums SHA-256 (<code>SHA256SUMS.txt</code>)
          </a>
        </div>
      </div>
    </div>

    <div id="shareCmdSection" class="text-start mb-3 d-none">
      <small id="shareCmdHint" class="text-muted d-block mb-2">Abre Terminal en tu servidor Linux, pega este comando y pulsa Enter:</small>
      <pre class="p-3 rounded bg-dark border border-secondary border-opacity-25 net-mono small text-break mb-2" style="white-space: pre-wrap;"><code id="shareCmdText"></code></pre>
      <div class="d-grid gap-2">
        <button type="button" id="btnCopyShareCmd" class="btn btn-primary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-copy"></i>
          <span>Copiar Comando</span>
        </button>
      </div>
    </div>

    <div id="shareMobileSection" class="text-start d-none">
      <div class="d-grid gap-2">
        <a href="<?= esc($deepLinkUrl, 'attr') ?>" class="btn btn-primary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-plug-connected"></i>
          <span>Abrir en NetCrew Client (Android)</span>
        </a>
        <a href="<?= esc($downloadUrl . '?platform=yml', 'attr') ?>" class="btn btn-outline-primary py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
          <i class="ti ti-download"></i>
          <span>Descargar archivo (.yml)</span>
        </a>
      </div>
      <div class="mt-3 p-3 rounded-3 bg-dark border border-secondary border-opacity-25 small text-muted">
        <div class="mb-2">
          <strong class="text-white">Android:</strong> instala
          <a href="<?= esc($downloads['android_apk'], 'attr') ?>" class="text-primary text-decoration-none fw-semibold">NetCrew Client (.apk)</a>
          y pulsa «Abrir en NetCrew Client».
        </div>
        <div class="mb-2">
          <strong class="text-white">iPhone / iPad:</strong> descarga el archivo <code>.yml</code> e impórtalo en la app gratuita <strong>Nebula</strong> desde App Store.
        </div>
        <div>
          <a href="<?= esc($downloads['sha256sums'], 'attr') ?>" target="_blank" rel="noopener" class="text-muted text-decoration-none">
            <i class="ti ti-shield-check"></i> Checksums SHA-256 (<code>SHA256SUMS.txt</code>)
          </a>
        </div>
      </div>
    </div>

    <div class="mt-4">
      <small class="text-muted d-block connect-note">
        Este enlace temporal expira en 60 minutos por razones de seguridad.
      </small>
    </div>
  </div>

  <script {csp-script-nonce}>
    document.addEventListener("DOMContentLoaded", function () {
      const baseDownloadUrl = <?= json_encode($downloadUrl) ?>;
      const shareUrl = <?= json_encode($shareUrl) ?>;

      const selectEl = document.getElementById('sharePlatformSelect');
      const desktopSec = document.getElementById('shareDesktopSection');
      const cmdSec = document.getElementById('shareCmdSection');
      const mobSec = document.getElementById('shareMobileSection');
      const cmdHint = document.getElementById('shareCmdHint');
      const cmdText = document.getElementById('shareCmdText');
      const btnCopy = document.getElementById('btnCopyShareCmd');
      const btnCopyAppLink = document.getElementById('btnCopyAppLink');

      const ua = navigator.userAgent || '';
      if (/iphone|ipad|ipod|android/i.test(ua)) {
        selectEl.value = 'mobile';
      } else {
        selectEl.value = 'desktop';
      }

      function renderShareUI() {
        const p = selectEl.value;
        desktopSec.classList.add('d-none');
        cmdSec.classList.add('d-none');
        mobSec.classList.add('d-none');

        if (p === 'mobile') {
          mobSec.classList.remove('d-none');
          return;
        }
        if (p === 'desktop') {
          desktopSec.classList.remove('d-none');
          return;
        }

        cmdSec.classList.remove('d-none');
        cmdHint.textContent = 'Abre Terminal en tu servidor Linux, pega este comando y pulsa Enter:';
        cmdText.textContent = `sudo bash <(curl -fsSL "${baseDownloadUrl}?platform=linux")`;
      }

      selectEl.addEventListener('change', renderShareUI);
      renderShareUI();

      if (btnCopyAppLink) {
        btnCopyAppLink.addEventListener('click', function () {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(shareUrl || window.location.href).then(() => {
              btnCopyAppLink.innerHTML = '<i class="ti ti-check"></i><span>¡Enlace copiado!</span>';
              setTimeout(() => {
                btnCopyAppLink.innerHTML = '<i class="ti ti-copy"></i><span>Copiar enlace temporal</span>';
              }, 2500);
            });
          }
        });
      }

      btnCopy.addEventListener('click', function () {
        const text = cmdText.textContent;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(() => {
            btnCopy.innerHTML = '<i class="ti ti-check"></i><span>¡Copiado!</span>';
            setTimeout(() => {
              btnCopy.innerHTML = '<i class="ti ti-copy"></i><span>Copiar Comando</span>';
            }, 2500);
          });
        }
      });
    });
  </script>
</body>
</html>
