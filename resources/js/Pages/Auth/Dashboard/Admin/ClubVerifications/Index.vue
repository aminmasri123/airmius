<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import ReviewNavigation from '../ReviewNavigation.vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    activeTab: { type: String, default: 'verifications' },
    canManageVerifications: { type: Boolean, default: true },
    canReviewNameClaims: { type: Boolean, default: true },
    canRenameClaimedClubs: { type: Boolean, default: false },
    clubs: Object,
    claims: { type: Object, default: () => ({ data: [], links: [], total: 0 }) },
    query: String,
    verification: String,
    claimStatus: { type: String, default: '' },
    pendingCount: { type: Number, default: 0 },
    openClaimsCount: { type: Number, default: 0 },
})

const page = usePage()
const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source

    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]

    return te(source) ? t(source, params) : source
}
const notice = ref(null)

const currentTab = computed(() => (props.canManageVerifications ? props.activeTab : 'claims'))
const filter = ref(props.verification)
const claimFilter = ref(props.claimStatus)

const switchTab = (tab) => {
    notice.value = null
    router.get(route('admin.club-verifications.index'), {
        tab,
        query: props.query || undefined,
    })
}

const apply = (query) => router.get(route('admin.club-verifications.index'), {
    tab: currentTab.value,
    query: query || undefined,
    verification: currentTab.value === 'verifications' && query !== null ? (filter.value || undefined) : undefined,
    claim_status: currentTab.value === 'claims' && query !== null ? (claimFilter.value || undefined) : undefined,
})

const labels = {
    de: ['Register', 'Deine Notiz ist für den Verein sichtbar. Bei Ablehnung ist sie erforderlich.'],
    en: ['Registry', 'The club can see this note. A rejection requires a note.'],
    fr: ['Registre', 'Le club peut lire cette note. Elle est obligatoire en cas de refus.'],
    ar: ['السجل', 'هذه الملاحظة مرئية للنادي ومطلوبة عند الرفض.'],
}
const copy = computed(() => labels[locale.value] || labels.en)

const forms = reactive({})
watch(() => props.clubs?.data || [], (clubs) => {
    for (const club of clubs) {
        forms[club.id] ??= {
            official_club_number: club.requested_official_club_number || club.official_club_number || '',
            verification_notes: club.verification_notes || '',
            mark_official: Boolean(club.requested_official_club_number || club.official_club_number || club.is_official),
            processing: false,
        }
    }
}, { immediate: true })

const claimForms = reactive({})
const renameForms = reactive({})
watch(() => props.claims?.data || [], (claims) => {
    for (const claim of claims) {
        claimForms[claim.id] = {
            status: claim.status || 'open',
            decision_reason: claim.decision_reason || '',
            admin_note: claim.admin_note || '',
            processing: false,
        }
        renameForms[claim.id] ??= {
            new_name: claim.existing_club ? `${claim.existing_club.name} (Umbenannt)` : '',
            decision_reason: '',
            processing: false,
        }
    }
}, { immediate: true })

const statusLabel = (status) => ({
    pending_verification: tAuto('Wartet auf Prüfung'),
    verified: tAuto('Freigegeben'),
    rejected: tAuto('Abgelehnt'),
}[status] || tAuto(status))

const statusClass = (status) => ({
    pending_verification: 'border-warning/30 bg-warning/10 text-readable-amber',
    verified: 'border-success/30 bg-success/10 text-readable-emerald',
    rejected: 'border-error/30 bg-error/10 text-readable-red',
}[status] || 'border-border bg-muted text-secondary')

const claimStatusLabel = (status) => ({
    open: tAuto('Offen'),
    in_review: tAuto('In Prüfung'),
    resolved: tAuto('Stattgegeben'),
    rejected: tAuto('Abgelehnt'),
}[status] || tAuto(status))

const claimStatusClass = (status) => ({
    open: 'border-warning/30 bg-warning/10 text-readable-amber',
    in_review: 'border-info/30 bg-info/10 text-primary',
    resolved: 'border-success/30 bg-success/10 text-readable-emerald',
    rejected: 'border-error/30 bg-error/10 text-readable-red',
}[status] || 'border-border bg-muted text-secondary')

const dateLabel = (value) => {
    if (!value) return '-'
    return new Intl.DateTimeFormat(localeCode.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value))
}

const submit = (club, action) => {
    const form = forms[club.id]
    form.processing = true
    notice.value = null

    const routeName = action === 'approve'
        ? 'admin.club-verifications.approve'
        : 'admin.club-verifications.reject'

    router.put(route(routeName, club.id), {
        official_club_number: form.official_club_number,
        verification_notes: form.verification_notes,
        mark_official: form.mark_official,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = { type: 'success', message: page.props.flash?.success || tAuto('Änderung gespeichert.') }
        },
        onError: (errors) => {
            notice.value = { type: 'error', message: Object.values(errors)[0] || tAuto('Die Änderung konnte nicht gespeichert werden. Bitte prüfe die Eingaben.') }
        },
        onFinish: () => {
            form.processing = false
        },
    })
}

