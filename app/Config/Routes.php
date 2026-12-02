<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'HomeController::index');

// Agrupamos las rutas que requieren autenticación y empresa activa
$routes->group('', ['filter' => ['session', 'company-active']], static function ($routes) {
    // Dashboards
    $routes->get('dashboard', 'DashboardController::index');
    
    // Perfil
    $routes->get('profile', 'ProfileController::index');
    $routes->post('profile/update', 'ProfileController::update');
    $routes->post('profile/theme', 'ProfileController::updateTheme');

    // Guía
    $routes->get('guide', 'GuideController::index');
});

// Rutas de administración (requieren permisos extra)
$routes->group('', ['filter' => ['session', 'company-active']], static function ($routes) {
    $routes->get('users', 'UsersController::index', ['filter' => 'permission:admin.users,users.create,users.edit,users.delete']);
    $routes->get('users/create', 'UsersController::create', ['filter' => 'permission:admin.users,users.create']);
    $routes->post('users/store', 'UsersController::store', ['filter' => 'permission:admin.users,users.create']);
    $routes->get('users/edit/(:num)', 'UsersController::edit/$1', ['filter' => 'permission:admin.users,users.edit']);
    $routes->post('users/update/(:num)', 'UsersController::update/$1', ['filter' => 'permission:admin.users,users.edit']);
    $routes->post('users/toggle-active/(:num)', 'UsersController::toggleActive/$1', ['filter' => 'permission:admin.users,users.edit']);
    $routes->post('users/delete/(:num)', 'UsersController::delete/$1', ['filter' => 'permission:admin.users,users.delete']);

    // Rutas de Roles (exclusivo de superadmin)
    $routes->get('roles', 'RolesController::index', ['filter' => ['group:superadmin', 'permission:admin.roles']]);
    $routes->get('roles/edit/(:segment)', 'RolesController::edit/$1', ['filter' => ['group:superadmin', 'permission:admin.roles']]);
    $routes->post('roles/update/(:segment)', 'RolesController::update/$1', ['filter' => ['group:superadmin', 'permission:admin.roles']]);

    // Registro de Auditoría (superadmin global + supervisor filtrado a su empresa)
    $routes->get('audit-logs', 'SettingsController::index/audit', ['filter' => 'group:superadmin,supervisor']);
});

// Rutas de Empresas (Companies - multitenant)
$routes->group('companies', ['filter' => ['session', 'company-active', 'permission:admin.companies']], static function ($routes) {
    $routes->get('', 'CompaniesController::index');
    $routes->get('create', 'CompaniesController::create');
    $routes->post('store', 'CompaniesController::store');
    $routes->get('edit/(:num)', 'CompaniesController::edit/$1');
    $routes->post('update/(:num)', 'CompaniesController::update/$1');
    $routes->post('toggle-active/(:num)', 'CompaniesController::toggleActive/$1');
    $routes->post('delete/(:num)', 'CompaniesController::delete/$1');
});

// Rutas de Superadmin (Configuración - exclusivo de superadmin)
$routes->group('settings', ['filter' => ['session', 'company-active', 'group:superadmin', 'permission:admin.settings']], static function ($routes) {
    $routes->get('/', 'SettingsController::index');
    $routes->get('smtp', 'SettingsController::index/smtp');
    $routes->post('smtp/update', 'SmtpController::smtpUpdate');
    $routes->post('smtp/test', 'SmtpController::smtpTest');
    $routes->get('nebula', 'SettingsController::index/nebula');
    $routes->post('nebula/update', 'NebulaController::update');
    $routes->post('nebula/test', 'NebulaController::test');
    $routes->get('maintenance', 'SettingsController::index/maintenance');
    $routes->post('maintenance/clear-all', 'MaintenanceController::clearAll');
    $routes->get('maintenance/backup/download', 'MaintenanceController::downloadBackup');
    $routes->post('maintenance/backup/restore', 'MaintenanceController::restoreBackup');
});

