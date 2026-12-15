<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import SponsorListPager from './SponsorListPager.vue'
import { useTheme } from '@/services/useTheme'
import { useI18n } from 'vue-i18n'
import sponsorsAdminLocalization from '@/i18n/sponsorsAdminLocalization.json'
import CountrySelect from '@/Components/CountrySelect.vue'
defineOptions({ layout: AppLayout })
const props = defineProps({ sponsor: Object, clubs: Array, initialScope: String, selectedClub: Object, clubQuery: String, clubPagination: Object, listQuery: Object })
const { t, mergeLocaleMessage } = useI18n({ useScope: 'global' })
Object.entries(sponsorsAdminLocalization).forEach(([language, messages]) => mergeLocaleMessage(language, { sponsors_admin: messages }))
const { isDark } = useTheme()
const defaults = {
    scope: 'platform',
    club_id: '',
    name: '',
    legal_name: '',
    country_code: 'DE',
    registration_number: '',
    vat_id: '',
    verification_status: 'verified',
    verification_note: '',
    contact_name: '',
    email: '',
    website: '',
    logo: '',
    logo_light: '',
    logo_dark: '',
    amount: '',
    starts_at: '',
    ends_at: '',
}
const editingSponsor = props.sponsor
const form = useForm({ ...defaults, scope: props.initialScope, ...(props.sponsor || {}), contract_file: null })
const clubSearch = ref(props.clubQuery || '')
const selectedClub = ref(props.selectedClub)
const filtering = ref(false)
const filteredClubs = computed(() => {
    const active = selectedClub.value
    return active && !props.clubs.some(club => club.id === active.id) ? [active, ...props.clubs] : props.clubs
})
watch(() => form.club_id, id => {
    selectedClub.value = filteredClubs.value.find(club => club.id === Number(id))
})
let clubTimer
const visitClubs = page => {
    clearTimeout(clubTimer)
    if (form.processing) return
    filtering.value = true
    router.get(window.location.pathname, {
        ...props.listQuery, club_query: clubSearch.value.trim() || undefined, clubs_page: page > 1 ? page : undefined,
    }, {
        only: ['clubs', 'clubPagination', 'clubQuery'], preserveState: true, preserveScroll: true, replace: true,
        onFinish: () => { filtering.value = false },
    })
}
watch(clubSearch, () => {
    clearTimeout(clubTimer)
    clubTimer = setTimeout(() => visitClubs(1), 350)
})
onBeforeUnmount(() => clearTimeout(clubTimer))
const canManageSponsors = computed(() => form.scope !== 'club' || selectedClub.value?.capabilities?.sponsors !== false)
const cancel = () => {
    clearTimeout(clubTimer)
    if (!form.processing) router.get(route('sponsors.index'), props.listQuery || {})
}
const previewUrl = source => !source ? '' : /^(https?:\/\/|\/)/.test(source) ? source : '/storage/' + source
const submit = () => {
    if (form.processing) return
    form.transform(({ id, contract_file_name, verification_status, verification_note, ...data }) => ({
        ...data, club_id: data.scope === 'club' ? data.club_id : null,
        ...(editingSponsor ? { _method: 'PUT' } : { verification_status, verification_note }),
    }))
    clearTimeout(clubTimer)
    const target = editingSponsor
        ? route('sponsors.update', { sponsor: editingSponsor.id, ...props.listQuery })
        : route('sponsors.store', props.listQuery || {})
    form.post(target, {
        forceFormData: true, preserveState: true, preserveScroll: true,
    })
}
</script>
<template><Head :title="editingSponsor ? t('sponsors_admin.modal_edit_title') : t('sponsors_admin.modal_create_title')" /><main class="p-4 md:p-6"><form class="w-full max-w-5xl mx-auto rounded-lg border border-border bg-card shadow-2xl" @submit.prevent="submit"><fieldset :disabled="form.processing">
                    <div class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-border bg-card p-5">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ t('sponsors_admin.modal_eyebrow') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-primary">
                                {{ editingSponsor ? t('sponsors_admin.modal_edit_title') : t('sponsors_admin.modal_create_title') }}
                            </h2>
                            <p class="mt-1 text-sm text-secondary">{{ t('sponsors_admin.modal_intro') }}</p>
                        </div>
                        <button type="button" class="rounded-lg border border-border px-3 py-2 text-secondary hover:text-primary" @click="cancel" :aria-label="t('Abbrechen')">
                            <i class="las la-times text-xl"></i>
                        </button>
                    </div>

                    <div class="p-5">
                        <div v-if="!canManageSponsors" class="mb-4 rounded-lg border border-border bg-inputBg p-4 text-sm text-primary">
                            {{ t('sponsors_admin.plan_notice') }}
                        </div>

                        <div v-if="Object.keys(form.errors).length" role="alert" class="mb-4 rounded-lg border border-error p-4 text-readable-red">
