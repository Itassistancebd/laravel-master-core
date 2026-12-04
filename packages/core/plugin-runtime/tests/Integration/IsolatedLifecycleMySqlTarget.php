<?php

namespace MasterCore\PluginRuntime\Tests\Integration;

use Illuminate\Database\DatabaseManager;
use LogicException;

/** An explicit, non-XAMPP target. Validate before resolving any PDO connection. */
final class IsolatedLifecycleMySqlTarget
{
    public static function mode(): string
    {
        $mode = getenv('PLUGIN_RUNTIME_ISOLATED_DB_MODE');
        // The existing XAMPP MariaDB at 127.0.0.1:3306 is a prohibited target and has no accepted mode.
        if ($mode === false || $mode === '' || $mode === 'oracle_mysql_8_4') return 'oracle_mysql_8_4';
        throw new LogicException('Unsupported isolated Runtime database mode.');
    }

    public static function assertServerIdentity(string $version, int $port, string $database): void
    {
        self::assertAuthorized();
        $expected = (string) getenv('PLUGIN_RUNTIME_ISOLATED_MYSQL_DATABASE');
        if ($database !== $expected ||
            (self::mode() === 'mariadb_10_11_16_xampp'
                ? ($port !== 3306 || preg_match('/\A(?:5\.5\.5-)?10\.11\.16-MariaDB(?:\z|[-+])/i', $version) !== 1)
                : ($port !== (int) getenv('PLUGIN_RUNTIME_ISOLATED_MYSQL_PORT')
                    || preg_match('/\A8\.4\.[0-9]+(?:\z|[-+])/', $version) !== 1
                    || stripos($version, 'MariaDB') !== false))) {
            throw new LogicException('Isolated Runtime database server identity is not approved.');
        }
    }

    /** A partial or unexpected schema is never a retry target. Manual review cannot waive emptiness. */
    public static function assertFreshSchema(string $expected, string $actual, array $tables): void
    {
        if ($expected === '' || ! hash_equals($expected, $actual) || $tables !== []) {
            throw new LogicException('Disposable MySQL schema requires independent review before a clean retry.');
        }
    }

    public static function assertAuthorized(): void
    {
        $read = static function (string $name): string {
            $value = getenv($name);

            return $value === false ? '' : trim($value);
        };

        if ($read('PLUGIN_RUNTIME_ISOLATED_MYSQL') !== '1'
            || $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_ALLOW_DDL') !== '1') {
            throw new LogicException('Isolated MySQL Runtime tests require explicit opt-in and DDL authorization.');
        }

        $host = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_HOST');
        $port = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_PORT');
        $name = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_DATABASE');
        $user = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_USERNAME');
        $password = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_PASSWORD');
        $mariaDb = self::mode() === 'mariadb_10_11_16_xampp';
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || ($mariaDb
                ? ($read('PLUGIN_RUNTIME_ISOLATED_MARIADB') !== '1' || $host !== '127.0.0.1' || $port !== '3306'
                    || $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_PORT') !== '3306'
                    || preg_match('/\Aplugin_runtime_test_[a-z0-9]{12,32}\z/D', $user) !== 1)
                : (str_starts_with($host, '127.') || str_starts_with($host, '0.') || $port === '3306'))
            || $port === '' || ! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535
            || preg_match('/\Aplugin_runtime_disposable_[a-z0-9]{12,32}\z/D', $name) !== 1
            || $user === '' || $password === '' || $user === 'root'
            || $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_DATABASE') !== $name
            || $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_HOST') !== $host) {
            throw new LogicException('Isolated MySQL Runtime target is missing or unsafe.');
        }
    }

    public static function configure(DatabaseManager $database): string
    {
        self::assertAuthorized();
        $read = static function (string $name): string {
            $value = getenv($name);

            return $value === false ? '' : trim($value);
        };
        $host = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_HOST');
        $port = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_PORT');
        $name = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_DATABASE');
        $user = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_USERNAME');
        $password = $read('PLUGIN_RUNTIME_ISOLATED_MYSQL_PASSWORD');

        // No URL, socket, application .env credentials, or default connection fallback.
        $config = [
            'driver' => 'mysql', 'url' => null, 'host' => $host, 'port' => (int) $port,
            'database' => $name, 'username' => $user, 'password' => $password,
            'unix_socket' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '', 'strict' => true, 'engine' => 'InnoDB', 'options' => [],
        ];
        config(['database.default' => 'sqlite', 'database.connections.plugin_runtime' => $config]);
        $database->purge('plugin_runtime');

        return $name;
    }
}
