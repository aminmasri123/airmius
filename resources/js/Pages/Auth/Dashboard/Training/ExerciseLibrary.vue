<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ConfirmationModal from '@/Components/ConfirmationModal.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { exerciseLanguages, localizedExercise, useExerciseCopy } from '@/support/exerciseContent'
import ExerciseSportSelect from '@/Components/Training/ExerciseSportSelect.vue'
import { exerciseCategories, exerciseSports, useSuitabilityCopy } from '@/support/exerciseSuitability'

defineOptions({ layout: AppLayout })
const props = defineProps({ exercises: { type: Array, default: () => [] }, plans: { type: Array, default: () => [] }, sports: { type: Array, default: () => [] }, filters: { type: Object, default: () => ({}) } })
const { t, locale } = useI18n()
const ec = useExerciseCopy()
const sc = useSuitabilityCopy()
const selectedSports = ref(props.filters.sport_type ? [props.filters.sport_type] : [])
const category = ref(props.filters.category || '')
const filter = () => router.get(route('auth.training.exercises.index'), { sport_type: selectedSports.value[0] || '', category: category.value }, { preserveState: true, preserveScroll: true, replace: true })
const search = ref('')
const planIds = ref({})
const busy = ref(null)
const deleting = ref(false)
const deleteTarget = ref(null)
const errors = ref({})
const exercises = computed(() => props.exercises.map((exercise) => localizedExercise(exercise, locale.value)).filter((exercise) => `${exercise.title} ${exercise.description || ''} ${exerciseSports(exercise).join(' ')} ${sc(exercise.category || 'general')}`.toLowerCase().includes(search.value.toLowerCase())))
const add = (exercise) => { if (!planIds.value[exercise.id] || busy.value) return; busy.value = exercise.id; router.post(route('auth.training.exercises.add-to-plan', exercise.id), { training_plan_id: planIds.value[exercise.id] }, { onError: (value) => { errors.value = value }, onFinish: () => { busy.value = null } }) }
const confirmDelete = () => {
    if (!deleteTarget.value || deleting.value) return
    deleting.value = true
    router.delete(route('auth.training.exercises.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onError: (value) => { errors.value = value },
        onSuccess: () => { deleteTarget.value = null },
        onFinish: () => { deleting.value = false },
    })
}
</script>

