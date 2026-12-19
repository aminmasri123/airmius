<script setup>
import { computed, ref, nextTick, onMounted } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import sponsorWorkspaceMessages from './messages.json'

defineOptions({ layout: AppLayout })

const props = defineProps({
    workspace: { type: Object, required: true },
})

const page = usePage()
const { t } = useI18n({
    inheritLocale: true,
    messages: sponsorWorkspaceMessages,
})
const profileOpen = ref(false)
const partnershipOpen = ref(false)
const partnershipHelpOpen = ref(false)
const deliverableOpen = ref(false)
const deliverablePartner = ref(null)
const deliverableId = ref(null)
const evidenceImages = (item) => (item?.evidence_images || []).filter(
    image => typeof image === 'string' && image.startsWith('data:image/jpeg;base64,'),
)
const currentImages = computed(() => evidenceImages(
    deliverablePartner.value?.deliverables?.find(item => item.id === deliverableId.value),
))
const textRequired = computed(() => deliverableForm.value.status === 'fulfilled' && !currentImages.value.length)
const deliverableSaving = ref(false)
const sponsorNotified = ref(false)
const deliverableError = ref('')
const deliverableForm = ref({ title: '', location: '', due_at: '', status: 'planned', fulfillment_evidence: '' })
const activeSection = ref(typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('section') === 'partnerships' ? 'partnerships' : 'overview')
const logoUploadPreviews = ref({})
const previewErrors = ref({})
const previewLogo = (variant, value) => {
    const url = value.trim()
    const valid = /^https?:\/\//i.test(url)
    logoUploadPreviews.value[variant] = valid ? url : ''
    previewErrors.value[variant] = Boolean(url && !valid)
}
const organizations = computed(() => props.workspace.organizations || [])
const currentOrganization = computed(() => props.workspace.current_organization || null)
const pendingInvitations = computed(() => props.workspace.pending_invitations || [])
const team = computed(() => props.workspace.team || [])
const activities = computed(() => props.workspace.activities || [])
const summary = computed(() => props.workspace.summary || {})
const targetParams = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '')
const targetDeliverableId = Number(targetParams.get('deliverable_id')) || null
const targetPartnershipId = Number(targetParams.get('partnership_id')) || null
const targetClubId = Number(targetParams.get('club_id')) || null
const isTargetPartner = (partner) => targetDeliverableId
    ? (!targetClubId || Number(partner.club?.id) === targetClubId) &&
        partner.deliverables?.some((item) => Number(item.id) === targetDeliverableId)
    : targetPartnershipId && Number(partner.id) === targetPartnershipId
const partners = computed(() => [...(props.workspace.partners || [])]
    .sort((a, b) => Number(Boolean(isTargetPartner(b))) - Number(Boolean(isTargetPartner(a)))))
onMounted(async () => {
    if (!targetDeliverableId && !targetPartnershipId) return
    activeSection.value = 'partnerships'
    await nextTick()
    const target = targetDeliverableId ? 'deliverable-' + targetDeliverableId : 'partnership-' + targetPartnershipId
    document.getElementById(target)?.scrollIntoView({ block: 'center' })
})
const incomingInquiries = computed(() => props.workspace.incoming_inquiries || [])
const inquiryReply = ref({ id: null, decision: 'interested', note: '' })
const replyInquiry = () => {
    if (!inquiryReply.value.id) return
    router.post(route('auth.sponsor-workspace.inquiries.respond', inquiryReply.value.id), {
        decision: inquiryReply.value.decision,
        note: inquiryReply.value.note,
    }, { preserveScroll: true, onSuccess: () => { inquiryReply.value = { id: null, decision: 'interested', note: '' } } })
}
const ignoreInquiry = (inquiry) => {
    if (!window.confirm('Diese Anfrage wirklich ignorieren? Der Verein erhält keine Benachrichtigung.')) return
    router.post(route('auth.sponsor-workspace.inquiries.respond', inquiry.id), {
        decision: 'ignored',
        note: '',
    }, { preserveScroll: true })
}
const deleteInquiry = (inquiry) => {
    if (!window.confirm('Diese Anfrage aus dem Sponsor-Cockpit löschen?')) return
    router.delete(route('auth.sponsor-workspace.inquiries.destroy', inquiry.id), { preserveScroll: true })
}
const campaigns = computed(() => props.workspace.campaigns || [])
const growth = computed(() => props.workspace.growth || { stages: [], attention: {} })
const growthStages = computed(() => growth.value.stages || [])
const deals = computed(() => props.workspace.deals || [])
const assets = computed(() => props.workspace.assets || [])
const assetFormatFilter = ref('all')
const filteredAssets = computed(() => {
    if (assetFormatFilter.value === 'all') return assets.value
    return assets.value.filter(asset => String(asset.format || '').toLowerCase().includes(assetFormatFilter.value))
})
const isSafeHttpUrl = (value) => typeof value === 'string' && /^https?:\/\//i.test(value.trim())
const budgetBarTone = (level) => level === 'exhausted'
    ? 'bg-red-500'
    : level === 'warning'
        ? 'bg-amber-500'
        : 'bg-emerald-500'
const exportCampaignsCsv = () => {
    if (typeof window === 'undefined' || !campaigns.value.length) return
    const headers = ['ID', 'Name', 'Status', 'Impressionen', 'Klicks', 'CTR (%)', 'Budget (EUR)', 'Ausgegeben (EUR)', 'Leads (28T)', 'Verkaeufe (28T)']
    const rows = campaigns.value.map(c => [
        c.id,
        `"${String(c.headline || c.name || '').replace(/"/g, '""')}"`,
        c.display_status || c.status || '',
        c.impressions || 0,
        c.clicks || 0,
        c.ctr || 0,
        ((c.budget_cents || 0) / 100).toFixed(2),
        ((c.spent_cents || 0) / 100).toFixed(2),
        c.leads_28d || 0,
        c.sales_28d || 0,
    ])
    const csv = [headers.join(';'), ...rows.map(r => r.join(';'))].join('\n')
    const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `airmius-kampagnen-${new Date().toISOString().slice(0, 10)}.csv`
    link.click()
    URL.revokeObjectURL(url)
}
const agencyBriefs = computed(() => props.workspace.agency_briefs || [])
const outcomeTimeline = computed(() => props.workspace.outcome_timeline || [])
const capabilities = computed(() => props.workspace.capabilities || {})
const canAssignAdmin = computed(() => currentOrganization.value?.role === 'owner')
const canManageMember = member => capabilities.value.manage_team && member.role !== 'owner'
    && (member.role !== 'administrator' || canAssignAdmin.value)
const canTransferOwnership = member => capabilities.value.transfer_ownership === true
    && member.role !== 'owner' && member.status === 'active' && !member.is_current_user
const ownProfile = computed(() => props.workspace.own_profile || null)
const partnershipClubs = computed(() => props.workspace.partnership_clubs || [])
const locale = computed(() => page.props.locale || 'de-DE')
const numberFormat = computed(() => new Intl.NumberFormat(locale.value))
const percentFormat = computed(() => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }))
const currencyFormat = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }))
const sectionTabs = computed(() => [
    { key: 'overview', label: t('Übersicht'), icon: 'las la-th-large' },
    { key: 'campaigns', label: t('Kampagnen'), icon: 'las la-bullhorn' },
    { key: 'partnerships', label: t('Partnerschaften'), icon: 'las la-handshake' },
    { key: 'materials', label: t('Material'), icon: 'las la-photo-video' },
    { key: 'team', label: t('Team & Zugänge'), icon: 'las la-users-cog' },
])

const profileForm = useForm({
    sponsor_id: currentOrganization.value?.id || null,
    name: ownProfile.value?.name || '',
    legal_name: ownProfile.value?.legal_name || '',
    country_code: ownProfile.value?.country_code || 'DE',
    region: ownProfile.value?.region || '',
    city: ownProfile.value?.city || '',
    registration_number: ownProfile.value?.registration_number || '',
    vat_id: ownProfile.value?.vat_id || '',
    rule_legal_accuracy: Boolean(ownProfile.value?.legal_accuracy_accepted),
    rule_data_privacy: Boolean(ownProfile.value?.data_privacy_accepted),
    contact_name: ownProfile.value?.contact_name || '',
    email: ownProfile.value?.email || page.props.auth?.user?.email || '',
    website: ownProfile.value?.website || '',
    logo: ownProfile.value?.logo || '',
    logo_light: ownProfile.value?.logo_light || '',
    logo_dark: ownProfile.value?.logo_dark || '',
})
const inviteForm = useForm({
    sponsor_id: currentOrganization.value?.id || null,
    email: '',
    role: 'viewer',
})
const logoUploadForm = useForm({
    sponsor_id: currentOrganization.value?.id || null,
    variant: 'primary',
    logo: null,
})
const partnershipForm = useForm({
    sponsor_id: currentOrganization.value?.id || null,
    club_id: '',
    starts_at: '',
    ends_at: '',
    package_code: '',
    rights_text: '',
    individual_offer_terms: '',
    renewal_deadline: '',
    renewal_notice_days: '',
    budget_cents: null,
})

