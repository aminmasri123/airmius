<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { confirmDialog } from '@/services/dialogService'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t, locale } = useI18n()
const iconExample = 'las la-medal'
const iconLabel = computed(() => ({
    de: 'Symbolklasse', fr: 'Classe d’icône', ar: 'فئة الأيقونة',
}[locale.value] || 'Icon class'))
const previewIcon = (value) => /^la[sbr] la-[a-z0-9-]+$/i.test(value.trim()) ? value.trim() : 'las la-medal'
const tx = (value, params = {}) => t(value, params)

const props = defineProps({
    badges: { type: Array, default: () => [] },
    actorTypes: { type: Array, default: () => ['sportler', 'trainer', 'verein', 'team'] },
    triggers: { type: Array, default: () => ['xp', 'level', 'streak', 'reason'] },
})

const createForm = useForm({
    key: '',
    name: '',
    description: '',
    icon: 'las la-medal',
    actor_type: 'sportler',
    trigger: 'xp',
    threshold: 0,
    reason: '',
    meta: {},
})

const editForms = reactive({})
const search = ref('')
const visible = ref(25)
watch(search, () => { visible.value = 25 })
const matches = computed(() => props.badges.filter((badge) =>
    [badge.name, badge.key, badge.actor_type, badge.icon].join(' ').toLowerCase().includes(search.value.trim().toLowerCase())
))

const formFor = (badge) => {
    editForms[badge.id] ??= useForm({
        key: badge.key,
        name: badge.name,
        description: badge.description || '',
        icon: badge.icon || '',
        actor_type: badge.actor_type || 'sportler',
        trigger: badge.trigger || 'xp',
        threshold: badge.threshold || 0,
        reason: badge.meta?.reason || '',
        meta: badge.meta || {},
    })

    return editForms[badge.id]
}

const normalizeMeta = (form) => ({
    ...form.data(),
    meta: form.trigger === 'reason' ? { reason: form.reason } : {},
})

const firstError = (form) => Object.values(form.errors || {})[0] || null

const createBadge = () => {
    createForm.transform(() => normalizeMeta(createForm)).post(route('admin.badges.store'), {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    })
}

const updateBadge = (badge) => {
    const form = formFor(badge)
    form.transform(() => normalizeMeta(form)).put(route('admin.badges.update', badge.id), {
        preserveScroll: true,
    })
}

const deleteBadge = async (badge) => {
    if (badge.users_count > 0 || formFor(badge).processing) return
    const confirmed = await confirmDialog({
        title: tx('guest.admin_badges.delete_title'),
        message: tx('guest.admin_badges.delete_message', { name: badge.name }),
        confirmLabel: tx('Löschen'),
        danger: true,
    })

    if (!confirmed) return

    router.delete(route('admin.badges.destroy', badge.id), { preserveScroll: true })
}
</script>

<template>
    <Head :title="tx('Badges verwalten')" />

    <div class="space-y-5">
        <section class="surface-card p-5">
            <p class="text-sm font-semibold uppercase tracking-wide text-readable-accent">{{ tx('Admin') }}</p>
            <h1 class="mt-1 text-2xl font-bold text-primary">{{ tx('Badges') }}</h1>
            <p class="mt-2 text-sm text-secondary">{{ tx('Automatische Auszeichnungen für XP, Level, Streaks und konkrete Aktionen.') }}</p>
        </section>

        <form class="surface-card grid gap-3 p-5 lg:grid-cols-[1fr_1fr_150px_150px_120px_auto]" @submit.prevent="createBadge">
            <div v-if="firstError(createForm)" class="rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red lg:col-span-6" role="alert">
                {{ firstError(createForm) }}
            </div>
            <input v-model="createForm.key" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('key, z.B. player_streak_30')">
            <input v-model="createForm.name" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('Name')">
            <select v-model="createForm.actor_type" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <option v-for="actor in actorTypes" :key="actor" :value="actor">{{ actor }}</option>
            </select>
            <select v-model="createForm.trigger" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <option v-for="trigger in triggers" :key="trigger" :value="trigger">{{ trigger }}</option>
            </select>
            <input v-model.number="createForm.threshold" type="number" min="0" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
            <button
                type="submit"
                class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                :disabled="createForm.processing"
            >
                {{ tx('Erstellen') }}
            </button>
            <input v-if="createForm.trigger === 'reason'" v-model="createForm.reason" class="lg:col-span-2 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('reason, z.B. knowledge_marked_helpful')">
            <label class="lg:col-span-6 flex min-w-0 items-center gap-2 text-sm text-secondary">
                <i class="text-xl" :class="previewIcon(createForm.icon)" aria-hidden="true"></i>
                {{ iconLabel }}
                <input v-model="createForm.icon" dir="ltr" class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="iconExample">
            </label>
            <textarea v-model="createForm.description" class="lg:col-span-6 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" rows="2" :placeholder="tx('Beschreibung')"></textarea>
        </form>

        <input v-model="search" type="search" class="w-full min-w-0 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="t('Suchen')" :aria-label="t('Suchen')">
        <section class="surface-card divide-y divide-border">
            <article v-for="badge in matches.slice(0, visible)" :key="badge.id" class="grid gap-3 p-4 xl:grid-cols-[1fr_1fr_150px_150px_120px_auto]">
                <input v-model="formFor(badge).key" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <input v-model="formFor(badge).name" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <select v-model="formFor(badge).actor_type" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    <option v-for="actor in actorTypes" :key="actor" :value="actor">{{ actor }}</option>
                </select>
                <select v-model="formFor(badge).trigger" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    <option v-for="trigger in triggers" :key="trigger" :value="trigger">{{ trigger }}</option>
                </select>
                <input v-model.number="formFor(badge).threshold" type="number" min="0" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm text-buttonTextPrimary disabled:opacity-50"
                        :disabled="formFor(badge).processing"
                        @click="updateBadge(badge)"
                    >
                        {{ tx('Speichern') }}
                    </button>
                    <button type="button" class="rounded-lg border border-danger/40 px-3 py-2 text-sm text-readable-red" :disabled="badge.users_count > 0 || formFor(badge).processing" @click="deleteBadge(badge)">{{ tx('Löschen') }}</button>
                </div>
                <div v-if="firstError(formFor(badge))" class="rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red xl:col-span-6" role="alert">
                    {{ firstError(formFor(badge)) }}
                </div>
                <input v-if="formFor(badge).trigger === 'reason'" v-model="formFor(badge).reason" class="xl:col-span-2 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <label class="xl:col-span-6 flex min-w-0 items-center gap-2 text-sm text-secondary">
                    <i class="text-xl" :class="previewIcon(formFor(badge).icon)" aria-hidden="true"></i>
                    {{ iconLabel }}
                    <input v-model="formFor(badge).icon" dir="ltr" class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="iconExample">
                </label>
                <textarea v-model="formFor(badge).description" class="xl:col-span-6 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" rows="2"></textarea>
            </article>
            <button v-if="visible < matches.length" type="button" class="w-full p-3 text-readable-accent" @click="visible += 25">{{ tx('files.next') }} · {{ visible }} / {{ matches.length }}</button>
        </section>
    </div>
</template>

<style scoped>
input, textarea, select { min-width: 0; }
button:disabled { opacity: .5; }
</style>
