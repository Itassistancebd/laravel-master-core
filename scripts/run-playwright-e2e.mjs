import { spawn } from 'node:child_process';
import { createServer as createTcpServer } from 'node:net';
import { createServer as createHttpServer } from 'node:http';
import { randomBytes } from 'node:crypto';
import { access, copyFile, lstat, mkdir, mkdtemp, readFile, realpath, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { isAbsolute, join, relative, resolve, sep } from 'node:path';
import process from 'node:process';
import { resolvePhpRuntime } from './php-runtime.mjs';

const root = resolve(import.meta.dirname, '..');
const migrationFreeMode = process.env.E2E_MIGRATION_FREE === '1';
const schemaSnapshotPath = process.env.E2E_SCHEMA_SNAPSHOT_PATH ? resolve(process.env.E2E_SCHEMA_SNAPSHOT_PATH) : null;
if (migrationFreeMode) {
    if (process.env.E2E_PLUGIN_RUNTIME_SOURCE !== 'installed') {
        throw new Error('Migration-free acceptance requires E2E_PLUGIN_RUNTIME_SOURCE=installed.');
    }
    if (!schemaSnapshotPath) {
        throw new Error('Migration-free acceptance requires E2E_SCHEMA_SNAPSHOT_PATH to reference a retained isolated test baseline.');
    }
    const tempRoot = resolve(tmpdir());
    const snapshotRelative = relative(tempRoot, schemaSnapshotPath);
    const snapshotParts = snapshotRelative.split(sep);
    const snapshotStat = await lstat(schemaSnapshotPath);
    const snapshotRealPath = await realpath(schemaSnapshotPath);
    const snapshotBytes = await readFile(schemaSnapshotPath);
    if (snapshotStat.isSymbolicLink() || !snapshotStat.isFile() || snapshotRealPath !== schemaSnapshotPath ||
        snapshotRelative === '' || snapshotRelative.startsWith(`..${sep}`) || isAbsolute(snapshotRelative) ||
        !snapshotParts[0]?.startsWith('master-core-playwright-') || snapshotParts.at(-1) !== 'browser-qa-baseline.sqlite' ||
        snapshotBytes.subarray(0, 16).toString('binary') !== 'SQLite format 3\0') {
        throw new Error('Migration-free acceptance refused a schema snapshot outside the retained isolated Playwright baseline format.');
    }
}
const { executable: php, version: phpVersion, arguments: phpArguments } = await resolvePhpRuntime(root);
process.stdout.write(`PHP runtime: ${php} (PHP ${phpVersion})\n`);
const id = `${new Date().toISOString().replaceAll(':', '').replaceAll('.', '')}-${randomBytes(3).toString('hex')}`;
const isolatedRoot = await mkdtemp(join(tmpdir(), 'master-core-playwright-'));
const cacheDir = join(root, 'storage', 'framework', `browser-qa-${id}`, 'cache');
const relativeCacheDir = cacheDir.slice(root.length + 1).split('\\').join('/');
const viewDir = join(isolatedRoot, 'views');
const dbPath = join(isolatedRoot, 'browser-qa.sqlite');
const baselineDbPath = join(isolatedRoot, 'browser-qa-baseline.sqlite');
const artifacts = resolve(root, 'artifacts', 'browser-qa', id);
await Promise.all([mkdir(cacheDir, { recursive: true }), mkdir(viewDir, { recursive: true }), mkdir(artifacts, { recursive: true })]);
if (migrationFreeMode) {
    await copyFile(schemaSnapshotPath, dbPath);
} else {
    await writeFile(dbPath, '', { flag: 'wx' });
}

const password = () => randomBytes(32).toString('base64url');
const resetToken = randomBytes(32).toString('base64url');
const adminEmail = process.env.PLAYWRIGHT_ADMIN_EMAIL ?? `qa-admin-${randomBytes(4).toString('hex')}@example.test`;
const viewerEmail = process.env.PLAYWRIGHT_VIEWER_EMAIL ?? `qa-viewer-${randomBytes(4).toString('hex')}@example.test`;
const pluginAdminEmail = process.env.PLAYWRIGHT_PLUGIN_ADMIN_EMAIL ?? `qa-plugin-admin-${randomBytes(4).toString('hex')}@example.test`;
const unrelatedEmail = process.env.PLAYWRIGHT_UNRELATED_EMAIL ?? `qa-unrelated-${randomBytes(4).toString('hex')}@example.test`;
const adminPassword = process.env.PLAYWRIGHT_ADMIN_PASSWORD ?? password();
const viewerPassword = process.env.PLAYWRIGHT_VIEWER_PASSWORD ?? password();
const pluginAdminPassword = process.env.PLAYWRIGHT_PLUGIN_ADMIN_PASSWORD ?? password();
const unrelatedPassword = process.env.PLAYWRIGHT_UNRELATED_PASSWORD ?? password();
for (const email of [adminEmail, viewerEmail, pluginAdminEmail, unrelatedEmail]) {
    if (!/^[^\s@]+@example\.test$/i.test(email)) throw new Error('Browser QA accounts must use the reserved example.test domain.');
}

const port = await getFreePort();
const baseUrl = `http://127.0.0.1:${port}`;
const routerPath = join(isolatedRoot, 'router.php');
await writeFile(routerPath, `<?php\n$isolatedStorage = getenv('LARAVEL_STORAGE_PATH');\nif (is_string($isolatedStorage) && $isolatedStorage !== '') { $_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $isolatedStorage; }\n$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';\n$method = $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN';\n$startedAt = microtime(true);\n$traceRequest = in_array($path, ['/login', '/api/v1/auth/user', '/api/v1/plugins/installed'], true);\nif ($traceRequest) { $headers = function_exists('getallheaders') ? getallheaders() : []; error_log(sprintf('E2E_BEGIN %s %s accept=%s content_type=%s cookie_present=%s xsrf_header_present=%s', $method, $path, $headers['Accept'] ?? $headers['accept'] ?? '', $headers['Content-Type'] ?? $headers['content-type'] ?? '', isset($headers['Cookie']) || isset($headers['cookie']) ? 'yes' : 'no', isset($headers['X-XSRF-TOKEN']) || isset($headers['x-xsrf-token']) ? 'yes' : 'no')); }\nregister_shutdown_function(static function () use ($path, $method, $startedAt): void { error_log(sprintf('E2E_HTTP %s %s status=%d elapsed_ms=%d', $method, $path, http_response_code() ?: 200, (int) round((microtime(true) - $startedAt) * 1000))); });\nrequire ${JSON.stringify(join(root, 'tests/e2e/autoload-workspace-packages.php'))};\nrequire_once ${JSON.stringify(join(root, 'tests/e2e/RequestLifecycleTraceMiddleware.php'))};\n$public = ${JSON.stringify(join(root, 'public'))};\n$file = realpath($public.$path);\nif ($file && str_starts_with($file, realpath($public).DIRECTORY_SEPARATOR) && is_file($file)) return false;\n$app = require ${JSON.stringify(join(root, 'bootstrap/app.php'))};\n$app->booted(static function ($application) use ($traceRequest, $path, $method): void {\n if (!$traceRequest) return;\n $events = $application->make('events');\n $events->listen(\\Illuminate\\Routing\\Events\\RouteMatched::class, static function ($event) use ($path, $method): void {\n  if (!in_array($path, ['/login', '/api/v1/auth/user', '/api/v1/plugins/installed'], true)) return;\n  error_log(sprintf('E2E_TRACE stage=route.matched method=%s path=%s route=%s action=%s', $method, $path, $event->route->getName() ?: '[unnamed]', $event->route->getActionName()));\n  $event->route->middleware(\\MasterCore\\E2E\\RequestLifecycleTraceMiddleware::class);\n });\n $events->listen(\\Illuminate\\Foundation\\Http\\Events\\RequestHandled::class, static function ($event) use ($path, $method): void {\n  if (!in_array($path, ['/login', '/api/v1/auth/user', '/api/v1/plugins/installed'], true)) return;\n  $location = $event->response->headers->get('Location');\n  $cookieNames = array_values(array_unique(array_filter(array_map(static fn ($cookie): string => $cookie->getName(), $event->response->headers->getCookies()), static fn (string $name): bool => $name === 'XSRF-TOKEN' || str_starts_with($name, 'mc-qa-'))));\n  error_log(sprintf('E2E_TRACE stage=response method=%s path=%s status=%d location_path=%s set_cookie_names=%s', $method, $path, $event->response->getStatusCode(), is_string($location) ? (parse_url($location, PHP_URL_PATH) ?: '/') : '[none]', implode(',', $cookieNames) ?: '[none]'));\n });\n \\Illuminate\\Support\\Facades\\DB::listen(static function ($query) use ($path, $method): void {\n  $requestPath = '/'.ltrim((string) app('request')->path(), '/');\n  if (!in_array($requestPath, ['/login', '/api/v1/auth/user', '/api/v1/plugins/installed'], true)) return;\n  $sqlTemplate = $method === 'POST' && $path === '/login' ? substr($query->sql, 0, 300) : '[omitted]';
  error_log(sprintf('E2E_TRACE stage=db.query path=%s connection=%s duration_ms=%.2f sql_sha256=%s sql_template=%s', $requestPath, $query->connectionName, $query->time, hash('sha256', $query->sql), $sqlTemplate));\n });\n});\n$app->handleRequest(\\Illuminate\\Http\\Request::capture());\n`);

const env = {
    ...process.env,
    // Browser acceptance uses the approved local Core bootstrap exception.
    // The Provider Guard accepts only a genuine verifier-issued development result.
    APP_ENV: 'local',
    MASTER_CORE_RELEASE_VERIFICATION_MODE: 'development',
    APP_DEBUG: 'true',
    APP_URL: baseUrl,
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_CONFIG_CACHE: `${relativeCacheDir}/config.php`,
    APP_ROUTES_CACHE: `${relativeCacheDir}/routes.php`,
    APP_SERVICES_CACHE: `${relativeCacheDir}/services.php`,
    // Stage 17.2 requires Laravel's package manifest cache to stay at bootstrap/cache/packages.php.
    APP_PACKAGES_CACHE: 'bootstrap/cache/packages.php',
    APP_EVENTS_CACHE: `${relativeCacheDir}/events.php`,
    // Keep storage-backed browser fixtures inside this run's disposable directory.
    LARAVEL_STORAGE_PATH: join(isolatedRoot, 'storage'),
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: dbPath,
    DB_URL: '',
    // Runtime's named connection is intentionally isolated and cannot reach XAMPP.
    DB_HOST: '127.0.0.1',
    DB_PORT: '1',
    DB_USERNAME: 'e2e-disabled',
    DB_PASSWORD: '',
    DB_FOREIGN_KEYS: 'true',
    SESSION_DRIVER: 'cookie',
    SESSION_COOKIE: `mc-qa-${id}`,
    CACHE_STORE: 'array',
    MAIL_MAILER: 'array',
    QUEUE_CONNECTION: 'sync',
    LOG_CHANNEL: 'stderr',
    VIEW_COMPILED_PATH: viewDir,
    BCRYPT_ROUNDS: '4',
    PLAYWRIGHT_ADMIN_EMAIL: adminEmail,
    PLAYWRIGHT_ADMIN_PASSWORD: adminPassword,
    PLAYWRIGHT_VIEWER_EMAIL: viewerEmail,
    PLAYWRIGHT_VIEWER_PASSWORD: viewerPassword,
    PLAYWRIGHT_PLUGIN_ADMIN_EMAIL: pluginAdminEmail,
    PLAYWRIGHT_PLUGIN_ADMIN_PASSWORD: pluginAdminPassword,
    PLAYWRIGHT_UNRELATED_EMAIL: unrelatedEmail,
    PLAYWRIGHT_UNRELATED_PASSWORD: unrelatedPassword,
    E2E_BASE_URL: baseUrl,
    E2E_ARTIFACT_DIR: artifacts,
    PLAYWRIGHT_OUTPUT_DIR: join(artifacts, 'test-results'),
    PLAYWRIGHT_HTML_OUTPUT_DIR: join(artifacts, 'playwright-report'),
    E2E_DATABASE_PATH: dbPath,
    E2E_DATABASE_BASELINE_PATH: baselineDbPath,
    E2E_ISOLATED_ROOT: isolatedRoot,
    E2E_MIGRATION_FREE: migrationFreeMode ? '1' : '0',
    E2E_RESET_TOKEN: resetToken,
};

let server;
let resetServer;
try {
    await assertIsolatedDatabase({ isolatedRoot, dbPath, cacheDir, env });
    process.stdout.write(`Test environment: DB_CONNECTION=sqlite DB_PORT=${env.DB_PORT}; SESSION_DRIVER=${env.SESSION_DRIVER}; CACHE_STORE=${env.CACHE_STORE}; isolated storage=${env.LARAVEL_STORAGE_PATH}\n`);
    await run(php, [...phpArguments, 'tests/e2e/report-runtime-source-identity.php'], { env, cwd: root });
    if (migrationFreeMode) {
        process.stdout.write(`Migration-free mode: copying schema from retained isolated test baseline ${schemaSnapshotPath}; Artisan migrations are disabled.\n`);
        await run(php, [...phpArguments, 'tests/e2e/reset-isolated-sqlite-fixtures.php'], { env, cwd: root });
    } else {
        process.stdout.write(`Database migration target: isolated SQLite file ${dbPath}\n`);
        await run(php, [...phpArguments, 'artisan', 'migrate', '--force', '--no-interaction'], { env, cwd: root });
    }
    await run(php, [...phpArguments, 'tests/e2e/prepare-database.php'], { env, cwd: root });
    // Keep a pristine, fully migrated fixture so each sequential browser test starts clean.
    await copyFile(dbPath, baselineDbPath);
    resetServer = createHttpServer((request, response) => {
        if (request.method !== 'POST' || request.url !== '/reset' || request.headers['x-e2e-reset-token'] !== resetToken) {
            response.writeHead(404).end();
            return;
        }
        void resetIsolatedTestDatabase().then(
            () => response.writeHead(204).end(),
            (error) => {
                process.stderr.write(`Per-test isolated database reset failed: ${error.message}\n`);
                response.writeHead(500).end();
            },
        );
    });
    await new Promise((resolveListen, rejectListen) => {
        resetServer.once('error', rejectListen);
        resetServer.listen(0, '127.0.0.1', resolveListen);
    });
    const resetAddress = resetServer.address();
    if (!resetAddress || typeof resetAddress === 'string') throw new Error('Could not reserve the local browser-test reset endpoint.');
    env.E2E_RESET_URL = `http://127.0.0.1:${resetAddress.port}/reset`;
    server = startPhpServer();
    await waitForServer(baseUrl, server);
    const args = [join(root, 'node_modules', '@playwright', 'test', 'cli.js'), 'test'];
    if (process.argv.includes('--headed')) env.PLAYWRIGHT_HEADED = '1';
    const grepIndex = process.argv.indexOf('--grep');
    if (grepIndex >= 0 && process.argv[grepIndex + 1]) args.push('--grep', process.argv[grepIndex + 1]);
    const code = await run(process.execPath, args, { env, cwd: root });
    process.stdout.write(`\nPlaywright artifacts: ${artifacts}\nHTML report: ${join(artifacts, 'playwright-report', 'index.html')}\nIsolated SQLite DB retained at: ${dbPath}\nPristine test database retained at: ${baselineDbPath}\n`);
    process.exitCode = code;
} catch (error) {
    process.stderr.write(`${error.message}\nScreenshots/artifacts: ${artifacts}\nHTML report: ${join(artifacts, 'playwright-report', 'index.html')}\nIsolated SQLite DB retained at: ${dbPath}\nPristine test database retained at: ${baselineDbPath}\n`);
    process.exitCode = 1;
} finally {
    await stopPhpServer(server);
    if (resetServer?.listening) await new Promise((resolveClose) => resetServer.close(resolveClose));
}

async function resetIsolatedTestDatabase() {
    await stopPhpServer(server);
    await copyFile(baselineDbPath, dbPath);
    server = startPhpServer();
    await waitForServer(baseUrl, server);
}

function startPhpServer() {
    const child = spawn(php, [...phpArguments, '-S', `127.0.0.1:${port}`, '-t', join(root, 'public'), routerPath], { cwd: root, env, stdio: ['ignore', 'pipe', 'pipe'], windowsHide: true });
    process.stdout.write(`Isolated PHP server PID: ${child.pid ?? 'unavailable'}; address: 127.0.0.1:${port}\n`);
    child.stdout.on('data', (chunk) => writeServerDiagnostics(process.stdout, chunk, env));
    child.stderr.on('data', (chunk) => writeServerDiagnostics(process.stderr, chunk, env));
    return child;
}

function stopPhpServer(child) {
    if (!child) return Promise.resolve();
    if (child.exitCode !== null) {
        process.stdout.write(`Isolated PHP server PID ${child.pid ?? 'unavailable'} already exited (code=${child.exitCode}, signal=${child.signalCode ?? 'none'}).\n`);
        return Promise.resolve();
    }
    return new Promise((resolveExit) => {
        child.once('exit', (code, signal) => {
            process.stdout.write(`Isolated PHP server PID ${child.pid ?? 'unavailable'} stopped (code=${code ?? 'none'}, signal=${signal ?? 'none'}).\n`);
            resolveExit();
        });
        child.kill();
    });
}

function run(command, args, options) {
    if (migrationFreeMode && args.includes('migrate')) {
        return Promise.reject(new Error('Migration-free acceptance interlock refused a migration command.'));
    }
    return new Promise((resolveRun, rejectRun) => {
        const child = spawn(command, args, { ...options, stdio: 'inherit', windowsHide: true, shell: process.platform === 'win32' && command.endsWith('.cmd') });
        child.once('error', rejectRun);
        child.once('exit', (code) => code === 0 ? resolveRun(0) : rejectRun(new Error(`${command} exited with code ${code ?? 'unknown'}.`)));
    });
}

async function assertIsolatedDatabase({ isolatedRoot: isolatedDirectory, dbPath: databasePath, cacheDir: configCacheDirectory, env: childEnv }) {
    const isolatedPath = resolve(isolatedDirectory);
    const isInside = (candidate, parent) => {
        const candidateRelative = relative(resolve(parent), resolve(candidate));
        return candidateRelative !== ''
            && candidateRelative !== '..'
            && !candidateRelative.startsWith(`..${sep}`)
            && !isAbsolute(candidateRelative);
    };

    if (childEnv.DB_CONNECTION !== 'sqlite' || childEnv.DB_URL !== '') {
        throw new Error('Browser tests refused to start: test connection must be SQLite and DB_URL must be empty.');
    }
    if (resolve(childEnv.DB_DATABASE) !== resolve(databasePath) || !isInside(databasePath, isolatedPath)) {
        throw new Error('Browser tests refused to start: database file is outside the unique isolated temporary directory.');
    }

    const databaseStat = await lstat(databasePath);
    if (!databaseStat.isFile() || databaseStat.isSymbolicLink()) {
        throw new Error('Browser tests refused to start: isolated SQLite target is not a regular file.');
    }

    if (resolve(root, childEnv.APP_PACKAGES_CACHE) !== resolve(root, 'bootstrap/cache/packages.php')) {
        throw new Error('Browser tests refused to start: APP_PACKAGES_CACHE must use the Stage 17.2 canonical package manifest path.');
    }
    for (const cacheKey of ['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_SERVICES_CACHE', 'APP_EVENTS_CACHE']) {
        if (!isInside(join(root, childEnv[cacheKey]), configCacheDirectory)) {
            throw new Error(`Browser tests refused to start: ${cacheKey} is outside this run's unique cache directory.`);
        }
    }
    for (const cacheKey of ['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_SERVICES_CACHE', 'APP_EVENTS_CACHE']) {
        try {
            await access(childEnv[cacheKey]);
            throw new Error('Browser tests refused to start: isolated framework cache output already exists.');
        } catch (error) {
            if (error?.code !== 'ENOENT') throw error;
        }
    }
}

function getFreePort() {
    return new Promise((resolvePort, rejectPort) => {
        const listener = createTcpServer();
        listener.once('error', rejectPort);
        listener.listen(0, '127.0.0.1', () => {
            const address = listener.address();
            if (!address || typeof address === 'string') {
                listener.close();
                rejectPort(new Error('Could not reserve an ephemeral local TCP port for the isolated test server.'));
                return;
            }
            listener.close(() => resolvePort(address.port));
        });
    });
}

async function waitForServer(url, child) {
    const deadline = Date.now() + 30_000;
    while (Date.now() < deadline) {
        if (child.exitCode !== null) throw new Error('Isolated Laravel HTTP server exited before becoming ready.');
        const startedAt = Date.now();
        try {
            const response = await fetch(`${url}/login`);
            const body = await response.text();
            if (response.ok && body.includes('id="master-core-auth"')) {
                process.stdout.write(`Readiness probe: GET /login -> ${response.status} in ${Date.now() - startedAt}ms\n`);
                return;
            }
        } catch {}
        await new Promise((resolveDelay) => setTimeout(resolveDelay, 250));
    }
    throw new Error('Isolated Laravel HTTP server did not become ready within 30 seconds.');
}

function sanitize(value, currentEnv) {
    return value
        .replaceAll(currentEnv.PLAYWRIGHT_ADMIN_PASSWORD, '[REDACTED]')
        .replaceAll(currentEnv.PLAYWRIGHT_VIEWER_PASSWORD, '[REDACTED]')
        .replaceAll(currentEnv.PLAYWRIGHT_PLUGIN_ADMIN_PASSWORD, '[REDACTED]')
        .replaceAll(currentEnv.PLAYWRIGHT_UNRELATED_PASSWORD, '[REDACTED]')
        .replaceAll(currentEnv.PLAYWRIGHT_ADMIN_EMAIL, '[QA ADMIN]')
        .replaceAll(currentEnv.PLAYWRIGHT_VIEWER_EMAIL, '[QA VIEWER]')
        .replaceAll(currentEnv.PLAYWRIGHT_PLUGIN_ADMIN_EMAIL, '[QA PLUGIN ADMIN]')
        .replaceAll(currentEnv.PLAYWRIGHT_UNRELATED_EMAIL, '[QA UNRELATED USER]');
}

function writeServerDiagnostics(output, chunk, currentEnv) {
    for (const line of chunk.toString().split(/\r?\n/)) {
        if (/Development Server|PHP (?:Fatal|Parse|Warning)|testing\.(?:ERROR|CRITICAL)|E2E_(?:BEGIN|TRACE|HTTP) /i.test(line)) {
            output.write(`[e2e-server] ${sanitize(line, currentEnv)}\n`);
        }
    }
}