const statCards = computed(() => [
    { key: 'partners', label: t('Partnerschaften'), value: numberFormat.value.format(summary.value.active_partners || 0), sub: t('{count} insgesamt', { count: numberFormat.value.format(summary.value.partners || 0) }), icon: 'las la-handshake', tone: 'from-violet-500/20 to-violet-500/5' },
    { key: 'campaigns', label: t('Aktive Kampagnen'), value: numberFormat.value.format(summary.value.active_campaigns || 0), sub: t('{count} insgesamt', { count: numberFormat.value.format(summary.value.campaigns || 0) }), icon: 'las la-bullhorn', tone: 'from-sky-500/20 to-sky-500/5' },
    { key: 'reach', label: t('Impressionen'), value: numberFormat.value.format(summary.value.impressions || 0), sub: t('Gemessene Sichtkontakte'), icon: 'las la-eye', tone: 'from-cyan-500/20 to-cyan-500/5' },
    { key: 'clicks', label: t('Klicks'), value: numberFormat.value.format(summary.value.clicks || 0), sub: `${percentFormat.value.format(summary.value.ctr || 0)} % CTR`, icon: 'las la-mouse-pointer', tone: 'from-emerald-500/20 to-emerald-500/5' },
    { key: 'budget', label: t('Kampagnenbudget'), value: currencyFormat.value.format((summary.value.budget_cents || 0) / 100), sub: t('{amount} eingesetzt', { amount: currencyFormat.value.format((summary.value.spent_cents || 0) / 100) }), icon: 'las la-wallet', tone: 'from-amber-500/20 to-amber-500/5' },
    { key: 'open-budget', label: t('Offenes Budget'), value: currencyFormat.value.format((summary.value.open_budget_cents || 0) / 100), sub: t('Noch verfügbar'), icon: 'las la-coins', tone: 'from-teal-500/20 to-teal-500/5' },
    { key: 'approvals', label: t('Ausstehende Freigaben'), value: numberFormat.value.format(summary.value.pending_approvals || 0), sub: t('Benötigen Aufmerksamkeit'), icon: 'las la-user-check', tone: 'from-orange-500/20 to-orange-500/5' },
    { key: 'requests', label: t('Neue Vereinsanfragen'), value: numberFormat.value.format(summary.value.new_club_requests || 0), sub: t('Offene Anfragen'), icon: 'las la-inbox', tone: 'from-blue-500/20 to-blue-500/5' },
    { key: 'outcomes', label: t('sponsor_workspace.outcomes_28d'), value: numberFormat.value.format((summary.value.leads_28d || 0) + (summary.value.sales_28d || 0)), sub: t('sponsor_workspace.leads_sales', { leads: summary.value.leads_28d || 0, sales: summary.value.sales_28d || 0 }), icon: 'las la-bullseye', tone: 'from-fuchsia-500/20 to-fuchsia-500/5' },
    { key: 'roas', label: t('sponsor_workspace.metric_roas'), value: summary.value.roas_28d == null ? '–' : `${percentFormat.value.format(summary.value.roas_28d)}×`, sub: t('sponsor_workspace.value_28d', { amount: currencyFormat.value.format((summary.value.conversion_value_cents_28d || 0) / 100) }), icon: 'las la-chart-line', tone: 'from-lime-500/20 to-lime-500/5' },
])

const maxTimelineOutcomes = computed(() => Math.max(1, ...outcomeTimeline.value.map((row) => (row.leads || 0) + (row.sales || 0))))
const stageIcon = (key) => ({
    brief: 'las la-clipboard-list',
    deal: 'las la-handshake',
    asset: 'las la-photo-video',
    campaign: 'las la-bullhorn',
    outcome: 'las la-chart-line',
}[key] || 'las la-circle')
const dealStateLabel = (state) => t(`sponsor_workspace.deal_${state || 'ready'}`)
const deliverableStatusLabel = (status) => ({
    planned: t('Geplant'),
    in_progress: t('In Bearbeitung'),
    fulfilled: t('Erfüllt'),
    waived: t('Entfallen'),
    cancelled: t('Abgebrochen'),
}[status] || status)

const statusLabel = (status) => ({
    active: t('Aktiv'),
    upcoming: t('Startet bald'),
    ended: t('Beendet'),
    draft: t('Entwurf'),
    pending_review: t('In Prüfung'),
    pending_club_review: t('Vereinsfreigabe ausstehend'),
    paused: t('Pausiert'),
    completed: t('Abgeschlossen'),
    rejected: t('Abgelehnt'),
    withdrawn: t('Zurückgezogen'),
    verified: t('sponsor_workspace.verified'),
}[status] || status || t('Offen'))

const statusTone = (status) => ({
    active: 'border-success/30 bg-success/10 text-readable-emerald',
    upcoming: 'border-air-blue/30 bg-air-blue/10 text-readable-accent',
    pending_review: 'border-warning/30 bg-warning/10 text-readable-amber',
    pending_club_review: 'border-warning/30 bg-warning/10 text-readable-amber',
    paused: 'border-warning/30 bg-warning/10 text-readable-amber',
    ended: 'border-border bg-inputBg text-secondary',
    completed: 'border-border bg-inputBg text-secondary',
    rejected: 'border-error/30 bg-error/10 text-readable-red',
    withdrawn: 'border-border bg-inputBg text-secondary',
    verified: 'border-success/30 bg-success/10 text-readable-emerald',
}[status] || 'border-border bg-inputBg text-secondary')

const formatDate = (value) => value
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(value))
    : t('Offen')

const openProfile = () => {
    const profile = ownProfile.value || {}
    profileForm.defaults({
        name: profile.name || '',
        legal_name: profile.legal_name || '',
        country_code: profile.country_code || 'DE',
        region: profile.region || '',
        city: profile.city || '',
        registration_number: profile.registration_number || '',
        vat_id: profile.vat_id || '',
        rule_legal_accuracy: Boolean(profile.legal_accuracy_accepted),
        rule_data_privacy: Boolean(profile.data_privacy_accepted),
        contact_name: profile.contact_name || '',
        email: profile.email || page.props.auth?.user?.email || '',
        website: profile.website || '',
        logo: profile.logo || '',
        logo_light: profile.logo_light || '',
        logo_dark: profile.logo_dark || '',
    })
    profileForm.reset()
    profileForm.clearErrors()
    logoUploadForm.clearErrors()
    previewErrors.value = {}
    logoUploadPreviews.value = {
        primary: profile.logo || '',
        light: profile.logo_light || profile.logo || '',
        dark: profile.logo_dark || profile.logo || '',
    }
    profileOpen.value = true
}

const uploadLogo = (event, variant) => {
    const file = event.target.files?.[0]
    if (!file || !currentOrganization.value?.id || logoUploadForm.processing || profileForm.processing) return
    event.target.value = ''
    logoUploadForm.sponsor_id = currentOrganization.value.id
    logoUploadForm.variant = variant
    logoUploadForm.logo = file
    logoUploadForm.post(route('auth.sponsor-workspace.profile.logo'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: ({ props }) => {
            const field = variant === 'primary' ? 'logo' : `logo_${variant}`
            const value = props.workspace?.own_profile?.[field]
            if (!value) return
            profileForm[field] = value
            previewLogo(variant, value)
            profileForm.clearErrors(field)
        },
        onFinish: () => logoUploadForm.reset('logo'),
    })
}

const submitProfile = () => {
    if (profileForm.processing || logoUploadForm.processing) return
    profileForm.put(route('auth.sponsor-workspace.profile.update'), {
        preserveScroll: true,
        onSuccess: () => { profileOpen.value = false },
    })
}

const openPartnership = () => {
    partnershipForm.sponsor_id = currentOrganization.value?.id || null
    partnershipForm.clearErrors()
    partnershipOpen.value = true
}

const submitPartnership = () => {
    partnershipForm
        .transform((data) => ({
            ...data,
            rights_package: data.rights_text.split(',').map((value) => value.trim()).filter(Boolean),
            renewal_notice_days: data.renewal_notice_days === '' ? null : Number(data.renewal_notice_days),
        }))
        .post(route('auth.sponsor-workspace.partnerships.store'), {
            preserveScroll: true,
            onSuccess: () => {
                partnershipOpen.value = false
                partnershipForm.reset()
                activeSection.value = 'partnerships'
            },
        })
}

const withdrawPartnership = (partner) => {
    if (!window.confirm(t('Partnerschaftsanfrage wirklich zurückziehen?'))) return
    router.delete(route('auth.sponsor-workspace.partnerships.withdraw', partner.id), { preserveScroll: true })
}

const openDeliverable = (partner, deliverable = null) => {
    sponsorNotified.value = false
    deliverablePartner.value = partner
    deliverableId.value = deliverable?.id || null
    deliverableForm.value = {
        title: deliverable?.title || '',
        location: deliverable?.location || '',
        due_at: deliverable?.due_at || '',
        status: deliverable?.status || 'planned',
        fulfillment_evidence: deliverable?.fulfillment_evidence || '',
    }
    deliverableError.value = ''
    deliverableOpen.value = true
}

