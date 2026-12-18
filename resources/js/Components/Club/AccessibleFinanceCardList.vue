<script setup>
import { computed } from 'vue';
import { maskIban } from '@/utils/financePrivacy';

const props = defineProps({
    items: {
        type: Array,
        default: () => [],
    },
    locale: {
        type: String,
        default: 'de-DE',
    },
    currency: {
        type: String,
        default: 'EUR',
    },
    maskSensitiveIban: {
        type: Boolean,
        default: true,
    },
    emptyLabel: {
        type: String,
        default: 'Keine Einträge vorhanden.',
    },
});

const emit = defineEmits(['select']);

const formattedItems = computed(() =>
    props.items.map((item) => ({
        ...item,
        formattedAmount: formatCurrency(item.amount_cents ?? 0, props.locale, props.currency),
        formattedRemaining:
            typeof item.remaining_cents === 'number'
                ? formatCurrency(item.remaining_cents, props.locale, props.currency)
                : null,
        formattedDate: formatNumericDate(item.due_date ?? item.date ?? null),
        displayIban: item.iban
            ? props.maskSensitiveIban
                ? maskIban(item.iban)
                : item.iban
            : null,
    }))
);

function formatCurrency(cents, locale, currency) {
    try {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency,
        }).format((Number(cents) || 0) / 100);
    } catch {
        return `${((Number(cents) || 0) / 100).toFixed(2)} ${currency}`;
    }
}

function formatNumericDate(value) {
    if (!value) {
        return '';
    }
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return String(value);
    }
    const dd = String(parsed.getDate()).padStart(2, '0');
    const mm = String(parsed.getMonth() + 1).padStart(2, '0');
    const yyyy = parsed.getFullYear();
    return `${dd}.${mm}.${yyyy}`;
}
</script>

<template>
    <div dir="auto" class="space-y-3" role="list" :aria-label="'Finanz- und Mitgliederliste'">
        <p v-if="formattedItems.length === 0" class="text-sm text-gray-500 py-4 text-center">
            {{ emptyLabel }}
        </p>

        <article
            v-for="item in formattedItems"
            :key="item.id ?? item.invoice_number"
            role="listitem"
            tabindex="0"
            class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            @click="emit('select', item)"
            @keydown.enter.prevent="emit('select', item)"
            @keydown.space.prevent="emit('select', item)"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100 break-words">
                        {{ item.title || item.member_name || item.invoice_number }}
                    </h3>
                    <p v-if="item.subtitle" class="text-sm text-gray-600 dark:text-gray-400 break-words">
                        {{ item.subtitle }}
                    </p>
                </div>

                <span
                    v-if="item.status_label"
                    class="inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200"
                    :aria-label="`Status: ${item.status_label}`"
                >
                    {{ item.status_label }}
                </span>
            </div>

            <div class="mt-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 text-sm">
                <div class="font-semibold text-gray-900 dark:text-gray-100">
                    <span>{{ item.formattedAmount }}</span>
                    <span
                        v-if="item.formattedRemaining && item.remaining_cents > 0"
                        class="ms-2 text-xs font-normal text-amber-700 dark:text-amber-300"
                    >
                        (Offen: {{ item.formattedRemaining }})
                    </span>
                </div>

                <span v-if="item.formattedDate" class="text-xs text-gray-500 dark:text-gray-400">
                    {{ item.formattedDate }}
                </span>
            </div>

            <p v-if="item.displayIban" class="mt-2 font-mono text-xs text-gray-500 dark:text-gray-400 break-all">
                IBAN: {{ item.displayIban }}
            </p>
        </article>
    </div>
</template>
