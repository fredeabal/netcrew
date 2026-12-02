        </div>
      </div>
    </div>

  <!-- =====================================================================
       PIE DE PÁGINA Y SCRIPTS GLOBALES (FOOTER)
       ===================================================================== -->
  <!-- Importar Archivos Js -->
  <script src="<?= base_url('assets/') ?>libs/jquery/dist/jquery.min.js"></script>
  <script src="<?= base_url('assets/') ?>libs/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= base_url('assets/') ?>libs/simplebar/dist/simplebar.min.js"></script>
  <script src="<?= base_url('assets/') ?>js/theme/app.init.js"></script>
  <script src="<?= base_url('assets/') ?>js/theme/theme.js"></script>
  <script src="<?= base_url('assets/') ?>js/theme/app.min.js"></script>
  <script src="<?= base_url('assets/') ?>js/theme/sidebarmenu.js"></script>

  <!-- Select2 -->
  <script src="<?= base_url('assets/') ?>libs/select2/dist/js/select2.full.min.js"></script>
  <script src="<?= base_url('assets/') ?>js/forms/select2.init.js"></script>

  <!-- solar icons -->
  <script src="https://cdn.jsdelivr.net/npm/iconify-icon@1.0.8/dist/iconify-icon.min.js" integrity="sha384-D4fI2O1dD9gQnn73J775jfm7LFa+lp87psAf0aiqjF9EQjnhGwZwkGm+2bffcJSF" crossorigin="anonymous"></script>

  <!-- highlight.js (code view) -->
  <script src="<?= base_url('assets/') ?>js/highlights/highlight.min.js"></script>
  <script {csp-script-nonce}>
  hljs.initHighlightingOnLoad();


  document.querySelectorAll("pre.code-view > code").forEach((codeBlock) => {
    codeBlock.textContent = codeBlock.innerHTML;
  });
