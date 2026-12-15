<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import MultiSelectDropdown from '@/Components/Settings/MultiSelectDropdown.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })
const { locale } = useI18n()
const props = defineProps({
    sports: { type: Array, default: () => [] },
    application: { type: Object, default: null },
})

const text = (de, en, fr = en, ar = en) => ({ de, fr, ar })[locale.value.split('-')[0]] || en
const reviewed = computed(() => ['approved', 'rejected'].includes(props.application?.status))
const canApply = computed(() => !['pending', 'approved'].includes(props.application?.status))
const title = computed(() => canApply.value
    ? text('Trainerrolle beantragen', 'Apply for trainer role', 'Demander le rôle d’entraîneur', 'طلب دور المدرب')
    : text('Trainerantrag', 'Trainer application', 'Candidature d’entraîneur', 'طلب المدرب'))
const form = useForm({
    type: 'trainer',
    message: props.application?.message || '',
    application_data: {
        sports: props.application?.application_data?.sports || '',
        sport_ids: props.application?.application_data?.sport_ids || [],
        sport_skill_ids: props.application?.application_data?.sport_skill_ids || [],
        specialties: props.application?.application_data?.specialties || '',
        experience: props.application?.application_data?.experience || '',
        certification: props.application?.application_data?.certification || '',
    },
})
const sportIds = ref(form.application_data.sport_ids.map(Number).filter(Boolean))
const skillIds = ref(form.application_data.sport_skill_ids.map(Number).filter(Boolean))
const skillOptions = computed(() => props.sports
    .filter((sport) => !sportIds.value.length || sportIds.value.map(String).includes(String(sport.id)))
    .flatMap((sport) => (sport.skills || []).map((skill) => ({ ...skill, sport_name: sport.name }))))
const selectedSports = computed(() => props.sports.filter((sport) => sportIds.value.map(String).includes(String(sport.id))).map((sport) => sport.name).join(', '))
const selectedSkills = computed(() => skillOptions.value.filter((skill) => skillIds.value.map(String).includes(String(skill.id))).map((skill) => skill.name).join(', '))
const syncApplicationData = () => {
    form.application_data.sport_ids = [...sportIds.value]
    form.application_data.sport_skill_ids = [...skillIds.value]
    form.application_data.sports = selectedSports.value
    form.application_data.specialties = selectedSkills.value
}
watch(sportIds, () => {
    const allowed = new Set(skillOptions.value.map((skill) => String(skill.id)))
    const filtered = skillIds.value.filter((id) => allowed.has(String(id)))
    if (filtered.length !== skillIds.value.length) skillIds.value = filtered
    syncApplicationData()
}, { deep: true })
watch(skillIds, syncApplicationData, { deep: true })
const submit = () => {
    form.post(route('auth.role-applications.store'), { preserveScroll: true })
}
</script>