const notifySponsor = async () => {
    const partner = deliverablePartner.value
    if (!partner || !deliverableId.value || deliverableSaving.value || sponsorNotified.value) return
    deliverableSaving.value = true
    deliverableError.value = ''
    try {
        await window.axios.post(route('auth.sponsor-workspace.deliverables.notify', [partner.sponsor.id, deliverableId.value]), { club_id: partner.club.id })
        sponsorNotified.value = true
    } catch (error) {
        deliverableError.value = error.response?.data?.message || t('Benachrichtigung fehlgeschlagen')
    } finally {
        deliverableSaving.value = false
    }
}
const saveDeliverable = async () => {
    const partner = deliverablePartner.value
    if (!partner || deliverableSaving.value) return
    deliverableSaving.value = true
    deliverableError.value = ''
    const payload = { ...deliverableForm.value, club_id: partner.club.id }
    try {
        if (deliverableId.value) {
            await window.axios.put(route('auth.sponsor-workspace.deliverables.update', [partner.sponsor.id, deliverableId.value]), payload)
        } else {
            await window.axios.post(route('auth.sponsor-workspace.deliverables.store', partner.sponsor.id), payload)
        }
        deliverableOpen.value = false
        router.reload({ only: ['workspace'], preserveScroll: true })
    } catch (error) {
        deliverableError.value = Object.values(error.response?.data?.errors || {}).flat()[0] || error.response?.data?.message || t('Speichern fehlgeschlagen')
    } finally {
        deliverableSaving.value = false
    }
}

const deleteDeliverable = async (partner, deliverable) => {
    if (!window.confirm(t('Leistung wirklich löschen?'))) return
    try {
        await window.axios.delete(route('auth.sponsor-workspace.deliverables.destroy', [partner.sponsor.id, deliverable.id]))
        router.reload({ only: ['workspace'], preserveScroll: true })
    } catch (error) {
        window.alert(error.response?.data?.message || t('Löschen fehlgeschlagen'))
    }
}

const switchOrganization = (event) => {
    const sponsorId = Number(event.target.value)
    if (!sponsorId || sponsorId === currentOrganization.value?.id) return
    router.get(route('auth.sponsor-workspace.index'), { sponsor_id: sponsorId }, { preserveScroll: false })
}

const submitInvitation = () => {
    inviteForm.sponsor_id = currentOrganization.value?.id || null
    inviteForm.post(route('auth.sponsor-workspace.team.invite'), {
        preserveScroll: true,
        onSuccess: () => inviteForm.reset('email'),
    })
}

const answerInvitation = (invitation, accept) => {
    router.post(route(`auth.sponsor-workspace.team.${accept ? 'accept' : 'decline'}`, invitation.id), {}, { preserveScroll: true })
}

const updateMemberRole = (member, input) => {
    const role = input.value
    input.value = member.role
    if (role === member.role || !window.confirm(t('Zugriffsrolle wirklich ändern?'))) return
    router.patch(route('auth.sponsor-workspace.team.update', member.id), { role, confirmed: true }, { preserveScroll: true })
}

const removeMember = (member) => {
    if (!window.confirm(t('Mitarbeiterzugang wirklich entfernen? Diese Aktion wird protokolliert.'))) return
    router.delete(route('auth.sponsor-workspace.team.destroy', member.id), { data: { confirmed: true }, preserveScroll: true })
}

const transferOwnership = (member) => {
    if (!window.confirm(t('Inhaberschaft wirklich übertragen? Du bleibst anschließend als Administrator im Arbeitsbereich. Diese Aktion wird protokolliert.'))) return
    router.post(route('auth.sponsor-workspace.team.transfer-ownership', member.id), { confirmed: true }, { preserveScroll: true })
}

const roleLabel = (role) => ({
    owner: t('Inhaber'),
    administrator: t('Administrator'),
    campaign_manager: t('Kampagnenmanager'),
    finance: t('Finanzen'),
    viewer: t('Betrachter'),
}[role] || role)
</script>

