import { test, expect } from '@playwright/test'
import { execFile } from 'node:child_process'
import { join } from 'node:path'
import { promisify } from 'node:util'

const base = 'http://127.0.0.1:45193'

test('T01-14 provider cancellation, approval and repeated web login', async ({page,context,baseURL}) => {
    test.skip(baseURL !== base, 'Isolated simulated provider only')
    await context.route('**/*', route => {
        if (new URL(route.request().url()).origin !== base) return route.abort()
        return route.continue()
    })
    const response = await page.goto('/login')
    expect(response.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    const google = page.getByRole('link',{ name:'Mit Google anmelden' })
    await page.setExtraHTTPHeaders({'X-QA-Social':'cancel'})
    await google.click()
    await expect(page.getByRole('alert').filter({hasText:'Anmeldung abgebrochen'})).toBeVisible()
    await expect(page).toHaveURL(base + '/login')
    await page.setExtraHTTPHeaders({})
    const submit = async () => {
        const done = page.waitForResponse(r => r.url().startsWith(base+'/auth/google/callback?'))
        await google.click()
        expect((await done).status()).toBe(302)
        await expect(page).toHaveURL(base+'/profile-completion')
        await expect(page.getByRole('button', {name:'Profil speichern'})).toBeVisible()
        const data = await page.locator('#app').getAttribute('data-page')
        const doc = JSON.parse(data)
        expect(doc.props.auth.user.email).toBe('social-roundtrip@airmius.test')
        expect(data).not.toContain('qa-provider-only')
        expect(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1)).toBe(true)
        return doc.props.auth.user.id
    }
    const user = await submit()
    await context.clearCookies()
    await page.goto('/login')
    const consent = page.getByRole('button', { name: 'Nur notwendige', exact: true })
    if (await consent.isVisible()) await consent.click()
    expect(await submit()).toBe(user)
})

if (process.env.AIRMIUS_QA_SOCIAL === '1') {
    test('T01-14 Flutter handoff through the same local Laravel server', async ({baseURL}, info) => {
        test.skip(baseURL !== base || info.project.name !== 'desktop', 'Run once on the isolated server')
        test.setTimeout(90000)
        const sdk = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
        const dart = join(sdk, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
        await promisify(execFile)(dart, [
            join(sdk, 'flutter_tools.snapshot'), 'test', '--no-pub', '--reporter', 'expanded',
            'test_qa/social_handoff_bridge_test.dart',
        ], { cwd: 'mobile/airmius_mobile', timeout: 80000, windowsHide: true }).catch(error => {
            throw new Error(error.stdout || error.stderr || error.message)
        })
    })
}
