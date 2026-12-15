<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import messages from '@/i18n/clubKeys.json'
import { confirmDialog } from '@/services/dialogService'

const { t, locale } = useI18n({ useScope: 'local', messages })
const endpoint = '/api/v1/me/club-keys'
const lifetime = new AbortController()
const options = { signal: lifetime.signal }
const clubs = ref([])
const keys = ref([])
const clubId = ref(null)
const name = ref('')
const access = ref('read')
const password = ref('')
const secret = ref('')
const secretField = ref(null)
const copyStatus = ref('')
const busy = ref(false)
const failed = ref(false)
const error = ref('')
const notice = ref('')
const available = computed(() => clubs.value.find(club => club.id === clubId.value)?.access || [])
const clubName = id => clubs.value.find(club => club.id === id)?.name || t('former', { id })
const date = value => new Date(value).toLocaleDateString(locale.value)
const clearSecrets = () => {
    password.value = ''
    secret.value = ''
    copyStatus.value = ''
}

async function load() {
    failed.value = false
    busy.value = true
    try {
        const { data: { data } } = await window.axios.get(endpoint, options)
        clubs.value = data.clubs
        keys.value = data.keys
        if (!available.value.length) clubId.value = data.clubs[0]?.id
        if (!available.value.includes(access.value)) access.value = available.value[0]
    } catch {
        keys.value = []
        clubs.value = []
        failed.value = true
    } finally {
        busy.value = false
    }
}

async function createKey() {
    if (busy.value || !name.value.trim() || !password.value || secret.value) return
    busy.value = true
    error.value = notice.value = ''
    try {
        const { data: { data } } = await window.axios.post(endpoint, {
            name: name.value.trim(), access: access.value, club_id: clubId.value, current_password: password.value,
        }, options)
        if (lifetime.signal.aborted) return
        keys.value.unshift(data.key)
        secret.value = data.secret
        name.value = ''
    } catch (e) {
        if (lifetime.signal.aborted) return
        error.value = t(e.response?.status === 429 ? 'limit' : e.response?.data?.errors?.current_password ? 'invalid' : 'error')
        if (e.response?.status !== 422) await load()
    } finally {
        password.value = ''
        busy.value = false
    }
}

async function revoke(key) {
    if (busy.value) return
    busy.value = true
    try {
        const accepted = await confirmDialog({
            title: t('revoke'), message: t('confirm', { name: key.name }),
            confirmLabel: t('revoke'), cancelLabel: t('cancel'), danger: true,
        })
        if (!accepted || lifetime.signal.aborted) return
        clearSecrets()
        error.value = notice.value = ''
        await window.axios.delete(endpoint + '/' + key.id, options)
        keys.value = keys.value.filter(item => item.id !== key.id)
        notice.value = t('revoked')
    } catch {
        if (lifetime.signal.aborted) return
        error.value = t('error')
        await load()
    } finally {
        busy.value = false
    }
}

async function copy() {
    try {
        await navigator.clipboard.writeText(secret.value)
        copyStatus.value = 'copied'
    } catch {
        secretField.value?.select()
        copyStatus.value = 'manual'
    }
}

onMounted(() => {
    window.addEventListener('pagehide', clearSecrets)
    load()
})
onBeforeUnmount(() => {
    lifetime.abort()
    window.removeEventListener('pagehide', clearSecrets)
    clearSecrets()
})
</script>

<template>
    <section v-if="clubs.length || keys.length || failed || notice || error" aria-labelledby="club-keys-title"
        class="min-w-0 space-y-4 border-t border-border pt-5 text-sm" data-testid="club-keys">
        <h2 id="club-keys-title" class="text-lg font-semibold">{{ t('title') }}</h2>
        <p>{{ t('hint') }}</p>
        <div v-if="failed" role="alert">
            {{ t('failed') }}
            <button type="button" class="btn-secondary" @click="load">{{ t('retry') }}</button>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <div v-if="secret" class="space-y-3 rounded-xl border border-primary p-4">
            <h3 class="font-semibold" role="status">{{ t('save') }}</h3>
            <label class="block">{{ t('once') }}
                <textarea ref="secretField" :value="secret" readonly dir="ltr" spellcheck="false"
                    class="input mt-2 w-full resize-none break-all font-mono" rows="4" />
            </label>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-primary" @click="copy">{{ t('copy') }}</button>
                <button type="button" class="btn-secondary" @click="clearSecrets">{{ t('close') }}</button>
                <span v-if="copyStatus" role="status">{{ t(copyStatus) }}</span>
            </div>
        </div>
        <form v-else-if="clubs.length" class="grid min-w-0 gap-4 md:grid-cols-2" @submit.prevent="createKey">
            <label class="min-w-0">{{ t('club') }}
                <select v-model="clubId" required class="input mt-1 w-full truncate" :disabled="busy"
                    @change="access = available[0]">
                    <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                </select>
            </label>
            <label class="min-w-0">{{ t('access') }}
                <select v-model="access" class="input mt-1 w-full" required :disabled="busy">
                    <option v-for="type in available" :key="type" :value="type">{{ t(type) }}</option>
                </select>
            </label>
            <label class="min-w-0">{{ t('name') }}
                <input v-model="name" class="input mt-1 w-full" required maxlength="60" :disabled="busy" autocomplete="off" />
            </label>
            <label class="min-w-0">{{ t('password') }}
                <input v-model="password" class="input mt-1 w-full" type="password" autocomplete="current-password"
                    required :disabled="busy" />
            </label>
            <button type="submit" class="btn-primary justify-self-start disabled:opacity-60"
                :disabled="busy || !name.trim() || !password || !available.includes(access)">{{ t('create') }}</button>
        </form>
        <ul v-if="keys.length" class="divide-y divide-border">
            <li v-for="key in keys" :key="key.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                <div class="min-w-0 [overflow-wrap:anywhere]">
                    <strong>{{ key.name }}</strong>
                    <p>{{ clubName(key.club_id) }} · {{ t(key.access) }}</p>
                    <p>{{ t(Date.parse(key.expires_at) <= Date.now() ? 'expired' : 'until') }} {{ date(key.expires_at) }}</p>
                </div>
                <button type="button" class="btn-secondary" :disabled="busy" @click="revoke(key)">
                    {{ t('revoke') }}<span class="sr-only"> {{ key.name }}</span>
                </button>
            </li>
        </ul>
    </section>
</template>
