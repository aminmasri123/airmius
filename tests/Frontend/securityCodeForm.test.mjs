import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { runInNewContext } from 'node:vm'
import { parse, compileScript } from '@vue/compiler-sfc'
import { ref, nextTick } from 'vue'
import { normalizeSecurityCode } from '../../resources/js/services/securityCode.js'

test('one-time codes preserve leading zeroes, recovery text and invalid characters', () => {
    assert.equal(normalizeSecurityCode('٠۱۲٣٤٥'), '012345')
    assert.equal(normalizeSecurityCode('۶۷۸۹٠١'), '678901')
    assert.equal(normalizeSecurityCode('0x-y!'), '0x-y!')
})

test('email resend locks method changes, replaces the old code and restores focus', async () => {
    const source = await readFile(new URL('../../resources/js/Pages/Auth/TwoFactorChallenge.vue', import.meta.url), 'utf8')
    const { descriptor } = parse(source)
    compileScript(descriptor, { id: 'login', inlineTemplate: true })
    const code = descriptor.scriptSetup.content.slice(descriptor.scriptSetup.content.indexOf('const method ='))
    let finish, sends = 0, posts = 0, focus = 0
    const request = new Promise(resolve => { finish = resolve })
    const ui = runInNewContext(code + '\n;({ selectMethod, sendEmailCode, method, form, emailCodeInput, emailSending, emailSent, submit })', {
        ref, nextTick, normalizeSecurityCode, route: name => name,
        useForm: data => ({ ...data, clearErrors() {}, post() { posts++ } }),
        window: { axios: { post() { sends++; return request } } },
    })
    ui.emailCodeInput.value = { focus() { assert.equal(ui.emailSending.value, false); focus++ } }
    await ui.selectMethod('email')
    ui.form.email_code = '123456'
    const pending = ui.sendEmailCode()
    await ui.sendEmailCode()
    await ui.selectMethod('authenticator')
    ui.submit()
    assert.equal(ui.method.value, 'email')
    assert.equal(sends, 1)
    assert.equal(posts, 0)
    finish()
    await pending
    assert.equal(ui.form.email_code, '')
    assert.equal(ui.emailSent.value, true)
    assert.equal(focus, 2)
    ui.form.email_code = '٠۱۲٣٤٥'
    ui.submit()
    assert.equal(posts, 1)
    assert.equal(ui.form.email_code, '012345')
})
