<script setup>
import { roomText } from '@/support/learningRoom'
import {reactive,watch} from 'vue'
import {useI18n} from 'vue-i18n'
import {assessmentText} from '@/support/learningAssessment'
import LearningAssessmentAnswers from './LearningAssessmentAnswers.vue'
const props=defineProps({assignment:Object,canSubmit:Boolean,drafts:Map})
defineEmits(['submit'])
const {locale}=useI18n();const t=key=>assessmentText(locale.value,key)
const payload=reactive({body:'',attachment_url:'',answers:{}})
const room = key => roomText(locale.value, key)
watch(() => [props.assignment.id, props.assignment.revision, props.assignment.submission?.submitted_at], () => {
    const { id, revision, submission } = props.assignment
    const saved = props.drafts?.get(id)
    const source = saved && saved.revision === revision && saved.timestamp === submission?.submitted_at
        ? saved.payload : submission
    const gradedRevision = source?.grading_snapshot?.revision
    const sameQuestions = gradedRevision == null || revision == null || Number(gradedRevision) === Number(revision)
    Object.assign(payload, {
        body: source?.body || '',
        attachment_url: source?.attachment_url || '',
        answers: sameQuestions ? JSON.parse(JSON.stringify(source?.answers || {})) : {},
    })
    props.drafts?.set(id, { revision, timestamp: submission?.submitted_at, payload })
}, { immediate: true })
</script>
<template>
    <article :id="`assignment-${assignment.id}`" class="min-w-0 scroll-mt-44 rounded-lg border border-border bg-bg p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="font-semibold">{{ assignment.title }}</h3>
                <p v-if="assignment.due_at" class="mt-1 text-sm text-secondary">
                    {{ room('dueAt') }}
                    <time :datetime="assignment.due_at">{{ new Date(assignment.due_at).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' }) }}</time>
                </p>
                <p class="mt-2 whitespace-pre-wrap text-sm">{{ assignment.instructions }}</p>
            </div>
            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold">{{ room(assignment.is_required ? 'required' : 'optional') }} · {{ room(assignment.submission?.status || 'open') }}</span>
        </div>
        <div v-if="assignment.submission?.score != null || assignment.submission?.feedback" class="mt-3 space-y-1 rounded-lg border border-border bg-card p-3 text-sm">
            <p v-if="assignment.submission.score != null" class="font-semibold">
                {{ t('points') }}: {{ assignment.submission.score }}<span v-if="assignment.submission.grading_snapshot?.points ?? assignment.points"> / {{ assignment.submission.grading_snapshot?.points ?? assignment.points }}</span>
            </p>
            <p v-if="assignment.submission.feedback" class="whitespace-pre-wrap [overflow-wrap:anywhere]">{{ assignment.submission.feedback }}</p>
        </div>
        <form v-if="canSubmit && !assignment.locked" class="mt-4 grid grid-cols-1 gap-4" @submit.prevent="$emit('submit',{...payload,assignment_revision:assignment.revision})">
            <LearningAssessmentAnswers v-model="payload.answers" :questions="assignment.questions||[]"/>
            <textarea v-if="!assignment.questions?.length" v-model="payload.body" rows="4" maxlength="10000" :aria-label="t('answer_placeholder')" :placeholder="t('answer_placeholder')" class="rounded-lg border-border bg-inputBg"/>
            <label v-if="assignment.grading_mode!=='automatic'" class="grid min-w-0 gap-1 text-sm font-semibold">
                <span>{{ room('attachmentLink') }}</span>
                <input v-model="payload.attachment_url" type="url" maxlength="500" placeholder="https://" :aria-label="room('attachmentLink')" class="w-full min-w-0 rounded-lg border-border bg-inputBg font-normal">
                <span class="text-xs font-normal text-secondary">{{ t('assignment_manual') }}</span>
            </label>
            <button type="submit" class="justify-self-start rounded-lg bg-buttonPrimary px-4 py-2 text-buttonTextPrimary">{{ t('submit') }}</button>
        </form>
    </article>
</template>
