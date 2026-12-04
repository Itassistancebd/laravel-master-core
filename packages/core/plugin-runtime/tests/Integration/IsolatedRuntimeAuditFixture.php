<?php

namespace MasterCore\PluginRuntime\Tests\Integration;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\AuditLogs\Support\AuditEventCatalog;

/** Test-only wiring for the production Runtime audit logger. Performs no database access. */
final class IsolatedRuntimeAuditFixture
{
    public const ACTOR_ID = '42';

    private const PATH = '/plugin-runtime/isolated-lifecycle';

    public static function productionLogger(DatabaseManager $database): DatabaseAuditLogger
    {
        return new DatabaseAuditLogger(new AuditEventCatalog, $database);
    }

    /** Runtime audit identity is accepted only from an authenticated HTTP request, so bind that identity source. */
    public static function bindAuthenticatedWebRequest(): void
    {
        $user = new class implements Authenticatable {
            public function getAuthIdentifierName(): string { return 'id'; }
            public function getAuthIdentifier(): string { return IsolatedRuntimeAuditFixture::ACTOR_ID; }
            public function getAuthPasswordName(): string { return 'password'; }
            public function getAuthPassword(): string { return ''; }
            public function getRememberToken(): ?string { return null; }
            public function setRememberToken($value): void {}
            public function getRememberTokenName(): string { return ''; }
        };
        $request = Request::create(self::PATH, 'POST');
        $route = (new Route(['POST'], self::PATH, []))->name('plugin-runtime.isolated-lifecycle');
        $request->setUserResolver(static fn () => $user);
        $request->setRouteResolver(static fn () => $route);
        app()->instance('request', $request);
    }

    /** An unauthenticated request must make the production logger reject runtime actor identity. */
    public static function bindUnauthenticatedRequest(): void
    {
        app()->instance('request', Request::create(self::PATH, 'POST'));
    }
}
