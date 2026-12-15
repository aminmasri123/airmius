<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t } = useI18n()
const tx = (value, params = {}) => t(value, params)

defineProps({
    award: Object,
})
</script>

<template>
    <Head :title="award?.badge?.name || tx('Badge')" />

    <section class="surface-card mx-auto max-w-2xl p-4 sm:p-6 [overflow-wrap:anywhere]">
        <Link :href="route('auth.badges.index')" class="mb-3 inline-flex min-h-11 items-center gap-2 font-semibold text-readable-accent">
            <i aria-hidden="true" class="las la-arrow-left rtl:rotate-180"></i>{{ tx('Meine Badges') }}
        </Link>
        <div class="flex flex-col items-start gap-4 sm:flex-row">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded bg-buttonPrimary text-buttonTextPrimary">
                <i aria-hidden="true" :class="[award?.badge?.icon || 'las la-medal', 'text-2xl']"></i>
            </div>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-primary">{{ award?.badge?.name }}</h1>
                <p class="mt-2 text-secondary">{{ award?.badge?.description }}</p>
                <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-secondary">{{ tx('Typ') }}</dt>
                        <dd class="font-semibold text-primary">{{ award?.actor_label || award?.badge?.actor_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-secondary">{{ tx('Grund') }}</dt>
                        <dd class="font-semibold text-primary">{{ award?.reason_label || award?.reason || award?.badge?.trigger }}</dd>
                    </div>
                    <div v-if="award?.meta?.xp !== undefined">
                        <dt class="text-secondary">{{ tx('XP bei Vergabe') }}</dt>
                        <dd class="font-semibold text-primary">{{ award.meta.xp }}</dd>
                    </div>
                    <div v-if="award?.meta?.level !== undefined">
                        <dt class="text-secondary">{{ tx('Level bei Vergabe') }}</dt>
                        <dd class="font-semibold text-primary">{{ award.meta.level }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>
</template>