<template>
    <Head :title="title" />
    <div class="mx-auto max-w-4xl space-y-6 p-4 sm:p-6">
        <div class="surface-card p-6">
            <Link :href="route('auth.settings', { tab: 'roles' })" class="text-sm font-semibold text-readable-accent">← {{ text('Zurück zu Rollen', 'Back to roles') }}</Link>
            <p class="mt-6 text-xs font-bold uppercase tracking-wide text-readable-accent">{{ text('Rollenantrag', 'Role application') }}</p>
            <h1 class="mt-2 text-2xl font-bold text-primary">{{ title }}</h1>
            <p v-if="canApply" class="mt-2 text-sm leading-6 text-secondary">{{ text('Der Trainerzugang wird erst nach Freigabe aktiviert.', 'Trainer access starts only after approval.', 'L’accès entraîneur est activé après approbation.', 'يُفعّل وصول المدرب بعد الموافقة فقط.') }}</p>
        </div>

        <div v-if="application?.status === 'pending'" role="status" class="surface-card border border-warning/30 bg-warning/10 p-6 text-sm font-semibold text-readable-amber">
            <p>{{ text('Dein Trainerantrag wird bereits geprüft.', 'Your trainer application is already being reviewed.', 'Votre candidature est en cours d’examen.', 'طلبك قيد المراجعة.') }}</p>
            <p>{{ text('Der Trainerzugang wird erst nach Freigabe aktiviert.', 'Trainer access starts only after approval.', 'L’accès entraîneur est activé après approbation.', 'يُفعّل وصول المدرب بعد الموافقة فقط.') }}</p>
        </div>
        <div v-else-if="reviewed" role="status" class="surface-card space-y-2 p-6 text-sm [overflow-wrap:anywhere]">
            <p v-if="application.status === 'approved'" class="font-semibold text-readable-emerald">{{ text('Dein Trainerantrag wurde freigegeben.', 'Your trainer application was approved.', 'Votre candidature a été approuvée.', 'تمت الموافقة على طلبك كمدرب.') }}</p>
            <p v-else class="font-semibold text-readable-red">{{ text('Dein Trainerantrag wurde abgelehnt.', 'Your trainer application was rejected.', 'Votre candidature a été refusée.', 'تم رفض طلبك كمدرب.') }}</p>
            <p v-if="application.review_notes" dir="auto" class="whitespace-pre-wrap break-words text-primary">{{ application.review_notes }}</p>
        </div>
        <form v-if="canApply" class="surface-card grid gap-5 p-6" @submit.prevent="submit">
            <div class="grid gap-5 md:grid-cols-2">
                <div class="text-sm font-semibold text-primary">
                    <span>{{ text('Sportarten', 'Sports') }}</span>
                    <MultiSelectDropdown v-model="sportIds" class="mt-1" :options="sports" :placeholder="text('Sportarten auswählen', 'Select sports')" :search-placeholder="text('Sportart suchen…', 'Search sport…')" :empty-text="text('Keine Sportarten verfügbar.', 'No sports available.')" />
                    <span v-if="form.errors['application_data.sport_ids']" class="mt-1 block text-sm text-readable-red">{{ form.errors['application_data.sport_ids'] }}</span>
                </div>
                <div class="text-sm font-semibold text-primary">
                    <span>{{ text('Schwerpunkte', 'Specialties') }}</span>
                    <MultiSelectDropdown v-model="skillIds" class="mt-1" :options="skillOptions" :placeholder="text('Schwerpunkte auswählen', 'Select specialties')" :empty-text="text('Wähle zuerst eine Sportart aus.', 'Select a sport first.')" />
                    <span v-if="form.errors['application_data.sport_skill_ids']" class="mt-1 block text-sm text-readable-red">{{ form.errors['application_data.sport_skill_ids'] }}</span>
                </div>
            </div>
            <label class="text-sm font-semibold text-primary">{{ text('Erfahrung', 'Experience') }}
                <textarea v-model="form.application_data.experience" rows="5" required class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="text('Beschreibe deine Erfahrung als Trainer.', 'Describe your experience as a trainer.')"></textarea>
                <span v-if="form.errors['application_data.experience']" class="mt-1 block text-sm text-readable-red">{{ form.errors['application_data.experience'] }}</span>
            </label>
            <label class="text-sm font-semibold text-primary">{{ text('Zertifikate', 'Certificates') }}
                <input v-model="form.application_data.certification" type="text" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="text('Optional: Lizenzen oder Zertifikate', 'Optional: licenses or certificates')">
                <span v-if="form.errors['application_data.certification']" role="alert" class="mt-1 block text-sm text-readable-red">{{ form.errors['application_data.certification'] }}</span>
            </label>
            <label class="text-sm font-semibold text-primary">{{ text('Nachricht', 'Message') }}
                <textarea v-model="form.message" rows="4" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="text('Optional: zusätzliche Informationen', 'Optional: additional information')"></textarea>
            </label>
            <p v-if="form.errors.type || form.errors.message" class="text-sm text-readable-red">{{ form.errors.type || form.errors.message }}</p>
            <div class="flex flex-wrap justify-end gap-3">
                <Link :href="route('auth.settings', { tab: 'roles' })" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary">{{ text('Abbrechen', 'Cancel') }}</Link>
                <button type="submit" :disabled="form.processing" class="rounded-lg bg-buttonPrimary px-5 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60">{{ form.processing ? text('Wird gesendet…', 'Sending…') : text('Antrag senden', 'Submit application') }}</button>
            </div>
        </form>
    </div>
</template>
