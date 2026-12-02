<?php

namespace App\Libraries;

use App\Models\CompanyModel;
use App\Models\DeviceModel;
use App\Models\NetworkModel;

/**
 * Módulo profundo de autorización multitenant, jerarquía de roles, cuotas y scopes.
 */
class TenantAccess
{
    public const LEVEL_SUPERADMIN = 100;
    public const LEVEL_SUPERVISOR = 50;
    public const LEVEL_USER       = 10;

    private CompanyModel $companyModel;
    private NetworkModel $networkModel;
    private DeviceModel $deviceModel;

    public function __construct(
        ?CompanyModel $companyModel = null,
        ?NetworkModel $networkModel = null,
        ?DeviceModel $deviceModel = null
    ) {
        $this->companyModel = $companyModel ?? new CompanyModel();
        $this->networkModel = $networkModel ?? new NetworkModel();
        $this->deviceModel  = $deviceModel ?? new DeviceModel();
    }

    public function isSuperAdmin(?object $user): bool
    {
        return $user !== null && method_exists($user, 'inGroup') && $user->inGroup('superadmin');
    }

    public function isCompanyAdmin(?object $user): bool
    {
        return $user !== null && method_exists($user, 'inGroup') && $user->inGroup('supervisor');
    }

    public function companyId(?object $user): ?int
    {
        if (! $user || empty($user->company_id)) {
            return null;
        }

        return (int) $user->company_id;
    }

    public function companyFor(?object $user): ?object
    {
        $companyId = $this->companyId($user);
        if ($companyId === null) {
            return null;
        }

        return $this->companyModel->find($companyId);
    }

    public function groupLevel(string $group): int
    {
        return match ($group) {
            'superadmin' => self::LEVEL_SUPERADMIN,
            'supervisor' => self::LEVEL_SUPERVISOR,
            default      => self::LEVEL_USER,
        };
    }

    public function userLevel(?object $user): int
    {
        if (! $user || ! method_exists($user, 'getGroups')) {
            return 0;
        }

        $groups = $user->getGroups();
        if (empty($groups)) {
            return self::LEVEL_USER;
        }

        $max = 0;
        foreach ($groups as $group) {
            $level = $this->groupLevel((string) $group);
            if ($level > $max) {
                $max = $level;
            }
        }

        return $max;
    }

    /**
     * Devuelve los grupos que el actor puede asignar a otros usuarios.
     */
    public function assignableGroups(?object $actor, array $allGroups): array
    {
        if (! $actor) {
            return [];
        }

        if ($this->isSuperAdmin($actor)) {
            return $allGroups;
        }

        $myLevel    = $this->userLevel($actor);
        $assignable = [];

        foreach ($allGroups as $key => $data) {
            $groupLevel = $this->groupLevel((string) $key);
            if ($myLevel >= self::LEVEL_SUPERVISOR ? ($groupLevel < $myLevel) : ($groupLevel <= $myLevel)) {
                $assignable[$key] = $data;
            }
        }

        return $assignable;
    }

    /**
     * Comprueba si el actor puede acceder a una red concreta.
     */
    public function canAccessNetwork(?object $actor, object $network): bool
    {
        if (! $actor) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        $actorCompanyId = $this->companyId($actor);
        if ($actorCompanyId === null || (int) ($network->company_id ?? 0) !== $actorCompanyId) {
            return false;
        }

        if ($this->isCompanyAdmin($actor)) {
            return true;
        }

        return (int) ($network->owner_id ?? 0) === (int) ($actor->id ?? 0);
    }

    /**
     * Comprueba si el actor puede operar sobre dispositivos de una red (RBAC + aislamiento por empresa/propiedad).
     */
    public function canAccessNetworkDevices(?object $actor, object $network, string $action = 'view'): bool
    {
        if (! $actor) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        if (! method_exists($actor, 'can') || (! $actor->can('devices.*') && ! $actor->can("devices.{$action}"))) {
            return false;
        }

        return $this->canAccessNetwork($actor, $network);
    }

