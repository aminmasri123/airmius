<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import {computed,ref} from 'vue'
import LearningParticipationDialog from '@/Components/Learning/LearningParticipationDialog.vue'
import LearningQualityReview from '@/Components/Learning/LearningQualityReview.vue'
import { useI18n } from 'vue-i18n'
import LearningCourseCover from '@/Components/Learning/LearningCourseCover.vue'
import { learningText } from '@/support/learningExperience'
import { roomText } from '@/support/learningRoom'

defineOptions({ layout: AppLayout })

const props = defineProps({
    creatorLabel: String,
    canReviewQuality: Boolean,
    enrollments: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()
const ex = key => learningText(locale.value,key)
const view=ref('active'), target=ref(null), busy=ref(false), actionError=ref('')
const visibleEnrollments=computed(()=>props.enrollments.filter(e=>view.value==='hidden'?Boolean(e.hidden_at):!e.hidden_at && (view.value==='active'?e.status==='active':view.value==='left'?e.status==='left':!['active','left'].includes(e.status))))
const activeCount = computed(() => props.enrollments.filter(e => e.status === 'active' && !e.hidden_at).length)
const completedCount = computed(() => props.enrollments.filter(e => e.completed_at).length)
const averageProgress = computed(() => {
    if (!props.enrollments.length) return 0
    return Math.round(props.enrollments.reduce((sum, enrollment) => sum + Number(enrollment.progress_percent || 0), 0) / props.enrollments.length)
})
const ask=(enrollment,action)=>{actionError.value='';target.value={id:enrollment.id,title:enrollment.course.title,action}}
const confirm=()=>router.put(route('auth.learning.enrollments.participation',target.value.id),{action:target.value.action},{preserveScroll:true,onStart:()=>busy.value=true,onFinish:()=>busy.value=false,onSuccess:()=>target.value=null,onError:errors=>actionError.value=Object.values(errors).join(' ')})
const continueUrl = enrollment => enrollment.next_lesson
    ? `${enrollment.course.show_url}?lesson=${enrollment.next_lesson.id}#learning-room`
    : `${enrollment.course.show_url}#learning-room`
const tx = (value, params = {}) => t(value, params)

const statusLabel = (status) => ({
    active: tx('Aktiv'),
    cancelled: tx('guest.learning.status.cancelled'),
    left: roomText(locale.value, 'left'),
    refunded: roomText(locale.value, 'refunded'),
    revoked: roomText(locale.value, 'revoked'),
}[status] || ex('history'))

const formatDate = (value) => value
    ? new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : (locale.value === 'fr' ? 'fr-FR' : (locale.value === 'en' ? 'en-US' : 'de-DE')), { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value))
    : '-'
</script>

<template>
    <Head :title="tx('Meine Kurse')" />

    <div class="space-y-6">
        <section class="surface-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ tx('Lernplattform') }}</p>
            <h1 class="mt-1 text-2xl font-bold text-primary">{{ ex('mine') }}</h1>
            <Link :href="route('auth.learning.creator.index')" class="mt-3 inline-flex rounded-lg border border-border px-4 py-2 text-sm font-semibold">{{ creatorLabel }}</Link>
            <Link :href="route('guest.e-learning')" class="mt-3 inline-flex rounded-lg border border-border px-4 py-2 text-sm font-semibold">{{ ex('discover') }}</Link>
            <p class="mt-2 text-sm text-secondary">{{ tx('Alle freigeschalteten Kurse, Fortschritte und Zertifikate an einem Ort.') }}</p>
            <div class="mt-5 grid grid-cols-[repeat(auto-fit,minmax(min(100%,13rem),1fr))] gap-3">
                <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('Aktive Kurse') }}</p><p class="mt-1 text-2xl font-black text-primary">{{ activeCount }}</p></div>
                <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('Durchschnittlicher Fortschritt') }}</p><p class="mt-1 text-2xl font-black text-primary">{{ averageProgress }}%</p></div>
                <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('Abgeschlossen') }}</p><p class="mt-1 text-2xl font-black text-primary">{{ completedCount }}</p></div>
            </div>
            <div class="mt-4 flex flex-wrap gap-2"><button v-for="item in ['active','left','hidden','history']" :key="item" type="button" :aria-pressed="view===item" class="rounded-lg border border-border px-3 py-2" :class="view===item?'bg-muted font-bold':''" @click="view=item">{{ ex(item) }}</button></div>
        </section>

        <LearningQualityReview v-if="canReviewQuality" />

        <section class="grid gap-4 xl:grid-cols-2">
            <article v-for="enrollment in visibleEnrollments" :key="enrollment.id" class="surface-card overflow-hidden">
                <div class="grid gap-4 p-5 md:grid-cols-[8rem_minmax(0,1fr)]">
                    <LearningCourseCover :src="enrollment.course?.cover_image" :title="enrollment.course?.title" class="rounded-lg" />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-bg px-2.5 py-1 text-xs font-semibold text-secondary">{{ statusLabel(enrollment.status) }}</span>
                            <span v-if="enrollment.completed_at" class="rounded-full bg-success/10 px-2.5 py-1 text-xs font-semibold text-readable-emerald">{{ tx('Abgeschlossen') }}</span>
                        </div>
                        <h2 class="mt-3 break-words text-xl font-bold text-primary">{{ enrollment.course?.title }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ enrollment.course?.subtitle || enrollment.course?.description }}</p>
                        <div class="mt-4">
                            <div class="flex items-center justify-between text-xs font-semibold text-secondary">
                                <span>{{ tx('Fortschritt') }}</span>
                                <span>{{ enrollment.progress_percent || 0 }}%</span>
                            </div>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-inputBg">
                                <div class="h-full rounded-full bg-air-blue" :style="{ width: `${enrollment.progress_percent || 0}%` }"></div>
                            </div>
                        </div>
                        <p class="mt-3 text-xs text-secondary">{{ tx('Start:') }} {{ formatDate(enrollment.started_at) }}</p>
                        <p v-if="enrollment.next_lesson" class="mt-3 text-sm font-semibold">{{ ex('next') }}: {{ enrollment.next_lesson.title }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 border-t border-border p-4">
                    <button v-if="enrollment.status==='active'" type="button" class="rounded-lg border border-border px-4 py-2 text-sm" @click="ask(enrollment,'leave')">{{ ex('leave') }}</button>
                    <button v-if="enrollment.status==='left'" type="button" class="rounded-lg border border-border px-4 py-2 text-sm" @click="ask(enrollment,'resume')">{{ ex('resume') }}</button>
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm" @click="ask(enrollment,enrollment.hidden_at?'show':'hide')">{{ ex(enrollment.hidden_at?'show':'hide') }}</button>
                    <Link v-if="enrollment.status === 'active'" :href="continueUrl(enrollment)" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                        {{ tx('Weiterlernen') }}
                    </Link>
                    <a v-if="enrollment.certificate?.download_url" :href="enrollment.certificate.download_url" class="rounded-lg border border-success/40 px-4 py-2 text-sm font-semibold text-readable-emerald">
                        {{ tx('Zertifikat PDF') }}
                    </a>
                    <a v-if="enrollment.certificate?.verify_url" :href="enrollment.certificate.verify_url" class="rounded-lg border border-success/40 px-4 py-2 text-sm font-semibold text-readable-emerald">
                        {{ tx('Öffentlich prüfen') }}
                    </a>
                </div>
            </article>
        </section>

        <LearningParticipationDialog :target="target" :busy="busy" :error="actionError" @close="target=null" @confirm="confirm" />
        <section v-if="!visibleEnrollments.length" class="surface-card p-8 text-center">
            <i class="las la-book-open text-5xl text-readable-accent"></i>
            <h2 class="mt-4 text-xl font-bold text-primary">{{ tx('Noch keine Kurse') }}</h2>
            <p class="mt-2 text-sm text-secondary">{{ tx('Sobald du dich einschreibst oder einen Kurs kaufst, erscheint er hier.') }}</p>
            <Link :href="route('guest.e-learning')" class="mt-5 inline-flex rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                {{ tx('Kurse entdecken') }}
            </Link>
        </section>
    </div>
</template>
