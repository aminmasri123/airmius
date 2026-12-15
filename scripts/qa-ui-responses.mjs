import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('../', import.meta.url))
const read = file => readFileSync(resolve(root, file), 'utf8').trimEnd().split(/\r?\n/)
const key = (method, domain, uri, name, action) =>
    [method, domain || '', uri, name || '', action.startsWith('Closure@') ? 'Closure' : action.replace(/^\\|@__invoke$/g, '')].join(';')

// Use route templates and component names only. A matching API action or another
// response from the same web controller is not evidence that a page was returned.
export function uiResponses(pages, routes, records) {
    const known = new Set(routes.filter(r => r[0] === 'GET' && !r[2].startsWith('api/')).map(r => key(...r)))
    const results = new Map(pages.map(page => [page, new Set()]))
    for (const { test, requests } of records) {
        if (!/^Tests\\[\w\\]+::\w+$/.test(test)) throw new Error('Invalid PHPUnit identifier')
        for (const [method, domain, uri, name, action, status, component] of requests) {
            if (!component || method !== 'GET' || !known.has(key(method, domain, uri, name, action))) continue
            if (!Number.isInteger(status) || status < 100 || status > 599) throw new Error('Invalid response status')
            const page = 'resources/js/Pages/' + component + '.vue'
            if (!results.has(page)) throw new Error('Unlisted Inertia page, refresh the UI inventory first')
            results.get(page).add([status, domain || '', uri, name || '', test].join(';'))
        }
    }
    const lines = ['Seite;GET-Status;Domain;URI;Routenname;PHPUnit']
    for (const page of [...results.keys()].sort()) {
        const sample = [...results.get(page)].sort()[0]
        if (!sample) throw new Error('No observed Inertia response for ' + page)
        lines.push(page + ';' + sample)
    }
    return lines.join('\n') + '\n'
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const run = process.argv[2]
    if (!/^phpunit-[a-f0-9]{12}$/.test(run)) throw new Error('Expected the run ID from qa-php-parallel.php 6 --observe-routes')
    const records = Array.from({ length: 6 }, (_, index) =>
        read('tmp/routes-observed-' + run + '-' + index + '.jsonl').map(line => JSON.parse(line))).flat()
    const pages = read('tests/Fixtures/ui_surfaces.csv').slice(1).map(l => l.split(';'))
        .filter(([, kind, status]) => kind === 'Seite' && status === 'Produktpfad').map(([page]) => page)
    const routes = read('tests/Fixtures/route_cases.csv').slice(1).map(line => line.split(';'))
    process.stdout.write(uiResponses(pages, routes, records))
}
