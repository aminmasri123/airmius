import test from 'node:test';
import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import { installPrivateHistory } from '../../resources/js/privateHistory.js';

function documentHistory(options = {}) {
    const calls = [];
    function write(...args) {
        if (this !== history || args.length < 2) throw new TypeError('Invalid history call');
        if (args[2] === '/denied') throw new DOMException('Invalid URL', 'SecurityError');
        const copy = structuredClone(args[0]);
        calls.push(args);
        this.state = copy;
    }
    const history = { pushState: write, replaceState: write };
    const store = installPrivateHistory({ history, crypto: webcrypto, structuredClone, ...options });
    const restore = (state, context = 'A') => {
        const event = { state };
        return store.restore(event, context) ? event.state : null;
    };
    return { history, calls, store, restore };
}

const invoice = (context = 'A', number = 'private') => ({
    page: {
        url: '/invoices', component: 'Invoices', rememberedState: { local: 'draft' },
        props: { auth: { user: { id: 1 } }, number, historyContext: context, csrf_token: 'csrf' },
    },
    scrollRegions: [{ left: 0, top: 33 }],
});

test('private data never reaches either native write and each restoration is a separate clone', () => {
    const { history, calls, restore } = documentHistory();
    const original = invoice();
    history.pushState(original, '', '/invoices');
    const entry = history.state;
    assert.deepEqual(Object.keys(entry.page), ['airmiusPrivateEntry']);
    assert.deepEqual(entry.scrollRegions, original.scrollRegions);
    original.page.props.number = 'changed';
    const restored = restore(entry);
    assert.deepEqual(restored, invoice());
    restored.page.rememberedState.local = 'another draft';
    assert.deepEqual(restore(entry), invoice());
    history.replaceState(invoice('A', 'private-2'), '', '/invoices');
    assert.equal(restore(entry), null);
    assert.deepEqual(restore(history.state), invoice('A', 'private-2'));
    assert.doesNotMatch(JSON.stringify(calls), /private|draft|csrf|auth/);
});

test('logout, workspace change, eviction and a different document cannot restore old references', () => {
    const { history, store, restore } = documentHistory();
    history.pushState(invoice(), '');
    const old = history.state;
    assert.equal(restore(old, 'B'), null);
    const nextDocument = documentHistory();
    nextDocument.history.pushState(invoice(), '');
    assert.equal(nextDocument.restore(old), null);
    history.pushState(invoice('B'), '');
    store.clear('B');
    assert.equal(restore(old), null);
    const current = history.state;
    assert.deepEqual(restore(current, 'B'), invoice('B'));
    store.clear();
    assert.equal(restore(current, 'B'), null);
    history.pushState(invoice(), '');
    const first = history.state;
    for (let i = 0; i < 8; i++) history.pushState(invoice('A', i), '');
    assert.equal(restore(first), null);
    assert.deepEqual(restore(history.state), invoice('A', 7));
});

test('non-Inertia, public, encrypted and scroll-only writes keep their original native arguments', () => {
    const { history, calls } = documentHistory();
    for (const data of [null, { page: 2 }, { page: new ArrayBuffer(16) },
        { page: { component: 'Welcome', url: '/', props: { auth: { user: null } } } },
        { page: { airmiusPrivateEntry: 'reference' }, scrollRegions: [] }]) {
        history.replaceState(data, 'label');
        assert.equal(calls.at(-1)[0], data);
        assert.equal(calls.at(-1).length, 2);
    }
});

test('failed native writes and clone errors preserve the last valid reference', () => {
    const { history, restore } = documentHistory();
    history.pushState(invoice(), '');
    const state = history.state;
    assert.throws(() => history.replaceState(invoice(), '', '/denied'), { name: 'SecurityError' });
    assert.throws(() => history.replaceState({ ...invoice(), callback: () => {} }, ''), { name: 'DataCloneError' });
    const bad = invoice();
    bad.page.props.callback = () => {};
    assert.throws(() => history.replaceState(bad, ''), { name: 'DataCloneError' });
    assert.throws(() => history.pushState(invoice()), TypeError);
    assert.throws(() => history.pushState.call({}, invoice(), ''), TypeError);
    assert.deepEqual(restore(state), invoice());
});

test('legacy plaintext and browsers without a secure reference or clone require a fresh request', () => {
    for (const options of [{ crypto: null }, { structuredClone: null }]) {
        const { history, restore } = documentHistory(options);
        assert.equal(restore(invoice()), null);
        assert.equal(history.state.page.airmiusPrivateEntry, null);
        history.pushState(invoice(), '');
        assert.equal(restore(history.state), null);
        assert.deepEqual(history.state.page, { airmiusPrivateEntry: null });
    }
});
