<?php
// ---------------------------------------------------------------------
// Etiquetas legibles para los tipos de dispositivos
// ---------------------------------------------------------------------
$typeLabels = [
    'pc'     => 'Computadora / Laptop',
    'server' => 'Servidor',
    'mobile' => 'Teléfono',
    'tablet' => 'Tablet',
    'router' => 'Router / Firewall'
];
// ---------------------------------------------------------------------
// Iconos asociados a cada tipo de dispositivo (se usan en la vista)
// ---------------------------------------------------------------------
$typeIcons  = [
    'pc'     => 'ti-device-laptop',
    'server' => 'ti-server',
    'mobile' => 'ti-device-mobile',
    'tablet' => 'ti-device-tablet',
    'router' => 'ti-router'
];

// ---------------------------------------------------------------------
// Asignación de valores por defecto y verificación de estado
// ---------------------------------------------------------------------
$deviceType  = $device->device_type ?? 'pc';
$wgConnected = ((int)$device->active === 1) && $wg && !empty($wg['connected']);

// ---------------------------------------------------------------------
// Función auxiliar (helper) para mostrar el tiempo transcurrido "Hace X..."
// ---------------------------------------------------------------------
$timeAgoView = static function (?int $ts, int $ref): string {
    if (!$ts) return '—';
    $sec = $ref - $ts;
    if ($sec < 10)  return 'Hace instantes';
    if ($sec < 60)  return "Hace {$sec} seg";
    $m = intdiv($sec, 60);
    if ($m < 60)    return "Hace {$m} min";
    $h = intdiv($m, 60);
    if ($h < 24)    return "Hace {$h} h";
    return "Hace " . intdiv($h, 24) . " día(s)";
};
?>

<!-- =====================================================================
     CABECERA Y BREADCRUMB (NAVEGACIÓN)
     ===================================================================== -->
<div class="card border shadow-none position-relative overflow-hidden mb-4">
  <div class="card-body px-4 py-3">
    <div class="row align-items-center">
      <div class="col-12 col-md-8 text-center text-md-start">
        <h4 class="fw-semibold mb-2 mb-md-0"><?= esc($device->name) ?></h4>
        <nav aria-label="breadcrumb" class="d-flex justify-content-center justify-content-md-start">
          <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item">
              <a class="text-muted text-decoration-none" href="<?= site_url() ?>">Inicio</a>
            </li>
            <li class="breadcrumb-item">
              <a class="text-muted text-decoration-none" href="<?= site_url('networks') ?>">Redes</a>
            </li>
            <li class="breadcrumb-item">
              <a class="text-muted text-decoration-none" href="<?= site_url('networks/' . $network->id . '/devices') ?>"><?= esc($network->name) ?></a>
            </li>
            <li class="breadcrumb-item active" aria-current="page"><?= esc($device->name) ?></li>
          </ol>
        </nav>
      </div>
      <div class="col-12 col-md-4 d-flex justify-content-center justify-content-md-end align-items-center mt-3 mt-md-0">
        <div class="d-flex align-items-center gap-2">
          <a href="<?= site_url('networks/' . $network->id . '/devices') ?>" class="btn btn-sm bg-primary-subtle text-primary border-0 btn-square shadow-none" title="Volver a la red">
            <i class="ti ti-arrow-left"></i>
          </a>
          <?php if (auth()->user()->can('devices.edit') || auth()->user()->inGroup('superadmin')): ?>
            <a href="<?= site_url('devices/edit/' . $device->id) ?>" class="btn btn-primary btn-sm border-0 d-flex align-items-center gap-1 shadow-none">
              <i class="ti ti-pencil"></i>
              <span>Editar Nodo</span>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- =====================================================================
     INFORMACIÓN PRINCIPAL DEL DISPOSITIVO
     ===================================================================== -->
