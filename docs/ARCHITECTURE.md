# Arquitectura de NetCrew

NetCrew es un **Control Plane multitenant** construido sobre **CodeIgniter 4 + Shield + SQLite3 (WAL)** para operar redes VPN **Nebula P2P Mesh**.

## Mapa de Módulos Principales

| Módulo | Ubicación | Responsabilidad |
| :--- | :--- | :--- |
| **TenantAccess** | `app/Libraries/TenantAccess.php` | Autorización multitenant, jerarquía de roles (`superadmin` > `supervisor` > `user`), control de propiedad sobre redes/dispositivos/usuarios, cuotas por empresa (`max_networks`, `max_devices`) y scopes de consulta de usuarios. |
| **NebulaService** | `app/Libraries/NebulaService.php` | Control plane de Nebula: CA Global (`10.0.0.1/8`) vs. CA legacy (`/24`), `resolveSigningContext()`, emisión/revocación de certificados, blocklists, construcción de YAML cliente/Lighthouse, parseo de telemetría y `syncLighthouse()`. |
| **HostExecutor (Seam + Adapters)** | `app/Libraries/Nebula/` | `HostExecutorInterface` define el seam de ejecución de host (`nebula-cert`, logs, sondeo ICMP, servicio Lighthouse). `SystemHostExecutor` ejecuta en producción (local o vía SSH2); `FakeHostExecutor` habilita tests deterministas en memoria sin binario externo. |
| **ShareTokenProvisioner** | `app/Libraries/ShareTokenProvisioner.php` | Máquina de estados atómica para enlaces temporales (`device_share_tokens`: `used 0 → 1 → 2`), detección de bots de vista previa, construcción de paquetes multiplataforma y guardas de seguridad YAML (UTF-8 y límite de 256 KB). |
| **PeerStatusResolver** | `app/Libraries/PeerStatusResolver.php` | Resolución del estado online en vivo combinando telemetría de handshakes del Lighthouse, sondeo ICMP y persistencia throttled (cada 300 s) de `last_seen` en SQLite. |
| **NebulaInstallerService** | `app/Libraries/NebulaInstallerService.php` | Generación de instaladores multiplataforma (`.bat`/`.ps1` Windows, `.zip`/`.sh` macOS, `.sh` Linux y `.yml` para móvil/NetCrew Client). |
| **Email** | `app/Libraries/Email.php` | Subclase de `CodeIgniter\Email\Email` con descifrado transparente de credenciales SMTP almacenadas en `settings`. |

## Controladores y Rutas

- **Panel y Perfil:** `HomeController`, `DashboardController`, `ProfileController` (perfil, contraseña con confirmación, tema claro/oscuro), `GuideController`.
- **Multitenancy y RBAC:** `CompaniesController`, `UsersController`, `RolesController`, filtro `CompanyActiveFilter` (`app/Filters/CompanyActiveFilter.php`).
- **Redes y Dispositivos:** `NetworkController`, `DeviceController` (adapter HTTP/AJAX apoyado en `TenantAccess`, `NebulaService`, `ShareTokenProvisioner` y `PeerStatusResolver`).
- **Configuración Unificada (`/settings` y `/audit-logs`):** `SettingsController` renderiza todas las pestañas (`nebula`, `smtp`, `audit`, `maintenance`); `NebulaController`, `SmtpController` y `MaintenanceController` atienden únicamente las acciones `POST`/descarga/test.
- **Comandos CLI (`spark`):** `nebula:sync-lighthouse` (`SyncLighthouse`) y `devices:purge-unactivated` (`PurgeUnactivated`).

## Modelo de Seguridad y Multitenancy

1. **Aislamiento por Empresa:** Cada empresa tiene cuotas (`max_networks`, `max_devices`) y estado `active`. Los supervisores solo operan dentro de su `company_id` y nunca ven ni gestionan cuentas `superadmin` ni pares `supervisor`.
2. **CA Global con Aislamiento por Grupo:** Las nuevas redes comparten la CA Global (`NetCrew-Global`) con certificados `/8` y grupo inmutable `net_<network_id>`, aislando el firewall de entrada por red y permitiendo un único Lighthouse global (`10.0.0.1/8`). Las redes legacy con CA propia siguen siendo compatibles.
3. **Aprovisionamiento Seguro:** Los enlaces `/connect/<token>` y `/connect/<token>/download` requieren HTTPS fuera de `localhost`, filtran bots de vista previa, consumen el token atómicamente (`0 → 1 → 2`) y devuelven cabeceras `no-store`, `X-Robots-Tag: noindex` y `Referrer-Policy: no-referrer`.
4. **Endurecimiento Web:** CSP estricta con nonces, `Permissions-Policy`, cookies `Secure` en producción, CSRF por sesión, rate limiting `auth-rates` y cifrado en reposo de llaves privadas y credenciales SSH/SMTP.

## Suite de Tests

Ejecutar toda la suite con:

```bash
vendor/bin/phpunit --no-coverage
```

- **Unitarios (`tests/unit/`):** `TenantAccessTest`, `NebulaServiceTest`, `ShareTokenProvisionerTest`, `PeerStatusResolverTest`, `NebulaInstallerServiceTest`, `SecurityFixesTest`.
- **End-to-End (`tests/e2e/`):** `Tier1FeatureCoverageTest`, `Tier2BoundaryCasesTest`, `Tier3CrossFeatureTest`, `Tier4RealWorldScenariosTest` sobre SQLite `:memory:`. Cuando `nebula-cert` no está instalado en el host local, `BaseE2ETestCase` inyecta automáticamente `FakeHostExecutor` tras el seam `HostExecutorInterface`.
