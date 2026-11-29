<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const tx = (value, params = {}) => t(value, params)

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    profile_visibility: 'public',
    generate_password: true,
    send_credentials: true,
})

const submit = () => {
    form.post(route('members.store'))
}
</script>

<template>
    <AppLayout>
        <Head :title="tx('Neuen Nutzer erstellen')" />

        <div class="space-y-6">
            <div class="mb-6">
                <h1 class="text-2xl font-semibold text-primary">{{ tx('Neuen Nutzer erstellen') }}</h1>
                <p class="mt-2 text-sm text-secondary">{{ tx('Erstelle einen neuen Nutzer für die Plattform.') }}</p>
            </div>

            <div class="surface-card max-w-lg p-5">
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-primary">{{ tx('Name') }}</label>
                        <input
                            v-model="form.name"
                            type="text"
                            class="mt-1 block w-full px-3 py-2 border border-border rounded-lg bg-inputBg text-primary focus:outline-none focus:ring-borderHover focus:border-borderHover"
                            required
                        />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-readable-red">{{ form.errors.name }}</div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary">{{ tx('E-Mail') }}</label>
                        <input
                            v-model="form.email"
                            type="email"
                            class="mt-1 block w-full px-3 py-2 border border-border rounded-lg bg-inputBg text-primary focus:outline-none focus:ring-borderHover focus:border-borderHover"
                            required
                        />
                        <div v-if="form.errors.email" class="mt-1 text-sm text-readable-red">{{ form.errors.email }}</div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary">{{ tx('Passwort') }}</label>
                        <input
                            v-model="form.password"
                            type="password"
                            :disabled="form.generate_password"
                            class="mt-1 block w-full px-3 py-2 border border-border rounded-lg bg-inputBg text-primary focus:outline-none focus:ring-borderHover focus:border-borderHover"
                            :required="!form.generate_password"
                        />
                        <div v-if="form.errors.password" class="mt-1 text-sm text-readable-red">{{ form.errors.password }}</div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary">{{ tx('Passwort bestätigen') }}</label>
                        <input
                            v-model="form.password_confirmation"
                            type="password"
                            :disabled="form.generate_password"
                            class="mt-1 block w-full px-3 py-2 border border-border rounded-lg bg-inputBg text-primary focus:outline-none focus:ring-borderHover focus:border-borderHover"
                            :required="!form.generate_password"
                        />
                        <div v-if="form.generate_password" class="mt-1 text-sm text-secondary">
                            {{ tx('Das Kennwort wird automatisch generiert.') }}
                        </div>
                    </div>

                    <div class="space-y-3 rounded-lg border border-border bg-inputBg/40 p-4">
                        <label class="flex items-start gap-3">
                            <input v-model="form.generate_password" type="checkbox" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-primary">{{ tx('Kennwort automatisch generieren') }}</span>
                                <span class="block text-sm text-secondary">{{ tx('Erstellt ein sicheres temporäres Kennwort für den neuen Nutzer.') }}</span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3">
                            <input v-model="form.send_credentials" type="checkbox" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-primary">{{ tx('Zugangsdaten per E-Mail senden') }}</span>
                                <span class="block text-sm text-secondary">{{ tx('Versendet E-Mail-Adresse und temporäres Kennwort direkt an den neuen Nutzer.') }}</span>
                            </span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary">{{ tx('Profil-Sichtbarkeit') }}</label>
                        <select
                            v-model="form.profile_visibility"
                            class="mt-1 block w-full px-3 py-2 border border-border rounded-lg bg-inputBg text-primary focus:outline-none focus:ring-borderHover focus:border-borderHover"
                        >
                            <option value="public">{{ tx('Öffentlich') }}</option>
                            <option value="private">{{ tx('Privat') }}</option>
                            <option value="friends">{{ tx('Nur Freunde') }}</option>
                        </select>
                        <div v-if="form.errors.profile_visibility" class="mt-1 text-sm text-readable-red">{{ form.errors.profile_visibility }}</div>
                    </div>

                    <div class="flex gap-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 bg-buttonPrimary text-buttonTextPrimary rounded-lg hover:bg-buttonPrimaryHover transition"
                        >
                            {{ tx('Erstellen') }}
                        </button>
                        <button
                            type="button"
                            @click="$inertia.visit(route('members.index'))"
                            class="px-4 py-2 bg-card border border-border text-primary rounded-lg hover:border-borderHover transition"
                        >
                            {{ tx('Abbrechen') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
