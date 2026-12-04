import { spawnSync } from 'node:child_process';
import { lstat, readFile, readdir, stat, writeFile } from 'node:fs/promises';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const registry = 'https://registry.npmjs.org/';
const scope = '@itassistance-bd/';
const expectedAccount = 'itassistancebd';
const dryRun = process.argv.slice(2).includes('--dry-run');
if (process.argv.slice(2).some((arg) => arg !== '--dry-run')) throw new Error('Usage: publish-npm-batch.mjs [--dry-run].');
const rootManifest = JSON.parse(await readFile(join(root, 'package.json'), 'utf8'));
const packages = new Map();
const packageResults = [];
const reportPath = join(tmpdir(), `master-core-npm-batch-${Date.now()}.json`);
let report = {
    status: 'FAIL',
    commit: git(['rev-parse', 'HEAD']).stdout.trim(),
    registry,
    account: null,
    organization_role: null,
    version: null,
    dependency_order: [],
    packages: packageResults,
    report_path: reportPath,
};

try {
    const workspaces = rootManifest.workspaces ?? [];
    if (workspaces.length !== 10) throw new Error(`Expected ten npm workspaces; found ${workspaces.length}.`);
    for (const directory of workspaces) {
        const packageRoot = resolve(root, directory);
        const manifest = JSON.parse(await readFile(join(packageRoot, 'package.json'), 'utf8'));
        if (packages.has(manifest.name)) throw new Error(`Duplicate npm workspace package: ${manifest.name}.`);
        packages.set(manifest.name, { directory, packageRoot, manifest, archive: null, registry: null });
    }

    const versions = new Set([...packages.values()].map(({ manifest }) => manifest.version));
    if (versions.size !== 1) throw new Error('Workspace versions differ; no package will be published.');
    const version = [...versions][0];
    report.version = version;

    for (const [name, item] of packages) validateManifest(name, item);
    const order = topologicalOrder(packages);
    report.dependency_order = order;
    console.log(`Batch preflight: ${packages.size} packages at ${version}; order: ${order.join(' -> ')}`);

    const identityCheck = npm(['run', 'check:package-identities']);
    if (identityCheck.status !== 0) throw new Error('Package identity and lockfile validation failed.');

    const account = npm(['whoami', `--registry=${registry}`]);
    const username = account.stdout.trim().split(/\r?\n/).at(-1)?.trim();
    report.account = username;
    if (username !== expectedAccount) throw new Error(`Authenticated npm account is '${username || 'unknown'}', expected '${expectedAccount}'.`);

    const orgResult = npm(['org', 'ls', 'itassistance-bd', '--json', `--registry=${registry}`]);
    const orgInfo = JSON.parse(orgResult.stdout);
    const role = orgInfo[expectedAccount];
    report.organization_role = role ?? null;
    if (role !== 'owner' && role !== 'admin') throw new Error('Authenticated account is not listed as an owner or admin of itassistance-bd.');

    const registryCache = new Map();
    for (const name of packages.keys()) {
        const metadata = await registryPackage(name);
        const exactVersion = await registryVersion(name, packages.get(name).manifest.version);
        registryCache.set(name, exactVersion
            ? { ...metadata, versions: { ...metadata?.versions, [packages.get(name).manifest.version]: exactVersion } }
            : metadata);
    }
    for (const [name, { manifest }] of packages) {
        for (const [dependency, range] of Object.entries({
            ...manifest.dependencies,
            ...manifest.optionalDependencies,
            ...manifest.peerDependencies,
        })) {
            if (packages.has(dependency)) {
                if (!satisfiesCaret(report.version, range)) throw new Error(`${name} requires internal ${dependency}@${range}, incompatible with batch version ${report.version}.`);
                continue;
            }
            if (!registryCache.has(dependency)) registryCache.set(dependency, await registryPackage(dependency));
            const metadata = registryCache.get(dependency);
            if (!metadata || !Object.keys(metadata.versions ?? {}).some((candidate) => satisfies(candidate, range))) {
                throw new Error(`${name} requires ${dependency}@${range}; no compatible public registry version was found.`);
            }
        }
    }

    const needsBuild = await outputsNeedBuild(packages);
    if (needsBuild) {
        console.log('Package build outputs are missing or stale; running the package builder once.');
        const build = spawnSync(process.execPath, [join(root, 'scripts', 'build-core-packages.mjs'), ...order], {
            cwd: root,
            stdio: 'inherit',
            windowsHide: true,
        });
        if (build.error || build.status !== 0) throw new Error(`Package build failed (exit ${build.status ?? 'unknown'}); no package was published.`);
    } else {
        console.log('Package build outputs are present and newer than their sources; reusing them.');
    }

    for (const name of order) {
        const item = packages.get(name);
        item.archive = await inspectArchive(name, item);
        item.registry = registryCache.get(name);
        const published = item.registry?.versions?.[item.manifest.version];
        if (published && published.dist?.integrity !== item.archive.integrity) {
            item.preflightConflict = true;
        }
        packageResults.push({
            name,
            version: item.manifest.version,
            registry_version: published ? item.manifest.version : null,
            archive_files: item.archive.fileCount,
            integrity: item.archive.integrity,
            status: published ? (item.preflightConflict ? 'version_conflict' : 'already_published_candidate') : 'ready',
        });
    }

    console.log('All package manifests, exports, archives, dependencies, and versions passed preflight.');
    if (dryRun) {
        report.status = 'DRY_RUN';
        console.log('Dry run requested; no package was published.');
    } else {
        let authFailure = false;
        for (const name of order) {
        const item = packages.get(name);
        const entry = packageResults.find((result) => result.name === name);
        if (authFailure) {
            entry.status = 'skipped_authentication';
            continue;
        }
        const failedDependency = Object.keys(item.manifest.dependencies ?? {})
            .find((dependency) => packages.has(dependency)
                && !['published', 'already_published'].includes(packageResults.find((result) => result.name === dependency)?.status));
        if (failedDependency) {
            entry.status = 'skipped_dependency';
            entry.detail = `Required batch dependency ${failedDependency} was not verified.`;
            console.log(`SKIP ${name}: ${entry.detail}`);
            continue;
        }
        if (item.preflightConflict) {
            entry.status = 'version_conflict';
            entry.detail = 'The immutable registry version exists with different integrity; it will not be overwritten.';
            console.log(`BLOCK ${name}: ${entry.detail}`);
            continue;
        }
        const published = item.registry?.versions?.[item.manifest.version];
        if (published) {
            const verified = await verifyPublished(name, item.manifest.version, item.archive.integrity);
            entry.status = verified ? 'already_published' : 'version_conflict';
            if (!verified) entry.detail = 'Public metadata or tarball integrity did not match the approved archive.';
            console.log(`${verified ? 'PASS' : 'BLOCK'} ${name}@${item.manifest.version}: ${entry.status}.`);
            continue;
        }

        console.log(`PUBLISH ${name}@${item.manifest.version} (public, sequential).`);
        const publish = npm([
            'publish', '--ignore-scripts', '--access', 'public',
            `--registry=${registry}`,
        ], item.packageRoot, { interactive: true });
        if (publish.status !== 0) {
            const errorCode = /\b(EOTP|E401|E403|E404|ENEEDAUTH)\b/.exec(`${publish.stdout}\n${publish.stderr}`)?.[1] ?? `EXIT_${publish.status ?? 'UNKNOWN'}`;
            entry.status = errorCode === 'EOTP' || errorCode === 'E401' || errorCode === 'ENEEDAUTH' ? 'authentication_blocked' : 'publish_failed';
            entry.error_code = errorCode;
            entry.detail = redact(publish.stderr || publish.stdout || 'npm publish failed.');
            console.error(`FAIL ${name}@${item.manifest.version}: ${errorCode}.`);
            if (entry.status === 'authentication_blocked') authFailure = true;
            continue;
        }

        const verified = await verifyPublished(name, item.manifest.version, item.archive.integrity);
        if (!verified) {
            entry.status = 'published_unverified';
            entry.detail = 'Publish returned success, but public metadata/tarball integrity verification did not pass.';
            console.error(`FAIL ${name}@${item.manifest.version}: public verification failed; dependents will be skipped.`);
            continue;
        }
        entry.status = 'published';
        console.log(`PASS ${name}@${item.manifest.version}: public metadata, tarball, and integrity verified.`);
        }

        const incomplete = packageResults.some(({ status }) => !['published', 'already_published'].includes(status));
        report.status = incomplete ? 'PARTIAL' : 'PASS';
    }
} catch (error) {
    report.status = 'BLOCKED';
    report.error = redact(error.message);
    console.error(`BATCH BLOCKED: ${report.error}`);
}

