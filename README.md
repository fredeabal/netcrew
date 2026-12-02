# 🚀 NetCrew - Centralized Nebula P2P Mesh VPN Manager

<p align="center">
  <img src="public/assets/images/logos/light-logo.svg" alt="NetCrew Logo" width="280">
  <br>
  <b>Plataforma Open Source de Administración Centralizada para Redes VPN Mesh P2P basadas en Nebula.</b>
  <br><br>
  <a href="https://github.com/fredeabal/netcrew/releases"><img src="https://img.shields.io/badge/version-1.2.1-orange.svg" alt="Version 1.2.1"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg" alt="PHP 8.2+"></a>
  <a href="https://codeigniter.com/"><img src="https://img.shields.io/badge/CodeIgniter-4.x-DD4814.svg" alt="CodeIgniter 4"></a>
  <a href="https://github.com/slackhq/nebula"><img src="https://img.shields.io/badge/Nebula-P2P%20Mesh-635BFF.svg" alt="Nebula P2P"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-blue.svg" alt="License MIT"></a>
</p>

---

## 🚀 Instalación en 1 Paso

En cualquier servidor **Debian 11/12** o **Ubuntu 20.04 / 22.04 / 24.04** limpio con acceso root (VPS, máquina virtual o contenedor LXC), ejecuta el siguiente comando en tu terminal:

```bash
bash <(curl -s https://raw.githubusercontent.com/fredeabal/netcrew/main/install.sh)
```

El script se encargará automáticamente de instalar las dependencias, configurar el servidor web y preparar Nebula.

### 🔑 Credenciales por Defecto tras la Instalación
* **URL:** `http://TU_IP_O_DOMINIO`
* **Email:** `admin@demo.com`
* **Password:** `admin1234`

### ⚙️ Configuración Post-Instalación Recomendada

Para el correcto funcionamiento de todas las características de NetCrew, configura estos apartados desde el menú **Ajustes** del panel de superadministrador:

#### 1. 🔑 Ajustes Globales Nebula (Lighthouse P2P) y Acceso SSH
NetCrew gestiona una **CA Global de Nebula** y el Lighthouse (localmente o mediante SSH en un servidor remoto) para aplicar cambios y leer telemetría en tiempo real:
* **Mismo Servidor (Despliegue Local):** Si ejecutas NetCrew en el mismo servidor donde corre el Lighthouse Nebula, indica el **Host/IP pública o dominio del Lighthouse** y el **Puerto UDP** (por defecto `4242`).
* **Servidor Remoto:** Si el Lighthouse se encuentra en otra máquina:
  1. Dirígete a **Ajustes → Nebula** en la barra lateral del panel.
  2. Configura el endpoint público del Lighthouse, el cifrado (`aes` o `chacha20`), los CIDRs restringidos y si deseas habilitar el modo **Relay**.
  3. Introduce los datos de acceso SSH de la máquina remota (**Host SSH**, **Puerto**, **Usuario** con permisos de administración y su **Clave Privada** o contraseña).

#### 2. 📧 Configuración de Correo (SMTP)
NetCrew utiliza el servicio de correo para la recuperación de contraseñas, envío de configuraciones a clientes y notificaciones del sistema:
1. Ve a **Ajustes → SMTP** en la barra lateral.
2. Introduce los datos de tu servidor de correo (Host, Puerto, Usuario, Contraseña y tipo de encriptación TLS/SSL).
3. Utiliza la opción **Enviar Correo de Prueba** para verificar que la configuración sea correcta.

---

## 🔄 Actualizar a la última versión

Para actualizar un servidor NetCrew existente a la última versión disponible (sin perder tus configuraciones, redes o bases de datos), ejecuta:

```bash
bash <(curl -s https://raw.githubusercontent.com/fredeabal/netcrew/main/update.sh)
```

---

## 💡 ¿Qué es NetCrew?

**NetCrew** es un **Control Plane multitenant** autohospedado para redes VPN **Nebula P2P Mesh**. Permite gestionar múltiples **empresas** con cuotas independientes, operar una **CA Global de Nebula** con aislamiento por red (y compatibilidad con CAs legacy), emitir y revocar certificados de nodos, desplegar clientes mediante **NetCrew Client** (`netcrew://`), código QR o instaladores multiplataforma, supervisar el estado en tiempo real desde el Lighthouse y proteger los accesos mediante roles y permisos (RBAC).

