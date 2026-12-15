import test from 'node:test';
import assert from 'node:assert/strict';
import { installSessionGuard, notifyLogout } from '../../resources/js/sessionGuard.js';
import { readLocalPreference, writeLocalPreference } from '../../resources/js/services/localPreferences.js';
function setup(user = {id:1}) {
 const events={}, listeners={}, redirects=[];
 const browser={document:{hidden:false,addEventListener:(name,fn)=>listeners[name]=fn},
   location:{replace:url=>redirects.push(url)},fetch:async()=>({status:204}),
   setInterval:fn=>listeners.tick=fn,addEventListener:(name,fn)=>listeners[name]=fn};
 installSessionGuard({on:(name,fn)=>events[name]=fn},{props:{auth:{user}}},browser);
 return {browser,events,listeners,redirects};
}
test('revoked session redirects exactly once and also checks on focus',async()=>{
 const s=setup();s.browser.fetch=async()=>({status:401});
 await s.listeners.focus();await s.listeners.tick();assert.deepEqual(s.redirects,['/login']);
});
test('guests, hidden tabs and network failures do not redirect',async()=>{
 const s=setup(null);s.browser.fetch=async()=>{throw Error('offline');};
 await s.listeners.tick();assert.deepEqual(s.redirects,[]);
 s.events.success({detail:{page:{props:{auth:{user:{id:1}}}}}});
 await s.listeners.tick();assert.deepEqual(s.redirects,[]);
 s.browser.document.hidden=true;s.browser.fetch=async()=>({status:401});
 await s.listeners.tick();assert.deepEqual(s.redirects,[]);
});
test('Inertia session expiry clears the page through full login navigation',()=>{
 const s=setup();let prevented=false;
 s.events.invalid({detail:{response:{status:419}},preventDefault:()=>prevented=true});
 assert.equal(prevented,true);assert.deepEqual(s.redirects,['/login']);
});

test('unsaved form can postpone login navigation until its draft is safe', async()=>{
 const s=setup();
 s.browser.CustomEvent=class { constructor(type,options){this.type=type;this.cancelable=options.cancelable;} };
 s.browser.dispatchEvent=event=>{assert.equal(event.type,'airmius:session-expired');assert.equal(event.cancelable,true);return false;};
 s.browser.fetch=async()=>({status:401});
 await s.listeners.tick();assert.deepEqual(s.redirects,[]);
 s.browser.dispatchEvent=()=>true;
 await s.listeners.focus();assert.deepEqual(s.redirects,['/login']);
});

test('without browser encryption the fallback allows only the current private context', () => {
    const { browser, events, listeners } = setup();
    const page = historyContext => ({ props: { auth: { user: { id: 1 } }, historyContext } });
    events.success({ detail: { page: page('B') } });
    const visit = { headers: { Existing: 'keep' } };
    events.before({ detail: { visit } });
    assert.deepEqual(visit.headers, { Existing: 'keep', 'X-Airmius-History-Context': 'B' });
    let blocked = 0;
    let reloaded = 0;
    browser.navigator = { onLine: false };
    browser.location.reload = () => ++reloaded;
    const back = target => listeners.popstate({ state: { page: target }, stopImmediatePropagation: () => ++blocked });
    back(page('B'));
    assert.equal(blocked, 0);
    back(page('A'));
    back(page(null));
    back(new ArrayBuffer(16));
    assert.equal(blocked, 3);
    assert.equal(reloaded, 0);
    browser.navigator.onLine = true;
    back(page('A'));
    assert.equal(reloaded, 1);
});

test('only the persisted private document is hidden and fetched anew', () => {
    for (const user of [{ id: 1 }, null]) {
        const { browser, listeners } = setup(user);
        const app = { hidden: false, removeAttribute() {} };
        let reloaded = 0;
        browser.location.reload = () => ++reloaded;
        browser.document.getElementById = () => app;
        listeners.pagehide({ persisted: false });
        listeners.pageshow({ persisted: false });
        assert.equal(app.hidden, false);
        assert.equal(reloaded, 0);
        listeners.pagehide({ persisted: true });
        assert.equal(app.hidden, Boolean(user));
        listeners.pageshow({ persisted: true });
        assert.equal(reloaded, user ? 1 : 0);
    }
});