    /**
     * Comprueba si el actor tiene jerarquía y alcance de empresa para gestionar a otro usuario.
     */
    public function canManageUser(?object $actor, ?object $targetUser): bool
    {
        if (! $actor || ! $targetUser) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        $actorCompanyId = $this->companyId($actor);
        if ($actorCompanyId === null || (int) ($targetUser->company_id ?? 0) !== $actorCompanyId) {
            return false;
        }

        $myLevel     = $this->userLevel($actor);
        $targetLevel = $this->userLevel($targetUser);

        if ($targetLevel >= self::LEVEL_SUPERADMIN || $targetLevel > $myLevel) {
            return false;
        }

        $targetId = $targetUser->id ?? null;
        $actorId  = $actor->id ?? null;

        if ($targetLevel === $myLevel && (int) $targetId !== (int) $actorId) {
            return false;
        }

        return true;
    }

    /**
     * Comprueba si un propietario candidato puede asignarse a una red de $companyId.
     */
    public function canAssignOwnerToCompany(?object $actor, object $owner, int $companyId): bool
    {
        $ownerIsSuperAdmin = $this->isSuperAdmin($owner);
        $ownerInCompany    = (int) ($owner->company_id ?? 0) === $companyId;

        if ($this->isSuperAdmin($actor)) {
            return $ownerIsSuperAdmin || $ownerInCompany;
        }

        return ! $ownerIsSuperAdmin && $ownerInCompany;
    }

    /**
     * Verifica si una empresa ha alcanzado su cuota máxima de redes.
     * Devuelve el mensaje de error si la excede, o null si puede crear otra red.
     */
    public function checkNetworkQuota(object $company, int $companyId): ?string
    {
        $limit = (int) ($company->max_networks ?? 0);
        if ($limit <= 0) {
            return null;
        }

        $existingCount = $this->networkModel->where('company_id', $companyId)->countAllResults();
        if ($existingCount >= $limit) {
            return "La empresa ha alcanzado el límite máximo de redes ({$limit}).";
        }

        return null;
    }

    /**
     * Verifica si una empresa ha alcanzado su cuota máxima de dispositivos.
     * Devuelve el mensaje de error si la excede, o null si puede crear otro dispositivo.
     */
    public function checkDeviceQuota(int $companyId): ?string
    {
        if ($companyId <= 0) {
            return null;
        }

        $company = $this->companyModel->find($companyId);
        $limit   = (int) ($company->max_devices ?? 0);
        if (! $company || $limit <= 0) {
            return null;
        }

        $existingCount = $this->deviceModel
            ->join('networks', 'networks.id = devices.network_id', 'inner')
            ->where('networks.company_id', $companyId)
            ->countAllResults();

        if ($existingCount >= $limit) {
            return "La empresa ha alcanzado el límite máximo de dispositivos ({$limit}).";
        }

        return null;
    }

    /**
     * Excluye cuentas superadmin de un query builder de UserModel.
     */
    public function excludeSuperAdmins(object $userModel): void
    {
        $db               = $userModel->db;
        $usersTable       = $db->prefixTable('users');
        $groupsUsersTable = $db->prefixTable('auth_groups_users');
        $groupColumn      = $db->protectIdentifiers('group');

        $userModel->where(
            "{$usersTable}.id NOT IN (SELECT user_id FROM {$groupsUsersTable} WHERE {$groupColumn} = 'superadmin')",
            null,
            false
        );
    }

    /**
     * Aplica el filtro de visibilidad de usuarios según el actor (y empresa seleccionada para superadmin).
     */
    public function scopeUsersForActor(object $userModel, ?object $actor, ?int $selectedCompanyId = null): void
    {
        if ($this->isSuperAdmin($actor)) {
            if ($selectedCompanyId !== null) {
                $userModel->where('users.company_id', $selectedCompanyId);
            }
            return;
        }

        $companyId = $this->companyId($actor);
        if ($companyId === null) {
            $userModel->where('1 = 0', null, false);
        } else {
            $userModel->where('users.company_id', $companyId);
        }

        $this->excludeSuperAdmins($userModel);
    }
}
