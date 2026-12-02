<?php

namespace App\Controllers;

use App\Libraries\TenantAccess;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * BaseController proporciona helpers y utilidades comunes para los controladores.
 */
abstract class BaseController extends Controller
{
    private ?TenantAccess $tenantAccessInstance = null;

    /**
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
    }

    protected function tenantAccess(): TenantAccess
    {
        if ($this->tenantAccessInstance === null) {
            $this->tenantAccessInstance = new TenantAccess();
        }

        return $this->tenantAccessInstance;
    }

    /**
     * Indica si el usuario autenticado es Superadministrador global de la plataforma.
     */
    protected function isSuperAdmin(): bool
    {
        return $this->tenantAccess()->isSuperAdmin(auth()->user());
    }

    /**
     * Indica si el usuario autenticado es Administrador de su Empresa (supervisor).
     */
    protected function isCompanyAdmin(): bool
    {
        return $this->tenantAccess()->isCompanyAdmin(auth()->user());
    }

    /**
     * Devuelve el ID de empresa del usuario autenticado (null para superadmin global sin empresa fija).
     */
    protected function currentCompanyId(): ?int
    {
        return $this->tenantAccess()->companyId(auth()->user());
    }

    /**
     * Devuelve el registro de empresa del usuario autenticado, si aplica.
     */
    protected function currentCompany(): ?object
    {
        return $this->tenantAccess()->companyFor(auth()->user());
    }

    /**
     * Comprueba si el usuario autenticado puede acceder a una red concreta.
     */
    protected function canAccessNetwork(object $network): bool
    {
        return $this->tenantAccess()->canAccessNetwork(auth()->user(), $network);
    }
}
