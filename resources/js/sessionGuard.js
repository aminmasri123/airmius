import { installPrivateHistory } from './privateHistory.js';
import { writeLocalPreference } from './services/localPreferences.js';

const historyChannel = 'airmius.history';

// Keep live form state in this tab while an unexpected account/workspace
// change is verified. Dialogs can be teleported outside the Inertia root.
function coverPrivatePage(browser, retry) {
    const doc = browser.document;
    if (!doc.body || !doc.head || !doc.createElement) return null;
    const language = doc.documentElement.lang?.split('-')[0];
    const [message, label] = ({
        de: ['Die Sitzung hat sich geändert. Für die Prüfung ist eine Verbindung erforderlich.', 'Erneut prüfen'],
        en: ['The session changed. Connect to verify your access.', 'Check again'],
        fr: ['La session a changé. Connectez-vous au réseau pour vérifier votre accès.', 'Vérifier à nouveau'],
        ar: ['تغيّرت الجلسة. اتصل بالإنترنت للتحقق من صلاحية الوصول.', 'إعادة التحقق'],
    })[language] ?? ['Die Sitzung hat sich geändert. Für die Prüfung ist eine Verbindung erforderlich.', 'Erneut prüfen'];
    const style = doc.createElement('style');
    style.textContent = `
        body > :not([data-session-cover]), body dialog:not([data-session-cover]) { display: none !important; }
        [data-session-cover] { max-width: 32rem; margin: auto; padding: 1.5rem; border: 0;
            border-radius: 1rem; color: #eef6ff; background: #0f2333; font: 1rem/1.5 system-ui,sans-serif; }
        [data-session-cover]::backdrop { background: #07111b; }
        [data-session-cover] button { padding: .8rem 1rem; border: 0; border-radius: .65rem;
            background: #60a5fa; color: #07111b; font-weight: 700; }`;
    const cover = doc.createElement('dialog');
    cover.setAttribute('data-session-cover', '');
    cover.setAttribute('aria-label', message);
    cover.addEventListener('cancel', event => event.preventDefault());
    const text = doc.createElement('p');
    text.setAttribute('role', 'status');
    text.textContent = message;
    const button = doc.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.addEventListener('click', retry);
    cover.append(text, button);
    doc.head.append(style);
    doc.body.append(cover);
    if (typeof cover.showModal === 'function') cover.showModal();
    else cover.setAttribute('open', '');
    return () => {
        cover.close?.();
        cover.remove();
        style.remove();
    };
}

export function notifyLogout() {
    if (writeLocalPreference('logout', Date.now())) return;
    try {
        const signal = new window.BroadcastChannel(historyChannel);
        signal.postMessage('signed-out');
        signal.close();
    } catch { /* Local sign-out already succeeded. Other tabs can check the server. */ }
}

// Inertia needs both primitives to encrypt a history entry. Restricted storage
// and HTTP deployments still use the server context check before restoration.
function supportsEncryptedHistory(browser) {
    if (!browser.crypto?.subtle) return false;
    try {
        browser.sessionStorage.setItem('airmius:history-probe', '1');
        const readable = browser.sessionStorage.getItem('airmius:history-probe') === '1';
        browser.sessionStorage.removeItem('airmius:history-probe');
        return readable;
    } catch { return false; }
}