<div class="row">
  <div class="col-12">
    <div class="card mb-4">
      <div class="card-body">

        <div class="row g-3">
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">IP en la Red</span>
              <span class="net-mono text-body fw-medium"><?= esc($device->ip_address) ?></span>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">CIDR</span>
              <span class="net-mono text-body fw-medium"><?= esc($network->cidr) ?></span>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Red</span>
              <span class="fw-semibold small text-primary"><?= esc($network->name) ?></span>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Tipo</span>
              <span class="fw-semibold small text-primary">
                <i class="ti <?= $typeIcons[$deviceType] ?? 'ti-device-laptop' ?> me-1"></i>
                <?= $typeLabels[$deviceType] ?? esc($deviceType) ?>
              </span>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Enrutamiento</span>
              <span class="fw-semibold small text-success">
                <i class="ti ti-topology-star-3 me-1"></i> P2P Mesh Directo
              </span>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Última Conexión</span>
              <?php if ($device->last_seen): ?>
                <span class="d-flex justify-content-between align-items-center">
                  <span class="fw-semibold small text-primary"><?= date('d/m/Y', strtotime($device->last_seen)) ?></span>
                  <small class="small text-primary"><?= date('H:i', strtotime($device->last_seen)) ?></small>
                </span>
              <?php else: ?>
                <span class="text-muted small">—</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Creado</span>
              <span class="d-flex justify-content-between align-items-center">
                <span class="fw-semibold small text-primary"><?= date('d/m/Y', strtotime($device->created_at)) ?></span>
                <small class="small text-primary"><?= date('H:i', strtotime($device->created_at)) ?></small>
              </span>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Expiración</span>
              <?php if (!empty($device->expires_at)): ?>
                <?php $isExpired = strtotime($device->expires_at) < time(); ?>
                <span class="fw-semibold small <?= $isExpired ? 'text-danger' : 'text-warning' ?>">
                  <i class="ti <?= $isExpired ? 'ti-clock-x' : 'ti-clock' ?> me-1"></i>
                  <?= date('d/m/Y H:i', strtotime($device->expires_at)) ?>
                  <?= $isExpired ? '(Expirado)' : '' ?>
                </span>
              <?php else: ?>
                <span class="fw-semibold small text-primary">
                  <i class="ti ti-infinity me-1"></i> Permanente
                </span>
              <?php endif; ?>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<!-- =====================================================================
     ESTADO DE CONEXIÓN NEBULA P2P
     Esta sección solo se renderiza si existen datos de conexión ($wg).
     Muestra estado, IP pública, puerto y último handshake.
     ===================================================================== -->
<?php if ($wg !== null): ?>
<div class="row">
  <div class="col-12">
    <div class="card mb-4">
      <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-3">
          <div class="bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center network-icon-circle flex-shrink-0">
            <i class="ti ti-activity fs-5"></i>
          </div>
          <h5 class="fw-semibold mb-0">Estado del nodo</h5>
        </div>

        <div class="row g-3">
          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Estado</span>
              <?php if ((int)($device->active ?? 1) !== 1): ?>
                <span class="fw-semibold text-muted">
                  <i class="ti ti-power me-1"></i>Inactivo
                </span>
              <?php else: ?>
                <span class="fw-semibold <?= $wgConnected ? 'text-success' : 'text-danger' ?>">
                  <i class="ti <?= $wgConnected ? 'ti-circle-check' : 'ti-circle-x' ?> me-1"></i>
                  <?= $wgConnected ? 'En línea' : 'Offline' ?>
                </span>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">IP Pública</span>
              <span class="net-mono text-body fw-medium"><?= $wg['public_ip'] ? esc($wg['public_ip']) : '—' ?></span>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Puerto</span>
              <span class="net-mono text-body fw-medium"><?= $wg['port'] ? esc($wg['port']) : '—' ?></span>
            </div>
          </div>

          <div class="col-12 col-sm-6 col-lg-3">
            <div class="border p-3 rounded h-100">
              <span class="text-muted d-block small mb-1">Último Handshake</span>
              <span class="fw-semibold small text-primary">
                <?= $timeAgoView($wg['latest_handshake'], $wg['remote_time']) ?>
              </span>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- =====================================================================
     CONFIGURADOR AUTOMÁTICO POR PLATAFORMA (SELECT + COMANDO)
     ===================================================================== -->
