<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { reactive } from 'vue'
defineOptions({ layout: AppLayout })
const props = defineProps({ applications: Object, clubs: Array, review: Boolean, canReview: Boolean, labels: Object })
const form = useForm({ kind: 'athlete', club_id: null, topic: '', experience: '', message: '' })
const replies = reactive({})
const replyForm = id => replies[id] ||= useForm({ message: '', status: 'pending' })
const submit = () => form.post(route('auth.learning.creator.store'), { preserveScroll: true, onSuccess: () => form.reset() })
const reply = id => replyForm(id).post(route('auth.learning.creator.reply', id), { preserveScroll: true, onSuccess: () => replyForm(id).reset() })
</script>

<template>
    <Head :title="review ? labels.review_title : labels.title" />
    <main class="mx-auto max-w-4xl space-y-5">
        <section class="surface-card p-5">
            <h1 class="text-2xl font-bold">{{ review ? labels.review_title : labels.title }}</h1>
            <p class="mt-2 text-secondary">{{ labels.required }}</p>
            <Link v-if="canReview" class="mt-3 inline-block text-air-blue" :href="route('auth.learning.creator.index', { review: review ? 0 : 1 })">{{ review ? labels.mine : labels.review }}</Link>
        </section>
        <form v-if="!review" class="surface-card grid gap-4 p-5" @submit.prevent="submit">
            <label>{{ labels.kind }}<select v-model="form.kind" class="mt-1 block w-full rounded border bg-inputBg p-3"><option v-for="kind in ['athlete','trainer','club']" :key="kind" :value="kind">{{ labels[kind] }}</option></select></label>
            <label v-if="form.kind === 'club'">{{ labels.club }}<select v-model="form.club_id" required class="mt-1 block w-full rounded border bg-inputBg p-3"><option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option></select></label>
            <label>{{ labels.topic }}<input v-model="form.topic" required maxlength="200" class="mt-1 block w-full rounded border bg-inputBg p-3" /></label>
            <label>{{ labels.experience }}<textarea v-model="form.experience" required maxlength="2000" rows="3" class="mt-1 block w-full rounded border bg-inputBg p-3" /></label>
            <label>{{ labels.message }}<textarea v-model="form.message" required maxlength="4000" rows="4" class="mt-1 block w-full rounded border bg-inputBg p-3" /></label>
            <p v-for="(error,key) in form.errors" :key="key" role="alert" class="text-danger">{{ error }}</p>
            <button :disabled="form.processing" class="rounded bg-air-blue p-3 font-semibold text-white disabled:opacity-50">{{ labels.submit }}</button>
        </form>
        <p v-if="!applications.data.length">{{ labels.empty }}</p>
        <article v-for="application in applications.data" :id="`application-${application.id}`" :key="application.id" class="surface-card space-y-3 p-5">
            <h2 class="text-xl font-bold">{{ application.application_data.topic }}</h2>
            <p>{{ application.user.name }} · {{ labels[application.application_data.kind] }} <span v-if="application.application_data.club_name">· {{ application.application_data.club_name }}</span></p>
            <p class="font-semibold text-air-blue">{{ labels[application.status] }}</p>
            <p class="whitespace-pre-wrap">{{ application.application_data.experience }}</p>
            <p class="whitespace-pre-wrap">{{ application.message }}</p>
            <div v-for="(answer,index) in application.application_data.replies" :key="index" class="rounded border border-border p-3">
                <p class="font-semibold">{{ answer.author }} · {{ labels[answer.status] }}</p>
                <time class="text-xs text-secondary">{{ answer.created_at }}</time>
                <p class="whitespace-pre-wrap">{{ answer.message }}</p>
            </div>
            <form v-if="review" class="grid gap-3" @submit.prevent="reply(application.id)">
                <label>{{ labels.reply }}<textarea v-model="replyForm(application.id).message" required maxlength="4000" rows="3" class="mt-1 block w-full rounded border bg-inputBg p-3" /></label>
                <label>{{ labels.status }}<select v-model="replyForm(application.id).status" class="mt-1 block w-full rounded border bg-inputBg p-3"><option v-for="status in ['pending','approved','rejected']" :key="status" :value="status">{{ labels[status] }}</option></select></label>
                <p v-for="(error,key) in replyForm(application.id).errors" :key="key" role="alert" class="text-danger">{{ error }}</p>
                <button :disabled="replyForm(application.id).processing" class="rounded bg-air-blue p-3 text-white disabled:opacity-50">{{ labels.send }}</button>
            </form>
        </article>
        <nav class="flex justify-between"><Link v-if="applications.prev_page_url" :href="applications.prev_page_url">{{ labels.previous }}</Link><Link v-if="applications.next_page_url" :href="applications.next_page_url">{{ labels.next }}</Link></nav>
    </main>
</template>