await writeFile(reportPath, `${JSON.stringify(report, null, 2)}\n`, { flag: 'wx' });
console.log(`Batch status: ${report.status}. Report: ${reportPath}`);
if (!['PASS', 'DRY_RUN'].includes(report.status)) process.exitCode = 1;

function validateManifest(name, { directory, manifest }) {
    if (!name.startsWith(scope) || manifest.private !== false || manifest.license !== 'MIT') {
        throw new Error(`${name}: scope, public visibility, or MIT license metadata is invalid.`);
    }
    if (manifest.publishConfig?.access !== 'public' || manifest.publishConfig?.registry !== registry) {
        throw new Error(`${name}: publishConfig must specify public access and ${registry}.`);
    }
    if (manifest.repository?.url !== 'git+https://github.com/Itassistancebd/laravel-master-core.git'
        || manifest.repository?.directory !== directory) {
        throw new Error(`${name}: repository URL or workspace path is inconsistent.`);
    }
    if (!manifest.scripts?.build || !manifest.scripts?.prepack) throw new Error(`${name}: build/prepack scripts are missing.`);
    for (const [dependency, range] of Object.entries({
        ...manifest.dependencies,
        ...manifest.optionalDependencies,
        ...manifest.peerDependencies,
    })) {
        if (/^(?:workspace:|file:|link:)/.test(range)) throw new Error(`${name}: local dependency reference found for ${dependency}.`);
    }
}

