import { readFileSync, readdirSync, existsSync } from 'node:fs'
import { dirname, relative, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { babelParse, parse } from '@vue/compiler-sfc'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const lib = 'mobile/airmius_mobile/lib/'
const screens = lib + 'screens/'
const web = 'resources/js/'
const pages = web + 'Pages/'
const read = file => readFileSync(resolve(root, file), 'utf8').replace(/\r/g, '')
const files = (dir, filter) => existsSync(resolve(root, dir)) ? readdirSync(resolve(root, dir), { withFileTypes: true })
    .flatMap(item => item.isDirectory() ? files(dir + '/' + item.name, filter) : filter.test(item.name) ? [dir + '/' + item.name] : []).sort() : []
const matches = (s, re) => [...s.matchAll(re)].map(m => m[1])
const unique = items => [...new Set(items)]
// Read actual JS statements. Comments, examples in strings and template labels are not imports.
function jsImports(source) {
    const names = []
    const visit = node => {
        if (!node || typeof node !== 'object') return
        if (['ImportDeclaration', 'ExportAllDeclaration', 'ExportNamedDeclaration', 'ImportExpression'].includes(node.type)) {
            if (node.source?.type === 'StringLiteral') names.push(node.source.value)
        }
        if (node.type === 'CallExpression' && node.callee.type === 'Import' && node.arguments[0]?.type === 'StringLiteral') {
            names.push(node.arguments[0].value)
        }
        for (const [k, child] of Object.entries(node)) {
            if (k === 'loc' || k.endsWith('Comments')) continue
            if (Array.isArray(child)) child.forEach(visit)
            else if (child?.type) visit(child)
        }
    }
    visit(babelParse(source, { sourceType: 'module' }).program)
    return names
}
const edges = (src, all, descriptor) => {
    const targets = []
    const input = all.get(src)
    const imports = src.endsWith('.dart')
        ? [...matches(input, /^\s*(?:import|part|export)\s+['"]([^'"]+\.dart)['"]/gm),
            ...matches(input, /if\s*\(dart\.library\.\w+\)\s*['"]([^'"]+\.dart)['"]/g)]
        : descriptor ? [descriptor.scriptSetup, descriptor.script].filter(Boolean)
            .flatMap(block => block.src ? [block.src] : jsImports(block.content)) : jsImports(input)
    for (const id of imports) {
        const to = id.startsWith('package:airmius/') ? lib + id.slice(16)
            : id.startsWith('@/') ? web + id.slice(2)
                : relative(root, resolve(root, dirname(src), id)).replaceAll('\\', '/')
        for (const candidate of [to, to + '.js', to + '.mjs', to + '.vue', to + '/index.js']) {
            if (all.has(candidate)) { targets.push(candidate); break }
        }
    }
    return unique(targets)
}
function trace(roots, graph, skip = new Set()) {
    const visited = new Map(roots.map(key => [key, '']))
    for (const key of visited.keys()) {
        for (const target of graph.get(key) || []) {
            if (!skip.has(target) && !visited.has(target)) visited.set(target, key)
        }
    }
    return visited
}

export function inspectUi() {
    const all = new Map([...files('resources/js', /\.(vue|js|mjs)$/), ...files('mobile/airmius_mobile/lib', /\.dart$/)].map(f => [f, read(f)]))
    const descriptors = new Map()
    const incoming = new Map()
    const graph = new Map()
    for (const [file, code] of all) {
        if (file.endsWith('.vue')) {
            const { descriptor, errors } = parse(code, { filename: file })
            if (errors.length) throw Error(file + ' ' + errors.join(', '))
            descriptors.set(file, descriptor)
        }
        const imports = edges(file, all, descriptors.get(file))
        graph.set(file, imports)
        for (const target of imports) {
            if (!incoming.has(target)) incoming.set(target, [])
            incoming.get(target).push(file)
        }
    }
    const render = new Map()
    const targets = new Map()
    const add = (page, endpoint) => {
        if (!targets.has(page)) targets.set(page, new Set())
        targets.get(page).add(endpoint)
        if (!render.has(page)) render.set(page, endpoint)
    }
    const php = [...files('app', /\.php$/), ...files('routes', /\.php$/), 'bootstrap/app.php']
    for (const source of php) {
        const text = read(source)
        for (const match of text.matchAll(/(?:(?:\bInertia::render|\binertia)\(|privateGuestOrderPage\(\$request,)\s*['"]([^'"]+)['"]/g)) {
            const key = pages + match[1] + '.vue'
            if (!all.has(key)) continue
            const fn = matches(text.slice(0, match.index), /\bfunction\s+(\w+)\s*\(/g).at(-1)
            const owner = fn && source.startsWith('app/Http/Controllers/')
            add(key, source + (owner ? '@' + fn : ''))
            if (owner && text.includes('private function ' + fn + '(')) {
                for (const m of text.matchAll(/public function\s+(\w+)\s*\([^]*?(?=\n    (?:private|protected|public) function|\n})/g)) {
                    if (m[0].includes('$this->' + fn + '(')) add(key, source + '@' + m[1])
                }
            }
        }
    }
    const routes = read('tests/Fixtures/route_cases.csv').trimEnd().split('\n').slice(1).map(l => l.split(';'))
    const observed = new Map(read('tests/Fixtures/route_observations.csv').trimEnd().split('\n').slice(1).map(line => {
        const [method, domain, uri, codes, , status, test] = line.split(';')
        return [method + ' ' + domain + '/' + uri, { codes, status, test }]
    }))
    for (const [view, name] of Object.entries({
        'Auth/Login': 'login', 'Auth/Register': 'register', 'Auth/ForgotPassword': 'password.request',
        'Auth/VerifyEmail': 'verification.notice', 'Auth/ConfirmPassword': 'password.confirm', 'Profile/Show': 'profile.show',
        'Auth/TwoFactorChallenge': 'two-factor.login', Welcome: 'welcome',
        'Guest/Gamification': 'guest.gamification', 'Guest/Top-Inhalte': 'guest.top-inhalte',
        'Guest/Werbeagentur': 'guest.werbeagentur', 'Auth/ResetPassword': 'password.reset.query',
    })) {
        if (routes.some(row => row[3] === name)) add(pages + view + '.vue', 'Route@' + name)
    }
    add(pages + 'Auth/ResetPassword.vue', 'Route@password.reset')
    const hub = screens + 'operations_hub_screen.dart'
    const reachable = trace([lib + 'main.dart', web + 'app.js', ...render.keys()], graph, new Set([hub]))
    const dev = trace([hub], graph)
    // Inertia's lazy glob also bundles pages without a corresponding server route.
    // Keep that weaker form of evidence separate from a real rendering entry.
    const bundled = trace([...descriptors.keys()].filter(f => f.startsWith(pages)), graph)
    const tests = new Map()
    const addTest = (key, file) => {
        if (!tests.has(key)) tests.set(key, [])
        if (!tests.get(key).includes(file)) tests.get(key).push(file)
    }
    for (const dir of ['mobile/airmius_mobile/test', 'mobile/airmius_mobile/test_qa', 'mobile/airmius_mobile/integration_test']) {
        for (const f of files(dir, /\.dart$/)) {
            all.set(f, read(f))
            for (const key of edges(f, all)) addTest(key, f)
        }
    }
    for (const f of [...files('tests/Frontend', /\.[cm]?js$/), ...files('tests/Browser', /\.[cm]?js$/), ...files('tests/Feature', /\.php$/), ...files('tests/Unit', /\.php$/)]) {
        if (f === 'tests/Frontend/uiInventory.test.mjs') continue
        const source = read(f)
        for (const path of matches(source, /((?:resources\/js\/|@\/)(?:[A-Za-z0-9_./-]+)\.vue)/g)) addTest(path.replace(/^@\//, web), f)
    }
    const result = []
    for (const [path, content] of all) {
        const vue = path.endsWith('.vue')
        if (!vue && !(path.startsWith(lib) && (path.startsWith(screens) || path.startsWith(lib + 'widgets/') ||
            path.startsWith(lib + 'navigation/') || /extends\s+(?:StatelessWidget|StatefulWidget|InheritedWidget)\b/.test(content) || path === lib + 'main.dart'))) continue
        const direct = (tests.get(path) || []).sort((a,b) => Number(a.endsWith('widget_test.dart')) - Number(b.endsWith('widget_test.dart')))
        const symbols = vue ? [] : matches(content, /^\s*(?:final )?class ([A-Z]\w+)\s+extends\s+(?:StatefulWidget|StatelessWidget|InheritedWidget)/gm)
        const widgetTest = direct.find(f => symbols.some(sym => new RegExp('\\b' + sym + '\\s*\\(').test(all.get(f))))
        const sources = incoming.get(path) || []
        const from = path === hub ? screens + 'shell_screen.dart' : reachable.get(path) || render.get(path)
            || dev.get(path) || bundled.get(path) || sources[0]
        const code = vue ? '' : (all.get(from) || '')
        const widget = symbols.find(name => new RegExp('\\b' + name + '\\s*\\(').test(code)) || ''
        const links = [...(targets.get(path) || [])]
        const bound = !links.length ? [] : routes.filter(r => r[0] === 'GET' && links.some(link => link === 'Route@' + r[3]
            || link.replace(/^app\//, 'App/').replace('.php@', '@').replaceAll('/', '\\') === r[4]))
        const evidence = bound.map(r => observed.get(r[0] + ' ' + r[1] + '/' + r[2])).find(o => o?.test)
        let buttons = 0, tabs = 0, forms = 0, calls = 0
        if (vue) {
            const descriptor = descriptors.get(path)
            const visit = node => {
                if (node.type === 1) {
                    const role = node.props.find(prop => prop.name === 'role')?.value?.content
                    if (/^(button|a|link|.*button)$/i.test(node.tag) || role === 'button') buttons++
                    if (role === 'tab' || /^(Tab|TabPanel)$/i.test(node.tag)) tabs++
                    if (node.tag === 'form') forms++
                }
                for (const child of node.children || []) visit(child)
            }
            if (descriptor.template?.ast) visit(descriptor.template.ast)
            calls = matches(content, /\b(?:axios|router|form)\.(post|put|patch|delete)\s*\(/g).length
        } else {
            buttons = matches(content, /\b(\w*Button|ListTile|InkWell|GestureDetector)\s*(?:\.\w+)?\s*\(/g).length
            tabs = matches(content, /\b(Tab|TabBar|TabBarView)\s*\(/g).length
            forms = matches(content, /\b(Form|TextFormField|TextField)\s*\(/g).length
            calls = matches(content, /\b(?:_?client|_?api|_?repository)\s*\.\s*(\w+)\s*\(/g).length
        }
        const kind = vue ? (path.startsWith(pages) ? (path.includes('/Partials/') || (!render.has(path) && reachable.has(path)) ? 'Teilansicht' : 'Seite') : path.startsWith(web + 'Layouts/') ? 'Layout' : 'Komponente')
            : path.startsWith(screens) ? 'Screen-Datei' : path.includes('/widgets/') ? 'Widget-Datei' : 'App-Rahmen'
        const demo = /(?:Route|Karte|Live-Tracking|Upload|Konfliktmodus|Rolle) simulieren/.test(content) && !reachable.has(path)
        let status = reachable.has(path) ? 'Produktpfad' : dev.has(path) ? 'Entwicklerzweig' : 'Einstieg offen'
        if (demo) status = 'Simulation'
        if (!reachable.has(path) && ['API/Index','API/Partials/ApiTokenManager','PrivacyPolicy','TermsOfService'].some(name => path === pages + name + '.vue')) status = 'Altbestand'
        if (path === hub) status = 'Entwicklerzweig'
        const gap = reachable.has(path) || dev.has(path) ? '' : bundled.has(path) ? 'Nur Seitenglob'
            : sources.length ? 'Import ohne Einstieg' : 'Kein Import'
        result.push({ path, kind, status, from: from || '', importedBy: sources.length, gap, widget,
            endpoint: bound.map(r => r[0] + ' ' + (r[2] === '/' ? '/' : '/' + r[2])).join(' | '),
            cases: unique(bound.flatMap(r => r[5].split(','))).join(','),
            matched: evidence ? evidence.status + ' ' + evidence.test : '',
            button: buttons, tab: tabs, form: forms, call: calls, test: widgetTest || direct[0] || '', tests: direct.length, constructedInTest: widgetTest ? 'ja' : '' })
    }
    return result.sort((a, b) => a.path < b.path ? -1 : a.path > b.path ? 1 : 0)
}
export function csv(rows) {
    return [Object.keys(rows[0]), ...rows.map(Object.values)].map(cols => cols.map(v => /[;"\n]/.test(String(v)) ?
        '"' + String(v).replaceAll('"','""') + '"' : String(v)).join(';')).join('\n') + '\n'
}
if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) process.stdout.write(csv(inspectUi()))
