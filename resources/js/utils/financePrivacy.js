/**
 * Privacy & tenant-isolation utilities for sensitive club finance views.
 */

export function maskIban(iban) {
    if (!iban || typeof iban !== 'string') {
        return '';
    }

    const normalized = iban.replace(/\s+/g, '').toUpperCase();
    if (normalized.length <= 8) {
        return '•'.repeat(normalized.length);
    }

    const prefix = normalized.slice(0, 4);
    const suffix = normalized.slice(-4);
    const maskedMiddle = '•'.repeat(Math.max(4, normalized.length - 8));

    return `${prefix} ${maskedMiddle.replace(/(.{4})/g, '$1 ').trim()} ${suffix}`;
}

export function clearSensitiveFinanceState(storageKeys = []) {
    if (typeof window === 'undefined') {
        return;
    }

    for (const key of storageKeys) {
        try {
            window.sessionStorage?.removeItem(key);
        } catch {
            // Ignore storage access errors in restricted browser contexts.
        }
    }
}

export function createInactivityMaskTimer(timeoutMs, onMask) {
    let timerId = null;

    const reset = () => {
        if (timerId !== null) {
            clearTimeout(timerId);
        }
        timerId = setTimeout(() => {
            if (typeof onMask === 'function') {
                onMask();
            }
        }, Math.max(1000, Number(timeoutMs) || 300000));
    };

    const stop = () => {
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
    };

    return { reset, stop };
}
