<script setup>
import { useI18n } from 'vue-i18n'
import { postCount } from './postCount.mjs'

const { locale } = useI18n()
defineProps({
    post: { type: Object, required: true },
})

const emit = defineEmits(['focus-comments', 'toggle-helpful', 'toggle-like'])
</script>

<template>
    <div class="flex flex-col gap-1 border-y border-border px-4 py-2 text-xs text-secondary sm:flex-row sm:items-center sm:justify-between sm:text-sm">
        <span>{{ postCount(locale, 'likes', post.likes_count) }}</span>
        <span>{{ postCount(locale, 'helpful', post.helpfuls_count) }} · {{ postCount(locale, 'comments', post.comments_count) }}</span>
    </div>

    <div class="grid grid-cols-3 border-b border-border text-xs sm:text-sm">
        <button
            type="button"
            class="flex flex-col items-center justify-center gap-1 px-2 py-3 font-medium hover:bg-muted sm:flex-row sm:gap-2 sm:px-4"
            :class="post.liked_by_me ? 'text-readable-red' : 'text-primary'"
            :aria-pressed="Boolean(post.liked_by_me)"
            @click="emit('toggle-like')"
        >
            <i aria-hidden="true" :class="post.liked_by_me ? 'las la-heart' : 'lar la-heart'"></i>
            Like
        </button>

        <button
            type="button"
            class="flex flex-col items-center justify-center gap-1 px-2 py-3 font-medium hover:bg-muted sm:flex-row sm:gap-2 sm:px-4"
            :class="post.helpful_by_me ? 'bg-muted text-readable-emerald ring-2 ring-inset ring-current' : 'text-primary'"
            :aria-pressed="Boolean(post.helpful_by_me)"
            @click="emit('toggle-helpful')"
        >
            <i aria-hidden="true" :class="post.helpful_by_me ? 'las la-check-double' : 'lar la-check-circle'"></i>
            Hilfreich
        </button>

        <button
            type="button"
            class="flex flex-col items-center justify-center gap-1 px-2 py-3 font-medium text-primary hover:bg-muted sm:flex-row sm:gap-2 sm:px-4"
            @click="emit('focus-comments')"
        >
            <i aria-hidden="true" class="lar la-comment"></i>
            Kommentar
        </button>
    </div>
</template>

