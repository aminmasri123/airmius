<script setup>
import { Link } from '@inertiajs/vue3'
import { useAirmiusShellNavigation } from '@/composables/useAirmiusShellNavigation'

const { footerNavigationItems } = useAirmiusShellNavigation()
</script>

<template>
    <nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 px-2 pb-[calc(0.35rem+env(safe-area-inset-bottom))] pt-1.5 shadow-[0_-12px_28px_rgba(0,0,0,0.14)] backdrop-blur-xl md:hidden"
        :aria-label="$t('shell.mobile_navigation_label')"
    >
        <div
            class="mx-auto grid max-w-lg gap-1"
            :style="{ gridTemplateColumns: `repeat(${footerNavigationItems.length}, minmax(0, 1fr))` }"
        >
            <Link
                v-for="destination in footerNavigationItems"
                :key="destination.key"
                :href="destination.href"
                :aria-current="destination.active ? 'page' : undefined"
                class="relative flex min-w-0 flex-col items-center gap-1 rounded-xl px-1 py-2 text-[10px] font-bold transition"
                :class="destination.active ? 'bg-muted text-primary' : 'text-secondary hover:bg-muted hover:text-primary'"
            >
                <span v-if="destination.active" class="absolute inset-x-4 -top-1 h-0.5 rounded-full bg-buttonPrimary"></span>
                <i aria-hidden="true" :class="[destination.icon, 'text-xl']"></i>
                <span class="w-full truncate text-center leading-none">{{ $t(destination.label) }}</span>
            </Link>
        </div>
    </nav>
</template>
