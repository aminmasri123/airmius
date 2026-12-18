<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { confirmDialog } from '@/composables/useConfirmDialog'

defineOptions({ layout: AppLayout })

const { t, te, locale } = useI18n({ useScope: 'global' })
const localeCode = computed(() => String(locale.value || 'de').replace('_', '-'))
const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))
const formatDate = (value) => {
    if (!value) return '-'
    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return value
    return new Intl.DateTimeFormat(localeCode.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}

const props = defineProps({
    settings: {
        type: Object,
        default: () => ({}),
    },
})

const page = usePage()
const maintenance = computed(() => props.settings.maintenance || {})
const billing = computed(() => props.settings.billing || {})
const emailTemplates = computed(() => props.settings.email_templates || [])
const aiTokenStatus = computed(() => props.settings.ai_token_status || {})
const aiProviderTokens = computed(() => aiTokenStatus.value.providers || [])
const aiTokenAlerts = computed(() => aiTokenStatus.value.alerts || [])
const activeEmailKey = ref(emailTemplates.value[0]?.key || null)
const activeEmailTemplate = computed(() => emailTemplates.value.find((template) => template.key === activeEmailKey.value) || emailTemplates.value[0])

const initialEmailTemplates = () => Object.fromEntries(emailTemplates.value.map((template) => [
    template.key,
    {
        subject: template.template.subject || '',
        greeting: template.template.greeting || '',
        body: template.template.body || '',
        action_label: template.template.action_label || '',
    },
]))

const placeholderFor = (variable) => `{{ ${variable} }}`
const billingBrandBadge = computed(() => {
    const rawBrand = String(form.billing_brand_name || 'Airmius').trim()
    const parts = rawBrand.split(/\s+/).filter(Boolean)

    if (parts.length === 0) {
        return 'AI'
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase()
    }

    return `${parts[0].slice(0, 1)}${parts[1].slice(0, 1)}`.toUpperCase()
})

const tokenSeverityClass = (severity) => ({
    success: 'border-success/30 bg-success/10 text-readable-emerald',
    warning: 'border-warning/35 bg-warning/10 text-readable-amber',
    danger: 'border-error/35 bg-error/10 text-readable-red',
    neutral: 'border-border bg-muted text-secondary',
}[severity] || 'border-border bg-card text-secondary')

const tokenDotClass = (severity) => ({
    success: 'bg-success',
    warning: 'bg-warning',
    danger: 'bg-error',
    neutral: 'bg-secondary',
}[severity] || 'bg-secondary')

const tokenExpiryLabel = (token) => {
    if (!token.has_api_key) return t('admin_settings.ai_tokens.no_api_key')
    if (!token.has_model) return t('admin_settings.ai_tokens.no_model')
    if (!token.expires_at) return t('admin_settings.ai_tokens.no_expiry')

    return formatDate(token.expires_at)
}

const tokenStatusLabel = (token) => token.status_key && te(`admin_settings.ai_tokens.status.${token.status_key}`)
    ? t(`admin_settings.ai_tokens.status.${token.status_key}`)
    : (token.status_label || '-')

const tokenMessage = (token) => token.message_key && te(token.message_key)
    ? t(token.message_key)
    : (token.message || '')

const form = useForm({
    maintenance_scenario: maintenance.value.scenario || 'maintenance',
    maintenance_logo_url: maintenance.value.logo_url || '',
    maintenance_logo: null,
    maintenance_ends_at: maintenance.value.ends_at || '',
    maintenance_support_url: maintenance.value.support_url || '',
    maintenance_enabled: Boolean(maintenance.value.enabled),
    maintenance_title: maintenance.value.title || 'Airmius ist gerade im Wartemodus',
    maintenance_message: maintenance.value.message || 'Wir verbessern gerade die Plattform. Bitte versuche es in Kürze erneut.',
    billing_brand_name: billing.value.brand_name || 'Airmius',
    billing_company_name: billing.value.company_name || 'Airmius',
    billing_legal_name: billing.value.legal_name || '',
    billing_company_street: billing.value.company_street || '',
    billing_company_postal_code: billing.value.company_postal_code || '',
    billing_company_city: billing.value.company_city || '',
    billing_company_country: billing.value.company_country || 'Deutschland',
    billing_company_email: billing.value.company_email || '',
    billing_company_website: billing.value.company_website || 'airmius.com',
    billing_tax_number: billing.value.tax_number || '',
    billing_vat_id: billing.value.vat_id || '',
    billing_court: billing.value.court || '',
    billing_registration_number: billing.value.registration_number || '',
    billing_managing_director: billing.value.managing_director || '',
    billing_small_business_notice: billing.value.small_business_notice || '',
    billing_invoice_note: billing.value.invoice_note || '',
    billing_bank_account_holder: billing.value.bank_account_holder || 'Airmius',
    billing_bank_name: billing.value.bank_name || '',
    billing_iban: billing.value.iban || '',
    billing_bic: billing.value.bic || '',
    billing_payment_terms_days: billing.value.payment_terms_days || 14,
    email_templates: initialEmailTemplates(),
})

const uploadPreview = ref('')
const selectLogo = (event) => {
 if (uploadPreview.value) URL.revokeObjectURL(uploadPreview.value)
 form.maintenance_logo = event.target.files[0] || null
 uploadPreview.value = form.maintenance_logo ? URL.createObjectURL(form.maintenance_logo) : ''
}
const presets = {
 development: ['Airmius entsteht gerade', 'Wir arbeiten an neuen Funktionen. Bald kannst du Airmius hier nutzen.'],
 maintenance: ['Wir sind bald wieder da', 'Airmius wird gerade gewartet. Bitte versuche es später erneut.'],
 update: ['Airmius bekommt ein Update', 'Wir spielen Verbesserungen ein. Airmius steht dir bald wieder zur Verfügung.'],
 incident: ['Airmius ist vorübergehend nicht verfügbar', 'Wir arbeiten daran, die Störung zu beheben. Danke für deine Geduld.'],
 custom: null,
}
const selectScenario = () => {
 const preset = presets[form.maintenance_scenario]
 if (preset) [form.maintenance_title, form.maintenance_message] = preset
}
const save = async () => {
    if (form.maintenance_enabled && !maintenance.value.enabled && !(await confirmDialog('Wartemodus aktivieren? Benutzer ohne Verwaltungsberechtigung sehen dann die Warteseite.'))) return
    form.transform(data => ({ ...data, _method: 'put' })).post(route('admin.settings.update'), {
        preserveScroll: true,
        forceFormData: true,
    })
}
</script>

<template>
    <Head :title="t('Systemeinstellungen')" />

    <div class="space-y-5">
        <section class="surface-card overflow-hidden">
            <div class="border-b border-border p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('Admin') }}</p>
                <h1 class="mt-1 text-2xl font-semibold text-primary">{{ t('Systemeinstellungen') }}</h1>
                <p class="mt-2 max-w-2xl text-sm text-secondary">
                    {{ t('Steuere zentrale Plattformfunktionen, die sofort für alle Benutzer wirken.') }}
                </p>
            </div>

            <div v-if="aiTokenAlerts.length" class="border-b border-border bg-bg px-5 py-4">
                <div
                    v-for="alert in aiTokenAlerts"
                    :key="alert.key"
                    class="rounded-lg border p-4"
                    :class="tokenSeverityClass(alert.severity)"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide">{{ t('KI-Anbieter Warnung') }}</p>
                            <h2 class="mt-1 text-base font-semibold">{{ alert.label }}: {{ tokenStatusLabel(alert) }}</h2>
                            <p class="mt-1 text-sm">{{ tokenMessage(alert) }}</p>
                        </div>
                        <span class="rounded-full border border-current/30 px-3 py-1 text-xs font-semibold">
                            {{ t('admin_settings.ai_tokens.expiry') }}: {{ tokenExpiryLabel(alert) }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="grid gap-0 lg:grid-cols-[1fr_22rem]">
                <form class="space-y-5 p-5" @submit.prevent="save">
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-primary">{{ t('KI-Token & Anbieter') }}</h2>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ t('Kontrolliere Ablaufdatum und Konfiguration deiner KI-Anbieter. Tokens werden aus Sicherheitsgründen nie angezeigt.') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-air-blue/15 px-3 py-1 text-xs font-semibold text-readable-accent">
                                {{ formatNumber(aiProviderTokens.length) }} {{ t('Anbieter') }}
                            </span>
                        </div>

                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <div
                                v-for="token in aiProviderTokens"
                                :key="token.key"
                                class="rounded-lg border border-border bg-card p-4"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-primary">{{ token.label }}</p>
                                        <p class="mt-1 text-xs text-secondary">{{ token.model || t('admin_settings.ai_tokens.no_model') }}</p>
                                    </div>
                                    <span class="inline-flex items-center gap-2 rounded-full border px-2.5 py-1 text-xs font-semibold" :class="tokenSeverityClass(token.severity)">
                                        <span class="h-2 w-2 rounded-full" :class="tokenDotClass(token.severity)"></span>
                                        {{ tokenStatusLabel(token) }}
                                    </span>
                                </div>

                                <dl class="mt-4 space-y-2 text-sm">
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-secondary">{{ t('API-Key') }}</dt>
                                        <dd class="font-semibold" :class="token.has_api_key ? 'text-readable-emerald' : 'text-readable-red'">
                                            {{ token.has_api_key ? t('admin_settings.ai_tokens.set') : t('admin_settings.ai_tokens.missing') }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-secondary">{{ t('admin_settings.ai_tokens.expiry') }}</dt>
                                        <dd class="text-right font-semibold text-primary">{{ tokenExpiryLabel(token) }}</dd>
                                    </div>
                                    <div v-if="token.days_remaining !== null" class="flex justify-between gap-3">
                                        <dt class="text-secondary">{{ t('Restzeit') }}</dt>
                                        <dd class="font-semibold text-primary">
                                            {{ token.days_remaining > 0 ? `${formatNumber(token.days_remaining)} ${t('Tage')}` : t('admin_settings.ai_tokens.expired_short') }}
                                        </dd>
                                    </div>
                                </dl>

                                <p class="mt-3 rounded-lg border px-3 py-2 text-xs leading-5" :class="tokenSeverityClass(token.severity)">
                                    {{ tokenMessage(token) }}
                                </p>
                            </div>
                        </div>

                        <p class="mt-3 text-xs text-secondary">
                            {{ t('Airmius prüft die Tokens stündlich per Scheduler und sendet Admin-Benachrichtigungen, wenn ein Anbieter abläuft oder nicht korrekt konfiguriert ist.') }}
                        </p>
                    </div>

                    <div class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-primary">{{ t('Wartemodus') }}</h2>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ t('Wenn aktiv, sehen alle nicht berechtigten Benutzer nur die Warteseite.') }}
                                </p>
                            </div>

                            <label class="inline-flex cursor-pointer items-center gap-3">
                                <span class="text-sm font-semibold text-secondary">
                                    {{ form.maintenance_enabled ? t('Aktiv') : t('Inaktiv') }}
                                </span>
                                <input v-model="form.maintenance_enabled" type="checkbox" class="peer sr-only">
                                <span
                                    class="relative h-7 w-12 rounded-full transition"
                                    :class="form.maintenance_enabled ? 'bg-buttonPrimary' : 'bg-muted'"
                                >
                                    <span
                                        class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition"
                                        :class="{ 'translate-x-5': form.maintenance_enabled }"
                                    ></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="grid gap-4">
                        <div>
                            <label class="block text-sm font-semibold">Szenario</label>
                            <select v-model="form.maintenance_scenario" @change="selectScenario" class="mt-2 mb-5 w-full rounded-lg border-border bg-inputBg">
                              <option value="development">In Entwicklung</option><option value="maintenance">Wartung</option><option value="update">Update</option><option value="incident">Störung</option><option value="custom">Eigener Text</option>
                            </select>
                            <p class="mb-4 text-sm text-secondary">Die Vorlage ändert nur die Texte. Aktiviert wird der Modus erst beim Speichern mit eingeschaltetem Schalter.</p>
                            <label class="block text-sm font-semibold">Logo (PNG, JPG oder WebP, maximal 2 MB)</label>
                            <input type="file" accept="image/png,image/jpeg,image/webp" @change="selectLogo" class="my-3 block w-full" />
                            <p v-if="form.errors.maintenance_logo" class="text-readable-red">{{ form.errors.maintenance_logo }}</p>
                            <label class="block text-sm">Logo-URL (optional; leer = Airmius-Logo)</label>
                            <input v-model="form.maintenance_logo_url" type="url" class="my-2 w-full rounded-lg border-border bg-inputBg" />
                            <p v-if="form.errors.maintenance_logo_url" class="text-readable-red">{{ form.errors.maintenance_logo_url }}</p>
                            <label class="block text-sm">Voraussichtlich verfügbar ab (optional, mit Zeitzone)</label>
                            <input v-model="form.maintenance_ends_at" placeholder="2026-11-05T10:00:00+01:00" class="my-2 w-full rounded-lg border-border bg-inputBg" />
                            <p v-if="form.errors.maintenance_ends_at" class="text-readable-red">{{ form.errors.maintenance_ends_at }}</p>
                            <label class="block text-sm">Support- oder Statusseite (optional)</label>
                            <input v-model="form.maintenance_support_url" type="url" placeholder="https://…" class="my-2 mb-5 w-full rounded-lg border-border bg-inputBg" />
                            <p v-if="form.errors.maintenance_support_url" class="text-readable-red">{{ form.errors.maintenance_support_url }}</p>
                            <label for="maintenance_title" class="text-sm font-semibold text-primary">{{ t('Titel') }}</label>
                            <input
                                id="maintenance_title"
                                v-model="form.maintenance_title"
                                type="text"
                                class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                maxlength="120"
                                required
                            >
                            <p v-if="form.errors.maintenance_title" class="mt-1 text-sm text-readable-red">
                                {{ form.errors.maintenance_title }}
                            </p>
                        </div>

                        <div>
                            <label for="maintenance_message" class="text-sm font-semibold text-primary">{{ t('Nachricht') }}</label>
                            <textarea
                                id="maintenance_message"
                                v-model="form.maintenance_message"
                                rows="4"
                                class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                maxlength="500"
                                required
                            />
                            <p v-if="form.errors.maintenance_message" class="mt-1 text-sm text-readable-red">
                                {{ form.errors.maintenance_message }}
                            </p>
                        </div>
                    </div>

                    <div class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-primary">{{ t('Rechtliche Rechnungsdaten') }}</h2>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ t('Diese Angaben erscheinen auf allen Airmius-PDFs. Leere Felder werden im PDF als Platzhalter markiert.') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-air-orange/15 px-3 py-1 text-xs font-semibold text-readable-orange">
                                PDF
                            </span>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="billing_brand_name" class="text-sm font-semibold text-primary">{{ t('Markenname für PDF-Header') }}</label>
                                <input
                                    id="billing_brand_name"
                                    v-model="form.billing_brand_name"
                                    type="text"
                                    class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                    placeholder="Airmius"
                                    maxlength="120"
                                >
                                <p v-if="form.errors.billing_brand_name" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_brand_name }}
                                </p>
                            </div>
                            <div>
                                <label for="billing_company_name" class="text-sm font-semibold text-primary">{{ t('Marke / Rechnungsname') }}</label>
                                <input id="billing_company_name" v-model="form.billing_company_name" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" placeholder="Airmius">
                            </div>
                            <div>
                                <label for="billing_legal_name" class="text-sm font-semibold text-primary">{{ t('Rechtlicher Firmenname') }}</label>
                                <input id="billing_legal_name" v-model="form.billing_legal_name" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" placeholder="z. B. Airmius GmbH">
                            </div>
                            <div>
                                <label for="billing_company_street" class="text-sm font-semibold text-primary">{{ t('Straße und Hausnummer') }}</label>
                                <input id="billing_company_street" v-model="form.billing_company_street" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div class="grid gap-4 sm:grid-cols-[8rem_1fr]">
                                <div>
                                    <label for="billing_company_postal_code" class="text-sm font-semibold text-primary">{{ t('PLZ') }}</label>
                                    <input id="billing_company_postal_code" v-model="form.billing_company_postal_code" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                </div>
                                <div>
                                    <label for="billing_company_city" class="text-sm font-semibold text-primary">{{ t('Ort') }}</label>
                                    <input id="billing_company_city" v-model="form.billing_company_city" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                </div>
                            </div>
                            <div>
                                <label for="billing_company_country" class="text-sm font-semibold text-primary">{{ t('Land') }}</label>
                                <input id="billing_company_country" v-model="form.billing_company_country" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_company_email" class="text-sm font-semibold text-primary">{{ t('Rechnungs-E-Mail') }}</label>
                                <input id="billing_company_email" v-model="form.billing_company_email" type="email" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_company_website" class="text-sm font-semibold text-primary">{{ t('Website') }}</label>
                                <input id="billing_company_website" v-model="form.billing_company_website" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_managing_director" class="text-sm font-semibold text-primary">{{ t('Vertreten durch') }}</label>
                                <input id="billing_managing_director" v-model="form.billing_managing_director" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_tax_number" class="text-sm font-semibold text-primary">{{ t('Steuernummer') }}</label>
                                <input id="billing_tax_number" v-model="form.billing_tax_number" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_vat_id" class="text-sm font-semibold text-primary">{{ t('USt-IdNr.') }}</label>
                                <input id="billing_vat_id" v-model="form.billing_vat_id" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" placeholder="DE...">
                            </div>
                            <div>
                                <label for="billing_court" class="text-sm font-semibold text-primary">{{ t('Registergericht') }}</label>
                                <input id="billing_court" v-model="form.billing_court" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div>
                                <label for="billing_registration_number" class="text-sm font-semibold text-primary">{{ t('Registernummer') }}</label>
                                <input id="billing_registration_number" v-model="form.billing_registration_number" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="billing_small_business_notice" class="text-sm font-semibold text-primary">{{ t('Kleinunternehmer- / Steuerhinweis') }}</label>
                                <input id="billing_small_business_notice" v-model="form.billing_small_business_notice" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" placeholder="z. B. Gem. § 19 UStG wird keine Umsatzsteuer berechnet.">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="billing_invoice_note" class="text-sm font-semibold text-primary">{{ t('Allgemeiner Rechnungshinweis') }}</label>
                                <input id="billing_invoice_note" v-model="form.billing_invoice_note" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-primary">{{ t('Airmius Zahlung per Überweisung') }}</h2>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ t('Diese Bankdaten werden bei Abo-Zahlung per Rechnung/Überweisung angezeigt.') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-air-blue/15 px-3 py-1 text-xs font-semibold text-readable-accent">
                                Rechnung
                            </span>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="billing_bank_account_holder" class="text-sm font-semibold text-primary">{{ t('Kontoinhaber') }}</label>
                                <input id="billing_bank_account_holder" v-model="form.billing_bank_account_holder" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                <p v-if="form.errors.billing_bank_account_holder" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_bank_account_holder }}
                                </p>
                            </div>

                            <div>
                                <label for="billing_bank_name" class="text-sm font-semibold text-primary">{{ t('Bank') }}</label>
                                <input id="billing_bank_name" v-model="form.billing_bank_name" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                <p v-if="form.errors.billing_bank_name" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_bank_name }}
                                </p>
                            </div>

                            <div>
                                <label for="billing_iban" class="text-sm font-semibold text-primary">{{ t('IBAN') }}</label>
                                <input id="billing_iban" v-model="form.billing_iban" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" placeholder="DE...">
                                <p v-if="form.errors.billing_iban" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_iban }}
                                </p>
                            </div>

                            <div>
                                <label for="billing_bic" class="text-sm font-semibold text-primary">{{ t('BIC') }}</label>
                                <input id="billing_bic" v-model="form.billing_bic" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                <p v-if="form.errors.billing_bic" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_bic }}
                                </p>
                            </div>

                            <div>
                                <label for="billing_payment_terms_days" class="text-sm font-semibold text-primary">{{ t('Zahlungsziel in Tagen') }}</label>
                                <input id="billing_payment_terms_days" v-model="form.billing_payment_terms_days" type="number" min="1" max="60" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                                <p v-if="form.errors.billing_payment_terms_days" class="mt-1 text-sm text-readable-red">
                                    {{ form.errors.billing_payment_terms_days }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-primary">{{ t('E-Mail-Vorlagen') }}</h2>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ t('Bearbeite Betreff, Anrede, Inhalt und Buttontexte aller System-E-Mails.') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-air-blue/15 px-3 py-1 text-xs font-semibold text-readable-accent">
                                {{ formatNumber(emailTemplates.length) }} {{ t('Vorlagen') }}
                            </span>
                        </div>

                        <div class="mt-4 grid gap-4 xl:grid-cols-[18rem_1fr]">
                            <div class="max-h-[34rem] space-y-2 overflow-y-auto pr-1 custom-scrollbar">
                                <button
                                    v-for="template in emailTemplates"
                                    :key="template.key"
                                    type="button"
                                    class="w-full rounded-lg border px-3 py-2 text-left transition"
                                    :class="activeEmailKey === template.key ? 'border-buttonPrimary bg-buttonPrimary/10 text-primary' : 'border-border bg-card text-secondary hover:border-borderHover'"
                                    @click="activeEmailKey = template.key"
                                >
                                    <span class="block text-sm font-semibold">{{ template.label }}</span>
                                    <span class="mt-1 block text-xs leading-5">{{ template.description }}</span>
                                </button>
                            </div>

                            <div v-if="activeEmailTemplate && form.email_templates[activeEmailTemplate.key]" class="space-y-4 rounded-lg border border-border bg-card p-4">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('Aktive Vorlage') }}</p>
                                    <h3 class="mt-1 text-lg font-semibold text-primary">{{ activeEmailTemplate.label }}</h3>
                                    <p class="mt-1 text-sm text-secondary">{{ activeEmailTemplate.description }}</p>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <div>
                                        <label class="text-sm font-semibold text-primary">{{ t('Betreff') }}</label>
                                        <input
                                            v-model="form.email_templates[activeEmailTemplate.key].subject"
                                            type="text"
                                            class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                        >
                                    </div>

                                    <div>
                                        <label class="text-sm font-semibold text-primary">{{ t('Anrede') }}</label>
                                        <input
                                            v-model="form.email_templates[activeEmailTemplate.key].greeting"
                                            type="text"
                                            class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label class="text-sm font-semibold text-primary">{{ t('Inhalt') }}</label>
                                    <textarea
                                        v-model="form.email_templates[activeEmailTemplate.key].body"
                                        rows="10"
                                        class="mt-1 block w-full rounded-lg border-border bg-inputBg font-mono text-sm text-primary"
                                    />
                                    <p class="mt-1 text-xs text-secondary">
                                        {{ t('Jede neue Zeile wird als eigener Absatz in der E-Mail ausgegeben.') }}
                                    </p>
                                </div>

                                <div>
                                    <label class="text-sm font-semibold text-primary">{{ t('Buttontext') }}</label>
                                    <input
                                        v-model="form.email_templates[activeEmailTemplate.key].action_label"
                                        type="text"
                                        class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary"
                                        :placeholder="t('Leer lassen, wenn diese E-Mail keinen Button hat')"
                                    >
                                </div>

                                <div class="rounded-lg border border-border bg-bg p-3">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('Platzhalter') }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span
                                            v-for="variable in activeEmailTemplate.variables"
                                            :key="variable"
                                            class="rounded-lg border border-border bg-card px-2 py-1 font-mono text-xs text-primary"
                                        >
                                            {{ placeholderFor(variable) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="page.props.flash?.success" class="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm text-readable-emerald">
                        {{ page.props.flash.success }}
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="btn-primary"
                            :class="{ 'opacity-60': form.processing }"
                            :disabled="form.processing"
                        >
                            {{ t('Speichern') }}
                        </button>
                    </div>
                </form>

                <aside class="border-t border-border bg-bg p-5 lg:border-l lg:border-t-0">
                    <div class="rounded-lg border border-border bg-card p-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('Vorschau') }}</p>
                        <div class="mt-4 rounded-lg border border-border bg-bg p-5">
                            <img v-if="uploadPreview || form.maintenance_logo_url" :src="uploadPreview || form.maintenance_logo_url" alt="Logo" class="mb-4 max-h-20 max-w-full object-contain" />
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-buttonPrimary text-buttonTextPrimary">
                                <i class="las la-tools text-2xl"></i>
                            </div>
                            <h3 class="mt-4 text-lg font-semibold text-primary">
                                {{ form.maintenance_title }}
                            </h3>
                            <p class="mt-2 text-sm leading-6 text-secondary">
                                {{ form.maintenance_message }}
                            </p>
                            <p v-if="form.maintenance_ends_at" class="mt-4 text-sm">Voraussichtlich verfügbar ab: {{ form.maintenance_ends_at }}</p>
                            <p v-if="form.maintenance_support_url" class="mt-3 text-sm text-readable-accent">Support / Status</p>
                        </div>
                    </div>

                    <div class="mt-4 rounded-lg border border-border bg-card p-4 text-sm text-secondary">
                        {{ t('Benutzer mit der Berechtigung') }} <span class="font-semibold text-primary" translate="no">{{ 'system.manage' }}</span>
                        {{ t('können Airmius weiterhin normal verwenden.') }}
                    </div>

                    <div class="mt-4 rounded-lg border border-border bg-card p-4 text-sm text-secondary">
                        <p class="font-semibold text-primary">{{ t('Überweisungsdaten') }}</p>
                        <dl class="mt-3 space-y-2">
                            <div class="flex justify-between gap-3">
                                <dt>{{ t('Kontoinhaber') }}</dt>
                                <dd class="text-right text-primary">{{ form.billing_bank_account_holder || '-' }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>{{ t('IBAN') }}</dt>
                                <dd class="text-right text-primary">{{ form.billing_iban || '-' }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>{{ t('Zahlungsziel') }}</dt>
                                <dd class="text-right text-primary">{{ formatNumber(form.billing_payment_terms_days) }} {{ t('Tage') }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="mt-4 rounded-lg border border-border bg-card p-4 text-sm text-secondary">
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('PDF-Branding Vorschau') }}</p>
                        <div class="mt-3 flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-lg border border-border bg-buttonPrimary/10 text-sm font-bold text-buttonTextPrimary">
                                {{ billingBrandBadge }}
                            </div>
                            <div>
                                <p class="text-sm font-semibold text-primary">{{ form.billing_brand_name || 'Airmius' }}</p>
                                <p class="text-xs text-secondary">{{ form.billing_company_name || 'Airmius' }}</p>
                                <p class="text-xs text-secondary">{{ form.billing_company_country || 'Deutschland' }}</p>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </section>
    </div>
</template>