const submitClaimReview = (claim) => {
    const form = claimForms[claim.id]
    form.processing = true
    notice.value = null

    router.put(route('admin.club-name-claims.review', claim.id), {
        status: form.status,
        decision_reason: form.decision_reason,
        admin_note: form.admin_note,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = { type: 'success', message: page.props.flash?.success || tAuto('Namensanspruch wurde aktualisiert.') }
        },
        onError: (errors) => {
            notice.value = { type: 'error', message: Object.values(errors)[0] || tAuto('Die Änderung konnte nicht gespeichert werden.') }
        },
        onFinish: () => {
            form.processing = false
        },
    })
}

const submitRenameClub = (claim) => {
    const form = renameForms[claim.id]
    form.processing = true
    notice.value = null

    router.put(route('admin.club-name-claims.rename-club', claim.id), {
        new_name: form.new_name,
        decision_reason: form.decision_reason || claimForms[claim.id]?.decision_reason || '',
    }, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = { type: 'success', message: page.props.flash?.success || tAuto('Der bestehende Verein wurde umbenannt.') }
        },
        onError: (errors) => {
            notice.value = { type: 'error', message: Object.values(errors)[0] || tAuto('Umbenennung fehlgeschlagen.') }
        },
        onFinish: () => {
            form.processing = false
        },
    })
}
</script>