<template>
    <Head :title="t('Sponsor-Cockpit')" />

    <div class="space-y-5">
        <section v-if="organizations.length" class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Sponsor-Organisation') }}</p>
                <p class="mt-1 truncate text-lg font-bold text-primary">{{ currentOrganization?.name }}</p>
                <p class="text-xs text-secondary">{{ roleLabel(currentOrganization?.role) }}</p>
            </div>
            <label v-if="organizations.length > 1" class="w-full sm:w-72">
                <span class="sr-only">{{ t('Arbeitsbereich wechseln') }}</span>
                <select :value="currentOrganization?.id" class="min-h-11 w-full rounded-lg border-border bg-inputBg font-bold text-primary" @change="switchOrganization">
                    <option v-for="organization in organizations" :key="organization.id" :value="organization.id">{{ organization.name }}</option>
                </select>
            </label>
        </section>

        <section v-if="pendingInvitations.length" class="rounded-lg border border-buttonPrimary/40 bg-buttonPrimary/10 p-4">
            <p class="font-bold text-primary">{{ t('Offene Sponsor-Einladungen') }}</p>
            <div class="mt-3 space-y-2">
                <div v-for="invitation in pendingInvitations" :key="invitation.id" class="flex flex-col gap-3 rounded-lg border border-border bg-card p-3 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-primary">{{ invitation.sponsor?.name }}</p>
                        <p class="text-xs text-secondary">{{ roleLabel(invitation.role) }}</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="answerInvitation(invitation, false)">{{ t('Ablehnen') }}</button>
                        <button type="button" class="min-h-10 rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" @click="answerInvitation(invitation, true)">{{ t('Annehmen') }}</button>
                    </div>
                </div>
            </div>
        </section>

        <section class="surface-card overflow-hidden">
            <div class="grid gap-5 p-5 lg:grid-cols-[1fr_auto] lg:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ t('Sponsoring & Reichweite') }}</p>
                    <h1 class="mt-2 text-2xl font-bold text-primary md:text-3xl">{{ t('Sponsor-Cockpit') }}</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                        {{ t('Steuere dein Markenprofil, Partnerschaften und Kampagnen. Reichweite und Wirkung bleiben dabei jederzeit nachvollziehbar.') }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        v-if="capabilities.edit_own_profile"
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary transition hover:border-borderHover"
                        @click="openProfile"
                    >
                        <i class="las la-building"></i>
                        {{ ownProfile ? t('Markenprofil bearbeiten') : t('Markenprofil anlegen') }}
                    </button>
                    <Link
                        v-if="capabilities.manage_campaigns"
                        :href="route('auth.commerce.index', { tab: 'ads', sponsor_id: currentOrganization?.id })"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary"
                    >
                        <i class="las la-plus"></i>
                        {{ t('Kampagne erstellen') }}
                    </Link>
                    <Link
                        :href="route('auth.sponsor-applications.create')"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary transition hover:border-borderHover"
                    >
                        <i class="las la-clipboard-check"></i>
                        {{ t('Antrag & Verifizierung') }}
                    </Link>
                </div>
            </div>

            <div v-if="capabilities.edit_own_profile && !ownProfile" class="border-t border-amber-400/30 bg-amber-500/10 px-5 py-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-bold text-primary">{{ t('Dein Markenprofil ist noch nicht vollständig') }}</p>
                        <p class="mt-1 text-sm text-secondary">{{ t('Füge Logo, Website und Kontakt hinzu, damit Vereine und Sportler deine Marke klar erkennen.') }}</p>
                    </div>
                    <button type="button" class="shrink-0 text-sm font-bold text-readable-accent" @click="openProfile">
                        {{ t('Jetzt einrichten') }}
                    </button>
                </div>
            </div>
            <div v-else-if="ownProfile" class="flex flex-col gap-2 border-t border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-bold text-primary">{{ t('sponsor_workspace.verification_title') }}</p>
                    <p class="mt-1 text-sm text-secondary">{{ t(`sponsor_workspace.verification_${ownProfile.verification_status || 'pending_review'}`) }}</p>
                    <p v-if="ownProfile.verification_note" class="mt-1 text-sm text-readable-amber">{{ ownProfile.verification_note }}</p>
                </div>
                <span class="w-fit rounded-full border px-3 py-1 text-xs font-bold" :class="statusTone(ownProfile.verification_status)">{{ statusLabel(ownProfile.verification_status) }}</span>
            </div>
        </section>

        <nav class="sticky top-2 z-20 overflow-x-auto rounded-lg border border-border bg-card/95 p-2 shadow-lg backdrop-blur" :aria-label="t('Bereiche des Sponsor-Cockpits')">
            <div class="flex min-w-max gap-2" role="tablist">
                <button
                    v-for="tab in sectionTabs"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    :aria-selected="activeSection === tab.key"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg px-4 text-sm font-bold transition"
                    :class="activeSection === tab.key ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-inputBg hover:text-primary'"
                    @click="activeSection = tab.key"
                >
                    <i :class="[tab.icon, 'text-lg']"></i>
                    {{ tab.label }}
                </button>
            </div>
        </nav>

        <section v-show="activeSection === 'overview'" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article v-for="card in statCards" :key="card.key" class="surface-card bg-gradient-to-br p-4" :class="card.tone">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase text-secondary">{{ card.label }}</p>
                        <p class="mt-2 truncate text-2xl font-bold text-primary">{{ card.value }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ card.sub }}</p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-inputBg text-readable-accent">
                        <i :class="[card.icon, 'text-xl']"></i>
                    </span>
                </div>
            </article>
        </section>

        <section v-show="activeSection === 'overview'" class="surface-card overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border bg-gradient-to-r from-violet-500/10 to-transparent p-5">
                <div class="max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-readable-accent">{{ t('sponsor_workspace.growth_eyebrow') }}</p>
                    <h2 class="mt-1 text-xl font-bold text-primary md:text-2xl">{{ t('sponsor_workspace.growth_title') }}</h2>
                    <p class="mt-1 text-sm leading-6 text-secondary">{{ t('sponsor_workspace.growth_description') }}</p>
                </div>
                <Link
                    :href="route('auth.sponsor-workspace.index')"
                    :only="['workspace']"
                    preserve-scroll
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-bold text-primary hover:border-borderHover"
                >
                    <i class="las la-sync-alt"></i>
                    {{ t('sponsor_workspace.refresh') }}
                </Link>
            </div>

            <div class="grid gap-2 p-3 sm:grid-cols-2 sm:p-4 lg:grid-cols-5">
                <Link
                    v-for="(stage, index) in growthStages"
                    :key="stage.key"
                    :href="stage.action_url"
                    class="group relative flex min-h-32 flex-col justify-between rounded-xl border border-border bg-bg p-4 transition hover:-translate-y-0.5 hover:border-violet-400/60"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-violet-500/10 text-readable-violet"><i :class="[stageIcon(stage.key), 'text-xl']"></i></span>
                        <span class="text-xs font-black text-secondary">0{{ index + 1 }}</span>
                    </div>
                    <div class="mt-4">
                        <p class="font-bold text-primary">{{ t(`sponsor_workspace.stage_${stage.key}`) }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ t('sponsor_workspace.stage_total', { count: numberFormat.format(stage.count || 0) }) }}</p>
                        <p class="text-xs font-bold text-readable-accent">{{ t('sponsor_workspace.stage_open', { count: numberFormat.format(stage.open_count || 0) }) }}</p>
                    </div>
                </Link>
            </div>
        </section>

        <section v-show="activeSection === 'materials'" class="grid gap-5 xl:grid-cols-3">
            <article class="surface-card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-primary">{{ t('sponsor_workspace.connected_deals') }}</h2>
                    <span class="rounded-full bg-inputBg px-2.5 py-1 text-xs font-bold text-secondary">{{ deals.length }}</span>
                </div>
                <div v-if="deals.length" class="mt-4 space-y-3">
                    <Link v-for="deal in deals.slice(0, 4)" :key="deal.key" :href="deal.action_url" class="block rounded-lg border border-border bg-inputBg/50 p-3 hover:border-borderHover">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-bold text-primary">{{ deal.partner_name }}</p>
                                <p class="mt-1 truncate text-xs text-secondary">{{ deal.club?.name || t('Airmius Plattform') }}</p>
                            </div>
                            <span class="rounded-full border px-2 py-1 text-xs font-bold" :class="statusTone(deal.status)">{{ statusLabel(deal.status) }}</span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2 text-[11px] font-semibold text-secondary">
                            <span>{{ deal.campaigns_count }} {{ t('sponsor_workspace.stage_campaign') }}</span>
                            <span>·</span>
                            <span>{{ deal.assets_count }} {{ t('sponsor_workspace.stage_asset') }}</span>
                            <span>·</span>
                            <span>{{ deal.outcomes_28d }} {{ t('sponsor_workspace.stage_outcome') }}</span>
                        </div>
                        <p class="mt-2 text-xs font-bold text-readable-accent">{{ dealStateLabel(deal.workflow_state) }}</p>
                    </Link>
                </div>
                <p v-else class="mt-4 rounded-lg border border-dashed border-border p-4 text-sm text-secondary">{{ t('sponsor_workspace.empty_deals') }}</p>
            </article>

            <article class="surface-card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-primary">{{ t('sponsor_workspace.creative_assets') }}</h2>
                    <span class="rounded-full bg-inputBg px-2.5 py-1 text-xs font-bold text-secondary">{{ filteredAssets.length }}</span>
                </div>
                <div v-if="assets.length" class="mt-3 flex flex-wrap gap-1.5">
                    <button
                        v-for="fmt in [{ key: 'all', label: t('Alle') }, { key: '16:9', label: '16:9' }, { key: '1:1', label: '1:1' }, { key: '9:16', label: '9:16' }]"
                        :key="fmt.key"
                        type="button"
                        class="rounded-full border px-2.5 py-1 text-xs font-bold transition"
                        :class="assetFormatFilter === fmt.key ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border bg-inputBg text-secondary hover:text-primary'"
                        @click="assetFormatFilter = fmt.key"
                    >
                        {{ fmt.label }}
                    </button>
                </div>
                <div v-if="filteredAssets.length" class="mt-4 grid grid-cols-2 gap-3">
                    <Link v-for="asset in filteredAssets.slice(0, 4)" :key="asset.key" :href="asset.action_url" class="group overflow-hidden rounded-lg border border-border bg-inputBg/50 hover:border-borderHover">
                        <div class="aspect-[4/3] overflow-hidden bg-bg">
                            <img v-if="asset.preview_url" :src="asset.preview_url" :alt="asset.name" loading="lazy" decoding="async" class="h-full w-full object-cover transition group-hover:scale-105" />
                            <i v-else class="las la-photo-video flex h-full items-center justify-center text-4xl text-readable-violet"></i>
                        </div>
                        <div class="p-2.5">
                            <p class="truncate text-xs font-bold text-primary">{{ asset.name }}</p>
                            <p class="truncate text-[11px] text-secondary">{{ asset.campaign_name }} · {{ asset.format }}</p>
                        </div>
                    </Link>
                </div>
                <p v-else class="mt-4 rounded-lg border border-dashed border-border p-4 text-sm text-secondary">{{ t('sponsor_workspace.empty_assets') }}</p>
            </article>

            <article class="surface-card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-primary">{{ t('sponsor_workspace.agency_briefs') }}</h2>
                    <div class="flex items-center gap-2"><span class="rounded-full bg-inputBg px-2.5 py-1 text-xs font-bold text-secondary">{{ agencyBriefs.length }}</span><Link :href="route('auth.commerce.index', { tab: 'create' })" class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-bold text-buttonTextPrimary">{{ t('sponsor_workspace.new_agency_brief') }}</Link></div>
                </div>
                <p class="mt-2 text-xs leading-5 text-secondary">{{ t('sponsor_workspace.privacy_minimized_briefs') }}</p>
                <div v-if="agencyBriefs.length" class="mt-4 space-y-3">
                    <Link v-for="brief in agencyBriefs.slice(0, 4)" :key="brief.key" :href="brief.action_url" class="flex items-center gap-3 rounded-lg border border-border bg-inputBg/50 p-3 hover:border-borderHover">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-500/10 text-readable-violet"><i class="las la-clipboard-check text-xl"></i></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-primary">{{ brief.project_title || brief.club?.name || brief.request_type || brief.package }}</span>
                            <span class="block text-xs text-secondary">{{ brief.request_type || 'website' }} · {{ formatDate(brief.submitted_at) }}</span>
                        </span>
                        <span class="rounded-full border px-2 py-1 text-xs font-bold" :class="statusTone(brief.status)">{{ statusLabel(brief.status) }}</span>
                    </Link>
                </div>
                <p v-else class="mt-4 rounded-lg border border-dashed border-border p-4 text-sm text-secondary">{{ t('sponsor_workspace.empty_briefs') }}</p>
            </article>
        </section>

        <section v-show="activeSection === 'campaigns' || activeSection === 'partnerships'" class="grid gap-5">
            <div v-show="activeSection === 'campaigns'" class="surface-card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-violet">{{ t('Performance') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Letzte Kampagnen') }}</h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            v-if="campaigns.length"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-bold text-primary hover:border-borderHover"
                            @click="exportCampaignsCsv"
                        >
                            <i class="las la-file-csv text-base"></i>
                            {{ t('CSV-Export') }}
                        </button>
                        <Link :href="route('auth.commerce.index', { tab: 'ads', sponsor_id: currentOrganization?.id })" class="text-sm font-bold text-readable-accent">{{ t('Alle Kampagnen') }}</Link>
                    </div>
                </div>

                <div class="mt-4 grid gap-3 rounded-lg border border-border bg-inputBg/40 p-4 sm:grid-cols-2">
                    <div>
                        <div class="flex items-center justify-between text-xs font-bold text-primary">
                            <span>{{ t('Gesamtbudget-Auslastung') }}</span>
                            <span>{{ currencyFormat.format((summary.spent_cents || 0) / 100) }} / {{ currencyFormat.format((summary.budget_cents || 0) / 100) }} ({{ percentFormat.format(summary.budget_progress_percent || 0) }} %)</span>
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-border">
                            <div class="h-full rounded-full transition-all" :class="budgetBarTone(summary.budget_alert_level)" :style="{ width: `${Math.min(100, summary.budget_progress_percent || 0)}%` }"></div>
                        </div>
                        <p v-if="summary.budget_alert_level === 'exhausted'" class="mt-1.5 text-xs font-bold text-readable-red">{{ t('Budget erreicht – Ausspielung automatisch gestoppt.') }}</p>
                        <p v-else-if="summary.budget_alert_level === 'warning'" class="mt-1.5 text-xs font-bold text-amber-600 dark:text-amber-400">{{ t('Über 80 % des Budgets verbraucht.') }}</p>
                    </div>
                    <div class="flex items-start gap-2.5 text-xs leading-5 text-secondary">
                        <i class="las la-shield-alt mt-0.5 text-lg text-readable-accent"></i>
                        <p>{{ t('DSGVO & Jugendschutz: Conversions werden nur mit aktiver Einwilligung und dedupliziert gemessen. Kein personenbezogenes Werbetracking bei Minderjährigen.') }}</p>
                    </div>
                </div>

                <div v-if="campaigns.length" class="mt-4 space-y-3">
                    <div v-if="outcomeTimeline.length" class="rounded-lg border border-border bg-inputBg/50 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-bold text-primary">{{ t('sponsor_workspace.outcome_timeline') }}</p>
                            <span class="text-xs text-secondary">28 {{ t('sponsor_workspace.days') }}</span>
                        </div>
                        <div class="mt-4 flex h-20 items-end gap-1" :aria-label="t('sponsor_workspace.outcome_timeline')">
                            <div v-for="row in outcomeTimeline" :key="row.date" class="group relative min-w-1 flex-1 rounded-t bg-buttonPrimary/70" :style="{ height: `${Math.max(5, (((row.leads || 0) + (row.sales || 0)) / maxTimelineOutcomes) * 100)}%` }" :title="`${row.date}: ${(row.leads || 0) + (row.sales || 0)}`"></div>
                        </div>
                    </div>
                    <article v-for="campaign in campaigns.slice(0, 6)" :key="campaign.id" class="rounded-lg border border-border bg-inputBg/50 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate font-bold text-primary">{{ campaign.headline || campaign.name }}</p>
                                    <span v-if="campaign.youth_safe" class="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">{{ t('Jugendschutz konform') }}</span>
                                </div>
                                <p class="mt-1 text-xs text-secondary">{{ campaign.placement || t('Alle Platzierungen') }} · {{ formatDate(campaign.starts_at) }}<template v-if="campaign.ends_at"> – {{ formatDate(campaign.ends_at) }}</template></p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    v-if="isSafeHttpUrl(campaign.target_url)"
                                    :href="campaign.target_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-bold text-readable-accent hover:border-borderHover"
                                >
                                    <i class="las la-external-link-alt"></i>
                                    {{ t('Link testen') }}
                                </a>
                                <span class="rounded-full border px-2.5 py-1 text-xs font-bold" :class="statusTone(campaign.display_status || campaign.status)">
                                    {{ statusLabel(campaign.display_status || campaign.status) }}
                                </span>
                            </div>
                        </div>
                        <p v-if="campaign.review_note" class="mt-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs leading-5 text-primary">
                            <span class="font-bold">{{ t('Prüfhinweis') }}:</span> {{ campaign.review_note }}
                        </p>
                        <div v-if="(campaign.budget_cents || 0) > 0" class="mt-3">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-secondary">
                                <span>{{ t('Budget') }}: <strong class="text-primary">{{ currencyFormat.format((campaign.spent_cents || 0) / 100) }}</strong> / {{ currencyFormat.format((campaign.budget_cents || 0) / 100) }}<template v-if="campaign.daily_budget_cents"> · {{ t('Tageslimit') }}: {{ currencyFormat.format(campaign.daily_budget_cents / 100) }}</template></span>
                                <span v-if="campaign.budget_alert_level === 'exhausted'" class="font-bold text-readable-red">{{ t('Budget erreicht') }}</span>
                                <span v-else-if="campaign.budget_alert_level === 'warning'" class="font-bold text-amber-600 dark:text-amber-400">{{ percentFormat.format(campaign.budget_progress_percent || 0) }} %</span>
                            </div>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-border">
                                <div class="h-full rounded-full" :class="budgetBarTone(campaign.budget_alert_level)" :style="{ width: `${Math.min(100, campaign.budget_progress_percent || 0)}%` }"></div>
                            </div>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-5">
                            <div><p class="font-bold text-primary">{{ numberFormat.format(campaign.impressions || 0) }}</p><p class="text-xs text-secondary">{{ t('Impressionen') }}</p></div>
                            <div><p class="font-bold text-primary">{{ numberFormat.format(campaign.clicks || 0) }}</p><p class="text-xs text-secondary">{{ t('Klicks') }}</p></div>
                            <div :title="t('CTR = Klicks geteilt durch Impressionen × 100')"><p class="font-bold text-primary">{{ percentFormat.format(campaign.ctr || 0) }} %</p><p class="text-xs text-secondary">CTR <i class="las la-info-circle"></i></p></div>
                            <div><p class="font-bold text-primary">{{ numberFormat.format((campaign.leads_28d || 0) + (campaign.sales_28d || 0)) }}</p><p class="text-xs text-secondary">{{ t('sponsor_workspace.outcomes') }}</p></div>
                            <div><p class="font-bold text-primary">{{ campaign.roas_28d == null ? '–' : `${percentFormat.format(campaign.roas_28d)}×` }}</p><p class="text-xs text-secondary">{{ t('sponsor_workspace.metric_roas') }}</p></div>
                        </div>
                    </article>
                </div>

                <div v-else class="mt-4 rounded-lg border border-dashed border-border p-7 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-inputBg text-readable-accent"><i class="las la-bullhorn text-2xl"></i></span>
                    <p class="mt-3 font-bold text-primary">{{ t('Noch keine Kampagne vorhanden') }}</p>
                    <p class="mt-1 text-sm text-secondary">{{ t('Starte mit einem klaren Ziel, einer Region und einem kontrollierbaren Budget.') }}</p>
                    <Link v-if="capabilities.manage_campaigns" :href="route('auth.commerce.index', { tab: 'ads', sponsor_id: currentOrganization?.id })" class="mt-4 inline-flex rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary">{{ t('Erste Kampagne erstellen') }}</Link>
                </div>
            </div>

            <div v-show="activeSection === 'partnerships'" class="space-y-5">
                <section class="surface-card p-5">
                    <div class="flex flex-col items-start justify-between gap-3 sm:flex-row">
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-violet">{{ t('Netzwerk') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Partnerschaften') }}</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                            <button v-if="capabilities.manage_partnerships" type="button" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" @click="openPartnership">
                                <i class="las la-plus"></i>{{ t('Partnerschaft anfragen') }}
                            </button>
                            <Link :href="route('guest.sponsors')" class="text-sm font-bold text-readable-accent">{{ t('Öffentlich ansehen') }}</Link>
                        </div>
                    </div>

                    <div v-if="incomingInquiries.length" class="mt-5 border-t border-border pt-4">
                        <h3 class="text-sm font-bold text-primary">Anfragen von Vereinen</h3>
                        <article v-for="inquiry in incomingInquiries" :key="inquiry.id" class="mt-3 rounded-lg border border-border bg-inputBg p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2"><div><p class="font-bold text-primary">{{ inquiry.club?.name }} · {{ inquiry.subject }}</p><p class="mt-1 text-sm text-secondary">{{ inquiry.message }}</p></div><span class="text-xs text-secondary">{{ inquiry.status }}</span></div>
                            <p v-if="inquiry.response_note" class="mt-2 text-sm text-secondary">Antwort: {{ inquiry.response_note }}</p>
                            <div v-if="inquiry.status === 'pending' && capabilities.manage_partnerships" class="mt-3">
                                <div v-if="inquiryReply.id === inquiry.id" class="space-y-3">
                                    <label class="block text-sm font-semibold text-primary">Antwort an den Verein
                                        <textarea v-model="inquiryReply.note" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border-border bg-card text-primary" placeholder="Nächste Schritte oder Grund der Absage"></textarea>
                                    </label>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" class="min-h-10 rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" @click="replyInquiry">Antwort senden</button>
                                        <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="inquiryReply.id = null">Abbrechen</button>
                                    </div>
                                </div>
                                <div v-else class="flex flex-wrap gap-2">
                                    <button type="button" class="min-h-10 rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" @click="inquiryReply = { id: inquiry.id, decision: 'interested', note: '' }">Interesse bestätigen</button>
                                    <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="inquiryReply = { id: inquiry.id, decision: 'declined', note: '' }">Absagen</button>
                                    <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="ignoreInquiry(inquiry)">Ignorieren</button>
                                </div>
                            </div>
                            <button v-if="capabilities.manage_partnerships" type="button" class="mt-3 min-h-10 rounded-lg border border-red-500/50 px-3 text-sm font-bold text-readable-red" @click="deleteInquiry(inquiry)">Löschen</button>
                        </article>
                    </div>

                    <div v-if="partners.length" class="mt-4 space-y-3">
                        <details v-for="partner in partners.slice(0, 5)" :id="'partnership-' + partner.id" :key="partner.id" :open="Boolean(isTargetPartner(partner))" class="group rounded-lg border border-border bg-inputBg/50 p-3">
                            <summary class="flex cursor-pointer list-none items-center gap-3 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-buttonPrimary">
                                <img v-if="partner.logo_url" :src="partner.logo_url" :alt="partner.name" class="h-11 w-11 rounded-lg bg-white object-contain p-1.5" />
                                <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-card text-readable-violet"><i class="las la-handshake text-xl"></i></span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-bold text-primary">{{ partner.name }}</p>
                                    <p class="truncate text-xs text-secondary">{{ t('Details und Vereinbarung öffnen') }}</p>
                                </div>
                                <span v-if="partner.renewal_soon" class="rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-1 text-[11px] font-bold text-amber-700 dark:text-amber-300">{{ t('Frist bald') }}</span>
                                <span class="rounded-full border px-2 py-1 text-[11px] font-bold" :class="statusTone(partner.status)">{{ statusLabel(partner.status) }}</span>
                                <i class="las la-angle-down text-lg text-secondary transition group-open:rotate-180"></i>
                            </summary>
                            <div class="mt-4 grid gap-2 border-t border-border pt-3 text-xs text-secondary sm:grid-cols-2">
                                <p><span class="font-bold text-primary">{{ t('Laufzeit') }}:</span> {{ formatDate(partner.starts_at) }} – {{ formatDate(partner.ends_at) }}</p>
                                <p><span class="font-bold text-primary">{{ t('Paket') }}:</span> {{ partner.package_code || t('Individuell') }}</p>
                                <p><span class="font-bold text-primary">{{ t('Verlängerungsfrist') }}:</span> {{ formatDate(partner.renewal_deadline) }}</p>
                                <p><span class="font-bold text-primary">{{ t('Vertragsversion') }}:</span> {{ partner.contract_version || t('Offen') }}</p>
                            </div>
                            <div v-if="partner.rights_package?.length" class="mt-3 flex flex-wrap gap-1.5">
                                <span v-for="right in partner.rights_package" :key="right" class="rounded-full border border-border bg-card px-2 py-1 text-[11px] font-semibold text-secondary">{{ right }}</span>
                            </div>
                            <p v-if="partner.individual_offer_terms" class="mt-3 text-xs leading-5 text-secondary">{{ partner.individual_offer_terms }}</p>
                            <p v-if="partner.response_note" class="mt-3 whitespace-pre-wrap break-words rounded-lg border border-border bg-card p-3 text-xs leading-5 text-secondary"><span class="font-bold text-primary">{{ t('Rückmeldung des Vereins') }}:</span> <bdi>{{ partner.response_note }}</bdi></p>
                            <div class="mt-3 border-t border-border pt-3">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-xs font-bold text-primary">{{ t('Vereinbarte Leistungen') }} ({{ partner.deliverables?.length || 0 }})</h3>
                                    <button v-if="partner.can_edit_deliverables" type="button" class="flex h-9 w-9 items-center justify-center rounded-md border border-border text-readable-accent" :aria-label="t('Leistung hinzufügen')" @click="openDeliverable(partner)"><i class="las la-plus"></i></button>
                                </div>
                                <p v-if="!partner.deliverables?.length" class="mt-2 text-xs text-secondary">{{ t('Noch keine Leistung erfasst.') }}</p>
                                <div class="mt-3 space-y-2">
                                    <article v-for="deliverable in partner.deliverables" :key="deliverable.id" :id="'deliverable-' + deliverable.id" class="rounded-lg border border-border bg-card p-3" :class="{ 'ring-2 ring-buttonPrimary': Number(deliverable.id) === targetDeliverableId }">
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <p class="text-sm font-bold text-primary">{{ deliverable.title }}</p>
                                                <p class="mt-1 text-xs text-secondary">{{ deliverable.location || t('Kein Ort angegeben') }} · {{ t('Fällig') }}: {{ formatDate(deliverable.due_at) }}</p>
                                                <p v-if="deliverable.responsible" class="mt-1 text-xs text-secondary">{{ t('Verantwortlich') }}: {{ deliverable.responsible.name }}</p>
                                            </div>
                                            <span class="rounded-full border px-2 py-1 text-xs font-bold" :class="deliverable.is_overdue ? 'border-error/30 bg-error/10 text-readable-red' : statusTone(deliverable.status)">{{ deliverableStatusLabel(deliverable.status) }}</span>
                                        </div>
                                        <p v-if="deliverable.fulfillment_evidence" class="mt-2 rounded-lg bg-inputBg px-2.5 py-2 text-xs leading-5 text-secondary"><span class="font-bold text-primary">{{ t('Nachweis') }}:</span> {{ deliverable.fulfillment_evidence }}</p>
                                        <img v-for="(image, index) in evidenceImages(deliverable)" :key="index" :src="image" :alt="t('Nachweis') + ' ' + (index + 1)" loading="lazy" class="mt-2 max-h-80 max-w-full rounded-lg object-contain" />
                                        <div v-if="partner.can_edit_deliverables || partner.can_delete_deliverables" class="mt-2 flex gap-2">
                                            <button v-if="partner.can_edit_deliverables" type="button" class="min-h-9 rounded-md border border-border px-3 text-xs font-bold text-readable-accent" @click="openDeliverable(partner, deliverable)">{{ t('Bearbeiten') }}</button>
                                            <button v-if="partner.can_delete_deliverables" type="button" class="min-h-9 rounded-md border border-danger/40 px-3 text-xs font-bold text-readable-red" @click="deleteDeliverable(partner, deliverable)">{{ t('Löschen') }}</button>
                                        </div>
                                    </article>
                                </div>
                            </div>
                            <button v-if="partner.can_withdraw" type="button" class="mt-3 min-h-10 rounded-lg border border-danger/40 px-3 text-xs font-bold text-readable-red" @click="withdrawPartnership(partner)">{{ t('Anfrage zurückziehen') }}</button>
                        </details>
                    </div>
                    <p v-else class="mt-4 rounded-lg border border-dashed border-border p-5 text-sm text-secondary">
                        {{ t('Noch keine Partnerschaft vorhanden. Frage einen Verein an, um Laufzeit, Rechte und Leistungen nachvollziehbar zu vereinbaren.') }}
                    </p>
                </section>

                <section class="surface-card p-5">
                    <p class="text-xs font-bold uppercase text-readable-violet">{{ t('Nächster sinnvoller Schritt') }}</p>
                    <h2 class="mt-1 text-lg font-bold text-primary">
                        {{ !ownProfile && capabilities.edit_own_profile ? t('Markenprofil vervollständigen') : (summary.active_campaigns ? t('Performance regelmäßig prüfen') : t('Erste Reichweite aufbauen')) }}
                    </h2>
                    <p class="mt-2 text-sm leading-6 text-secondary">
                        {{ !ownProfile && capabilities.edit_own_profile ? t('Ein vollständiges Profil schafft Vertrauen und verbessert deine Darstellung in der App und auf der Website.') : (summary.active_campaigns ? t('Beobachte CTR, Budget und Laufzeit. Optimiere zuerst Zielgruppe und Botschaft, bevor du das Budget erhöhst.') : t('Lege eine kleine, regional fokussierte Kampagne an und miss die Reaktion der Sport-Community.')) }}
                    </p>
                </section>
            </div>
        </section>

        <section v-if="currentOrganization" v-show="activeSection === 'team'" class="grid gap-5 xl:grid-cols-[1.25fr_.75fr]">
            <article class="surface-card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Organisation') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Team & Zugänge') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ t('Mitarbeiter verwalten dieses Unternehmen mit klar getrennten Rollen.') }}</p>
                    </div>
                    <span class="rounded-full bg-inputBg px-3 py-1 text-xs font-bold text-secondary">{{ team.length }}</span>
                </div>

                <form v-if="capabilities.manage_team" class="mt-4 grid gap-3 rounded-lg border border-border bg-inputBg/50 p-4 xl:grid-cols-[minmax(0,1fr)_13rem_auto]" @submit.prevent="submitInvitation">
                    <label><span class="mb-1 block text-xs font-bold text-secondary">{{ t('E-Mail') }}</span><input v-model="inviteForm.email" required type="email" class="min-h-11 w-full rounded-lg border-border bg-card text-primary" /></label>
                    <label class="min-w-0"><span class="mb-1 block text-xs font-bold text-secondary">{{ t('Rolle') }}</span><select v-model="inviteForm.role" class="min-h-11 w-full rounded-lg border-border bg-card text-primary"><option v-if="canAssignAdmin" value="administrator">{{ roleLabel('administrator') }}</option><option value="campaign_manager">{{ roleLabel('campaign_manager') }}</option><option value="finance">{{ roleLabel('finance') }}</option><option value="viewer">{{ roleLabel('viewer') }}</option></select></label>
                    <button type="submit" :disabled="inviteForm.processing" class="min-h-11 self-end rounded-lg bg-buttonPrimary px-4 text-sm font-bold text-buttonTextPrimary disabled:opacity-60"><i class="las la-user-plus mr-1"></i>{{ t('Einladen') }}</button>
                    <p v-if="inviteForm.errors.email || inviteForm.errors.role" class="text-xs text-readable-red xl:col-span-3">{{ inviteForm.errors.email || inviteForm.errors.role }}</p>
                </form>

                <div class="mt-4 divide-y divide-border rounded-lg border border-border">
                    <div v-for="member in team" :key="member.id" class="flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-center">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-inputBg font-black text-readable-accent">{{ (member.name || member.email).slice(0, 2).toUpperCase() }}</span>
                        <div class="min-w-0 flex-1"><p class="truncate font-bold text-primary">{{ member.name || member.email }}</p><p class="truncate text-xs text-secondary">{{ member.email }} · {{ member.status === 'pending' ? t('Einladung offen') : t('Aktiv') }}</p></div>
                        <span v-if="!canManageMember(member)" class="rounded-full border border-border px-3 py-1 text-xs font-bold text-secondary">{{ roleLabel(member.role) }}</span>
                        <select v-else :value="member.role" class="min-h-10 min-w-0 max-w-full rounded-lg border-border bg-inputBg text-sm font-bold text-primary" @change="updateMemberRole(member, $event.target)"><option v-if="canAssignAdmin" value="administrator">{{ roleLabel('administrator') }}</option><option value="campaign_manager">{{ roleLabel('campaign_manager') }}</option><option value="finance">{{ roleLabel('finance') }}</option><option value="viewer">{{ roleLabel('viewer') }}</option></select>
                        <button v-if="canTransferOwnership(member)" type="button" class="min-h-10 rounded-lg border border-border px-3 text-xs font-bold text-primary" @click="transferOwnership(member)">{{ t('Zum Inhaber machen') }}</button>
                        <button v-if="canManageMember(member)" type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-danger/40 text-readable-red" :aria-label="t('Mitarbeiter entfernen')" @click="removeMember(member)"><i class="las la-user-minus"></i></button>
                    </div>
                </div>
            </article>

            <article class="surface-card p-5">
                <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Nachvollziehbarkeit') }}</p>
                <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Letzte Aktivitäten') }}</h2>
                <div v-if="activities.length" class="mt-4 space-y-3">
                    <div v-for="activity in activities" :key="activity.id" class="border-l-2 border-buttonPrimary pl-3"><p class="text-sm font-bold text-primary">{{ activity.action }}</p><p class="text-xs text-secondary">{{ activity.actor_name || t('System') }} · {{ formatDate(activity.created_at) }}</p></div>
                </div>
                <p v-else class="mt-4 text-sm text-secondary">{{ t('Noch keine Aktivitäten vorhanden.') }}</p>
            </article>
        </section>
        <section v-else v-show="activeSection === 'team'" class="surface-card p-5">
            <div class="flex items-start gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-inputBg text-readable-accent"><i class="las la-users-cog text-2xl"></i></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-xl font-bold text-primary">{{ t('Team & Zugänge') }}</h2>
                    <p class="mt-1 text-sm leading-6 text-secondary">{{ t('Richte zuerst das Unternehmensprofil ein. Danach kannst du Mitarbeiter einladen und Zugriffsrollen vergeben.') }}</p>
                    <button type="button" class="mt-4 min-h-11 rounded-lg border border-border px-4 text-sm font-bold text-primary" @click="openProfile"><i class="las la-building mr-1"></i>{{ t('Unternehmensprofil einrichten') }}</button>
                </div>
            </div>
        </section>
    </div>

    <div v-if="deliverableOpen" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/65 p-0 sm:items-center sm:p-5" @click.self="deliverableOpen = false">
        <section class="max-h-[92dvh] w-full overflow-y-auto rounded-t-lg border border-border bg-card p-5 shadow-2xl sm:max-w-xl sm:rounded-lg" role="dialog" aria-modal="true" :aria-label="t('Vereinbarte Leistung')">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold text-primary">{{ deliverableId ? t('Leistung bearbeiten') : t('Leistung hinzufügen') }}</h2>
                <button type="button" class="flex h-10 w-10 items-center justify-center rounded-md text-primary" :aria-label="t('Schließen')" @click="deliverableOpen = false"><i class="las la-times"></i></button>
            </div>
            <form class="mt-4 grid gap-4" @submit.prevent="saveDeliverable">
                <label><span class="mb-1 block text-sm font-bold text-primary">{{ t('Bezeichnung') }} *</span><input v-model.trim="deliverableForm.title" required maxlength="255" class="w-full rounded-md border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1 block text-sm font-bold text-primary">{{ t('Ort') }}</span><input v-model.trim="deliverableForm.location" maxlength="255" class="w-full rounded-md border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1 block text-sm font-bold text-primary">{{ t('Fällig') }}</span><input v-model="deliverableForm.due_at" type="date" class="w-full rounded-md border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1 block text-sm font-bold text-primary">{{ t('Status') }}</span><select v-model="deliverableForm.status" class="w-full rounded-md border-border bg-inputBg text-primary"><option value="planned">{{ deliverableStatusLabel('planned') }}</option><option value="in_progress">{{ deliverableStatusLabel('in_progress') }}</option><option value="fulfilled">{{ deliverableStatusLabel('fulfilled') }}</option><option value="waived">{{ deliverableStatusLabel('waived') }}</option><option value="cancelled">{{ deliverableStatusLabel('cancelled') }}</option></select></label>
                <img v-for="(image, index) in currentImages" :key="index" :src="image" :alt="t('Nachweis') + ' ' + (index + 1)" class="max-h-40 max-w-full rounded-lg object-contain" />
                <label><span class="mb-1 block text-sm font-bold text-primary">{{ t('Nachweis') }} {{ textRequired ? '*' : '' }}</span><textarea v-model.trim="deliverableForm.fulfillment_evidence" :required="textRequired" maxlength="5000" rows="3" class="w-full rounded-md border-border bg-inputBg text-primary" /></label>
                <p v-if="deliverableError" role="alert" class="text-sm text-readable-red">{{ deliverableError }}</p>
                <div v-if="deliverableId">
                    <button type="button" :disabled="deliverableSaving || sponsorNotified" class="min-h-10 rounded-md border border-border px-4 font-bold disabled:opacity-60" @click="notifySponsor">{{ t(sponsorNotified ? 'Sponsor benachrichtigt' : 'Sponsor benachrichtigen') }}</button>
                    <p class="text-sm text-secondary">{{ t('Die Nachricht bezieht sich auf den zuletzt gespeicherten Stand.') }}</p>
                </div>
                <div class="flex justify-end gap-2"><button type="button" class="min-h-10 rounded-md border border-border px-4 text-sm font-bold text-primary" @click="deliverableOpen = false">{{ t('Abbrechen') }}</button><button type="submit" :disabled="deliverableSaving" class="min-h-10 rounded-md bg-buttonPrimary px-4 text-sm font-bold text-buttonTextPrimary disabled:opacity-60">{{ t('Speichern') }}</button></div>
            </form>
        </section>
    </div>

    <div v-if="partnershipOpen" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/65 p-0 backdrop-blur-sm sm:items-center sm:p-5" @click.self="partnershipOpen = false">
        <section class="max-h-[92dvh] w-full overflow-y-auto rounded-t-2xl border border-border bg-card p-5 shadow-2xl sm:max-w-2xl sm:rounded-2xl">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase text-readable-violet">{{ t('Kooperation') }}</p>
                    <div class="mt-1 flex items-center gap-2">
                        <h2 class="text-xl font-bold text-primary">{{ t('Partnerschaft anfragen') }}</h2>
                        <button
                            type="button"
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-border text-readable-accent hover:bg-inputBg"
                            :aria-label="t('Wie funktioniert eine Partnerschaftsanfrage?')"
                            :aria-expanded="partnershipHelpOpen"
                            aria-controls="sponsor-partnership-help"
                            @click="partnershipHelpOpen = !partnershipHelpOpen"
                        ><i class="las la-question-circle text-lg"></i></button>
                    </div>
                    <p class="mt-1 text-sm text-secondary">{{ t('Die Anfrage wird dem Verein zur Prüfung gesendet und erst nach dessen Zustimmung aktiv.') }}</p>
                </div>
                <button type="button" class="flex h-10 w-10 items-center justify-center rounded-full bg-inputBg text-primary" :aria-label="t('Schließen')" @click="partnershipOpen = false"><i class="las la-times text-xl"></i></button>
            </div>
            <div v-if="partnershipHelpOpen" id="sponsor-partnership-help" class="mt-4 rounded-lg border border-buttonPrimary/35 bg-buttonPrimary/10 p-4 text-sm leading-6 text-secondary">
                <p class="font-bold text-primary">{{ t('So funktioniert die Anfrage') }}</p>
                <p class="mt-1">{{ t('Du wählst einen sichtbaren, verifizierten Verein und sendest dein Angebot. Der Verein erhält eine Benachrichtigung und kann die Anfrage prüfen, annehmen oder ablehnen. Erst nach der Annahme gilt die Partnerschaft in Airmius als aktiv.') }}</p>
            </div>
            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submitPartnership">
                <label class="sm:col-span-2">
                    <span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Verein') }}</span>
                    <SearchableSelect
                        v-model="partnershipForm.club_id"
                        input-id="sponsor-partnership-club"
                        :options="partnershipClubs"
                        value-key="id"
                        label-key="name"
                        :allow-custom="false"
                        :aria-label="t('Verein suchen und auswählen')"
                        :placeholder="t('Verein suchen und auswählen')"
                        :empty-text="t('Kein passender Verein gefunden.')"
                    />
                    <span class="mt-1.5 block text-xs text-secondary">{{ t('Angezeigt werden verifizierte, öffentlich gelistete Vereine sowie Vereine, mit denen du verbunden bist.') }}</span>
                    <span v-if="partnershipForm.errors.club_id" class="mt-1 block text-xs text-readable-red">{{ partnershipForm.errors.club_id }}</span>
                </label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Beginn') }}</span><input v-model="partnershipForm.starts_at" type="date" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Ende') }}</span><input v-model="partnershipForm.ends_at" type="date" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Paket oder Bezeichnung') }}</span><input v-model="partnershipForm.package_code" maxlength="120" class="w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('z. B. Gold-Partnerschaft')" /></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Rechte und Leistungen') }}</span><input v-model="partnershipForm.rights_text" class="w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('Kommagetrennt, z. B. Trikotlogo, Bande, Social Media')" /></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Vereinbarung und Nachricht') }}</span><textarea v-model="partnershipForm.individual_offer_terms" rows="4" maxlength="5000" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Verlängerungsfrist') }}</span><input v-model="partnershipForm.renewal_deadline" type="date" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Kündigungsfrist in Tagen') }}</span><input v-model="partnershipForm.renewal_notice_days" type="number" min="0" max="730" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <p v-if="Object.keys(partnershipForm.errors).length" class="text-sm text-readable-red sm:col-span-2">{{ Object.values(partnershipForm.errors)[0] }}</p>
                <div class="flex flex-col-reverse gap-2 sm:col-span-2 sm:flex-row sm:justify-end">
                    <button type="button" class="min-h-11 rounded-lg border border-border px-4 text-sm font-bold text-primary" @click="partnershipOpen = false">{{ t('Abbrechen') }}</button>
                    <button type="submit" :disabled="partnershipForm.processing" class="min-h-11 rounded-lg bg-buttonPrimary px-5 text-sm font-bold text-buttonTextPrimary disabled:opacity-60">{{ partnershipForm.processing ? t('Wird gesendet …') : t('Anfrage senden') }}</button>
                </div>
            </form>
        </section>
    </div>

    <div v-if="profileOpen" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/65 p-0 backdrop-blur-sm sm:items-center sm:p-5" @click.self="profileOpen = false">
        <section class="max-h-[92dvh] w-full overflow-y-auto rounded-t-2xl border border-border bg-card p-5 shadow-2xl sm:max-w-2xl sm:rounded-2xl">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase text-readable-violet">{{ t('Deine Marke') }}</p>
                    <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Markenprofil bearbeiten') }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ t('Diese Angaben sind für Sportler, Vereine und öffentliche Sponsorenseiten sichtbar.') }}</p>
                </div>
                <button type="button" class="flex h-10 w-10 items-center justify-center rounded-full bg-inputBg text-primary" :aria-label="t('Schließen')" @click="profileOpen = false"><i class="las la-times text-xl"></i></button>
            </div>

            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submitProfile">
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Markenname') }}</span><input v-model="profileForm.name" required class="w-full rounded-lg border-border bg-inputBg text-primary" /><span v-if="profileForm.errors.name" class="mt-1 block text-xs text-readable-red">{{ profileForm.errors.name }}</span></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('sponsor_workspace.legal_name') }}</span><input v-model="profileForm.legal_name" required class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <div><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('sponsor_workspace.country') }}</span><CountrySelect v-model="profileForm.country_code" :label="t('sponsor_workspace.country')" required /></div>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Region') }}</span><input v-model="profileForm.region" maxlength="120" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Ort') }}</span><input v-model="profileForm.city" maxlength="120" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('sponsor_workspace.registration') }}</span><input v-model="profileForm.registration_number" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('sponsor_workspace.vat_id') }}</span><input v-model="profileForm.vat_id" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Ansprechperson') }}</span><input v-model="profileForm.contact_name" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('E-Mail') }}</span><input v-model="profileForm.email" type="email" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                <label class="sm:col-span-2"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('Website') }} ({{ t('optional') }})</span><input v-model="profileForm.website" type="url" :placeholder="t('commerce.ui.url_placeholder')" class="w-full rounded-lg border-border bg-inputBg text-primary" /><span v-if="profileForm.errors.website" class="mt-1 block text-xs text-readable-red">{{ profileForm.errors.website }}</span></label>
                <section class="grid gap-3 rounded-lg border border-border bg-inputBg/50 p-3 sm:col-span-2">
                    <div>
                        <p class="text-sm font-bold text-primary">{{ t('Logos hochladen') }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ t('PNG, JPG oder WebP bis 5 MB. Für beste Ergebnisse eine transparente Datei verwenden.') }}</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label v-for="variant in [{ key: 'primary', label: t('Hauptlogo') }, { key: 'light', label: t('Für hellen Hintergrund') }, { key: 'dark', label: t('Für dunklen Hintergrund') }]" :key="variant.key" class="grid cursor-pointer gap-2 rounded-lg border border-border bg-card p-3">
                            <span class="text-xs font-bold text-primary">{{ variant.label }}</span>
                            <span class="flex h-24 items-center justify-center overflow-hidden rounded-md" :class="variant.key === 'light' ? 'bg-white' : variant.key === 'dark' ? 'bg-slate-950' : 'bg-inputBg'">
                                <img v-if="logoUploadPreviews[variant.key] && !previewErrors[variant.key]" :key="logoUploadPreviews[variant.key]" :src="logoUploadPreviews[variant.key]" :alt="variant.label" class="max-h-20 max-w-full object-contain" referrerpolicy="no-referrer" @error="previewErrors[variant.key] = true" />
                                <i v-else class="las la-image text-3xl text-secondary"></i>
                            </span>
                            <span v-if="previewErrors[variant.key]" role="alert" class="text-xs text-readable-red">{{ t('sponsor_workspace.logo_unavailable') }}</span>
                            <span class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border px-3 text-xs font-bold text-primary">
                                <i class="las la-upload"></i>{{ t('Bild auswählen') }}
                            </span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="logoUploadForm.processing || !currentOrganization?.id" @change="uploadLogo($event, variant.key)" />
                        </label>
                    </div>
                    <p v-if="!currentOrganization?.id" class="text-xs text-readable-amber">{{ t('Speichere zuerst das Sponsorprofil. Danach kannst du Logos hochladen.') }}</p>
                    <p v-if="logoUploadForm.errors.logo" class="text-xs text-readable-red">{{ logoUploadForm.errors.logo }}</p>
                </section>
                <details class="sm:col-span-2 rounded-lg border border-border bg-inputBg/50 p-3">
                    <summary class="cursor-pointer text-sm font-bold text-primary">{{ t('Optional: externe Logo-URLs') }}</summary>
                    <div class="mt-3 grid gap-3">
                        <label><span class="mb-1 block text-xs font-bold text-secondary">{{ t('Hauptlogo-URL') }}</span><input v-model="profileForm.logo" type="url" @change="previewLogo('primary', $event.target.value); profileForm.clearErrors('logo')" :placeholder="t('commerce.ui.url_placeholder')" class="w-full rounded-lg border-border bg-card text-primary" /><span v-if="profileForm.errors.logo" role="alert" class="block text-xs text-readable-red">{{ profileForm.errors.logo }}</span></label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label><span class="mb-1 block text-xs font-bold text-secondary">{{ t('Logo hell') }}</span><input v-model="profileForm.logo_light" type="url" @change="previewLogo('light', $event.target.value); profileForm.clearErrors('logo_light')" class="w-full rounded-lg border-border bg-card text-primary" /><span v-if="profileForm.errors.logo_light" role="alert" class="block text-xs text-readable-red">{{ profileForm.errors.logo_light }}</span></label>
                            <label><span class="mb-1 block text-xs font-bold text-secondary">{{ t('Logo dunkel') }}</span><input v-model="profileForm.logo_dark" type="url" @change="previewLogo('dark', $event.target.value); profileForm.clearErrors('logo_dark')" class="w-full rounded-lg border-border bg-card text-primary" /><span v-if="profileForm.errors.logo_dark" role="alert" class="block text-xs text-readable-red">{{ profileForm.errors.logo_dark }}</span></label>
                        </div>
                    </div>
                </details>
                <div class="grid gap-2 rounded-lg border border-border bg-inputBg/50 p-3 text-sm text-primary sm:col-span-2">
                    <label class="flex items-start gap-2"><input v-model="profileForm.rule_legal_accuracy" required type="checkbox" class="mt-1 rounded border-border bg-inputBg" /><span>{{ t('sponsor_workspace.legal_accuracy') }}</span></label>
                    <label class="flex items-start gap-2"><input v-model="profileForm.rule_data_privacy" required type="checkbox" class="mt-1 rounded border-border bg-inputBg" /><span>{{ t('sponsor_workspace.data_privacy') }}</span></label>
                </div>
                <div class="flex flex-col-reverse gap-2 sm:col-span-2 sm:flex-row sm:justify-end">
                    <button type="button" class="min-h-11 rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary" @click="profileOpen = false">{{ t('Abbrechen') }}</button>
                    <button type="submit" :disabled="profileForm.processing || logoUploadForm.processing" class="min-h-11 rounded-lg bg-buttonPrimary px-5 py-2 text-sm font-bold text-buttonTextPrimary disabled:opacity-60">{{ profileForm.processing ? t('Wird gespeichert …') : t('Profil speichern') }}</button>
                </div>
            </form>
        </section>
    </div>
</template>