<p>{{ t('sponsors_admin.save_failed') }}</p><ul><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
</div>
<label class="mb-5 block text-primary"><span class="font-semibold">{{ t('sponsors_admin.contract_title') }}</span>
<input type="file" accept=".pdf,.doc,.docx" class="mt-2 block w-full" @change="form.contract_file = $event.target.files[0] || null">
<span class="block text-sm text-secondary">{{ t('sponsors_admin.contract_help') }}</span>
<span v-if="form.contract_file" class="block text-sm">{{ form.contract_file.name }}</span>
<a v-if="sponsor?.contract_file_name" :href="route('sponsors.contract', sponsor.id)" class="block underline">{{ t('sponsors_admin.contract_download', { name: sponsor.contract_file_name }) }}</a>
</label>
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_scope') }}</span>
                                <select v-model="form.scope" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                    <option value="platform">{{ t('sponsors_admin.scope_platform') }}</option>
                                    <option value="outfit_subscription">{{ t('sponsors_admin.scope_outfit') }}</option>
                                    <option value="club">{{ t('sponsors_admin.scope_club') }}</option>
                                </select>
                                <div v-if="form.errors.scope" class="mt-1 text-sm text-readable-red">{{ form.errors.scope }}</div>
                            </label>

                            <div v-if="form.scope === 'club'" class="min-w-0">
                                <label for="sponsor-club" class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_club') }}</label>
                                <input v-model="clubSearch" type="search" maxlength="120" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.club_search_placeholder')" :aria-label="t('sponsors_admin.club_search_placeholder')" @keydown.enter.prevent="visitClubs(1)">
                                <SponsorListPager :page="clubPagination" :busy="filtering || form.processing" :label="t('sponsors_admin.stats_clubs')" @change="visitClubs" />
                                <select id="sponsor-club" v-model="form.club_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required>
                                    <option value="">{{ t('sponsors_admin.club_placeholder') }}</option>
                                    <option v-for="club in filteredClubs" :key="club.id" :value="club.id">#{{ club.id }} · {{ club.name }}</option>
                                </select>
                                <div v-if="form.errors.club_id" class="mt-1 text-sm text-readable-red">{{ form.errors.club_id }}</div>
                            </div>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_name') }}</span>
                                <input v-model="form.name" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.name_placeholder')" required>
                                <div v-if="form.errors.name" class="mt-1 text-sm text-readable-red">{{ form.errors.name }}</div>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_legal_name') }}</span>
                                <input v-model="form.legal_name" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                            </label>

                            <div class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_country') }}</span>
                                <CountrySelect v-model="form.country_code" :label="t('sponsors_admin.field_country')" />
                            </div>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_registration') }}</span>
                                <input v-model="form.registration_number" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_vat') }}</span>
                                <input v-model="form.vat_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                            </label>

                            <label v-if="!editingSponsor" class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_verification') }}</span>
                                <select v-model="form.verification_status" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                    <option value="pending_review">{{ t('sponsors_admin.verification_pending_review') }}</option>
                                    <option value="verified">{{ t('sponsors_admin.verification_verified') }}</option>
                                    <option value="rejected">{{ t('sponsors_admin.verification_rejected') }}</option>
                                </select>
                                <div v-if="form.errors.verification_status" class="mt-1 text-sm text-readable-red">{{ form.errors.verification_status }}</div>
                            </label>

                            <label v-if="!editingSponsor" class="block xl:col-span-2">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_verification_note') }}</span>
                                <input v-model="form.verification_note" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_contact') }}</span>
                                <input v-model="form.contact_name" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.contact_placeholder')">
                                <div v-if="form.errors.contact_name" class="mt-1 text-sm text-readable-red">{{ form.errors.contact_name }}</div>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_email') }}</span>
                                <input v-model="form.email" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.email_placeholder')" type="email">
                                <div v-if="form.errors.email" class="mt-1 text-sm text-readable-red">{{ form.errors.email }}</div>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_website') }}</span>
                                <input v-model="form.website" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.website_placeholder')" type="url">
                                <div v-if="form.errors.website" class="mt-1 text-sm text-readable-red">{{ form.errors.website }}</div>
                            </label>

                            <div class="rounded-lg border border-border bg-inputBg p-4 xl:col-span-3">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="text-sm font-semibold text-primary">{{ t('sponsors_admin.logo_title') }}</p>
                                        <p class="mt-1 text-xs text-secondary">
                                            {{ t('sponsors_admin.logo_help') }}
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-card px-3 py-1 text-xs font-semibold text-secondary">
                                        {{ isDark ? t('sponsors_admin.palette_dark') : t('sponsors_admin.palette_light') }}
                                    </span>
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <label class="block rounded-lg border border-border bg-card p-3">
                                        <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.logo_light') }}</span>
                                        <input v-model="form.logo_light" class="mt-2 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.logo_light_placeholder')">
                                        <div class="mt-3 flex h-20 items-center justify-center rounded-lg border border-border bg-white p-3">
                                            <img v-if="form.logo_light" :src="previewUrl(form.logo_light)" :alt="t('sponsors_admin.logo_light')" class="max-h-full max-w-full object-contain">
                                            <span v-else class="text-xs text-slate-500">{{ t('sponsors_admin.preview_light') }}</span>
                                        </div>
                                    </label>

                                    <label class="block rounded-lg border border-border bg-card p-3">
                                        <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.logo_dark') }}</span>
                                        <input v-model="form.logo_dark" class="mt-2 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.logo_dark_placeholder')">
                                        <div class="mt-3 flex h-20 items-center justify-center rounded-lg border border-border bg-slate-950 p-3">
                                            <img v-if="form.logo_dark" :src="previewUrl(form.logo_dark)" :alt="t('sponsors_admin.logo_dark')" class="max-h-full max-w-full object-contain">
                                            <span v-else class="text-xs text-slate-400">{{ t('sponsors_admin.preview_dark') }}</span>
                                        </div>
                                    </label>
                                </div>

                                <input v-model="form.logo" type="hidden">
                            </div>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_amount') }}</span>
                                <input v-model="form.amount" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('sponsors_admin.amount_placeholder')" type="number" min="0" step="0.01">
                                <div v-if="form.errors.amount" class="mt-1 text-sm text-readable-red">{{ form.errors.amount }}</div>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_start') }}</span>
                                <input v-model="form.starts_at" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" type="date">
                                <div v-if="form.errors.starts_at" class="mt-1 text-sm text-readable-red">{{ form.errors.starts_at }}</div>
                            </label>

                            <label class="block">
                                <span class="text-sm font-semibold text-primary">{{ t('sponsors_admin.field_end') }}</span>
                                <input v-model="form.ends_at" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" type="date">
                                <div v-if="form.errors.ends_at" class="mt-1 text-sm text-readable-red">{{ form.errors.ends_at }}</div>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-2 border-t border-border p-5 sm:flex-row sm:justify-end">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 font-semibold text-primary" @click="cancel">
                            {{ t('Abbrechen') }}
                        </button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50" :disabled="form.processing || !canManageSponsors">
                            {{ editingSponsor ? t('sponsors_admin.save') : t('sponsors_admin.create') }}
                        </button>
                    </div>
                </fieldset></form></main></template>