test('the previous probe is ignored after switching workspaces, but a new session refreshes once', async () => {
    const { browser, events, listeners, redirects } = setup();
    let reloaded = 0;
    let finish;
    browser.location.reload = () => ++reloaded;
    browser.fetch = () => new Promise(resolve => { finish = resolve; });
    const delayed = listeners.focus();
    events.success({ detail: { page: { props: { auth: { user: { id: 1 } }, historyContext: 'B' } } } });
    finish({ status: 401 });
    await delayed;
    assert.deepEqual(redirects, []);
    assert.equal(reloaded, 0);
    browser.fetch = async () => ({ status: 204, headers: { get: () => 'C' } });
    await listeners.online();
    await listeners.focus();
    assert.equal(reloaded, 1);
});

test('an unrelated 409 does not refresh, a stale Inertia partial never merges old page data', () => {
    const { browser, events } = setup();
    let reloaded = 0;
    let handled = 0;
    browser.location.reload = () => ++reloaded;
    const conflict = headers => events.invalid({
        detail: { response: { status: 409, headers } }, preventDefault: () => ++handled,
    });
    conflict({});
    assert.equal(handled, 0);
    conflict({ 'x-airmius-history-refresh': '1' });
    assert.equal(handled, 1);
    assert.equal(reloaded, 1);
});

test('only active private tabs react to the logout signal, never pending logins', () => {
    for (const user of [{ id: 1 }, null]) {
        const { listeners, redirects } = setup(user);
        listeners.storage({ key: 'other', newValue: '123' });
        listeners.storage({ key: 'logout', newValue: null });
        assert.deepEqual(redirects, []);
        listeners.storage({ key: 'logout', newValue: '123' });
        assert.deepEqual(redirects, user ? ['/'] : []);
    }
});

test('the browser opts into encryption only for requests to its own origin', () => {
    const hooks = {};
    const storage = new Map();
    const browser = {
        document: { addEventListener() {} }, location: { origin: 'https://app.test' },
        addEventListener() {}, setInterval() {}, crypto: { subtle: {} },
        sessionStorage: {
            setItem: (key, value) => storage.set(key, value),
            getItem: key => storage.get(key) ?? null,
            removeItem: key => storage.delete(key),
        },
    };
    const initial = { props: { auth: { user: { id: 1 } }, historyContext: 'A' } };
    installSessionGuard({ on: (name, fn) => { hooks[name] = fn; }, clearHistory() {} }, initial, browser);
    assert.equal(initial.encryptHistory, true);
    const headers = origin => {
        const visit = { url: new URL(origin), headers: {} };
        hooks.before({ detail: { visit } });
        return visit.headers;
    };
    assert.deepEqual(headers('https://elsewhere.test'), {});
    assert.deepEqual(headers(browser.location.origin), {
        'X-Airmius-History': 'encrypted',
        'X-Airmius-History-Context': 'A',
    });
});

test('only a changed cross-tab context invalidates history, and a signal cannot authorize a page', async () => {
    let channel;
    let refreshed = 0;
    let blocked = 0;
    const listeners = {};
    const browser = {
        document: { hidden: false, addEventListener() {} },
        location: { reload() { refreshed++; } }, navigator: { onLine: false },
        addEventListener(name, fn) { listeners[name] = fn; }, setInterval() {},
        fetch: async () => { throw new Error('offline'); },
        BroadcastChannel: class {
            constructor() { channel = this; }
            postMessage(signal) { assert.equal(signal, 'A'); }
        },
    };
    const page = { props: { auth: { user: { id: 1 } }, historyContext: 'A' } };
    installSessionGuard({ on() {} }, page, browser);
    const back = () => listeners.popstate({ state: { page }, stopImmediatePropagation() { blocked++; } });
    channel.onmessage({ data: 'A' });
    back();
    assert.equal(blocked, 0);
    channel.onmessage({ data: 'B' });
    channel.onmessage({ data: 'A' });
    back();
    assert.equal(blocked, 1);
    assert.equal(refreshed, 0);
    await Promise.resolve();
    browser.navigator.onLine = true;
    browser.fetch = async () => ({ status: 204, headers: { get: () => 'B' } });
    await listeners.online();
    assert.equal(refreshed, 1);
});

