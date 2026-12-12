<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, useForm } from '@inertiajs/vue3'

defineOptions({ layout: AppLayout })

const props = defineProps({
    report: { type: Object, required: true },
    labels: { type: Object, required: true },
})

const form = useForm({ reason: '' })
const submitAppeal = () => form.post(route('auth.reports.appeal', props.report.id), {
    preserveScroll: true,
    onSuccess: () => form.reset(),
})
</script>

<template>
    <Head :title="labels.title" />
    <section class="surface-card mx-auto max-w-3xl space-y-4 p-5 text-primary">
        <h1 class="text-xl font-semibold">{{ labels.title }}</h1>
        <h2 class="font-semibold">{{ labels.post }} #{{ report.post_id }}</h2>
        <p v-if="report.content" class="whitespace-pre-wrap break-words rounded-lg bg-bg p-3">{{ report.content }}</p>
        <dl v-if="report.decision_reason || report.appeal_status" class="space-y-2 break-words">
            <div v-if="report.decision_reason">
                <dt class="font-semibold">{{ labels.reason }}</dt>
                <dd>{{ report.decision_reason }}</dd>
            </div>
            <div v-if="report.appeal_status" role="status">
                <dt class="font-semibold">{{ labels.status[report.appeal_status] }}</dt>
                <dd v-if="report.appeal_decision">{{ report.appeal_decision }}</dd>
            </div>
        </dl>
        <form v-if="report.can_appeal" class="space-y-3" @submit.prevent="submitAppeal">
            <label for="appeal-reason" class="block font-semibold">{{ labels.appeal }}</label>
            <textarea id="appeal-reason" v-model="form.reason" minlength="10" maxlength="2000" rows="4" required
                class="w-full rounded-lg border-border bg-inputBg text-primary" />
            <p v-if="form.errors.reason" role="alert" class="text-readable-red">{{ form.errors.reason }}</p>
            <button type="submit" class="btn-primary" :disabled="form.processing">{{ labels.submit_appeal }}</button>
        </form>
    </section>
</template>
