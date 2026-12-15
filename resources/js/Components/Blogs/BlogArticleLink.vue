<script setup>
import { Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ slug: { type: String, required: true } })
const { t, locale } = useI18n()
const href = computed(() => {
    const language = String(locale.value).slice(0, 2)
    return route('guest.blog.show', {
        blogPost: props.slug,
        locale: ['en', 'fr', 'ar'].includes(language) ? language : undefined,
    })
})

const error = ref('')
const loading = ref(false)
let unsubscribe = []

const finish = () => {
    unsubscribe.forEach(stop => stop())
    unsubscribe = []
    loading.value = false
}

const start = visit => {
    finish()
    loading.value = true
    error.value = ''
    // Inertia 2 emits transport failures globally, even for a single Link.
    const handle = (event, response) => {
        if (event.defaultPrevented || response?.config?.url !== visit.url.href) return
        event.preventDefault()
        error.value = response.status === 404 ? 'global_feedback.not_found' : 'global_feedback.unexpected'
    }
    unsubscribe = [
        router.on('exception', event => handle(event, event.detail.exception)),
        router.on('invalid', event => handle(event, event.detail.response)),
    ]
}

onBeforeUnmount(finish)
</script>

<template>
    <Link :href="href" :aria-busy="loading" v-bind="$attrs" @start="start" @finish="finish">
        {{ t('Lesen') }}
    </Link>
    <p v-if="error" role="alert" class="mt-2 text-sm text-readable-red">{{ t(error) }}</p>
</template>
