import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdir } from 'node:fs/promises'
import { resolve } from 'node:path'
import { createServer } from 'vite'
import vue from '@vitejs/plugin-vue'
import { parse } from '@vue/compiler-sfc'
import { instrumentFormFeedback } from '../../resources/js/support/formFeedbackCompiler.js'

const dir = resolve('artifacts/web-form-feedback-browser')
await mkdir(dir, { recursive: true })
const inertiaResponse = (req, res) => {
    let body = ''
    req.on('data', chunk => { body += chunk })
    req.on('end', () => {
        const name = JSON.parse(body || '{}').name || ''
        if (name === 'offline') return req.socket.destroy()
        if (name === 'server') { res.statusCode = 500; res.end('private server exception'); return }
        res.setHeader('Content-Type', 'application/json')
        res.setHeader('X-Inertia', 'true')
        res.end(JSON.stringify({ component: 'Harness', props: { errors: name === 'reject' ? { name: 'Please choose another name' } : {} }, url: '/tests/Frontend/fixtures/inertia-form-feedback.html', version: null }))
    })
}
const vite = await createServer({ configFile: false, root: process.cwd(), resolve: { alias: { '@': resolve('resources/js') } }, optimizeDeps: { include: ['vue', 'axios', '@inertiajs/vue3', 'vue-i18n'] }, server: { host: '127.0.0.1', port: 43219, strictPort: true, watch: { ignored: ['**/artifacts/**', '**/mobile/**', '**/vendor/**'] } }, plugins: [
    { name: 'inertia-qa-response', configureServer(server) { server.middlewares.use('/__feedback-inertia', inertiaResponse) } },
    { name: 'feedback-test', enforce: 'pre', transform(source, id) {
        if (!id.endsWith('.vue')) return
        const template = parse(source).descriptor.template
        return source.slice(0, template.loc.start.offset) + instrumentFormFeedback(template.content) + source.slice(template.loc.end.offset)
    } }, vue(),
] })

