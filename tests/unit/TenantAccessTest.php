<?php

namespace Tests\Unit;

use App\Libraries\TenantAccess;
use CodeIgniter\Test\CIUnitTestCase;

final class TenantAccessTest extends CIUnitTestCase
{
    private function makeActor(int $id, array $groups, ?int $companyId, array $permissions = []): object
    {
        return new class ($id, $groups, $companyId, $permissions) {
            public int $id;
            public ?int $company_id;
            /** @var string[] */
            private array $groups;
            /** @var string[] */
            private array $permissions;

            public function __construct(int $id, array $groups, ?int $companyId, array $permissions)
            {
                $this->id          = $id;
                $this->groups      = $groups;
                $this->company_id  = $companyId;
                $this->permissions = $permissions;
            }

            public function inGroup(string $group): bool
            {
                return in_array($group, $this->groups, true);
            }

            public function getGroups(): array
            {
                return $this->groups;
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };
    }

    public function testNetworkAccessMatrixAcrossRolesAndCompanies(): void
    {
        $access = new TenantAccess();

        $superadmin   = $this->makeActor(1, ['superadmin'], null);
        $supervisorA  = $this->makeActor(2, ['supervisor'], 10);
        $supervisorB  = $this->makeActor(3, ['supervisor'], 20);
        $ownerUserA   = $this->makeActor(4, ['user'], 10, ['devices.view', 'devices.edit']);
        $otherUserA   = $this->makeActor(5, ['user'], 10, ['devices.view']);
        $orphanUser   = $this->makeActor(6, ['user'], null, ['devices.view']);

        $netCompanyA = (object) ['id' => 100, 'company_id' => 10, 'owner_id' => 4];

        $this->assertTrue($access->canAccessNetwork($superadmin, $netCompanyA));
        $this->assertTrue($access->canAccessNetwork($supervisorA, $netCompanyA));
        $this->assertFalse($access->canAccessNetwork($supervisorB, $netCompanyA));
        $this->assertTrue($access->canAccessNetwork($ownerUserA, $netCompanyA));
        $this->assertFalse($access->canAccessNetwork($otherUserA, $netCompanyA));
        $this->assertFalse($access->canAccessNetwork($orphanUser, $netCompanyA));
        $this->assertFalse($access->canAccessNetwork(null, $netCompanyA));

        // RBAC + tenant isolation for device actions
        $this->assertTrue($access->canAccessNetworkDevices($superadmin, $netCompanyA, 'delete'));
        $this->assertTrue($access->canAccessNetworkDevices($ownerUserA, $netCompanyA, 'edit'));
        $this->assertFalse($access->canAccessNetworkDevices($ownerUserA, $netCompanyA, 'delete'));
        $this->assertFalse($access->canAccessNetworkDevices($otherUserA, $netCompanyA, 'view'));
    }

    public function testUserManagementHierarchyPreventsEscalationAndCrossTenantAccess(): void
    {
        $access = new TenantAccess();

        $superadmin  = $this->makeActor(1, ['superadmin'], null);
        $supervisorA = $this->makeActor(2, ['supervisor'], 10);
        $peerSupA    = $this->makeActor(3, ['supervisor'], 10);
        $userA       = $this->makeActor(4, ['user'], 10);
        $userB       = $this->makeActor(5, ['user'], 20);

        $this->assertTrue($access->canManageUser($superadmin, $supervisorA));
        $this->assertTrue($access->canManageUser($superadmin, $userB));

        // Supervisor can manage users in same company and self, but not peer supervisors, superadmins, or other companies
        $this->assertTrue($access->canManageUser($supervisorA, $userA));
        $this->assertTrue($access->canManageUser($supervisorA, $supervisorA));
        $this->assertFalse($access->canManageUser($supervisorA, $peerSupA));
        $this->assertFalse($access->canManageUser($supervisorA, $superadmin));
        $this->assertFalse($access->canManageUser($supervisorA, $userB));
    }

    public function testAssignableGroupsEnforcesHierarchy(): void
    {
        $access    = new TenantAccess();
        $allGroups = [
            'superadmin' => ['title' => 'Superadmin'],
            'supervisor' => ['title' => 'Supervisor'],
            'user'       => ['title' => 'User'],
        ];

        $superadmin  = $this->makeActor(1, ['superadmin'], null);
        $supervisorA = $this->makeActor(2, ['supervisor'], 10);

        $this->assertSame(['superadmin', 'supervisor', 'user'], array_keys($access->assignableGroups($superadmin, $allGroups)));
        $this->assertSame(['user'], array_keys($access->assignableGroups($supervisorA, $allGroups)));
        $this->assertSame([], $access->assignableGroups(null, $allGroups));
    }

    public function testCanAssignOwnerToCompanyRules(): void
    {
        $access = new TenantAccess();

        $superadmin  = $this->makeActor(1, ['superadmin'], null);
        $supervisorA = $this->makeActor(2, ['supervisor'], 10);
        $userA       = $this->makeActor(4, ['user'], 10);
        $userB       = $this->makeActor(5, ['user'], 20);

        $this->assertTrue($access->canAssignOwnerToCompany($superadmin, $superadmin, 10));
        $this->assertTrue($access->canAssignOwnerToCompany($superadmin, $userA, 10));
        $this->assertFalse($access->canAssignOwnerToCompany($superadmin, $userB, 10));

        $this->assertTrue($access->canAssignOwnerToCompany($supervisorA, $userA, 10));
        $this->assertFalse($access->canAssignOwnerToCompany($supervisorA, $superadmin, 10));
        $this->assertFalse($access->canAssignOwnerToCompany($supervisorA, $userB, 10));
    }
}
