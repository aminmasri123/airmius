<script setup>
import { Head, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import RoleAssignmentManager from '@/Components/Auth/RoleAssignmentManager.vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDraftLeave } from '@/composables/useDraftLeave'
import { confirmDialog } from '@/services/dialogService'

const props = defineProps({
    canCreatePermission: Boolean,
    roles: {
        type: Array,
        default: () => [],
    },
    permissionGroups: {
        type: Array,
        default: () => [],
    },
})

const { t, locale } = useI18n()

const selectedRoleId = ref(props.roles[0]?.id || null)
const notice = ref(null)

const setNotice = (type, message) => {
    notice.value = { type, message }
}

const selectedRole = computed(() => {
    return props.roles.find((role) => role.id === selectedRoleId.value) || props.roles[0] || null
})

const canEdit = computed(() => selectedRole.value?.can_edit === true)
const selectableNames = group => group.items.filter(item => item.selectable).map(item => item.name)
const allPermissionNames = computed(() => new Set(props.permissionGroups.flatMap(selectableNames)))

const roleForm = useForm({
    description: selectedRole.value?.description || '',
    permissions: selectedRole.value?.permissions?.map((permission) => permission.name) || [],
})

const createRoleForm = useForm({
    name: '',
    description: '',
    permissions: [],
})

const createPermissionForm = useForm({
    name: '',
    description: '',
})

const dirty = () => {
    const role = selectedRole.value
    if (!role || !canEdit.value) return false
    const names = new Set(roleForm.permissions)
    return roleForm.description !== (role.description || '') ||
        names.size !== role.permissions.length || role.permissions.some(item => !names.has(item.name))
}
const confirmLeave = useDraftLeave(dirty, locale)
const selectRole = id => {
    if (roleForm.processing || selectedRole.value?.id === id || !confirmLeave()) return
    selectedRoleId.value = id
    notice.value = null
}
const loadRole = () => {
    const role = selectedRole.value
    roleForm.clearErrors()
    roleForm.description = role?.description || ''
    roleForm.permissions = role?.permissions?.map((permission) => permission.name) || []
}

// Refreshing user counts after an assignment must not discard a pending role edit.
watch(() => [selectedRole.value?.id, canEdit.value], ([id, edit], [previous, couldEdit]) => {
    if (id !== previous || edit !== couldEdit) loadRole()
})

const saveRole = () => {
    if (!canEdit.value || roleForm.processing) return

    roleForm.put(route('roles.update', selectedRole.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            loadRole()
            setNotice('success', t('common.saved'))
        },
        onError: () => setNotice('error', t('roles.failed')),
    })
}

const createRole = () => {
    createRoleForm.post(route('roles.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createRoleForm.reset()
            setNotice('success', t('roles.created'))
        },
        onError: () => setNotice('error', t('roles.creation_failed')),
    })
}

const createPermission = () => {
    createPermissionForm.post(route('permissions.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createPermissionForm.reset()
            setNotice('success', t('roles.permission_created'))
        },
        onError: () => setNotice('error', t('roles.permission_failed')),
    })
}

const deleteRole = async () => {
    if (!selectedRole.value?.can_delete || roleForm.processing) return

    const confirmed = await confirmDialog({
        title: t('roles.delete_role'),
        message: t('roles.confirm_delete', { role: selectedRole.value.name }),
        confirmLabel: t('actions.delete'),
        danger: true,
    })

    if (!confirmed) return

    router.delete(route('roles.destroy', selectedRole.value.id), {
        preserveScroll: true,
        onSuccess: () => setNotice('success', t('roles.deleted')),
        onError: () => setNotice('error', t('roles.delete_failed')),
    })
}

const toggleGroup = (group) => {
    if (!canEdit.value || roleForm.processing) return
    const names = selectableNames(group)
    const hasAll = names.every((name) => roleForm.permissions.includes(name))

    if (hasAll) {
        roleForm.permissions = roleForm.permissions.filter((name) => !names.includes(name))
        return
    }

    roleForm.permissions = [...new Set([...roleForm.permissions, ...names])]
}

const selectAll = () => {
    roleForm.permissions = [...allPermissionNames.value]
}

const clearAll = () => {
    roleForm.permissions = []
}

const isPermissionSelected = (permissionName) => {
    return roleForm.permissions.includes(permissionName)
}

const togglePermission = (permissionName) => {
    if (!canEdit.value || roleForm.processing || !allPermissionNames.value.has(permissionName)) return
    if (isPermissionSelected(permissionName)) {
        roleForm.permissions = roleForm.permissions.filter((name) => name !== permissionName)
        return
    }

    roleForm.permissions = [...roleForm.permissions, permissionName]
}

const selectedCountForGroup = (group) => {
    return group.items.filter((permission) => isPermissionSelected(permission.name)).length
}
</script>

