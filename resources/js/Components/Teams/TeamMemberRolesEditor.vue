<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    member: { type: Object, required: true },
    teamRoles: { type: Array, required: true },
    roleLabel: { type: Function, required: true },
    canEdit: { type: Boolean, default: false },
})

const emit = defineEmits(['save'])

const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source

    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]

    return te(source) ? t(source, params) : source
}

const parseMemberRoles = (member) => {
    const raw = member?.pivot?.roles
    if (Array.isArray(raw) && raw.length) {
        return [...new Set(raw.filter((role) => typeof role === 'string' && role.length > 0))]
    }
    if (typeof raw === 'string' && raw.trim().startsWith('[')) {
        try {
            const parsed = JSON.parse(raw)
            if (Array.isArray(parsed) && parsed.length) {
                return [...new Set(parsed.filter((role) => typeof role === 'string' && role.length > 0))]
            }
        } catch {
            // Fall back to primary role below
        }
    }
    return [member?.pivot?.role || 'Player']
}

const activeRoles = computed(() => parseMemberRoles(props.member))
const isOpen = ref(false)
const draftRoles = ref([...activeRoles.value])

watch(activeRoles, (next) => {
    if (!isOpen.value) {
        draftRoles.value = [...next]
    }
})

const hasChanges = computed(() => {
    if (draftRoles.value.length !== activeRoles.value.length) return true
    const current = new Set(activeRoles.value)
    return draftRoles.value.some((role) => !current.has(role))
})

const openEditor = () => {
    draftRoles.value = [...activeRoles.value]
    isOpen.value = true
}

const closeEditor = () => {
    isOpen.value = false
    draftRoles.value = [...activeRoles.value]
}

const toggleRole = (role) => {
    if (draftRoles.value.includes(role)) {
        if (draftRoles.value.length <= 1) return
        draftRoles.value = draftRoles.value.filter((item) => item !== role)
        return
    }
    draftRoles.value = [...draftRoles.value, role]
}

const submitRoles = () => {
    if (!draftRoles.value.length || !hasChanges.value) {
        closeEditor()
        return
    }
    emit('save', [...draftRoles.value])
    isOpen.value = false
}
</script>

<template>
    <div class="flex min-w-0 flex-wrap items-center gap-1.5">
        <span
            v-for="role in activeRoles"
            :key="role"
            class="rounded-full bg-muted px-2 py-0.5 text-xs text-secondary"
        >
            {{ roleLabel(role) }}
        </span>

        <button
            v-if="canEdit && !isOpen"
            type="button"
            class="rounded border border-border bg-card px-2 py-1 text-xs font-semibold text-primary hover:bg-muted"
            :aria-label="`${member.name}: ${tAuto('Rollen bearbeiten')}`"
            aria-expanded="false"
            @click="openEditor"
        >
            {{ tAuto('Rollen') }}
        </button>
    </div>

    <div
        v-if="canEdit && isOpen"
        class="mt-2 w-full rounded-lg border border-border bg-card p-3 shadow-sm"
    >
        <p class="text-xs font-semibold text-primary">
            {{ tAuto('Teamrollen auswählen') }}
        </p>
        <p class="mt-0.5 text-[11px] text-secondary">
            {{ tAuto('Mehrere Rollen gleichzeitig möglich (mindestens eine Rolle bleibt aktiv).') }}
        </p>

        <div class="mt-2 flex flex-wrap gap-1.5">
            <label
                v-for="role in teamRoles"
                :key="role"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs transition"
                :class="draftRoles.includes(role)
                    ? 'border-buttonPrimary bg-buttonPrimary/10 font-semibold text-primary'
                    : 'border-border bg-inputBg text-secondary hover:bg-muted'"
            >
                <input
                    type="checkbox"
                    class="h-3.5 w-3.5 rounded border-border accent-buttonPrimary"
                    :checked="draftRoles.includes(role)"
                    :disabled="draftRoles.includes(role) && draftRoles.length <= 1"
                    @change="toggleRole(role)"
                >
                <span>{{ roleLabel(role) }}</span>
            </label>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button
                type="button"
                class="rounded bg-buttonPrimary px-2.5 py-1 text-xs font-semibold text-buttonTextPrimary disabled:opacity-50"
                :disabled="!hasChanges || !draftRoles.length"
                @click="submitRoles"
            >
                {{ tAuto('Speichern') }}
            </button>
            <button
                type="button"
                class="rounded border border-border px-2.5 py-1 text-xs font-semibold text-secondary hover:bg-muted"
                @click="closeEditor"
            >
                {{ tAuto('Abbrechen') }}
            </button>
        </div>
    </div>
</template>