<?php if (!empty($device->active) && !empty($network->active)): ?>
<?php
  $clientConfig    = config('NetCrewClient');
  $clientDownloads = $clientConfig->downloads;
?>
<div class="row">
  <div class="col-12">
    <div class="card mb-4 install-client-card">
      <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-3">
          <div class="bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center network-icon-circle flex-shrink-0">
            <i class="ti ti-apps fs-5"></i>
          </div>
          <div>
            <h5 class="fw-semibold mb-0">Instalar y Conectar Cliente</h5>
            <small class="text-muted">Descarga NetCrew Client y conecta este nodo importando su perfil <code>.yml</code> o enlace temporal.</small>
          </div>
        </div>

        <div class="install-controls-row">
          <div>
            <label for="installPlatformSelect" class="form-label fw-semibold">Plataforma</label>
            <select class="select2 form-control custom-select" id="installPlatformSelect">
              <option value="desktop">macOS / Windows / Linux (NetCrew Client)</option>
              <option value="linux-cli">Linux Servidor / Headless (Terminal)</option>
              <option value="mobile">iOS / Android (Móvil / Tablet)</option>
            </select>
          </div>

          <div class="install-actions">
            <button type="button" id="btnGenerateCommand" class="btn btn-primary btn-sm install-action-btn">
              <i class="ti ti-link" aria-hidden="true"></i>
              <span>Generar</span>
            </button>
            <a id="lnkDownloadYml" href="<?= site_url('devices/download/' . $device->id . '?platform=yml') ?>" class="btn btn-outline-primary btn-sm install-action-btn">
              <i class="ti ti-download" aria-hidden="true"></i>
              <span id="lblDownloadFile">Descargar .yml</span>
            </a>
          </div>
        </div>

        <div id="installDesktopBox" class="install-mobile-steps mt-3">
          <div class="d-flex flex-column gap-2 small text-muted">
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">1</span>
              <span>
                Descarga e instala <a href="<?= esc($clientConfig->latestReleaseUrl, 'attr') ?>" target="_blank" rel="noopener" class="text-primary text-decoration-none fw-semibold">NetCrew Client <i class="ti ti-external-link fs-2"></i></a> en tu equipo:
                <span class="d-inline-flex flex-wrap gap-1 ms-1 align-middle">
                  <a href="<?= esc($clientDownloads['macos_dmg'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">macOS (.dmg)</a>
                  <a href="<?= esc($clientDownloads['windows_exe'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">Windows (.exe)</a>
                  <a href="<?= esc($clientDownloads['windows_msi'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">Windows (.msi)</a>
                  <a href="<?= esc($clientDownloads['linux_deb'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">Linux (.deb)</a>
                  <a href="<?= esc($clientDownloads['linux_appimage'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">AppImage</a>
                  <a href="<?= esc($clientDownloads['linux_rpm'], 'attr') ?>" class="badge bg-body-secondary text-body text-decoration-none border">Linux (.rpm)</a>
                  <a href="<?= esc($clientDownloads['sha256sums'], 'attr') ?>" target="_blank" rel="noopener" class="badge bg-body-secondary text-muted text-decoration-none border">SHA-256</a>
                </span>
              </span>
            </div>
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">2</span>
              <span>Pulsa <strong>Generar</strong> para obtener un enlace temporal (válido 60 min) o <strong>Descargar .yml</strong>.</span>
            </div>
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">3</span>
              <span>Pulsa <strong>Abrir en NetCrew Client</strong> (1 clic) o importa el archivo <code>.yml</code> / enlace en la app y pulsa <strong>Conectar</strong>.</span>
            </div>
          </div>
          <div id="desktopShareLinkRow" class="mt-3 d-none">
            <div class="d-flex flex-wrap gap-2 mb-2">
              <a id="lnkOpenDesktopDeepLink" href="#" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 fw-semibold">
                <i class="ti ti-plug-connected" aria-hidden="true"></i>
                <span>Abrir en NetCrew Client</span>
              </a>
            </div>
            <div class="input-group input-group-sm">
              <input type="text" id="desktopShareUrlInput" class="form-control net-mono small" readonly aria-label="Enlace temporal para NetCrew Client">
              <button type="button" id="btnCopyDesktopShareUrl" class="btn btn-outline-primary d-inline-flex align-items-center gap-1">
                <i class="ti ti-copy" aria-hidden="true"></i>
                <span>Copiar</span>
              </button>
            </div>
          </div>
        </div>

        <div id="installCommandBox" class="install-terminal mt-3 d-none">
          <div class="install-terminal-header">
            <small class="fw-semibold text-muted d-inline-flex align-items-center gap-1" id="installCommandHint">
              <i class="ti ti-terminal text-primary" aria-hidden="true"></i>
              <span>Pega este comando en Terminal (Linux):</span>
            </small>
          </div>
          <div class="install-terminal-body">
            <span class="install-terminal-prompt" aria-hidden="true">$</span>
            <pre class="install-terminal-pre" tabindex="0"><code id="installCommandPreview">sudo bash &lt;(curl -fsSL "<?= esc(site_url('connect/TOKEN/download?platform=linux')) ?>")</code></pre>
            <span class="copy">
              <button type="button" id="btnInlineCopyCmd" class="copy-button" command="--copy" commandfor="installCommandPreview" aria-label="Copiar comando de instalación">
                <i class="ti ti-copy icon-copy fs-5" aria-hidden="true"></i>
                <i class="ti ti-check icon-check fs-5" aria-hidden="true"></i>
              </button>
              <span class="tip" role="status"></span>
            </span>
          </div>
        </div>

        <div id="installMobileBox" class="install-mobile-steps mt-3 d-none">
          <div class="d-flex flex-column gap-2 small text-muted">
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">1</span>
              <span><strong>Android:</strong> instala <a href="<?= esc($clientDownloads['android_apk'], 'attr') ?>" class="text-primary text-decoration-none fw-semibold">NetCrew Client (.apk)</a>. <strong>iOS:</strong> instala la app gratuita <strong>Nebula</strong> desde App Store.</span>
            </div>
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">2</span>
              <span>Pulsa <strong>Generar QR</strong> y escanéalo con la cámara de tu móvil para abrir el enlace temporal de conexión (válido 60 min, un solo uso).</span>
            </div>
            <div class="d-flex align-items-start gap-2">
              <span class="install-step-badge bg-primary-subtle text-primary">3</span>
              <span>En Android pulsa <strong>Abrir en NetCrew Client</strong>; en iOS descarga el archivo <code>.yml</code> e impórtalo en Nebula.</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modal QR Móvil -->