// Rutas de Redes (Networks)
$routes->group('networks', ['filter' => ['session', 'company-active']], static function ($routes) {
    $routes->get('', 'NetworkController::index', ['filter' => 'permission:networks.view']);
    $routes->get('create', 'NetworkController::create', ['filter' => 'permission:networks.create']);
    $routes->post('store', 'NetworkController::store', ['filter' => 'permission:networks.create']);
    $routes->get('edit/(:num)', 'NetworkController::edit/$1', ['filter' => 'permission:networks.edit']);
    $routes->post('update/(:num)', 'NetworkController::update/$1', ['filter' => 'permission:networks.edit']);
    $routes->post('delete/(:num)', 'NetworkController::delete/$1', ['filter' => 'permission:networks.delete']);
    $routes->post('toggle-active/(:num)', 'NetworkController::toggleActive/$1', ['filter' => 'permission:networks.edit']);
    $routes->get('(:num)/lighthouse-config', 'NetworkController::downloadLighthouseConfig/$1', ['filter' => 'permission:networks.edit']);
    $routes->get('(:num)/devices', 'DeviceController::index/$1', ['filter' => 'permission:devices.view']);
    $routes->get('(:num)/devices/create', 'DeviceController::create/$1', ['filter' => 'permission:devices.create']);
});

// Rutas de Dispositivos (Devices)
$routes->group('devices', ['filter' => ['session', 'company-active']], static function ($routes) {
    $routes->get('create/(:num)', 'DeviceController::create/$1', ['filter' => 'permission:devices.create']);
    $routes->get('edit/(:num)', 'DeviceController::edit/$1', ['filter' => 'permission:devices.edit']);
    $routes->get('list/(:num)', 'DeviceController::listByNetwork/$1', ['filter' => 'permission:devices.view']);
    $routes->post('store', 'DeviceController::store', ['filter' => 'permission:devices.create']);
    $routes->post('update/(:num)', 'DeviceController::update/$1', ['filter' => 'permission:devices.edit']);
    $routes->post('delete/(:num)', 'DeviceController::delete/$1', ['filter' => 'permission:devices.delete']);
    $routes->post('rotate-keys/(:num)', 'DeviceController::rotateKeys/$1', ['filter' => 'permission:devices.edit']);
    $routes->post('toggle-active/(:num)', 'DeviceController::toggleActive/$1', ['filter' => 'permission:devices.edit']);
    $routes->get('download/(:num)', 'DeviceController::downloadConfig/$1', ['filter' => 'permission:devices.edit']);
    $routes->get('details-json/(:num)', 'DeviceController::getDetailsJson/$1', ['filter' => 'permission:devices.edit']);
    $routes->get('realtime-status/(:num)', 'DeviceController::realtimeStatus/$1', ['filter' => 'permission:devices.view']);
    $routes->get('node-details/(:num)', 'DeviceController::nodeDetails/$1', ['filter' => 'permission:devices.view']);
    $routes->get('show/(:num)', 'DeviceController::show/$1', ['filter' => 'permission:devices.view']);
    $routes->post('generate-share-link/(:num)', 'DeviceController::generateShareLink/$1', ['filter' => 'permission:devices.edit']);
    $routes->post('send-email/(:num)', 'DeviceController::sendConfigEmail/$1', ['filter' => 'permission:devices.edit']);
});

// Ruta pública para enlace temporal compartido de configuración Nebula P2P (One-Time Link)
$routes->get('connect/(:alphanum)', 'DeviceController::connectShare/$1');
$routes->get('connect/(:alphanum)/download', 'DeviceController::downloadShare/$1');

// Ruta para cerrar sesión tras activar la cuenta
$routes->get('auth/logout-activated', static function () {
    auth()->logout();
    return redirect()->to('login')->with('message', 'Tu cuenta ha sido activada con éxito. Por favor, inicia sesión.');
});

// Rutas de CodeIgniter Shield
service('auth')->routes($routes);

