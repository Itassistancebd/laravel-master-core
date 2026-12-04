<?php

namespace MasterCore\RolesPermissions\Tests\Unit;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use MasterCore\RolesPermissions\Support\AuthorizationResolver;
use MasterCore\RolesPermissions\Support\PermissionRegistry;
use MasterCore\RolesPermissions\Support\RoleAssignmentResolver;
use Mockery;
use Tests\TestCase;

final class AuthorizationResolverTest extends TestCase
{
    public function test_super_admin_without_explicit_runtime_audit_assignment_is_denied(): void
    {
        $user = new GenericUser(['id' => 41]);
        $adminQuery = $this->query(true);
        $auditQuery = $this->query(false);
        DB::shouldReceive('table')->twice()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($adminQuery, $auditQuery);

        $assignments = new RoleAssignmentResolver;
        self::assertTrue($assignments->hasSuperAdmin($user));

        self::assertFalse($this->resolver($assignments)->resolve($user, 'view-plugin-runtime-audit', []));
    }

    public function test_super_admin_with_explicit_runtime_audit_assignment_is_allowed(): void
    {
        $user = new GenericUser(['id' => 42]);
        $adminQuery = $this->query(true);
        $auditQuery = $this->query(true);
        DB::shouldReceive('table')->twice()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($adminQuery, $auditQuery);

        $assignments = new RoleAssignmentResolver;
        self::assertTrue($assignments->hasSuperAdmin($user));

        self::assertTrue($this->resolver($assignments)->resolve($user, 'view-plugin-runtime-audit', []));
    }

    public function test_ordinary_authorized_administrator_requires_the_explicit_assignment(): void
    {
        $user = new GenericUser(['id' => 43]);
        DB::shouldReceive('table')->once()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($this->query(true));

        self::assertTrue($this->resolver()->resolve($user, 'view-plugin-runtime-audit', []));
    }

    public function test_unauthorized_user_is_denied_when_explicit_assignment_is_absent(): void
    {
        $user = new GenericUser(['id' => 44]);
        DB::shouldReceive('table')->once()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($this->query(false));

        self::assertFalse($this->resolver()->resolve($user, 'view-plugin-runtime-audit', []));
    }

    public function test_super_admin_keeps_existing_registered_ability_access(): void
    {
        $user = new GenericUser(['id' => 45]);
        DB::shouldReceive('table')->once()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($this->query(true));

        self::assertTrue($this->resolver()->resolve($user, 'view-plugin-management', []));
    }

    public function test_super_admin_permission_projection_excludes_unassigned_runtime_audit_ability(): void
    {
        $user = new GenericUser(['id' => 46]);
        DB::shouldReceive('table')->twice()
            ->with('master_core_model_has_roles as assignments')
            ->andReturn($this->query(true), $this->query(false));

        $permissions = (new RoleAssignmentResolver)->effectivePermissionNames($user);

        self::assertContains('view-plugin-management', $permissions);
        self::assertNotContains('view-plugin-runtime-audit', $permissions);
    }

    public function test_explicit_only_permission_is_registered_without_an_alias(): void
    {
        $registry = new PermissionRegistry;

        self::assertNotNull($registry->definition('view-plugin-runtime-audit'));
        self::assertSame('view-plugin-runtime-audit', $registry->canonicalName('view-plugin-runtime-audit'));
        self::assertTrue($registry->requiresExplicitAssignment('view-plugin-runtime-audit'));
    }

    public function test_permission_registry_rejects_aliases_to_explicit_only_permissions(): void
    {
        config(['master-core-roles-permissions.aliases.audit-runtime' => 'view-plugin-runtime-audit']);

        $this->expectException(InvalidArgumentException::class);

        new PermissionRegistry;
    }

    public function test_permission_registry_rejects_remapping_the_explicit_only_permission_name(): void
    {
        config(['master-core-roles-permissions.aliases.view-plugin-runtime-audit' => 'view-plugin-management']);

        $this->expectException(InvalidArgumentException::class);

        new PermissionRegistry;
    }

    private function resolver(?RoleAssignmentResolver $assignments = null): AuthorizationResolver
    {
        return new AuthorizationResolver(app(PermissionRegistry::class), $assignments ?? new RoleAssignmentResolver);
    }

    private function query(bool $exists): Builder
    {
        $query = Mockery::mock(Builder::class);
        $query->shouldReceive('join')->andReturnSelf();
        $query->shouldReceive('where')->andReturnSelf();
        $query->shouldReceive('exists')->once()->andReturn($exists);

        return $query;
    }
}