function topologicalOrder(items) {
    const ordered = [];
    const visiting = new Set();
    const visited = new Set();
    const visit = (name) => {
        if (visited.has(name)) return;
        if (visiting.has(name)) throw new Error(`Workspace dependency cycle at ${name}.`);
        visiting.add(name);
        for (const dependency of Object.keys(items.get(name).manifest.dependencies ?? {})) {
            if (items.has(dependency)) visit(dependency);
        }
        visiting.delete(name);
        visited.add(name);
        ordered.push(name);
    };
    for (const name of items.keys()) visit(name);
    return ordered;
}

async function outputsNeedBuild(items) {
    for (const { packageRoot, manifest } of items.values()) {
        // Build-generated bundles get fresh timestamps. Declaration files may be
        // copied with their source timestamps, so they cannot indicate staleness.
        const expected = [manifest.exports?.['.']?.import,
            manifest.exports?.['./style.css']?.import, manifest.exports?.['./styles.css']?.import].filter(Boolean);
        let oldestOutput = Infinity;
        for (const output of expected) {
            try {
                const info = await stat(resolve(packageRoot, output));
                oldestOutput = Math.min(oldestOutput, info.mtimeMs);
            } catch {
                return true;
            }
        }
        const sourceRoot = resolve(packageRoot, manifest.name === `${scope}ui` ? 'src' : 'resources/js');
        const newestSource = await newestSourceTime(sourceRoot);
        if (newestSource > oldestOutput) return true;
    }
    return false;
}