<div class="modal fade" id="mobileQrModal" tabindex="-1" aria-labelledby="mobileQrModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 380px;">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-semibold d-flex align-items-center gap-2" id="mobileQrModalLabel">
          <i class="ti ti-qrcode text-primary" aria-hidden="true"></i>
          <span>Conectar desde móvil</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body text-center pt-2">
        <p class="text-muted small mb-3">
          Escanea este código con la cámara de tu iPhone o Android para descargar la configuración de <strong><?= esc($device->name) ?></strong>.
        </p>
        <div id="mobileQrContainer" class="install-qr-frame shadow-sm mb-3" aria-label="Código QR de descarga móvil"></div>
        <div class="small text-muted mb-3">
          <i class="ti ti-clock me-1" aria-hidden="true"></i>Expira en 60 minutos · Un solo uso
        </div>
        <div class="input-group input-group-sm">
          <input type="text" id="mobileShareUrlInput" class="form-control net-mono small" readonly aria-label="Enlace temporal móvil">
          <button type="button" id="btnCopyMobileShareUrl" class="btn btn-outline-primary d-inline-flex align-items-center gap-1">
            <i class="ti ti-copy" aria-hidden="true"></i>
            <span>Copiar</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="<?= base_url('assets/libs/qrcode/qrcode.min.js') ?>"></script>
