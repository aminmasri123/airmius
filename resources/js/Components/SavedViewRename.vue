<script setup>
import { nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ view: { type: Object, required: true }, disabled: Boolean })
const emit = defineEmits(['renamed'])
const { t } = useI18n()
const editing = ref(false)
const pending = ref(false)
const draft = ref('')
const error = ref('')
const trigger = ref(null)
const field = ref(null)

async function start() {
    draft.value = props.view.name
    error.value = ''
    editing.value = true
    await nextTick()
    field.value?.select()
}

async function close() {
    if (pending.value) return
    editing.value = false
    await nextTick()
    trigger.value?.focus()
}

async function save() {
    const name = draft.value.trim()
    if (props.disabled || pending.value || !name) return
    if (name === props.view.name) return close()
    pending.value = true
    error.value = ''
    try {
        const { data } = await window.axios.put(route('auth.saved-views.update', props.view.id), { name })
        emit('renamed', data.data)
    } catch (request) {
        error.value = request.response?.data?.errors?.name?.[0] || t('search.saved_views_error')
    } finally {
        pending.value = false
    }
    if (!error.value) await close()
}
</script>

<template>
    <button v-if="!editing" ref="trigger" type="button" class="inline-flex min-h-9 min-w-9 shrink-0 items-center justify-center rounded-lg text-secondary hover:bg-muted hover:text-primary"
        :disabled="disabled" :aria-label="t('search.rename_saved_view', { name: view.name })"
        :title="t('search.rename_saved_view', { name: view.name })" @click="start">
        <i class="las la-pen text-base" aria-hidden="true"></i>
    </button>
    <div v-else class="flex min-w-0 max-w-full flex-wrap items-center gap-2 text-sm" @keydown.esc.stop.prevent="close">
        <input ref="field" v-model="draft" maxlength="80" :disabled="pending" :aria-label="t('search.saved_view_name')"
            class="min-h-10 w-44 min-w-0 max-w-full rounded-lg border border-border bg-inputBg px-3 text-primary"
            @keydown.enter.stop.prevent="save">
        <button type="button" class="min-h-10 rounded-lg bg-buttonPrimary px-3 font-semibold text-buttonTextPrimary disabled:opacity-50"
            :disabled="pending || disabled || !draft.trim()" @click="save">{{ t('search.save') }}</button>
        <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-primary" :disabled="pending" @click="close">{{ t('search.cancel_rename') }}</button>
        <p v-if="error" class="w-full text-xs text-readable-red" role="alert">{{ error }}</p>
    </div>
</template>
