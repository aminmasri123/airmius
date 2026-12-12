<template>
    <button
        type="button"
        :aria-label="$t('Zurück')"
        class="absolute start-4 top-4 z-10 inline-flex h-11 w-11 items-center justify-center rounded-full text-sm text-primary focus-visible:ring-2 focus-visible:ring-buttonPrimary md:start-24 md:top-16"
        @click="goBack"
    >
        <i class="las la-chevron-circle-left la-lg rtl:rotate-180" aria-hidden="true"></i>
    </button>

        <div class="relative min-h-screen flex flex-col sm:justify-center items-center px-4 pt-6 sm:pt-0 bg-bg text-primary">

            <div>
                <slot name="logo" />
            </div>

            <div class="surface-card w-full sm:max-w-md mt-6 px-6 py-5 overflow-visible">
                <slot />
            </div>
        </div>

</template>

<script setup>
const goBack = () => {
    window.history.back()
}

</script>