<template>
    <Head :title="ec('library')" />
    <div class="mx-auto max-w-5xl space-y-5 pb-16">
        <header class="flex flex-wrap justify-between gap-3"><h1 class="text-2xl font-semibold text-primary">{{ ec('library') }}</h1><div class="flex gap-2"><Link :href="route('auth.training.index')" class="rounded-xl border border-border px-4 py-2 text-primary">{{ t('Zurück') }}</Link><Link :href="route('auth.training.exercises.create')" class="rounded-xl bg-buttonPrimary px-4 py-2 text-buttonTextPrimary">{{ ec('create') }}</Link></div></header>
        <label class="block text-sm text-primary">{{ t('Suchen') }}<input v-model="search" type="search" class="mt-2 w-full rounded-xl border-border bg-inputBg" /></label>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <ExerciseSportSelect :model-value="selectedSports" :sports="sports" filter @update:model-value="selectedSports = $event; filter()" />
            <label class="text-sm font-semibold text-primary">{{ sc('category') }}<select v-model="category" class="mt-3 w-full rounded-xl border-border bg-inputBg" @change="filter"><option value="">{{ sc('allCategories') }}</option><option v-for="value in exerciseCategories" :key="value" :value="value">{{ sc(value) }}</option></select></label>
        </div>
        <p class="text-sm text-secondary">{{ sc('filterHint') }}</p>
        <p v-for="(error, key) in errors" :key="key" role="alert" class="text-readable-red">{{ error }}</p>
        <p v-if="!exercises.length" class="text-secondary">{{ ec('empty') }}</p>
        <article v-for="exercise in exercises" :key="exercise.id" class="space-y-4 rounded-2xl border border-border bg-card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold text-primary">{{ exercise.title }}</h2>
                        <span v-if="exercise.is_global || exercise.scope === 'global'" class="rounded-full border border-air-blue/40 bg-air-blue/10 px-2.5 py-0.5 text-xs font-semibold text-readable-accent">{{ ec('globalBadge') }}</span>
                    </div>
                    <p class="text-sm text-secondary">{{ exerciseSports(exercise).join(', ') || sc('general') }}{{ exercise.category ? ` · ${sc(exercise.category)}` : '' }}{{ exercise.club ? ` · ${exercise.club.name}` : '' }}{{ exercise.team ? ` · ${exercise.team.name}` : '' }}</p>
                </div>
                <div v-if="exercise.can_edit || exercise.can_delete" class="flex flex-wrap gap-2">
                    <Link v-if="exercise.can_edit" :href="route('auth.training.exercises.edit', exercise.id)" class="rounded-xl border border-border px-3 py-2 text-sm text-primary hover:bg-muted">{{ ec('edit') }}</Link>
                    <button v-if="exercise.can_delete" type="button" :disabled="deleting" class="rounded-xl border border-danger/40 px-3 py-2 text-sm font-semibold text-readable-red hover:bg-danger/10 disabled:opacity-50" @click="deleteTarget = exercise">{{ ec('delete') }}</button>
                </div>
            </div>
            <p v-if="exercise.uses_original_fallback" class="text-sm text-secondary">{{ ec('fallback') }} {{ exerciseLanguages[exercise.original_locale] || exercise.original_locale }}</p>
            <div v-for="field in ['description', 'instructions', 'notes']" v-show="exercise[field]" :key="field"><h3 class="text-sm font-semibold text-primary">{{ ec(field) }}</h3><p dir="auto" class="mt-1 whitespace-pre-line text-sm text-secondary">{{ exercise[field] }}</p></div>
            <div v-if="exercise.explanation_images.length" class="grid gap-4 sm:grid-cols-2"><figure v-for="image in exercise.explanation_images" :key="image.id"><a :href="image.url" target="_blank" rel="noopener noreferrer"><img :src="image.url" :alt="image.alt || ''" loading="lazy" class="max-h-64 w-full rounded-xl object-contain" /></a><figcaption class="mt-1 text-sm text-secondary">{{ image.caption }}</figcaption></figure></div>
            <a v-if="exercise.video_url" :href="exercise.video_url" target="_blank" rel="noopener noreferrer" class="inline-block rounded-xl border border-border px-4 py-2 text-sm text-primary">{{ t('Video öffnen') }}</a>
            <form v-if="plans.length" class="flex flex-wrap gap-2 border-t border-border pt-4" @submit.prevent="add(exercise)"><select v-model="planIds[exercise.id]" required :aria-label="ec('plan')" class="min-w-0 flex-1 rounded-xl border-border bg-inputBg text-primary"><option :value="undefined" disabled>{{ ec('plan') }}</option><option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.title }}</option></select><button type="submit" :disabled="busy !== null" class="rounded-xl bg-buttonPrimary px-4 py-2 text-buttonTextPrimary disabled:opacity-50">{{ ec('addToPlan') }}</button></form>
        </article>
    </div>

    <ConfirmationModal :show="Boolean(deleteTarget)" @close="!deleting && (deleteTarget = null)">
        <template #title>{{ ec('deleteTitle') }}</template>
        <template #content>
            <p v-if="deleteTarget" class="font-semibold text-primary">{{ deleteTarget.title }}</p>
            <p class="mt-2">{{ ec('deleteBody') }}</p>
        </template>
        <template #footer>
            <button type="button" :disabled="deleting" class="rounded-xl border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted disabled:opacity-50" @click="deleteTarget = null">{{ ec('cancel') }}</button>
            <button type="button" :disabled="deleting" class="rounded-xl bg-danger px-4 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50" @click="confirmDelete">{{ ec('deleteConfirm') }}</button>
        </template>
    </ConfirmationModal>
</template>