</script>

  <!-- Persistencia de tema en localStorage y BD -->
  <script {csp-script-nonce}>
    (function() {
      var themeEndpoint = '<?= base_url('profile/theme') ?>';
      var csrfHeader = '<?= esc(csrf_header(), 'js') ?>';
      var csrfHash = '<?= esc(csrf_hash(), 'js') ?>';

      function syncThemeMeta(theme, isSystem) {
        var meta = document.querySelector('meta[name="color-scheme"]');
        if (meta) {
          meta.setAttribute('content', isSystem ? 'light dark' : theme);
        }
      }

      function applyTheme(theme, persist) {
        if (theme !== 'dark' && theme !== 'light') return;
        document.documentElement.setAttribute('data-bs-theme', theme);
        document.querySelectorAll('.dark-logo').forEach(function(el) {
          el.style.display = theme === 'dark' ? 'none' : 'flex';
        });
        document.querySelectorAll('.light-logo').forEach(function(el) {
          el.style.display = theme === 'dark' ? 'flex' : 'none';
        });

        if (persist) {
          syncThemeMeta(theme, false);
          try { localStorage.setItem('theme', theme); } catch (e) {}

          var profileThemeSelect = document.getElementById('theme');
          if (profileThemeSelect && profileThemeSelect.tagName === 'SELECT') {
            profileThemeSelect.value = theme;
            if (typeof jQuery !== 'undefined' && jQuery(profileThemeSelect).hasClass('select2-hidden-accessible')) {
              jQuery(profileThemeSelect).trigger('change.select2');
            }
          }

          var headers = {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest'
          };
          headers[csrfHeader] = csrfHash;

          fetch(themeEndpoint, {
            method: 'POST',
            headers: headers,
            body: 'theme=' + encodeURIComponent(theme),
            credentials: 'same-origin',
            keepalive: true
          }).catch(function() {});
        }
      }

      // Sincronizar meta color-scheme con el estado inicial
      var initialTheme = document.documentElement.getAttribute('data-bs-theme') || 'light';
      var hasManualTheme = false;
      try { hasManualTheme = !!localStorage.getItem('theme'); } catch (e) {}
      syncThemeMeta(initialTheme, !hasManualTheme);

      document.querySelectorAll('.dark-layout').forEach(function(el) {
        el.addEventListener('click', function() {
          applyTheme('dark', true);
        });
      });
      document.querySelectorAll('.light-layout').forEach(function(el) {
        el.addEventListener('click', function() {
          applyTheme('light', true);
        });
      });

      // Sincronizar cambios de tema realizados en otras pestañas
      window.addEventListener('storage', function(e) {
        if (e.key !== 'theme') return;
        if (e.newValue === 'dark' || e.newValue === 'light') {
          syncThemeMeta(e.newValue, false);
          applyTheme(e.newValue, false);
        } else {
          var sysTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
          syncThemeMeta(sysTheme, true);
          applyTheme(sysTheme, false);
        }
      });

      // Si el sistema cambia de tema y el usuario sigue la preferencia del sistema
      window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
        var saved = null;
        try { saved = localStorage.getItem('theme'); } catch (err) {}
        if (!saved) {
          var theme = e.matches ? 'dark' : 'light';
          syncThemeMeta(theme, true);
          applyTheme(theme, false);
        }
      });
    })();

    // Auto-dismiss standard alerts
    setTimeout(function() {
      var alerts = document.querySelectorAll('.alert-dismissible');
      alerts.forEach(function(alertElement) {
        if (typeof bootstrap !== 'undefined') {
          var bsAlert = new bootstrap.Alert(alertElement);
          bsAlert.close();
        } else {
          alertElement.style.display = 'none';
        }
      });
    }, 3000);

    // SweetAlert2 global submit interceptor (for forms)
    document.addEventListener("submit", function(e) {
      let form = e.target;
      if (form.hasAttribute("data-confirm") && !form.dataset.confirmed) {
        e.preventDefault();
        const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        Swal.fire({
          title: '¿Confirmas esta acción?',
          text: form.getAttribute("data-confirm"),
          icon: 'warning',
          background: isDark ? '#0b1114' : '#f8f9fa',
          color: isDark ? '#ffffff' : '#0b1114',
          iconColor: '#F38020',
          showCancelButton: true,
          reverseButtons: true,
          customClass: {
            confirmButton: 'btn btn-primary ms-2',
            cancelButton: 'btn btn-danger'
          },
          buttonsStyling: false,
          confirmButtonText: 'Sí, confirmar',
          cancelButtonText: 'Cancelar'
        }).then((result) => {
          if (result.isConfirmed) {
            form.dataset.confirmed = "true";
            form.submit();
          }
        });
      }
    });

    // SweetAlert2 global click interceptor (for links/buttons con data-confirm)
    document.addEventListener("click", function(e) {
      let confirmEl = e.target.closest("[data-confirm]");
      if (confirmEl) {
        let form = confirmEl.closest("form");
        
        if (!form || !form.hasAttribute("data-confirm")) {
          e.preventDefault();
          const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
          Swal.fire({
            title: '¿Confirmas esta acción?',
            text: confirmEl.getAttribute("data-confirm"),
            icon: 'warning',
            background: isDark ? '#0b1114' : '#f8f9fa',
            color: isDark ? '#ffffff' : '#0b1114',
            iconColor: '#F38020',
            showCancelButton: true,
            reverseButtons: true,
            customClass: {
              confirmButton: 'btn btn-primary ms-2',
              cancelButton: 'btn btn-danger'
            },
            buttonsStyling: false,
            confirmButtonText: 'Sí, confirmar',
            cancelButtonText: 'Cancelar'
          }).then((result) => {
            if (result.isConfirmed) {
              if (form) {
                form.dataset.confirmed = "true";
                form.submit();
              } else if (confirmEl.tagName === 'A') {
                window.location.href = confirmEl.href;
              }
            }
          });
        }
      }
    });

    document.addEventListener("DOMContentLoaded", function() {
      const toastMessage = <?= json_encode(session()->getFlashdata('message') ?? session()->getFlashdata('success')) ?>;
      const toastError = <?= json_encode(session()->getFlashdata('error')) ?>;
      const toastErrors = <?= json_encode(session()->getFlashdata('errors')) ?>;
      
      const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
      
      const systemAlert = Swal.mixin({
        position: 'center',
        showConfirmButton: false,
        buttonsStyling: false,
        timer: 5000,
        timerProgressBar: true,
        background: isDark ? '#0b1114' : '#f8f9fa',
        color: isDark ? '#fff' : '#0b1114',
        showCloseButton: false
      });
      
      if (toastMessage) {
        systemAlert.fire({ icon: 'success', title: '¡Completado!', html: `<div class="text-center">${toastMessage}</div>`, iconColor: '#34c759' });
      }
      if (toastError) {
        systemAlert.fire({ icon: 'error', title: 'Error', html: `<div class="text-center">${toastError}</div>`, iconColor: '#b31b34' });
      }
      if (toastErrors) {
        const errorContent = typeof toastErrors === 'object' && toastErrors !== null
          ? (Array.isArray(toastErrors) ? toastErrors : Object.values(toastErrors)).join('<br>') 
          : toastErrors;
        systemAlert.fire({ icon: 'error', title: 'Error de Validación', html: `<div class="text-center">${errorContent}</div>`, iconColor: '#b31b34' });
      }

      const btnInstallPWA = document.getElementById('btnInstallNetCrewPWA');
      if (btnInstallPWA) {
        btnInstallPWA.addEventListener('click', function(e) {
          e.preventDefault();
          if (typeof installNetCrewPWA === 'function') {
            installNetCrewPWA();
          }
        });
      }
    });

    document.addEventListener('click', function(e) {
      if (e.target.closest('[data-stop-propagation]')) {
        return;
      }
      const row = e.target.closest('[data-row-href]');
      if (row && row.dataset.rowHref) {
        window.location = row.dataset.rowHref;
      }
    });
  </script>
  <script src="<?= base_url('assets/libs/sweetalert2/dist/sweetalert2.min.js') ?>"></script>
  <!-- PWA Service Worker & Gestor de Instalación -->
  <script src="<?= base_url('assets/js/pwa.js') ?>"></script>
</body>

</html>