Los nodos se descubren a través del **Lighthouse** y establecen túneles **P2P directos** con *NAT hole punching* (`punchy`), utilizando el **Relay** del Lighthouse automáticamente cuando algún extremo está detrás de un NAT estricto.

---

## ✨ Características Principales

### 🏢 Arquitectura Multitenant (Empresas)
* **Gestión de Empresas y Cuotas:** Creación, edición y activación/desactivación de empresas con límites configurables de redes (`max_networks`) y dispositivos (`max_devices`).
* **Aislamiento Estricto por Empresa:** Los supervisores y usuarios operan únicamente sobre las redes, nodos, usuarios y registros de auditoría de su propia empresa; si una empresa se suspende, sus accesos quedan bloqueados automáticamente.
* **Jerarquía de Roles:** `superadmin` (gestión global de empresas, ajustes y roles), `supervisor` (administración dentro de su empresa) y `user` (acceso a sus redes asignadas).

### 🌐 Gestión de Redes, PKI y Nodos
* **Arquitectura P2P Mesh + Lighthouse:** Tráfico directo entre nodos con descubrimiento centralizado y soporte de *Relay* integrado.
* **CA Global de Nebula con Aislamiento por Red:** Autoridad Certificadora global (`nebula-cert`) con aislamiento lógico por red mediante grupos/subredes, revocación inmediata vía `pki.blocklist` y compatibilidad con redes legacy de CA independiente.
* **Despliegue Multiplataforma y NetCrew Client:**
  * **NetCrew Client (Escritorio):** Descarga directa desde `/releases` e importación en 1 clic mediante enlaces profundos **`netcrew://`**.
  * **Instaladores Automáticos:** Scripts nativos para **Windows / Windows Server** (`.bat` / `.ps1` con `wintun.dll`, servicio de recuperación `sc failure` y firewall ICMPv4), **macOS** (`.zip` / `.command` / `.sh` vía Homebrew) y **Linux** (`.sh` con `systemd`).
  * **Móviles (iOS / Android) y Manual:** Exportación en formato `.yml` estándar y **modal de código QR** para importación rápida desde dispositivos móviles.
* **Accesos Temporales con Expiración:** Asignación de fecha de caducidad por dispositivo con revocación/desactivación automática.
* **Rotación de Certificados en 1 Clic:** Regeneración instantánea de llaves y certificado conservando la misma IP VPN asignada.
* **Compartición Ágil y Segura:** Envío por correo electrónico y enlaces temporales de un solo uso (One-Time Link con ventana de 60 minutos) para descargar o importar configuraciones sin login.
* **Asignación IP Inteligente:** Cálculo y prevención de colisiones dentro del rango CIDR `/24` asignado a cada red, con lista negra de CIDRs restringidos.

### 🔸 Gestión de Redes
Crea y administra múltiples redes VPN virtuales por empresa asignando rangos CIDR únicos, DNS y aislamiento sobre la CA Global de Nebula.
<p align="center">
  <img src="docs/assets/redes.png" width="100%" alt="Gestión de Redes">
</p>

### 🔸 Gestión de Nodos
Añade, edita y supervisa el estado en vivo de los nodos conectados a cada red, controlando sus IPs VPN, certificados y grupos.
<p align="center">
  <img src="docs/assets/nodos.png" width="100%" alt="Gestión de Nodos">
</p>

### 🔸 Despliegue e Importación al Cliente
Importa directamente en **NetCrew Client** (`netcrew://`), escanea el **código QR** desde móvil o descarga instaladores para Windows, macOS, Linux y `.yml`.
<p align="center">
  <img src="docs/assets/importar-config.png" width="60%" alt="Importar Configuración al Cliente">
</p>

### ⚡ Telemetría & Mantenimiento en Tiempo Real
* **Estado Online en Vivo:** Lectura de handshakes del Lighthouse (`journalctl -u nebula` con fallback a logs de Docker) local o vía SSH (`phpseclib3`), combinada con sondeo ICMP desde `nebula1`, descarte de túneles inactivos y soporte para entornos LXC sin `/dev/net/tun` (modo Lighthouse puro).
* **Mantenimiento y Respaldo en 1 Clic:** Limpieza integrada de sesiones/logs/caché, optimización SQLite (`VACUUM`), y descarga/restauración de copias de seguridad de la base de datos.

