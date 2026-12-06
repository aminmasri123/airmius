<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { reactive, onMounted } from 'vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import AiPlanForm from '@/Components/Training/TrainingAiPlanModal.vue'
import { useTrainingWorkspace } from '@/composables/useTrainingWorkspace'

defineOptions({ layout: AppLayout })
const props = defineProps({
    plans: { type: Array, default: () => [] },
    sportCatalog: { type: Array, default: () => [] },
    aiCapabilities: Object,
    canManageTrainingPlans: Boolean,
    sport: String,
    sourcePlanId: Number,
})
const workspace = useTrainingWorkspace({ ...props, aiPage: true })
workspace.activeSport.value = props.sport || 'all'
const formBindings = reactive(Object.fromEntries(Object.keys(AiPlanForm.props)
    .filter(key => key in workspace).map(key => [key, workspace[key]])))
onMounted(() => workspace.initializeAiTrainingPlan(
    props.plans.find(plan => Number(plan.id) === props.sourcePlanId) || null,
))
</script>

<template>
    <Head :title="$t('KI-Plan erstellen')" />
    <main class="mx-auto w-full min-w-0 max-w-6xl pb-24">
        <Link :href="route('auth.training.index', { tab: 'plans' })" class="inline-flex min-h-11 items-center text-sm text-readable-accent">← {{ $t('Training') }}</Link>
        <h1 class="my-4 text-2xl font-semibold">{{ $t('KI-Plan erstellen') }}</h1>
        <AiPlanForm v-bind="formBindings"
            @update:ai-plan-step="workspace.aiPlanStep.value = $event"
            @update:ai-safety-accepted="workspace.aiSafetyAccepted.value = $event" />
    </main>
</template>