<script {csp-script-nonce}>
document.addEventListener('DOMContentLoaded', function() {
  const selectEl = document.getElementById('installPlatformSelect');
  const desktopBox = document.getElementById('installDesktopBox');
  const desktopShareLinkRow = document.getElementById('desktopShareLinkRow');
  const desktopShareUrlInput = document.getElementById('desktopShareUrlInput');
  const btnCopyDesktopShareUrl = document.getElementById('btnCopyDesktopShareUrl');
  const lnkOpenDesktopDeepLink = document.getElementById('lnkOpenDesktopDeepLink');
  const cmdBox = document.getElementById('installCommandBox');
  const mobBox = document.getElementById('installMobileBox');
  const cmdPreview = document.getElementById('installCommandPreview');
  const cmdHint = document.getElementById('installCommandHint').querySelector('span');
  const btnGen = document.getElementById('btnGenerateCommand');
  const btnInlineCopy = document.getElementById('btnInlineCopyCmd');
  const lnkDl = document.getElementById('lnkDownloadYml');
  const lblDl = document.getElementById('lblDownloadFile');
  const btnGenLabel = btnGen ? btnGen.querySelector('span') : null;
  const mobileQrModalEl = document.getElementById('mobileQrModal');
  const mobileQrContainer = document.getElementById('mobileQrContainer');
  const mobileShareUrlInput = document.getElementById('mobileShareUrlInput');
  const btnCopyMobileShareUrl = document.getElementById('btnCopyMobileShareUrl');

  const baseConnect = <?= json_encode(rtrim(site_url('connect'), '/')) ?>;
  const baseDownload = <?= json_encode(site_url('devices/download/' . $device->id)) ?>;
  let activeToken = null;
  let activeShareUrl = null;
  let activeDeepLink = null;
  let lastCopyMessage = '';
  const copyTimers = new WeakMap();

  function renderMobileQr(shareUrl, openModal = false) {
    if (!mobileQrContainer || typeof window.qrcode !== 'function' || !shareUrl) {
      return;
    }
    const qr = window.qrcode(0, 'M');
    qr.addData(shareUrl);
    qr.make();

    const count = qr.getModuleCount();
    const margin = 2;
    const size = count + margin * 2;
    let d = '';
    for (let r = 0; r < count; r++) {
      for (let c = 0; c < count; c++) {
        if (qr.isDark(r, c)) {
          d += `M${c + margin},${r + margin}h1v1h-1z`;
        }
      }
    }

    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', 'Código QR de descarga móvil');
    svg.setAttribute('shape-rendering', 'crispEdges');

    const bg = document.createElementNS(svgNS, 'rect');
    bg.setAttribute('width', String(size));
    bg.setAttribute('height', String(size));
    bg.setAttribute('fill', '#ffffff');
    svg.appendChild(bg);

    const path = document.createElementNS(svgNS, 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', '#0b1114');
    svg.appendChild(path);

    mobileQrContainer.textContent = '';
    mobileQrContainer.appendChild(svg);

    if (mobileShareUrlInput) {
      mobileShareUrlInput.value = shareUrl;
    }
    if (openModal && mobileQrModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
      bootstrap.Modal.getOrCreateInstance(mobileQrModalEl).show();
    }
  }

  function buildCommand(platform, token) {
    const t = token || 'TOKEN';
    if (platform === 'linux-cli') {
      return `sudo bash <(curl -fsSL "${baseConnect}/${t}/download?platform=linux")`;
    }
    return '';
  }

  function renderCommandPreview(cmd, token) {
    cmdPreview.textContent = '';
    if (token) {
      cmdPreview.textContent = cmd;
      return;
    }
    const parts = cmd.split('TOKEN');
    if (parts.length === 2) {
      cmdPreview.append(document.createTextNode(parts[0]));
      const tokSpan = document.createElement('span');
      tokSpan.className = 'cmd-token-placeholder';
      tokSpan.textContent = 'TOKEN';
      cmdPreview.append(tokSpan);
      cmdPreview.append(document.createTextNode(parts[1]));
    } else {
      cmdPreview.textContent = cmd;
    }
  }

  function reportCopy(button, ok) {
    const tip = button.nextElementSibling;
    clearTimeout(copyTimers.get(button));
    button.removeAttribute('data-copied');
    button.removeAttribute('data-failed');
    let message = ok ? 'Copiado' : 'Error al copiar';
    if (message === lastCopyMessage) message += '\u00A0';
    lastCopyMessage = message;
    tip.textContent = '';
    void button.offsetWidth;
    button.setAttribute(ok ? 'data-copied' : 'data-failed', '');
    requestAnimationFrame(() => (tip.textContent = message));
    copyTimers.set(button, setTimeout(() => {
      button.removeAttribute('data-copied');
      button.removeAttribute('data-failed');
      tip.textContent = '';
    }, 2000));
  }

  async function copyFromTarget(button, target) {
    if (!activeToken) {
      if (btnGen) btnGen.click();
      return;
    }
    const text = target.innerText.trim();
    if (!text) return;
    try {
      await navigator.clipboard.writeText(text);
      reportCopy(button, true);
    } catch {
      reportCopy(button, false);
    }
  }

  document.addEventListener('command', (event) => {
    if (event.command === '--copy' && event.source === btnInlineCopy) {
      copyFromTarget(event.source, event.target);
    }
  }, true);

  if (!('CommandEvent' in window)) {
    document.addEventListener('click', (event) => {
      const button = event.target.closest('button[command="--copy"]');
      if (!button || button !== btnInlineCopy) return;
      const target = document.getElementById(button.getAttribute('commandfor'));
      if (target) copyFromTarget(button, target);
    });
  }

  function updatePlatformUI() {
    const p = selectEl.value;
    if (desktopBox) desktopBox.classList.add('d-none');
    cmdBox.classList.add('d-none');
    mobBox.classList.add('d-none');

    if (p === 'mobile') {
      btnGen.classList.remove('d-none');
      if (btnGenLabel) btnGenLabel.textContent = 'Generar QR';
      if (lblDl) lblDl.textContent = 'Descargar .yml';
      mobBox.classList.remove('d-none');
      lnkDl.href = baseDownload + '?platform=yml';
      if (activeShareUrl) {
        renderMobileQr(activeShareUrl);
      } else if (activeToken) {
        activeShareUrl = `${baseConnect}/${activeToken}`;
        renderMobileQr(activeShareUrl);
      }
      return;
    }

    if (p === 'desktop') {
      if (desktopBox) desktopBox.classList.remove('d-none');
      btnGen.classList.remove('d-none');
      if (btnGenLabel) btnGenLabel.textContent = 'Generar';
      if (lblDl) lblDl.textContent = 'Descargar .yml';
      lnkDl.href = baseDownload + '?platform=yml';
      if (activeShareUrl && desktopShareLinkRow && desktopShareUrlInput) {
        desktopShareUrlInput.value = activeShareUrl;
        if (lnkOpenDesktopDeepLink && activeDeepLink) {
          lnkOpenDesktopDeepLink.href = activeDeepLink;
        }
        desktopShareLinkRow.classList.remove('d-none');
      }
      return;
    }

    cmdBox.classList.remove('d-none');
    btnGen.classList.remove('d-none');
    if (btnGenLabel) btnGenLabel.textContent = 'Generar';
    if (lblDl) lblDl.textContent = 'Descargar .sh';
    cmdHint.textContent = 'Pega este comando en Terminal (Linux):';
    lnkDl.href = baseDownload + '?platform=linux';

    renderCommandPreview(buildCommand(p, activeToken), activeToken);
  }

  if (selectEl) {
    selectEl.addEventListener('change', updatePlatformUI);
    if (typeof jQuery !== 'undefined') {
      jQuery(selectEl).on('change select2:select', updatePlatformUI);
    }
    updatePlatformUI();
  }

  if (btnCopyDesktopShareUrl && desktopShareUrlInput) {
    btnCopyDesktopShareUrl.addEventListener('click', function() {
      const url = desktopShareUrlInput.value;
      if (!url || !navigator.clipboard || !navigator.clipboard.writeText) return;
      navigator.clipboard.writeText(url).then(() => {
        const lbl = btnCopyDesktopShareUrl.querySelector('span');
        if (lbl) lbl.textContent = '¡Copiado!';
        setTimeout(() => {
          if (lbl) lbl.textContent = 'Copiar';
        }, 2000);
      });
    });
  }

  if (btnCopyMobileShareUrl && mobileShareUrlInput) {
    btnCopyMobileShareUrl.addEventListener('click', function() {
      const url = mobileShareUrlInput.value;
      if (!url || !navigator.clipboard || !navigator.clipboard.writeText) return;
      navigator.clipboard.writeText(url).then(() => {
        const lbl = btnCopyMobileShareUrl.querySelector('span');
        if (lbl) lbl.textContent = '¡Copiado!';
        setTimeout(() => {
          if (lbl) lbl.textContent = 'Copiar';
        }, 2000);
      });
    });
  }

  if (btnGen) {
    btnGen.addEventListener('click', function() {
      btnGen.disabled = true;
      const fd = new FormData();
      fd.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>');

      fetch('<?= site_url('devices/generate-share-link/' . $device->id) ?>', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
      })
      .then(async r => {
        const data = await r.json().catch(() => ({}));
        if (!r.ok) {
          throw new Error(data.message || ('Error HTTP ' + r.status));
        }
        return data;
      })
      .then(data => {
        if (!data.success || !data.token) {
          throw new Error(data.message || 'No se pudo generar el enlace temporal.');
        }
        activeToken = data.token;
        activeShareUrl = data.share_url || `${baseConnect}/${activeToken}`;
        activeDeepLink = data.deep_link || `netcrew://connect/${encodeURIComponent(activeToken)}`;

        if (selectEl.value === 'mobile') {
          renderMobileQr(activeShareUrl, true);
          return { mode: 'mobile', copied: false };
        }

        if (selectEl.value === 'desktop') {
          if (desktopShareUrlInput && desktopShareLinkRow) {
            desktopShareUrlInput.value = activeShareUrl;
            if (lnkOpenDesktopDeepLink) {
              lnkOpenDesktopDeepLink.href = activeDeepLink;
            }
            desktopShareLinkRow.classList.remove('d-none');
          }
          if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(activeShareUrl).then(() => ({ mode: 'desktop-app', copied: true })).catch(() => ({ mode: 'desktop-app', copied: false }));
          }
          return { mode: 'desktop-app', copied: false };
        }

        const cmd = buildCommand(selectEl.value, activeToken);
        renderCommandPreview(cmd, activeToken);
        if (navigator.clipboard && navigator.clipboard.writeText) {
          return navigator.clipboard.writeText(cmd).then(() => ({ mode: 'cli', copied: true })).catch(() => ({ mode: 'cli', copied: false }));
        }
        return { mode: 'cli', copied: false };
      })
      .then(result => {
        if (result.mode === 'mobile') {
          return;
        }
        const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        if (result.mode === 'desktop-app') {
          Swal.fire({
            icon: 'success',
            title: result.copied ? 'Enlace temporal copiado' : 'Enlace temporal generado',
            text: result.copied ? 'Pégalo en NetCrew Client para importar el perfil automáticamente.' : 'Copia el enlace mostrado para importarlo en NetCrew Client.',
            timer: 3000,
            showConfirmButton: false,
            background: isDark ? '#0b1114' : '#f8f9fa',
            color: isDark ? '#ffffff' : '#0b1114'
          });
          return;
        }
        if (result.copied && btnInlineCopy) {
          reportCopy(btnInlineCopy, true);
        }
        Swal.fire({
          icon: 'success',
          title: result.copied ? 'Comando copiado' : 'Comando generado',
          text: result.copied ? 'Pégalo en la terminal del servidor para conectarlo automáticamente.' : 'Copia el comando mostrado en el recuadro.',
          timer: 3000,
          showConfirmButton: false,
          background: isDark ? '#0b1114' : '#f8f9fa',
          color: isDark ? '#ffffff' : '#0b1114'
        });
      })
      .catch(err => {
        const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: err.message || 'No se pudo generar el enlace temporal.',
          background: isDark ? '#0b1114' : '#f8f9fa',
          color: isDark ? '#ffffff' : '#0b1114',
          confirmButtonColor: '#F38020'
        });
      })
      .finally(() => {
        btnGen.disabled = false;
      });
    });
  }
});
</script>
<?php endif; ?>