<template>
    <AppLayout>
        <Head :title="$t('roles.title')" />

        <div class="min-w-0 space-y-6 [overflow-wrap:anywhere]">
            <div>
                <h1 class="text-2xl font-semibold text-primary">{{ $t('roles.title') }}</h1>
                <p class="mt-2 text-sm text-secondary">
                    {{ $t('roles.subtitle') }}
                </p>
            </div>

            <div
                v-if="notice" role="status"
                class="rounded-lg border px-4 py-3 text-sm"
                :class="notice.type === 'success'
                    ? 'border-success/30 bg-success/10 text-readable-emerald'
                    : 'border-error/30 bg-error/10 text-readable-red'"
            >
                {{ notice.message }}
            </div>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-[320px_minmax(0,1fr)]">
                <section class="rounded-lg border border-border bg-card">
                    <div class="border-b border-border px-4 py-3">
                        <h2 class="text-sm font-semibold text-primary">{{ $t('roles.roles') }}</h2>
                    </div>

                    <div>
                        <button
                            v-for="role in roles"
                            :key="role.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-3 border-b border-border px-4 py-3 text-left transition hover:bg-muted"
                            :class="selectedRole?.id === role.id ? 'border-l-4 border-l-buttonPrimary bg-inputBg' : ''"
                            :aria-pressed="selectedRole?.id === role.id"
                            :disabled="roleForm.processing"
                            @click="selectRole(role.id)"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-primary">{{ role.name }}</span>
                                <span class="block truncate text-xs text-secondary">{{ role.description || $t('common.no_description') }}</span>
                            </span>
                            <span
                                class="shrink-0 rounded border px-2 py-1 text-xs"
                                :class="selectedRole?.id === role.id ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-secondary'"
                            >
                                {{ role.permissions.length }}
                            </span>
                        </button>
                    </div>
                </section>

                <section v-if="selectedRole" class="rounded-lg border border-border bg-card">
                    <div class="flex flex-col gap-3 border-b border-border px-4 py-4 md:flex-row md:items-start md:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ selectedRole.name }}</h2>
                            <p class="text-sm text-secondary">
                                {{ $t('roles.summary', { users: selectedRole.users_count, permissions: roleForm.permissions.length }) }}
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <span v-if="!canEdit" class="rounded bg-muted px-3 py-2 text-sm text-secondary">{{ $t('roles.read_only') }}</span>
                            <button type="button" class="rounded border border-border px-3 py-2 text-sm text-primary hover:bg-muted" v-if="canEdit" :disabled="roleForm.processing" @click="selectAll">
                                {{ $t('common.all') }}
                            </button>
                            <button type="button" class="rounded border border-border px-3 py-2 text-sm text-primary hover:bg-muted" v-if="canEdit" :disabled="roleForm.processing" @click="clearAll">
                                {{ $t('common.none') }}
                            </button>
                            <button
                                type="button"
                                class="rounded bg-buttonPrimary px-4 py-2 text-sm text-buttonTextPrimary hover:bg-primary/80 disabled:opacity-50"
                                :disabled="roleForm.processing"
                                v-if="canEdit"
                                @click="saveRole"
                            >
                                {{ $t('actions.save') }}
                            </button>
                            <button
                                v-if="selectedRole.can_delete"
                                :disabled="roleForm.processing"
                                type="button"
                                class="rounded bg-error px-4 py-2 text-sm text-white hover:bg-error/80"
                                @click="deleteRole"
                            >
                                {{ $t('actions.delete') }}
                            </button>
                        </div>
                    </div>

                    <div class="space-y-5 p-4">
                        <RoleAssignmentManager v-if="selectedRole.can_assign" :key="selectedRole.id" :role-name="selectedRole.name" @saved="router.reload({ only: ['roles'], preserveScroll: true })" />
                        <div>
                            <label for="role-description" class="block text-sm font-medium text-primary">{{ $t('common.description') }}</label>
                            <input
                                id="role-description"
                                v-model="roleForm.description"
                                maxlength="255"
                                :readonly="!canEdit || roleForm.processing"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-borderHover focus:ring-borderHover"
                            >
                            <div v-if="roleForm.errors.description" class="mt-1 text-sm text-readable-red">{{ roleForm.errors.description }}</div>
                        </div>

                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="text-sm font-semibold text-primary">{{ $t('roles.selected_permissions') }}</h3>
                                <span class="rounded bg-card px-2 py-1 text-xs text-secondary">{{ roleForm.permissions.length }}</span>
                            </div>

                            <div v-if="roleForm.permissions.length" class="mt-3 flex max-h-32 flex-wrap gap-2 overflow-y-auto custom-scrollbar">
                                <button
                                    v-for="permissionName in roleForm.permissions"
                                    :key="permissionName"
                                    type="button"
                                    class="inline-flex max-w-full items-center gap-2 rounded-full border border-buttonPrimary bg-buttonPrimary px-3 py-1 text-xs font-semibold text-buttonTextPrimary"
                                    @click="togglePermission(permissionName)"
                                    :disabled="!canEdit || roleForm.processing"
                                    :title="canEdit ? $t('roles.remove', { name: permissionName }) : permissionName"
                                >
                                    <span>{{ permissionName }}</span>
                                    <i v-if="canEdit" class="las la-times"></i>
                                </button>
                            </div>
                            <p v-else class="mt-2 text-sm text-secondary">
                                {{ $t('roles.no_permissions_selected') }}
                            </p>
                        </div>

                        <div class="space-y-4">
                            <div
                                v-for="group in permissionGroups"
                                :key="group.group"
                                class="rounded-lg border border-border"
                            >
                                <div class="flex items-center justify-between border-b border-border px-3 py-2">
                                    <div>
                                        <h3 class="text-sm font-semibold uppercase text-primary">{{ group.group }}</h3>
                                        <p class="text-xs text-secondary">
                                            {{ $t('roles.group_selected', { selected: selectedCountForGroup(group), total: group.items.length }) }}
                                        </p>
                                    </div>
                                    <button type="button" class="rounded border border-border px-3 py-1 text-xs text-secondary hover:bg-muted hover:text-primary" v-if="canEdit && selectableNames(group).length" :disabled="roleForm.processing" @click="toggleGroup(group)">
                                        {{ $t('actions.toggle') }}
                                    </button>
                                </div>

                                <div class="grid gap-2 p-3 md:grid-cols-2 xl:grid-cols-3">
                                    <button
                                        v-for="permission in group.items"
                                        :key="permission.id"
                                        type="button"
                                        class="flex min-h-16 items-start disabled:cursor-default gap-3 rounded border px-3 py-3 text-left text-sm transition"
                                        :class="isPermissionSelected(permission.name)
                                            ? 'border-buttonPrimary bg-buttonPrimary/10 text-primary shadow-sm'
                                            : 'border-border bg-card text-primary hover:border-borderHover hover:bg-inputBg'"
                                        :aria-pressed="isPermissionSelected(permission.name)"
                                        :disabled="!canEdit || !permission.selectable || roleForm.processing"
                                        @click="togglePermission(permission.name)"
                                    >
                                        <span
                                            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border text-xs"
                                            :class="isPermissionSelected(permission.name)
                                                ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                                                : 'border-border bg-inputBg text-transparent'"
                                        >
                                            <i class="las la-check"></i>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block break-words font-medium">{{ permission.name }}</span>
                                            <span v-if="canEdit && !permission.selectable" class="text-xs text-secondary">{{ $t('roles.read_only') }}</span>
                                            <span v-if="permission.description" class="block text-xs text-secondary">
                                                {{ permission.description }}
                                            </span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                            <div v-if="roleForm.errors.permissions" class="text-sm text-readable-red">{{ roleForm.errors.permissions }}</div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-lg border border-border bg-card p-4">
                    <h2 class="text-sm font-semibold text-primary">{{ $t('roles.new_role') }}</h2>
                    <form class="mt-4 space-y-3" @submit.prevent="createRole">
                        <input
                            v-model="createRoleForm.name"
                            maxlength="255"
                            :aria-label="$t('roles.new_role')"
                            type="text"
                            placeholder="z.B. sport_director"
                            class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-borderHover focus:ring-borderHover"
                        >
                        <div v-if="createRoleForm.errors.name" class="text-sm text-readable-red">{{ createRoleForm.errors.name }}</div>

                        <input
                            v-model="createRoleForm.description"
                            maxlength="255"
                            :aria-label="$t('common.description')"
                            type="text"
                            :placeholder="$t('common.description')"
                            class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-borderHover focus:ring-borderHover"
                        >
                        <div v-if="createRoleForm.errors.description" class="text-sm text-readable-red">{{ createRoleForm.errors.description }}</div>

                        <button type="submit" class="rounded bg-buttonPrimary px-4 py-2 text-sm text-buttonTextPrimary hover:bg-primary/80 disabled:opacity-50" :disabled="createRoleForm.processing">
                            {{ $t('roles.create_role') }}
                        </button>
                    </form>
                </section>

                <section v-if="canCreatePermission" class="rounded-lg border border-border bg-card p-4">
                    <h2 class="text-sm font-semibold text-primary">{{ $t('roles.new_permission') }}</h2>
                    <form class="mt-4 space-y-3" @submit.prevent="createPermission">
                        <input
                            v-model="createPermissionForm.name"
                            maxlength="255"
                            :aria-label="$t('roles.new_permission')"
                            type="text"
                            placeholder="z.B. reports.view"
                            class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-borderHover focus:ring-borderHover"
                        >
                        <div v-if="createPermissionForm.errors.name" class="text-sm text-readable-red">{{ createPermissionForm.errors.name }}</div>

                        <input
                            v-model="createPermissionForm.description"
                            maxlength="255"
                            :aria-label="$t('common.description')"
                            type="text"
                            :placeholder="$t('common.description')"
                            class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-borderHover focus:ring-borderHover"
                        >
                        <div v-if="createPermissionForm.errors.description" class="text-sm text-readable-red">{{ createPermissionForm.errors.description }}</div>

                        <button type="submit" class="rounded bg-buttonPrimary px-4 py-2 text-sm text-buttonTextPrimary hover:bg-primary/80 disabled:opacity-50" :disabled="createPermissionForm.processing">
                            {{ $t('roles.create_permission') }}
                        </button>
                    </form>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

