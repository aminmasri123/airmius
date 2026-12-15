import { spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { existsSync, lstatSync, mkdirSync, readFileSync, realpathSync, unlinkSync, writeFileSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = realpathSync(fileURLToPath(new URL('../', import.meta.url)))
const shop = process.argv[2] === '--shop'
const invoices = process.argv[2] === '--invoices'
const mailLists = process.argv[2] === '--mail-lists'
const roleLists = process.argv[2] === '--role-lists'
const supportLists = process.argv[2] === '--support-lists'
const social = process.argv[2] === '--social'
const catalog = process.argv[2] === '--commerce-catalog'
const commerceReports = catalog || process.argv[2] === '--commerce-reports'
const contacts = process.argv[2] === '--chat-contacts'
const keys = process.argv[2] === '--club-keys'
const market = process.argv[2] === '--market'
const isolated = commerceReports || contacts || keys || market || social || shop || invoices || mailLists || roleLists || supportLists
const stateName = catalog ? 'browser-qa-commerce-catalog' : commerceReports ? 'browser-qa-commerce-reports' : contacts ? 'browser-qa-chat-contacts' : keys ? 'browser-qa-club-keys' : market ? 'browser-qa-market' : social ? 'browser-qa-social' : shop ? 'browser-qa-shop' : invoices ? 'browser-qa-invoices' : mailLists ? 'browser-qa-mail-lists' : roleLists ? 'browser-qa-role-lists' : supportLists ? 'browser-qa-support-lists' : 'browser-qa'
const state = join(root, 'tmp', stateName)
const publicPath = join(isolated ? state : root, 'public')
const fixture = join(root, 'tests', 'Fixtures', 'browser_qa.php')
const credentialsPath = join(state, 'credentials.json')
const database = join(state, 'airmius.sqlite')
const ready = join(state, 'ready')
const lock = join(state, 'setup.lock')
const address = '127.0.0.1:' + (catalog ? 45247 : commerceReports ? 45246 : contacts ? 45245 : keys ? 45243 : shop ? 44907 : invoices ? 44938 : mailLists ? 45183 : roleLists ? 45184 : supportLists ? 45185 : market ? 45194 : social ? 45193 : 43211)
const [mode = 'serve', ...fixtureArgs] = process.argv.slice(isolated ? 3 : 2)

if (commerceReports && !['setup', 'serve', 'seed-market-reports'].includes(mode)) throw new Error('Unsupported commerce report QA mode.')
if (contacts && !['setup', 'serve', 'seed-chat'].includes(mode)) throw new Error('Unsupported chat QA mode.')
if (keys && !['setup', 'serve', 'seed-workspace', 'seed-market-reports', 'seed-members', 'seed-club-lifecycle'].includes(mode)) throw new Error('Unsupported club QA mode.')
if (market && !['setup', 'serve', 'seed-market'].includes(mode)) throw new Error('Unsupported market QA mode.')
if (social && !['setup', 'serve'].includes(mode)) throw new Error('Social QA only supports setup and serve.')
if (invoices && !['setup', 'serve', 'seed-plans'].includes(mode)) {
    throw new Error('Invoice QA only supports setup, serve and seed-plans.')
}
const supportModes = ['seed-support-lists', 'seed-revoke-support-lists', 'seed-support-clubs', 'seed-revoke-support-clubs']
if (supportLists && !['setup', 'serve', ...supportModes].includes(mode)) {
    throw new Error('Support list QA only supports setup, serve and its own fixtures.')
}
const roleModes = ['seed-role-lists', 'seed-revoke-role-lists', 'seed-role-catalog']
if (roleLists && !['setup', 'serve', ...roleModes].includes(mode)) {
    throw new Error('Role list QA only supports setup, serve and its own fixtures.')
}
const mailModes = ['seed-mail-lists', 'seed-revoke-mail-lists']
if (mailLists && !['setup', 'serve', ...mailModes].includes(mode)) {
    throw new Error('Mail list QA only supports setup, serve and its own fixtures.')
}
if (shop && !['setup', 'serve', 'seed-shop', 'confirm-shop'].includes(mode)) {
    throw new Error('Shop QA only supports setup, serve, seed-shop and confirm-shop.')
}

if (![...(supportLists ? supportModes : []), ...(roleLists ? roleModes : []), ...(mailLists ? mailModes : []), ...(shop ? ['seed-shop', 'confirm-shop'] : []), 'setup', 'serve', 'migrate', 'seed-learning', 'seed-learning-paid', 'seed-sponsor', 'seed-routes', 'seed-public', 'seed-market', 'seed-market-reports', 'seed-identity', 'seed-org', 'seed-sepa', 'seed-editorial', 'seed-isolation', 'seed-parent-path', 'seed-account-erasure', 'seed-retention', 'seed-club-lifecycle', 'process-club-exit', 'seed-guest-journeys', 'seed-usability', 'seed-operations', 'seed-admin', 'seed-admin-assignments', 'seed-plans', 'seed-funds', 'seed-learning-studio', 'seed-learning-quality', 'seed-learning-unlock', 'seed-readability', 'confirm-learning', 'seed-motivation', 'finish-challenge', 'replay-training', 'seed-trainer-cockpit', 'seed-ai-training', 'seed-chat', 'seed-chat-request', 'seed-team-role', 'seed-team-debt', 'seed-workspace', 'seed-members', 'seed-teams', 'seed-member-records', 'seed-newsletter', 'seed-support', 'seed-search', 'seed-pdf-qa-family', 'seed-pdf-qa-moderation', 'seed-pdf-qa-billing', 'verification-link'].includes(mode)
    || fixtureArgs.length !== ((mode === 'seed-market' && fixtureArgs[0] === 'bulk-pages') || (['seed-market-reports', 'seed-admin-assignments'].includes(mode) && /^[a-f0-9]{10}$/.test(fixtureArgs[0])) ? 1 : ['seed-revoke-support-lists', 'seed-revoke-support-clubs', 'seed-revoke-role-lists', 'seed-revoke-mail-lists', 'confirm-shop', 'verification-link', 'confirm-learning', 'finish-challenge', 'replay-training', 'process-club-exit'].includes(mode) ? 1 : 0)) {
    throw new Error('Usage: node scripts/browser-qa.mjs --shop [setup|serve|seed-shop|confirm-shop orderId] or node scripts/browser-qa.mjs [setup|serve|migrate|seed-learning|seed-learning-paid|seed-sponsor|seed-routes|seed-public|seed-market|seed-identity|seed-org|seed-sepa|seed-editorial|seed-isolation|seed-parent-path|seed-account-erasure|seed-retention|seed-club-lifecycle|process-club-exit key|seed-guest-journeys|seed-usability|seed-operations|seed-admin|seed-admin-assignments [key]|seed-plans|seed-funds|seed-learning-studio|seed-learning-quality|seed-learning-unlock|seed-readability|confirm-learning orderId|seed-motivation|finish-challenge key|replay-training key|seed-trainer-cockpit|seed-ai-training|seed-chat|seed-chat-request|seed-team-role|seed-team-debt|seed-workspace|seed-members|seed-teams|seed-member-records|seed-newsletter|seed-support|seed-search|seed-pdf-qa-family|seed-pdf-qa-moderation|seed-pdf-qa-billing|verification-link email]')
}

for (const directory of [
    join(root, 'tmp'), state, ...(isolated ? [publicPath] : []), join(state, 'bootstrap'), join(state, 'storage'),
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
    // Multiple open chats poll the same local PHP server. Avoid recompiling Laravel on every request.
    ...(mode === 'serve' && existsSync(join(dirname(php), 'ext', 'php_opcache.dll'))
        ? ['-d', 'zend_extension=opcache', '-d', 'opcache.enable_cli=1', '-d', 'opcache.revalidate_freq=0'] : []),
    ...(existsSync(join(dirname(php), 'ext', 'php_gd.dll')) ? ['-d', 'extension=gd'] : []),
    ...['mbstring', 'pdo_sqlite', 'fileinfo', 'openssl', 'zip'].flatMap(extension => ['-d', 'extension=' + extension]),
] : []

function phpEnvironment() {
    const credentials = JSON.parse(readFileSync(credentialsPath, 'utf8'))
    return {
        ...env,
        AIRMIUS_BROWSER_QA_DIR: state,
        AIRMIUS_BROWSER_QA_SUITE: catalog ? 'commerce-catalog' : commerceReports ? 'commerce-reports' : contacts ? 'chat-contacts' : keys ? 'club-keys' : market ? 'market' : social ? 'social' : invoices ? 'invoices' : mailLists ? 'mail-lists' : roleLists ? 'role-lists' : supportLists ? 'support-lists' : '',
        AIRMIUS_BROWSER_QA_SHOP: shop ? '1' : '0',
        AIRMIUS_BROWSER_QA_PASSWORD: credentials.password,
        APP_ENV: 'browser-qa',
        APP_KEY: credentials.appKey,
        APP_DEBUG: 'false',
        APP_URL: 'http://' + address,
        APP_CONFIG_CACHE: `tmp/${stateName}/bootstrap/config.php`,
        APP_EVENTS_CACHE: `tmp/${stateName}/bootstrap/events.php`,
        APP_ROUTES_CACHE: `tmp/${stateName}/bootstrap/routes.php`,
        APP_PACKAGES_CACHE: `tmp/${stateName}/bootstrap/packages.php`,
        APP_SERVICES_CACHE: `tmp/${stateName}/bootstrap/services.php`,
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_SQLITE_BUSY_TIMEOUT: '5000',
        CACHE_STORE: social ? 'file' : 'array',
        SESSION_DRIVER: 'file',
        SESSION_COOKIE: invoices ? 'airmius_invoice_test_session' : mailLists ? 'airmius_mail_test_session' : roleLists ? 'airmius_role_test_session' : supportLists ? 'airmius_support_test_session' : shop ? 'airmius_shop_test_session' : 'airmius_browser_qa_session',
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

if (mode === 'migrate' || mode.startsWith('seed-') || ['confirm-shop', 'verification-link', 'confirm-learning', 'finish-challenge', 'replay-training', 'process-club-exit'].includes(mode)) {
    const seed = spawnSync(php, [...phpOptions, fixture, mode, ...fixtureArgs], {
        cwd: root, env: phpEnvironment(), stdio: 'inherit',
    })
    if (seed.status !== 0) throw new Error('Browser QA fixture command failed.')
}

if (mode === 'serve') {
    console.log('Browser QA: http://' + address)
    const capacity = !isolated && process.env.AIRMIUS_BROWSER_QA_CAPACITY === '1'
    const startWorker = bind => spawn(php, [...phpOptions, '-S', bind, '-t', publicPath, fixture], {
        cwd: publicPath, stdio: 'inherit', windowsHide: true,
        env: { ...phpEnvironment(), AIRMIUS_BROWSER_QA_CAPACITY: capacity ? '1' : '0' },
    })
    if (capacity) {
        const { serveCapacityPair } = await import('./browser-qa-workers.mjs')
        await serveCapacityPair(address, startWorker)
    } else {
        const server = startWorker(address)
        process.on('SIGINT', () => server.kill())
        process.on('SIGTERM', () => server.kill())
        server.on('exit', code => { process.exitCode = code ?? 0 })
    }
}
