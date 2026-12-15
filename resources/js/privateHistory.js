// When encryption is unavailable, keep only a reference in the browser's
// session history. The data belongs to this document, never to persistent
// storage. An evicted reference must be authorized again by Laravel.
const reference = 'airmiusPrivateEntry';
const capacity = 8;

function isPrivatePage(page) {
    return typeof page?.component === 'string' && typeof page.url === 'string'
        && Boolean(page.props?.auth?.user);
}

export function installPrivateHistory(browser) {
    const history = browser.history;
    if (!history) return null;
    const pages = new Map();
    const scope = browser.crypto?.getRandomValues?.(new Uint32Array(4)).join('-');
    let sequence = 0;

    // Inertia's public navigation events run *after* serialization. They do
    // not cover remembered state. Intercept only this document's two writes
    // and only the authenticated Inertia shape. Leave the prototype alone.
    for (const method of ['pushState', 'replaceState']) {
        const write = history[method];
        Object.defineProperty(history, method, {
            configurable: true, writable: true,
            value: function (...args) {
                if (this !== history || args.length < 2 || !isPrivatePage(args[0]?.page)) {
                    return Reflect.apply(write, this, args);
                }
                const state = args[0];
                const previous = method === 'replaceState' && history.state?.page?.[reference];
                const snapshot = scope && state.page.props.historyContext && browser.structuredClone?.(state.page);
                const id = snapshot ? scope + '-' + (++sequence) : null;
                args[0] = { ...state, page: { [reference]: id } };
                // Commit only after native validation (including origin and
                // URL checks). Failed writes must preserve the previous page.
                const result = Reflect.apply(write, this, args);
                if (previous) pages.delete(previous);
                if (id) pages.set(id, snapshot);
                if (pages.size > capacity) pages.delete(pages.keys().next().value);
                return result;
            },
        });
    }

    return {
        clear(keepContext = null) {
            // A successful workspace visit has already written its new entry.
            const id = history.state?.page?.[reference];
            const current = pages.get(id);
            pages.clear();
            if (keepContext && current?.props.historyContext === keepContext) pages.set(id, current);
        },
        restore(event, context) {
            const entry = event.state?.page;
            if (isPrivatePage(entry)) {
                // Previous application versions may have persisted the full page.
                history.replaceState({ ...event.state, page: { [reference]: null } }, '');
                return false;
            }
            if (!entry || !Object.hasOwn(entry, reference)) return true;
            const page = pages.get(entry[reference]);
            if (!context || page?.props.historyContext !== context || !Object.isExtensible(event)) return false;
            // Supply a fresh clone only to the current navigation. Mutating
            // event.state.page directly can also mutate window.history.state.
            Object.defineProperty(event, 'state', {
                configurable: true, value: { ...event.state, page: browser.structuredClone(page) },
            });
            return true;
        },
    };
}