<template>
    <Head :title="currentTab === 'claims' ? tAuto('Namensansprüche') : tAuto('Vereinsprüfung')" />

    <div class="space-y-5">
        <section class="surface-card space-y-4 p-5">
            <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-primary">
                        {{ currentTab === 'claims' ? tAuto('Vereins-Namensansprüche') : tAuto('Vereinsprüfung') }}
                    </h1>
                    <p class="mt-1 text-sm text-secondary">
                        {{ currentTab === 'claims'
                            ? tAuto('Gemeldete Namensansprüche prüfen, beantworten und bei Bedarf den Namen durch Admins freigeben.')
                            : tAuto('Neue Vereinsanträge freigeben, ablehnen und Vereinsnummern prüfen.') }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span
                        v-if="canManageVerifications"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary"
                    >
                        {{ pendingCount }} {{ tAuto('Anträge offen') }}
                    </span>
                    <span
                        v-if="canReviewNameClaims"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary"
                    >
                        {{ openClaimsCount }} {{ tAuto('Namensansprüche offen') }}
                    </span>
                </div>
            </div>

            <div v-if="canManageVerifications && canReviewNameClaims" class="flex flex-wrap gap-2 border-t border-border pt-3">
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold transition"
                    :class="currentTab === 'verifications'
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-border bg-card text-primary hover:bg-inputBg'"
                    @click="switchTab('verifications')"
                >
                    <i class="las la-clipboard-check" aria-hidden="true"></i>
                    <span>{{ tAuto('Vereinsanträge') }} ({{ pendingCount }})</span>
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold transition"
                    :class="currentTab === 'claims'
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-border bg-card text-primary hover:bg-inputBg'"
                    @click="switchTab('claims')"
                >
                    <i class="las la-flag" aria-hidden="true"></i>
                    <span>{{ tAuto('Namensansprüche') }} ({{ openClaimsCount }})</span>
                </button>
            </div>
        </section>

        <div
            v-if="notice"
            :role="notice.type === 'error' ? 'alert' : 'status'"
            class="rounded-lg border px-4 py-3 text-sm"
            :class="notice.type === 'success' ? 'border-success/30 bg-success/10 text-readable-emerald' : 'border-error/30 bg-error/10 text-readable-red'"
        >
            {{ notice.message }}
        </div>

        <template v-if="currentTab === 'verifications' && canManageVerifications">
            <ReviewNavigation :items="clubs" :query="query" @search="apply">
                <label class="min-w-0 text-sm font-medium text-primary">
                    {{ t('admin_clubs.filters.verification') }}
                    <select v-model="filter" class="input mt-1 block w-full">
                        <option value="">{{ t('admin_clubs.filters.all_statuses') }}</option>
                        <option v-for="status in ['pending_verification', 'verified', 'rejected']" :key="status" :value="status">{{ statusLabel(status) }}</option>
                    </select>
                </label>
            </ReviewNavigation>

            <section v-if="clubs.data.length" class="space-y-3">
                <article
                    v-for="club in clubs.data"
                    :key="club.id"
                    class="surface-card min-w-0 p-5 [overflow-wrap:anywhere]"
                >
                    <div class="grid gap-5 lg:grid-cols-[1fr_340px]">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-semibold text-primary">{{ club.name }}</h2>
                                <span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="statusClass(club.verification_status)">
                                    {{ statusLabel(club.verification_status) }}
                                </span>
                            </div>

                            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Antragsteller') }}</dt>
                                    <dd class="text-primary">{{ club.owner?.name || '-' }}</dd>
                                    <dd class="text-xs text-secondary">{{ club.owner?.email || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Sportart') }}</dt>
                                    <dd class="text-primary">{{ club.sport_type || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Ort') }}</dt>
                                    <dd class="text-primary">{{ [club.city, club.country].filter(Boolean).join(', ') || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Beantragt am') }}</dt>
                                    <dd class="text-primary">{{ dateLabel(club.verification_requested_at) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Beantragte Vereinsnummer') }}</dt>
                                    <dd class="text-primary">{{ club.requested_official_club_number || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Aktuelle Vereinsnummer') }}</dt>
                                    <dd class="text-primary">{{ club.official_club_number || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ copy[0] }}</dt>
                                    <dd class="text-primary">{{ [club.registry_authority, club.registry_number].filter(Boolean).join(' · ') || '-' }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="min-w-0 space-y-3 rounded-lg border border-border bg-bg p-4">
                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ tAuto('Geprüfte Vereinsnummer') }}</span>
                                <input v-model="forms[club.id].official_club_number" class="input" :placeholder="tAuto('Optional')" />
                            </label>

                            <label class="flex items-start gap-3 text-sm text-primary">
                                <input v-model="forms[club.id].mark_official" type="checkbox" class="mt-1 rounded border-border bg-inputBg" />
                                <span>{{ tAuto('Als offiziellen Verein mit Badge markieren') }}</span>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ tAuto('Notiz') }}</span>
                                <textarea v-model="forms[club.id].verification_notes" maxlength="2000" class="input min-h-24 w-full"></textarea>
                                <span class="block text-xs text-secondary">{{ copy[1] }}</span>
                            </label>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                                    :disabled="forms[club.id].processing"
                                    @click="submit(club, 'approve')"
                                >
                                    {{ tAuto('Freigeben') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-error px-4 py-2 text-sm font-semibold text-readable-red disabled:opacity-50"
                                    :disabled="forms[club.id].processing"
                                    @click="submit(club, 'reject')"
                                >
                                    {{ tAuto('Ablehnen') }}
                                </button>
                                <Link :href="route('auth.clubs.show', club.id)" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                    {{ tAuto('Öffnen') }}
                                </Link>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <section v-else class="surface-card p-8 text-center text-sm text-secondary">
                {{ tAuto('Keine Vereinsanträge vorhanden.') }}
            </section>
        </template>

        <template v-else-if="currentTab === 'claims' && canReviewNameClaims">
            <ReviewNavigation :items="claims" :query="query" @search="apply">
                <label class="min-w-0 text-sm font-medium text-primary">
                    {{ tAuto('Status') }}
                    <select v-model="claimFilter" class="input mt-1 block w-full">
                        <option value="">{{ tAuto('Alle Status') }}</option>
                        <option v-for="status in ['open', 'in_review', 'resolved', 'rejected']" :key="status" :value="status">{{ claimStatusLabel(status) }}</option>
                    </select>
                </label>
            </ReviewNavigation>

            <section v-if="claims.data.length" class="space-y-4">
                <article
                    v-for="claim in claims.data"
                    :key="claim.id"
                    class="surface-card min-w-0 p-5 [overflow-wrap:anywhere]"
                >
                    <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
                        <div class="min-w-0 space-y-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-semibold text-primary">{{ claim.claimed_name }}</h2>
                                <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="claimStatusClass(claim.status)">
                                    {{ claimStatusLabel(claim.status) }}
                                </span>
                                <span class="text-xs text-secondary">{{ dateLabel(claim.created_at) }}</span>
                            </div>

                            <div class="rounded-lg border border-border bg-bg p-3 text-sm text-primary">
                                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Begründung des Antragstellers') }}</p>
                                <p class="mt-1 whitespace-pre-line">{{ claim.reason }}</p>
                            </div>

                            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Antragsteller') }}</dt>
                                    <dd class="text-primary">{{ claim.requester?.name || '-' }}</dd>
                                    <dd class="text-xs text-secondary">{{ claim.requester?.email || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Bestehender Verein') }}</dt>
                                    <dd class="text-primary">
                                        <Link
                                            v-if="claim.existing_club"
                                            :href="claim.existing_club.profile_url"
                                            class="font-semibold text-readable-accent underline-offset-2 hover:underline"
                                        >
                                            {{ claim.existing_club.name }}
                                        </Link>
                                        <span v-else>-</span>
                                    </dd>
                                    <dd v-if="claim.existing_club?.owner" class="text-xs text-secondary">
                                        Owner: {{ claim.existing_club.owner.name }} ({{ claim.existing_club.owner.email }})
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Registerangaben') }}</dt>
                                    <dd class="text-primary">{{ [claim.registry_authority, claim.registry_number].filter(Boolean).join(' · ') || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Vereinsnummer / Website') }}</dt>
                                    <dd class="text-primary">{{ claim.official_club_number || '-' }}</dd>
                                    <dd v-if="claim.website_url" class="text-xs">
                                        <a :href="claim.website_url" target="_blank" rel="noopener noreferrer" class="text-readable-accent underline">
                                            {{ claim.website_url }}
                                        </a>
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Kontakt') }}</dt>
                                    <dd class="text-primary">{{ [claim.contact_email, claim.contact_phone].filter(Boolean).join(' · ') || '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-secondary">{{ tAuto('Nachweisdokument') }}</dt>
                                    <dd>
                                        <a
                                            v-if="claim.has_proof && claim.proof_url"
                                            :href="claim.proof_url"
                                            class="inline-flex items-center gap-1.5 font-semibold text-readable-accent underline"
                                        >
                                            <i class="las la-paperclip" aria-hidden="true"></i>
                                            <span>{{ claim.proof_original_name || tAuto('Nachweis herunterladen') }}</span>
                                        </a>
                                        <span v-else class="text-secondary">-</span>
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="min-w-0 space-y-4">
                            <div class="space-y-3 rounded-lg border border-border bg-bg p-4">
                                <h3 class="text-sm font-semibold text-primary">{{ tAuto('Prüfung & Antwort') }}</h3>
                                <label class="block">
                                    <span class="text-xs font-semibold text-secondary">{{ tAuto('Status') }}</span>
                                    <select v-model="claimForms[claim.id].status" class="input mt-1 w-full">
                                        <option v-for="status in ['open', 'in_review', 'resolved', 'rejected']" :key="status" :value="status">
                                            {{ claimStatusLabel(status) }}
                                        </option>
                                    </select>
                                </label>

                                <label class="block">
                                    <span class="text-xs font-semibold text-secondary">{{ tAuto('Antwort / Begründung an Antragsteller') }}</span>
                                    <textarea
                                        v-model="claimForms[claim.id].decision_reason"
                                        maxlength="2000"
                                        rows="3"
                                        class="input mt-1 w-full"
                                    ></textarea>
                                </label>

                                <label class="block">
                                    <span class="text-xs font-semibold text-secondary">{{ tAuto('Interne Prüfnotiz (nur für Team)') }}</span>
                                    <textarea
                                        v-model="claimForms[claim.id].admin_note"
                                        maxlength="2000"
                                        rows="2"
                                        class="input mt-1 w-full"
                                    ></textarea>
                                </label>

                                <button
                                    type="button"
                                    class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                                    :disabled="claimForms[claim.id].processing"
                                    @click="submitClaimReview(claim)"
                                >
                                    {{ tAuto('Status & Antwort speichern') }}
                                </button>
                            </div>

                            <div
                                v-if="canRenameClaimedClubs && claim.existing_club"
                                class="space-y-3 rounded-lg border border-warning/40 bg-warning/10 p-4"
                            >
                                <h3 class="text-sm font-semibold text-primary">{{ tAuto('Admin-Aktion: Namen freigeben') }}</h3>
                                <p class="text-xs text-secondary">
                                    {{ tAuto('Benennt den bestehenden Verein um, gibt den beanspruchten Namen wieder frei und benachrichtigt den bisherigen Vereins-Owner.') }}
                                </p>
                                <label class="block">
                                    <span class="text-xs font-semibold text-secondary">{{ tAuto('Neuer Name für bestehenden Verein') }}</span>
                                    <input
                                        v-model="renameForms[claim.id].new_name"
                                        type="text"
                                        class="input mt-1 w-full"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="w-full rounded-lg border border-warning bg-card px-4 py-2 text-xs font-semibold text-primary hover:bg-inputBg disabled:opacity-50"
                                    :disabled="renameForms[claim.id].processing"
                                    @click="submitRenameClub(claim)"
                                >
                                    {{ tAuto('Bestehenden Verein umbenennen & Namen freigeben') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <section v-else class="surface-card p-8 text-center text-sm text-secondary">
                {{ tAuto('Keine Namensansprüche vorhanden.') }}
            </section>
        </template>
    </div>
</template>