export function installSessionGuard(router, initialPage, browser = window) {
    let authenticated = Boolean(initialPage.props?.auth?.user);
    let context = initialPage.props?.historyContext ?? null;
    let checking = null;
    let redirecting = false;
    let invalidated = false;
    let uncover = null;
    let encrypted = supportsEncryptedHistory(browser);
    let privateHistory = encrypted ? null : installPrivateHistory(browser);
    const contextKey = 'airmius:history-context';
    const useMemory = () => {
        if (!encrypted) return;
        // Once storage fails, never reuse the old key in this document.
        encrypted = false;
        privateHistory = installPrivateHistory(browser);
    };
    const clearKey = () => {
        if (!encrypted) return;
        try { router.clearHistory(); } catch { useMemory(); }
    };
    const storedContext = () => {
        if (!encrypted) return null;
        try { return browser.sessionStorage.getItem(contextKey); }
        catch { useMemory(); return null; }
    };
    const forget = (keyRotated = false, keepContext = null) => {
        privateHistory?.clear(keepContext);
        router.flushAll?.();
        browser.document.getElementById?.('app')?.removeAttribute('data-page');
        if (!keyRotated) clearKey();
    };
    const rememberContext = () => {
        if (!encrypted) return;
        try {
            if (context) browser.sessionStorage.setItem(contextKey, context);
            else browser.sessionStorage.removeItem(contextKey);
        } catch { useMemory(); }
    };

    if (encrypted && storedContext() !== context) clearKey();
    rememberContext();
    initialPage.encryptHistory = encrypted && authenticated;
    if (!encrypted) initialPage.clearHistory = false;

    router.on('before', event => {
        const visit = event.detail.visit;
        if (visit.url?.origin && visit.url.origin !== browser.location.origin) return;
        if (encrypted && !supportsEncryptedHistory(browser)) useMemory();
        visit.headers = {
            ...visit.headers,
            ...(encrypted ? { 'X-Airmius-History': 'encrypted' } : {}),
            'X-Airmius-History-Context': context ?? 'guest',
        };
    });
    // Permission may also be revoked while the request is in flight.
    // Inertia otherwise touches storage before the success handler runs.
    router.on('beforeUpdate', event => {
        if (encrypted && !supportsEncryptedHistory(browser)) useMemory();
        if (encrypted) return;
        event.detail.page.encryptHistory = false;
        event.detail.page.clearHistory = false;
    });

    const reload = () => {
        if (redirecting) return;
        redirecting = true;
        forget();
        browser.location.reload();
    };
    // Capture before Inertia displays an old plaintext page, or encrypted
    // data after logout. Encrypted entries from a previous workspace also
    // require a new key and Inertia will ask the server for them again.
    browser.addEventListener('popstate', event => {
        if (!event.state?.page) return;
        const restored = !privateHistory || privateHistory.restore(event, invalidated ? null : context);
        const page = event.state.page;
        const stale = invalidated || !restored || (page instanceof ArrayBuffer
            ? !authenticated || !encrypted || storedContext() !== context
            : Boolean(page.props?.auth?.user) !== authenticated
                || (authenticated && (!context || page.props.historyContext !== context)));
        if (!stale) return;
        event.stopImmediatePropagation();
        if (browser.navigator?.onLine !== false) reload();
    }, true);

    const login = () => {
        if (!authenticated || redirecting) return;
        // A form may keep an unsaved draft on screen while authentication is
        // renewed. This never grants access: the server still rejects requests.
        if (browser.CustomEvent && !browser.dispatchEvent(new browser.CustomEvent('airmius:session-expired', { cancelable: true }))) return;
        redirecting = true;
        forget();
        browser.location.replace('/login');
    };
    const check = async () => {
        if (!authenticated || checking || redirecting || browser.document.hidden) return;
        const attempt = checking = {};
        try {
            const response = await browser.fetch('/session-status', {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (attempt !== checking) return;
            if (response.status === 401) login();
            const active = response.headers?.get('X-Airmius-History-Context');
            if (response.status === 204 && active && context && active !== context) reload();
            if (response.status === 204 && active && active === context) {
                invalidated = false;
                uncover?.();
                uncover = null;
            }
        } catch (_) {
            // Offline and server failures must not sign out a valid session.
        } finally { if (attempt === checking) checking = null; }
    };
    // A replacement session may be established before a suspended tab can
    // run its heartbeat. This signal can only invalidate, never authorize.
    let channel;
    try {
        if (browser.BroadcastChannel) {
            channel = new browser.BroadcastChannel(historyChannel);
            channel.onmessage = ({ data }) => {
                if (!authenticated || !context || !data || data === context) return;
                checking = null;
                invalidated = true;
                forget();
                uncover ??= coverPrivatePage(browser, () => {
                    checking = null;
                    void check();
                });
                void check();
            };
            if (context) channel.postMessage(context);
        }
    } catch { /* Cross-tab communication may be disabled. */ }
    router.on('success', (event) => {
        const page = event.detail.page;
        // A delayed Inertia response is not a session-status result.
        if (invalidated) {
            forget();
            void check();
            return;
        }
        authenticated = Boolean(page.props?.auth?.user);
        const next = page.props?.historyContext ?? null;
        if (next !== context) {
            checking = null;
            invalidated = false;
            context = next;
            // Inertia has already rotated its key before saving the new page.
            forget(page.clearHistory, next);
            rememberContext();
            if (next) {
                try { channel?.postMessage(next); } catch { /* Server probe remains available. */ }
            }
        }
    });
    router.on('invalid', (event) => {
        const response = event.detail.response;
        if (response.status === 409 && response.headers?.['x-airmius-history-refresh'] === '1') {
            event.preventDefault();
            reload();
            return;
        }
        if (authenticated && [401, 419].includes(event.detail.response.status)) {
            event.preventDefault();
            login();
        }
    });
    browser.axios?.interceptors.response.use(response => response, error => {
        if (error.response?.status === 401) login();
        return Promise.reject(error);
    });
    browser.setInterval(check, 30000);
    browser.addEventListener('storage', event => {
        if (authenticated && event.key === 'logout' && event.newValue) {
            invalidated = true;
            checking = null;
            uncover ??= coverPrivatePage(browser, check);
            forget();
            browser.location.replace('/');
        }
    });
    browser.addEventListener('online', check);
    // A whole document restored from the back/forward cache bypasses both
    // the Inertia visit and popstate. Never paint its previous private DOM.
    browser.addEventListener('pagehide', event => {
        if (event.persisted && authenticated) {
            redirecting = false;
            checking = null;
            const app = browser.document.getElementById?.('app');
            if (app) app.hidden = true;
        }
    });
    browser.addEventListener('pageshow', event => {
        if (event.persisted && authenticated) reload();
    });
    browser.addEventListener('focus', check);
    browser.document.addEventListener('visibilitychange', check);
}