<!-- =====================================================================
     ACCIONES DEL DISPOSITIVO
     ===================================================================== -->
<div class="row">
  <div class="col-12">
    <div class="card mb-4">
      <div class="card-body">
        <div class="row g-2 justify-content-center">

          <div class="col-6 col-md-auto">
            <form action="<?= site_url('devices/rotate-keys/' . $device->id) ?>"
                  method="post"
                  class="h-100 m-0"
                  data-confirm="¿Regenerar las llaves de este nodo? Esto invalidará la configuración y los certificados actuales. Tendrás que reconfigurar el cliente.">
              <?= csrf_field() ?>

              <button type="submit"
                      class="btn btn-warning btn-sm border-0 shadow-none text-white w-100 h-100 d-flex align-items-center justify-content-center px-2 px-md-3 py-2 text-nowrap">
                <i class="ti ti-refresh me-1"></i>
                <span>Regenerar Llaves</span>
              </button>
            </form>
          </div>

          <div class="col-6 col-md-auto">
            <form action="<?= site_url('devices/toggle-active/' . $device->id) ?>"
                  method="post"
                  class="h-100 m-0"
                  data-confirm="<?= $device->active ? '¿Desactivar este nodo? Perderá acceso a la VPN.' : '¿Activar este nodo?' ?>">
              <?= csrf_field() ?>

              <button type="submit"
                      class="btn btn-primary btn-sm border-0 shadow-none text-white w-100 h-100 d-flex align-items-center justify-content-center px-2 px-md-3 py-2 text-nowrap">
                <i class="ti <?= $device->active ? 'ti-power' : 'ti-circle-check' ?> me-1"></i>
                <span><?= $device->active ? 'Desactivar' : 'Activar' ?></span>
              </button>
            </form>
          </div>

          <div class="col-6 col-md-auto">
            <form action="<?= site_url('devices/delete/' . $device->id) ?>"
                  method="post"
                  class="h-100 m-0"
                  data-confirm="¿Estás seguro de que deseas eliminar este nodo? Esto invalidará su clave de acceso.">
              <?= csrf_field() ?>

              <button type="submit"
                      class="btn btn-danger btn-sm border-0 shadow-none w-100 h-100 d-flex align-items-center justify-content-center px-2 px-md-3 py-2 text-nowrap">
                <i class="ti ti-trash me-1"></i>
                <span>Eliminar</span>
              </button>
            </form>
          </div>

        </div>
      </div>
    </div>
  </div>
</div>
