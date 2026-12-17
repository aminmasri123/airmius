<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { reactive } from 'vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import PlanForm from '@/Components/Training/TrainingPlanCreateModal.vue'
import { useTrainingWorkspace } from '@/composables/useTrainingWorkspace'

defineOptions({ layout: AppLayout })
const props = defineProps({
    teams: Array, privatePeople: Array, sportCatalog: Array, sport: String,
    canManageTrainingPlans: Boolean, canCreatePersonalTrainingPlans: Boolean,
    libraryExercises: { type: Array, default: () => [] },
})
const workspace = useTrainingWorkspace(props)
workspace.activeSport.value = props.sport || 'all'
workspace.resetPlanForm()
const formBindings = reactive(Object.fromEntries(Object.keys(PlanForm.props)
    .filter(key => key in workspace).map(key => [key, workspace[key]])))
function setImageElement(element) {
    workspace.planImageInput.value = element
}
</script>

<template>
    <Head :title="$t('Trainingsplan erstellen')" />
    <main class="mx-auto w-full min-w-0 max-w-6xl pb-24">
        <Link :href="route('auth.training.index')" class="text-sm text-readable-accent">← {{ $t('Training') }}</Link>
        <h1 class="my-4 text-2xl font-semibold">{{ $t('Trainingsplan erstellen') }}</h1>
        <PlanForm v-bind="formBindings" :teams="teams" :private-people="privatePeople"
            :personal-plan-only="!canManageTrainingPlans" :set-plan-image-element="setImageElement" />
    </main>
</template>
