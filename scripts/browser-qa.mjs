import { spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { existsSync, lstatSync, mkdirSync, readFileSync, realpathSync, unlinkSync, writeFileSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = realpathSync(fileURLToPath(new URL('../', import.meta.url)))
const state = join(root, 'tmp', 'browser-qa')
const publicPath = join(root, 'public')
const fixture = join(root, 'tests', 'Fixtures', 'browser_qa.php')
const credentialsPath = join(state, 'credentials.json')
const database = join(state, 'airmius.sqlite')
const ready = join(state, 'ready')
const lock = join(state, 'setup.lock')
const address = '127.0.0.1:43211'
const mode = process.argv[2] ?? 'serve'
const fixtureArgs = process.argv.slice(3)

if (!['setup', 'serve', 'migrate', 'seed-learning', 'seed-chat', 'seed-chat-request', 'seed-team-role', 'seed-pdf-qa-family', 'seed-pdf-qa-moderation', 'seed-pdf-qa-billing', 'verification-link'].includes(mode)
    || fixtureArgs.length !== (mode === 'verification-link' ? 1 : 0)) {
    throw new Error('Usage: node scripts/browser-qa.mjs [setup|serve|migrate|seed-learning|seed-chat|seed-chat-request|seed-team-role|seed-pdf-qa-family|seed-pdf-qa-moderation|seed-pdf-qa-billing|verification-link email]')
}

for (const directory of [
    join(root, 'tmp'), state, join(state, 'bootstrap'), join(state, 'storage'),
    join(state, 'storage', 'framework', 'views'), join(state, 'storage', 'framework', 'sessions'),
]) {
    mkdirSync(directory, { recursive: true })
    if (relative(directory, realpathSync(directory)) !== '') {
        throw new Error('Browser QA directories must be inside the checkout without redirects.')
    }
}
for (const file of [database, credentialsPath, ready]) {
    if (existsSync(file) && !lstatSync(file).isFile()) throw new Error('Unexpected browser QA file: ' + file)
}

// Give PHP the Windows process essentials without inheriting application or provider settings.
const env = Object.fromEntries(Object.entries(process.env)
    .filter(([name]) => /^(path|systemroot|windir|systemdrive|comspec|pathext|temp|tmp|tmpdir|home|userprofile)$/i.test(name)))
const phpProbe = spawnSync('php', ['-n', '-r', 'echo PHP_BINARY;'], { env, encoding: 'utf8' })
if (phpProbe.status !== 0 || !phpProbe.stdout.trim()) {
    throw new Error('PHP CLI must be available on PATH.')
}
const php = phpProbe.stdout.trim()
const phpOptions = process.platform === 'win32' ? [
    '-n', '-d', 'extension_dir=' + join(dirname(php), 'ext'),
    ...['mbstring', 'pdo_sqlite', 'fileinfo', 'openssl'].flatMap(extension => ['-d', 'extension=' + extension]),
] : []

function phpEnvironment() {
    const credentials = JSON.parse(readFileSync(credentialsPath, 'utf8'))
    return {
        ...env,
        AIRMIUS_BROWSER_QA_DIR: state,
        AIRMIUS_BROWSER_QA_PASSWORD: credentials.password,
        APP_ENV: 'browser-qa',
        APP_KEY: credentials.appKey,
        APP_DEBUG: 'false',
        APP_URL: 'http://' + address,
        APP_CONFIG_CACHE: 'tmp/browser-qa/bootstrap/config.php',
        APP_EVENTS_CACHE: 'tmp/browser-qa/bootstrap/events.php',
        APP_ROUTES_CACHE: 'tmp/browser-qa/bootstrap/routes.php',
        APP_PACKAGES_CACHE: 'tmp/browser-qa/bootstrap/packages.php',
        APP_SERVICES_CACHE: 'tmp/browser-qa/bootstrap/services.php',
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_SQLITE_BUSY_TIMEOUT: '5000',
        CACHE_STORE: 'array',
        SESSION_DRIVER: 'file',
        SESSION_COOKIE: 'airmius_browser_qa_session',
        QUEUE_CONNECTION: 'sync',
        MAIL_MAILER: 'array',
        FILESYSTEM_DISK: 'local',
        UPLOAD_DISK: 'public',
        PRIVATE_UPLOAD_DISK: 'local',
        AIRMIUS_AI_ENABLED: 'false',
    }
}

if (!existsSync(ready)) {
    writeFileSync(lock, '', { flag: 'wx' })
    try {
        if (!existsSync(credentialsPath)) {
            writeFileSync(credentialsPath, JSON.stringify({
                appKey: 'base64:' + randomBytes(32).toString('base64'),
                password: randomBytes(24).toString('base64url'),
            }, null, 2), { flag: 'wx', mode: 0o600 })
        }
        if (!existsSync(database)) writeFileSync(database, '', { flag: 'wx' })
        const setup = spawnSync(php, [...phpOptions, fixture, 'setup'], {
            cwd: root, env: phpEnvironment(), stdio: 'inherit',
        })
        if (setup.status !== 0 || !existsSync(ready)) throw new Error('Browser QA setup failed. See PHP output.')
    } finally {
        unlinkSync(lock)
    }
}
if (!existsSync(database) || !existsSync(credentialsPath)) {
    throw new Error('The prepared browser QA database or credentials file is missing.')
}
console.log('Browser QA SQLite: ' + relative(root, database))
console.log('Local fixture credentials: ' + relative(root, credentialsPath))

if (mode === 'migrate' || mode.startsWith('seed-') || mode === 'verification-link') {
    const seed = spawnSync(php, [...phpOptions, fixture, mode, ...fixtureArgs], {
        cwd: root, env: phpEnvironment(), stdio: 'inherit',
    })
    if (seed.status !== 0) throw new Error('Browser QA fixture command failed.')
}

if (mode === 'serve') {
    console.log('Browser QA: http://' + address)
    const server = spawn(php, [...phpOptions, '-S', address, '-t', publicPath, fixture], {
        cwd: publicPath, env: phpEnvironment(), stdio: 'inherit', windowsHide: true,
    })
    process.on('SIGINT', () => server.kill())
    process.on('SIGTERM', () => server.kill())
    server.on('exit', code => { process.exitCode = code ?? 0 })
}