async function newestSourceTime(directory) {
    let newest = 0;
    for (const entry of await readdir(directory, { withFileTypes: true })) {
        const path = join(directory, entry.name);
        if (entry.isDirectory()) newest = Math.max(newest, await newestSourceTime(path));
        else if (entry.isFile() && !/\.(?:test|spec)\./i.test(entry.name)) newest = Math.max(newest, (await stat(path)).mtimeMs);
    }
    return newest;
}

async function inspectArchive(name, { packageRoot, manifest }) {
    const result = npm(['pack', '--dry-run', '--json', '--ignore-scripts', `--registry=${registry}`], packageRoot);
    if (result.status !== 0) throw new Error(`${name}: npm pack dry-run failed.`);
    let artifact;
    try {
        artifact = JSON.parse(result.stdout)[0];
    } catch {
        throw new Error(`${name}: npm pack dry-run returned invalid JSON.`);
    }
    const files = new Set((artifact.files ?? []).map(({ path }) => path));
    for (const output of [manifest.exports?.['.']?.import, manifest.exports?.['.']?.types,
        manifest.exports?.['./style.css']?.import, manifest.exports?.['./styles.css']?.import].filter(Boolean)) {
        if (!files.has(output.replace(/^\.\//, ''))) throw new Error(`${name}: required export ${output} is missing from its archive.`);
    }
    if (!files.has('README.md')) throw new Error(`${name}: README.md is missing from its archive.`);
    for (const relativePath of files) {
        if (relativePath.split(/[\\/]/).includes('..') || /(?:^|[/\\])\.env(?:\..*)?$|(?:\.pem|\.p12|\.pfx|\.key|\.sqlite|\.db|\.log)$/i.test(relativePath)) {
            throw new Error(`${name}: forbidden path in archive: ${relativePath}.`);
        }
        if (/\.(?:test|spec)\.[^/\\]+$/i.test(relativePath)) throw new Error(`${name}: test-only file included: ${relativePath}.`);
        const file = resolve(packageRoot, relativePath);
        const info = await lstat(file);
        if (!info.isFile() || info.isSymbolicLink()) throw new Error(`${name}: non-regular package content refused: ${relativePath}.`);
        const bytes = await readFile(file);
        if (bytes.includes(0)) continue;
        const text = bytes.toString('utf8');
        if (hasSecret(text) || /[A-Z]:\\(?:Users\\[^\\\s"'<>]+|[^\\\s"'<>]+\\(?:xampp\d*|htdocs)\\)/i.test(text)) throw new Error(`${name}: possible secret or machine-specific path in ${relativePath}.`);
    }
    return { integrity: artifact.integrity, fileCount: files.size };
}

function hasSecret(text) {
    return /-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----|\b(?:gh[pousr]_[A-Za-z0-9_]{20,}|github_pat_[A-Za-z0-9_]{30,}|npm_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16})\b|(?i:api[_-]?key|client[_-]?secret|password|passwd|access[_-]?token|refresh[_-]?token)\s*[:=]\s*["']?(?!CHANGE_ME|YOUR_|<|\$\{)[A-Za-z0-9_./+=-]{24,}/.test(text);
}

async function registryPackage(name) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15_000);
    let response;
    try {
        response = await fetch(`${registry}${encodeURIComponent(name)}`, {
            headers: { accept: 'application/vnd.npm.install-v1+json' },
            signal: controller.signal,
        });
    } finally {
        clearTimeout(timeout);
    }
    if (response.status === 404) {
        await response.body?.cancel();
        return null;
    }
    if (!response.ok) {
        await response.body?.cancel();
        throw new Error(`Registry lookup for ${name} returned HTTP ${response.status}.`);
    }
    return response.json();
}

async function registryVersion(name, version) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15_000);
    let response;
    try {
        response = await fetch(`${registry}${encodeURIComponent(name)}/${encodeURIComponent(version)}`, {
            headers: { accept: 'application/json' },
            signal: controller.signal,
        });
    } finally {
        clearTimeout(timeout);
    }
    if (response.status === 404) {
        await response.body?.cancel();
        return null;
    }
    if (!response.ok) {
        await response.body?.cancel();
        throw new Error(`Registry lookup for ${name}@${version} returned HTTP ${response.status}.`);
    }
    return response.json();
}

async function verifyPublished(name, version, integrity) {
    const maxAttempts = 60;
    for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
        const metadata = await registryPackage(name);
        const record = metadata?.versions?.[version] ?? await registryVersion(name, version);
        if (record?.dist?.integrity === integrity && record.dist.tarball?.startsWith('https://')) {
            const response = await fetch(record.dist.tarball, { method: 'HEAD', signal: AbortSignal.timeout(15_000) });
            if (response.ok) return true;
        }
        if ((attempt + 1) % 6 === 0) console.log(`Waiting for public registry verification of ${name}@${version} (${attempt + 1}/${maxAttempts}).`);
        await new Promise((resolveDelay) => setTimeout(resolveDelay, 5_000));
    }
    return false;
}

function satisfies(candidate, range) {
    if (!range.startsWith('^')) throw new Error(`Unsupported dependency range '${range}'; refusing to guess.`);
    return satisfiesCaret(candidate, range);
}

function satisfiesCaret(candidate, range) {
    const baseMatch = /^\^(\d+)\.(\d+)\.(\d+)$/.exec(range);
    const candidateMatch = /^(\d+)\.(\d+)\.(\d+)$/.exec(candidate);
    if (!baseMatch || !candidateMatch) return false;
    const base = baseMatch.slice(1).map(Number);
    const current = candidateMatch.slice(1).map(Number);
    if (base[0] === 0 && base[1] === 0) return current[0] === 0 && current[1] === 0 && current[2] === base[2];
    if (current[0] !== base[0]) return false;
    if (base[0] === 0 && current[1] !== base[1]) return false;
    for (let index = 0; index < 3; index += 1) {
        if (current[index] !== base[index]) return current[index] > base[index];
    }
    return true;
}

function npm(args, cwd = root, { interactive = false } = {}) {
    const command = process.platform === 'win32' ? (process.env.ComSpec ?? 'cmd.exe') : 'npm';
    if (process.platform === 'win32' && args.some((arg) => !/^[A-Za-z0-9_.!/@:+^=-]+$/.test(arg))) {
        throw new Error(`Unsupported character in npm argument '${args[0]}'; refusing shell invocation.`);
    }
    const commandArgs = process.platform === 'win32' ? ['/d', '/s', '/c', `npm.cmd ${args.join(' ')}`] : args;
    const result = spawnSync(command, commandArgs, {
        cwd,
        encoding: 'utf8',
        stdio: interactive ? 'inherit' : ['ignore', 'pipe', 'pipe'],
        windowsHide: true,
    });
    if (result.error) throw new Error(`npm ${args[0]} could not start: ${result.error.message}`);
    return { status: result.status, stdout: result.stdout ?? '', stderr: result.stderr ?? '' };
}

function git(args) {
    const result = spawnSync('git', args, { cwd: root, encoding: 'utf8', windowsHide: true });
    if (result.error || result.status !== 0) throw new Error('Git preflight failed.');
    return result;
}

function redact(text) {
    return String(text)
        .replace(/https:\/\/www\.npmjs\.com\/auth\/cli\/[^\s]+/gi, '[npm authentication URL redacted]')
        .replace(/https:\/\/registry\.npmjs\.org\/-\/v1\/done\?authId=[^\s]+/gi, '[npm authentication callback redacted]')
        .replace(/\b(?:npm_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9]{30,}|gh[pousr]_[A-Za-z0-9_]{20,})\b/g, '[credential redacted]')
        .slice(0, 800);
}