await vite.listen()
const edge = spawn(process.env.AIRMIUS_CHROMIUM || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', [
    '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=9437', `--user-data-dir=${dir}/profile`, 'about:blank',
], { windowsHide: true, stdio: 'ignore' })
let socket
let id = 0
const waiting = new Map()
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms))
try {
    let target
    for (let i = 0; i < 100; i++) {
        try { const response = await fetch('http://127.0.0.1:9437/json/new?http://127.0.0.1:43219/tests/Frontend/fixtures/form-feedback.html', { method: 'PUT', signal: AbortSignal.timeout(500) }); target = await response.json(); break } catch { await sleep(100) }
    }
    assert.ok(target, 'Headless browser started')
    socket = new WebSocket(target.webSocketDebuggerUrl)
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject })
    socket.onmessage = event => { const result = JSON.parse(event.data); if (result.id) { const entry = waiting.get(result.id); waiting.delete(result.id); result.error ? entry.reject(result.error) : entry.resolve(result.result) } }
    const send = (method, params = {}) => new Promise((resolve, reject) => { const number = ++id; waiting.set(number, { resolve, reject }); socket.send(JSON.stringify({ id: number, method, params })) })
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text)
        return result.result.value
    }
    for (let i = 0; i < 100 && !await evaluate('Boolean(window.ready)'); i++) await sleep(100)
    assert.equal(await evaluate('Boolean(window.ready)'), true, 'Vue harness mounted')
    const results = await evaluate(`(async () => {
        const results = [];
        const check = (condition, label) => { if (!condition) throw new Error(label); results.push(label) };
        const el = id => document.getElementById(id);
        const tick = () => new Promise(r => setTimeout(r, 40));
        const enter = (id, value) => { el(id).value = value; el(id).dispatchEvent(new Event('input', { bubbles:true })); };
        const h = window.feedbackHarness;
        const fail = (status, errors = {}) => { const req = h.requests.shift(); req.reject({ config:req.config, response: status ? { status, data:{errors} } : undefined }); };
        const succeed = () => { const req = h.requests.shift(); req.resolve({config:req.config, status:200, data:{success:true}}); };
        el('save').click(); await tick();
        check(h.requests.length === 0 && el('name').getAttribute('aria-invalid') === 'true', 'native required feedback prevents request');
        check(el('first').textContent.includes('Bitte fülle dieses Feld aus.'), 'readable native field error');
        enter('name', 'My unsaved draft'); enter('email', 'a@example.org'); enter('question-1', 'Second question'); await tick();
        const transfer = new DataTransfer(); transfer.items.add(new File(['draft'], 'draft.txt')); el('file').files = transfer.files;
        el('save').click(); await tick();
        check(el('first').getAttribute('aria-busy') === 'true', 'pending feedback');
        el('save').click(); await tick(); check(h.requests.length === 1, 'duplicate submit blocked while pending');
        fail(422, { name:['Name already taken'], 'questions.1.title':['Please improve this question'], attachment:['Unsupported file'] }); await tick();
        check(el('name').getAttribute('aria-invalid') === 'true', 'API field error assigned');
        check(el('file').getAttribute('aria-invalid') === 'true', 'upload error matched to file input through request payload');
        check(el('question-1').getAttribute('aria-invalid') === 'true' && el('question-0').getAttribute('aria-invalid') !== 'true', 'nested row error assigned to correct question');
        check(el('other-name').getAttribute('aria-invalid') !== 'true', 'other form remains untouched');
        check(el('name').value === 'My unsaved draft' && el('file').files[0].name === 'draft.txt', 'text and file selection survive 422');
        check(el('name').getAttribute('aria-describedby').includes('name-hint'), 'existing accessible hint retained');
        enter('name', 'Corrected name'); await tick(); el('save').click(); await tick(); fail(0); await tick();
        check(el('first').textContent.includes('Keine Verbindung') && el('name').value === 'Corrected name', 'network failure retains draft');
        const expiry = new CustomEvent('airmius:session-expired', { cancelable:true }); window.dispatchEvent(expiry);
        check(expiry.defaultPrevented && el('first').textContent.includes('Sitzung'), 'session expiry keeps unsaved form on screen');
        for (const status of [403,419,500]) { el('save').click(); await tick(); fail(status); await tick(); check(el('name').value === 'Corrected name' && el('first').querySelector('[role=alert]'), status+' retains draft with feedback'); }
        el('save').click(); await tick(); succeed(); await tick();
        check(el('saved').textContent === '1' && document.querySelector('.form-feedback-global')?.textContent.includes('erfolgreich') && !el('first').textContent.includes('erfolgreich'), 'retry succeeds and success appears below the page');
        await new Promise(resolve => setTimeout(resolve, 4700));
        check(!document.querySelector('.form-feedback-global .form-feedback-status:not([hidden])'), 'success message disappears automatically');
        el('save').click(); await tick(); el('save-other').click(); await tick();
        const firstRequest = h.requests.shift(), otherRequest = h.requests.shift();
        otherRequest.reject({config:otherRequest.config,response:{status:422,data:{errors:{name:['Other form error']}}}}); await tick();
        firstRequest.reject({config:firstRequest.config,response:{status:422,data:{errors:{name:['First form error']}}}}); await tick();
        check(el('first').textContent.includes('First form error') && !el('first').textContent.includes('Other form error') && el('other').textContent.includes('Other form error'), 'concurrent responses stay with their originating forms');
        // Inertia retains state on errors and uses the same field mapping.
        el('save').dispatchEvent(new MouseEvent('click',{bubbles:true})); await tick(); fail(0); await tick();
        el('name').dispatchEvent(new MouseEvent('click',{bubbles:true}));
        const button = el('save'); const event = new MouseEvent('click',{bubbles:true}); button.type='button'; button.dispatchEvent(event);
        const visit = { method:'put', data:{name:'Corrected name'}, preserveState:false };
        h.router.emit('before',{visit}); h.router.emit('start',{visit});
        check(visit.preserveState === 'errors', 'Inertia preserves draft on validation failure');
        h.router.emit('error',{errors:{name:'Inertia validation error'}}); await tick();
        check(el('first').textContent.includes('Inertia validation error') && el('name').value === 'Corrected name', 'Inertia field error retains draft');
        h.router.emit('finish',{visit});
        document.documentElement.lang='ar';
        button.type='submit'; el('save').click(); await tick(); fail(0); await tick();
        check(el('first').textContent.includes('تعذر الاتصال'), 'Arabic feedback follows page language');
        return results;
    })()`)
    for (const result of results) console.log(`PASS ${result}`)
    for (const width of [390, 1280]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 500 })
        assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `No overflow at ${width}px`)
        const capture = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true })
        const { writeFile } = await import('node:fs/promises')
        await writeFile(`${dir}/${width}.png`, Buffer.from(capture.data, 'base64'))
    }
    console.log('PASS desktop and mobile layouts; screenshots saved')
    await send('Page.navigate', { url: 'http://127.0.0.1:43219/tests/Frontend/fixtures/inertia-form-feedback.html' })
    await sleep(500)
    for (let i = 0; i < 100 && !await evaluate('Boolean(window.ready)'); i++) await sleep(100)
    const inertiaResults = await evaluate(`(async () => {
        const results = [];
        const check = (value, label) => { if (!value) throw Error(label+' '+document.body.textContent.slice(0,1500)); results.push(label) };
        const wait = () => new Promise(resolve => setTimeout(resolve,300));
        const save = async value => { const input=document.getElementById('inertia-name'); input.value=value; input.dispatchEvent(new Event('input',{bubbles:true})); document.getElementById('inertia-save').click(); await wait(); };
        await save('reject');
        check(document.getElementById('inertia-name').value === 'reject', 'real Inertia validation preserves component state');
        check(document.getElementById('inertia').textContent.includes('Please choose another name'), 'real Inertia renders field error');
        await save('server');
        check(document.getElementById('inertia-name').value === 'server' && document.getElementById('inertia').textContent.includes('could not be saved'), 'real Inertia 500 retains draft');
        check(!document.body.textContent.includes('private server exception'), 'technical response is hidden');
        await save('offline');
        check(document.getElementById('inertia-name').value === 'offline' && document.getElementById('inertia').textContent.includes('Unable to connect'), 'real Inertia connection failure retains draft');
        await save('accepted');
        check(document.getElementById('inertia-name').value === '', 'real Inertia success allows intended reset');
        return results;
    })()`)
    for (const result of inertiaResults) console.log(`PASS ${result}`)

    for (const width of [360, 1280]) {
        for (const readOnly of [false, true]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 500 });
            await send('Page.navigate', { url: 'http://127.0.0.1:43219/tests/Frontend/fixtures/metadata-inline.html'+(readOnly?'?readonly':'') });
            await sleep(700);
            for (let i=0; i<100 && !await evaluate('Boolean(window.ready && document.querySelector(".metadata-subject-footer, input[disabled]"))');i++) await sleep(100);
            const metadataResults = await evaluate(`(async () => {
                const results=[]; const check=(value,label)=>{if(!value)throw Error(label);results.push(label)};
                const wait=()=>new Promise(r=>setTimeout(r,100));
                const inputs=[...document.querySelectorAll('.metadata-subject-form input[type=text]')];
                const readOnly=${readOnly};
                check(inputs.length===40, 'all metadata fields displayed directly');
                const manage=[...document.querySelectorAll('header button')].find(el=>el.textContent.includes('verwalten'));
                const footer=document.querySelector('.metadata-subject-footer');
                if (readOnly) {
                    check(!manage && !footer && inputs.every(el=>el.disabled), 'read-only user has no management or save actions');
                    check(window.requests.every(req=>req.method==='get'), 'read-only display issues no writes');
                } else {
                    const top=manage.getBoundingClientRect().top;
                    const scroll=document.querySelector('.metadata-subject-form .metadata-subject-scroll');
                    scroll.scrollTop=scroll.scrollHeight; await wait();
                    check(Math.abs(manage.getBoundingClientRect().top-top)<1, 'management remains reachable while scrolling long list');
                    const category=scroll.querySelector('fieldset');
                    check(category.getBoundingClientRect().bottom<=footer.getBoundingClientRect().top, 'save footer does not cover final category');
                    scroll.scrollTop=0; inputs[0].value='My draft';inputs[0].dispatchEvent(new Event('input',{bubbles:true}));await wait();
                    manage.click();await wait();
                    const back=[...document.querySelectorAll('header button')].find(el=>el.textContent.includes('Zurück'));
                    check(Boolean(document.querySelector('[role=tablist]')), 'management opens from header');
                    back.click();await wait();
                    check(document.querySelector('.metadata-subject-form input').value==='My draft', 'draft survives management round trip');
                    window.failSave=true; document.querySelector('.metadata-subject-footer button').click();await wait();
                    check(document.querySelector('.metadata-subject-form input').value==='My draft' && document.querySelector('[role=alert]'), 'failed save retains metadata draft');
                }
                check(document.documentElement.scrollWidth<=innerWidth,'metadata editor fits viewport');
                return results;
            })()`);
            for (const result of metadataResults) console.log('PASS '+width+'px readOnly='+readOnly+' '+result);
            if (!readOnly) {
                const capture=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
                const {writeFile}=await import('node:fs/promises');await writeFile(dir+'/metadata-'+width+'.png',Buffer.from(capture.data,'base64'));
            }
        }
    }

    for (const width of [360,1280]) {
        await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});
        await send('Page.navigate',{url:'http://127.0.0.1:43219/tests/Frontend/fixtures/metadata-options.html'});await sleep(700);
        for(let i=0;i<100&&!await evaluate('Boolean(window.ready && document.querySelector("#metadata-panel-fields form"))');i++)await sleep(100);
        const optionsResults=await evaluate(`(async()=>{
            const results=[];const check=(v,label)=>{if(!v)throw Error(label);results.push(label)};
            const wait=()=>new Promise(r=>setTimeout(r,80));
            const panel=()=>document.getElementById('metadata-panel-fields');
            const form=()=>panel().querySelector('form');
            const rows=()=>[...panel().querySelectorAll('[data-option-row]')];
            const buttons=()=>[...panel().querySelectorAll('button')];
            const edit=async()=>{buttons().find(b=>b.textContent.trim()==='Bearbeiten').click();await wait()};
            const enter=async(i,value)=>{const input=rows()[i].querySelector('input');input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));await wait()};
            const add=async()=>{buttons().find(b=>b.textContent.includes('Auswahlwert hinzufügen')).click();await wait()};
            const save=async()=>{form().querySelector('button:not([type])').click();await wait()};
            await edit();check(rows().length===3,'existing options load as individual rows');
            rows()[0].querySelector('button[title="Nach unten"]').click();await wait();
            await enter(1,' XS ');rows()[2].querySelector('button[title="Auswahlwert entfernen"]').click();await wait();await add();
            await save();check(window.requests.every(r=>r.method==='get'),'blank row prevents save');
            await enter(2,'m');await save();check(document.body.textContent.includes('bereits vorhanden')&&window.requests.every(r=>r.method==='get'),'duplicates are explained and not submitted');
            await enter(2,'XL');await save();
            check(JSON.stringify(window.fields[0].options)===JSON.stringify(['M','XS','XL']),'edit remove and reorder save correct array');
            await edit();check(JSON.stringify(rows().map(r=>r.querySelector('input').value))===JSON.stringify(['M','XS','XL']),'reopening preserves saved order');
            await enter(0,'XXL');await save();check(window.fields[0].options[0]==='XXL','saved option can be edited again');
            const type=form().querySelectorAll('select')[1];type.value='select';type.dispatchEvent(new Event('change',{bubbles:true}));await wait();
            for(const [field,value]of [['label','New selection'],['key','new_selection']]){const input=form().querySelector('[data-feedback-field="'+field+'"]');input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}
            await enter(0,'One');await add();await enter(1,'Two');rows()[1].querySelector('button[title="Nach oben"]').click();await wait();await save();
            check(window.fields.length===2&&JSON.stringify(window.fields[1].options)===JSON.stringify(['Two','One']),'new selection saves ordered option rows');
            check(document.documentElement.scrollWidth<=innerWidth,'option editor fits viewport');
            return results;
        })()`);
        for(const result of optionsResults)console.log('PASS '+width+'px '+result);
    }

    for(const width of [360,1280]) {
      await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});
      await send('Page.navigate',{url:'http://127.0.0.1:43219/tests/Frontend/fixtures/policy-editor.html'});await sleep(700);
      for(let i=0;i<100&&!await evaluate('Boolean(window.ready && document.querySelector("form select"))');i++)await sleep(100);
      const policyResults=await evaluate(`(async()=>{
        const results=[];const check=(v,label)=>{if(!v)throw Error(label);results.push(label)};const wait=()=>new Promise(r=>setTimeout(r,100));
        const form=document.querySelector('form');const enter=async(field,value)=>{const input=form.querySelector('[data-feedback-field="'+field+'"]');input.value=value;input.dispatchEvent(new InputEvent('input',{bubbles:true,inputType:'insertText'}));await wait();return input};
        await enter('title','Neue Satzung');await enter('version_label','2027');
        let input=await enter('valid_from','01');check(input.value==='01.','day inserts dot');
        input=await enter('valid_from','0105');check(input.value==='01.05.','month inserts dot');
        await enter('valid_from','01052027');
        const calendars=[...form.querySelectorAll('input[type=date]')];const calendarButton=form.querySelector('button[aria-label="Datum im Kalender wählen"]');
        check(Boolean(calendarButton)&&calendars.length===2,'calendar buttons and native date pickers available');
        calendars[1].value='2028-06-02';calendars[1].dispatchEvent(new Event('change',{bubbles:true}));await wait();
        check(form.querySelector('[data-feedback-field="valid_until"]').value==='02.06.2028','calendar choice updates formatted text');
        const source=form.querySelector('select');source.value='upload';source.dispatchEvent(new Event('change',{bubbles:true}));await wait();
        const file=form.querySelector('input[type=file]');const transfer=new DataTransfer();transfer.items.add(new File(['%PDF-1.4'],'new.pdf',{type:'application/pdf'}));file.files=transfer.files;file.dispatchEvent(new Event('change',{bubbles:true}));await wait();
        const submit=()=>form.querySelector('button:not([type])').click();submit();await wait();
        check(window.uploads.length===1&&window.uploads[0].type==='statutes'&&window.uploads[0].scope==='club'&&window.uploads[0].club==='7','upload sends club and document type for folder routing');
        check(window.writes[0].valid_from==='2027-05-01'&&window.writes[0].valid_until==='2028-06-02','formatted dates saved as ISO');
        check(document.body.textContent.includes('Version already exists')&&form.querySelector('[data-feedback-field="title"]').value==='Neue Satzung','failed save retains form values');
        submit();await wait();check(window.uploads.length===1&&window.writes.length===2&&window.writes[1].file_id===17,'retry reuses uploaded file and saves version');
        check(document.documentElement.scrollWidth<=innerWidth,'policy form fits viewport');return results;
      })()`);for(const result of policyResults)console.log('PASS '+width+'px '+result);
    }
} finally { socket?.close(); edge.kill(); await vite.close() }