test('a late successful page or older heartbeat cannot unmask a replaced context', async () => {
    let channel, allowOldResponse, unlocks = 0, reloads = 0;
    const listeners = {}, hooks = {};
    const a = { props: { auth: { user: { id: 1 } }, historyContext: 'A' } };
    const response = context => ({ status: 204, headers: { get: () => context } });
    const browser = {
        document: {
            documentElement: { lang: 'de' }, head: { append() {} }, body: { append() {} },
            createElement: () => ({
                setAttribute() {}, addEventListener() {}, append() {}, remove() {}, showModal() {}, close() { unlocks++; },
            }),
            addEventListener() {},
        },
        location: { reload() { reloads++; } },
        addEventListener(name, fn) { listeners[name] = fn; },
        setInterval() {}, fetch: () => new Promise(resolve => { allowOldResponse = resolve; }),
        BroadcastChannel: class {
            constructor() { channel = this; }
            postMessage() {}
        },
    };
    installSessionGuard({ on(name, fn) { hooks[name] = fn; } }, a, browser);
    const prior = listeners.focus();
    browser.fetch = async () => { throw Error('offline'); };
    channel.onmessage({ data: 'B' });
    allowOldResponse(response('A'));
    await prior;
    hooks.success({ detail: { page: a } });
    await Promise.resolve();
    assert.equal(unlocks, 0);
    browser.fetch = async () => response('A');
    await listeners.online();
    assert.equal(unlocks, 1);
    browser.fetch = async () => response('B');
    channel.onmessage({ data: 'B' });
    await Promise.resolve();
    assert.equal(unlocks, 1);
    assert.equal(reloads, 1);
});

function lockedSession() {
    let blocked = false;
    const data = new Map();
    const hooks = {}, listeners = {}, destinations = [];
    const storage = {
        getItem: key => data.get(key) ?? null,
        setItem: (key, value) => data.set(key, value),
        removeItem: key => data.delete(key),
    };
    const browser = {
        get sessionStorage() {
            if (blocked) throw new DOMException('Denied', 'SecurityError');
            return storage;
        },
        crypto: { subtle: {} }, document: { hidden: false, addEventListener() {} },
        addEventListener(name, fn) { listeners[name] = fn; }, setInterval() {},
        location: { replace: url => destinations.push(url), reload: () => destinations.push('refresh') },
        fetch: async () => ({ status: 401 }),
    };
    const page = { props: { auth: { user: { id: 1 } }, historyContext: 'A' } };
    installSessionGuard({
        on(name, fn) { hooks[name] = fn; },
        clearHistory() { browser.sessionStorage.removeItem('historyKey'); },
    }, page, browser);
    assert.equal(page.encryptHistory, true);
    blocked = true;
    return { hooks, listeners, destinations, unblock() { blocked = false; } };
}

test('revoking session storage cannot interrupt 401, logout or invalid history navigation', async () => {
    const expired = lockedSession();
    await expired.listeners.focus();
    assert.deepEqual(expired.destinations, ['/login']);
    const other = lockedSession();
    other.listeners.storage({ key: 'logout', newValue: '1' });
    assert.deepEqual(other.destinations, ['/']);
    const back = lockedSession();
    let blocked = false;
    back.listeners.popstate({ state: { page: new ArrayBuffer(16) }, stopImmediatePropagation() { blocked = true; } });
    assert.equal(blocked, true);
    assert.deepEqual(back.destinations, ['refresh']);
});

test('a late storage failure selects memory before Inertia processes an already requested response', () => {
    const { hooks, unblock } = lockedSession();
    const page = { encryptHistory: true, clearHistory: true, props: { auth: { user: null } } };
    hooks.beforeUpdate({ detail: { page } });
    assert.equal(page.encryptHistory, false);
    assert.equal(page.clearHistory, false);
    hooks.success({ detail: { page } });
    unblock();
    const visit = { headers: {} };
    hooks.before({ detail: { visit } });
    assert.deepEqual(visit.headers, { 'X-Airmius-History-Context': 'guest' });
});

test('optional preferences and successful logout work without local storage or a broadcast channel', () => {
    const sent = [];
    const previous = globalThis.window;
    try {
        globalThis.window = { get localStorage() { throw new DOMException('Denied', 'SecurityError'); } };
        assert.equal(readLocalPreference('theme'), null);
        assert.equal(writeLocalPreference('lang', 'de'), false);
        notifyLogout();
        window.BroadcastChannel = class {
            postMessage(data) { sent.push(data); }
            close() { sent.push('closed'); }
        };
        notifyLogout();
        assert.deepEqual(sent, ['signed-out', 'closed']);
    } finally {
        if (previous === undefined) delete globalThis.window;
        else globalThis.window = previous;
    }
});
