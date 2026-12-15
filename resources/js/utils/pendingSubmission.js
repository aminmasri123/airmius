export function submissionRetryHint(locale) {
    return {
        de: 'Die Bestätigung fehlt. Sende die Eingabe hier unverändert erneut, damit sie nur einmal gespeichert wird.',
        en: 'Confirmation is missing. Retry here without changing your entry to avoid saving it twice.',
        fr: 'Confirmation manquante. Réessaie ici sans modifier ta saisie pour éviter un doublon.',
        ar: 'لم يصل التأكيد. أعد الإرسال هنا دون تغيير البيانات لتجنّب تكرار الحفظ.',
    }[locale.split('-')[0]] ?? 'Confirmation missing. Retry here without changing your entry.'
}

export function confirmationMissing(exception) {
    const status = exception?.response?.status
    return !status || status === 408 || status >= 500 || exception.response?.data?.code === 'idempotency_request_processing'
}

// Keep just the unconfirmed attempt in memory. An identical submission after
// confirmation is a new action. Nothing is written to browser storage.
export function pendingSubmission() {
    let pending = null
    function forPayload(payload) {
        const body = JSON.stringify(payload)
        if (pending?.body !== body) {
            const bytes = crypto.getRandomValues(new Uint8Array(16))
            pending = { body, id: Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('') }
        }
        return pending.id
    }
    return {
        forPayload,
        prepare(payload) { return { ...payload, submission_id: forPayload(payload) } },
        clear() { pending = null },
    }
}