### 🔸 Ajustes Globales (Nebula, SMTP y Mantenimiento)
Panel unificado para superadministradores: endpoint público del Lighthouse, puerto UDP, cifrado (`aes` / `chacha20`), modo Relay, CIDRs restringidos, credenciales SSH, SMTP y mantenimiento.
<p align="center">
  <img src="docs/assets/ajustes-wireguard.png" width="100%" alt="Ajustes Nebula">
</p>

### 🔸 Mantenimiento del Sistema
Herramientas integradas para realizar optimizaciones de base de datos, depuración de logs de sistema y respaldo/restauración en 1 clic.
<p align="center">
  <img src="docs/assets/mantenimiento.png" width="100%" alt="Mantenimiento del Sistema">
</p>

### 🛡️ Seguridad Avanzada y Roles (RBAC)
* **Gestión de Permisos Modular:** Integración nativa con **CodeIgniter Shield** para definir roles granulares (`superadmin`, `supervisor`, `user`).
* **Registro de Auditoría (Audit Logs):** Trazabilidad completa filtrada por empresa para supervisores y global para superadministradores, registrando eventos con IP y User-Agent.
* **Control Jerárquico y Anti-IDOR:** Control estricto de propiedad y empresa sobre redes, usuarios y dispositivos para evitar accesos cruzados no autorizados.
* **Encriptación en Reposo:** Almacenamiento cifrado para llaves privadas de CA/nodos y credenciales SSH/SMTP.
* **Endurecimiento Web:** Content Security Policy (CSP) estricta con nonces y sin atributos inline, `Permissions-Policy`, cookies `Secure` en producción, rate limiting en autenticación (`auth-rates`), confirmación de contraseña en cambios sensibles del perfil, filtros CSRF por sesión, `robots.txt` y validación de rangos CIDR privados RFC 1918/6598.

### 📱 Experiencia de Usuario Responsiva (Mobile-First)
* **Vistas Adaptativas:** Contenedores y tarjetas al 100% optimizados para escritorio y móvil.
* **Diseño Moderno:** Selector de tema claro/oscuro en la cabecera, interfaz limpia sin referencias técnicas de Nebula para clientes y soporte para Select2 con búsqueda.

### 🔸 Gestión de Usuarios
Administra las cuentas con acceso a la plataforma, asignando datos de perfil, estados y roles de usuario.
<p align="center">
  <img src="docs/assets/gestion-de-usuarios.png" width="100%" alt="Gestión de Usuarios">
</p>

### 🔸 Gestión de Permisos (RBAC)
Control de acceso granular basado en roles para definir y restringir permisos específicos por módulo a cada perfil.
<p align="center">
  <img src="docs/assets/gestion-de-permisos.png" width="100%" alt="Gestión de Permisos (RBAC)">
</p>

---

## 🛠️ Stack Tecnológico

| Componente | Tecnología |
| :--- | :--- |
| **Backend Core** | CodeIgniter 4.x (PHP 8.2+) |
| **Autenticación** | CodeIgniter Shield |
| **Base de Datos** | SQLite3 (con modo WAL) |
| **Protocolo VPN** | Nebula P2P Mesh (`nebula` / `nebula-cert`) |
| **SSH Client** | `phpseclib3` |
| **Frontend** | Bootstrap 5, ApexCharts, SweetAlert2, Tabler Icons, Select2 |

Para el mapa de módulos, seams y estrategia de tests, consulta [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

---

## 🔒 Exención de Responsabilidad

- **Privacidad Local:** NetCrew no recopila ni transmite información a servidores externos. Toda la configuración se almacena localmente en tu propio servidor.
- **Responsabilidad:** El usuario es el único responsable de la seguridad de su infraestructura y de realizar copias de seguridad de sus archivos de datos y llaves SSH.
- **Licencia:** Distribuido "tal cual" (As Is) bajo la licencia MIT.

  <br>

---

<p align="center">
  <a href="https://donate.stripe.com/5kQ7sEdPB0IY3g49aCgnK00">
    <img src="https://img.shields.io/badge/☕_%C2%A1Invítame_un_café!-%23635BFF.svg?style=for-the-badge&logo=Stripe&logoColor=white" alt="Donar con Stripe" />
  </a>
</p>
