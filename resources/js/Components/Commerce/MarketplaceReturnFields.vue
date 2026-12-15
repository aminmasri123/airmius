<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import copy from './marketplaceCheckoutCopy.json'

const props = defineProps({ items: { type: Array, required: true } })
const itemId = defineModel('itemId')
const quantity = defineModel('quantity')
const { locale } = useI18n()
const labels = computed(() => copy[locale.value.split('-')[0]] || copy.de)
const selected = computed(() => props.items.find(i => i.id === itemId.value))
</script>

<template>
    <div class="mt-3 grid gap-3 text-start text-sm text-primary">
        <label>{{ labels.item }}
            <select v-model="itemId" required :aria-label="labels.item" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" @change="quantity = 1">
                <option disabled value="">{{ labels.choose }}</option>
                <option v-for="item in items" :key="item.id" :value="item.id">{{ item.title }}</option>
            </select>
        </label>
        <label>{{ labels.quantity }}
            <input v-model.number="quantity" type="number" min="1" :max="selected?.quantity" step="1" required
                :disabled="!selected" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
        </label>
    </div>
</template>
