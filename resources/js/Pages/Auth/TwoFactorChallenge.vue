<script setup>
import { normalizeSecurityCode } from '@/services/securityCode.js'
import { nextTick, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineProps({
    emailOtpAvailable: {
        type: Boolean,
        default: false,
    },
});

const method = ref('authenticator');
const emailSending = ref(false);
const emailSent = ref(false);
const emailError = ref('');

const form = useForm({
    code: '',
    recovery_code: '',
    email_code: '',
});

const recoveryCodeInput = ref(null);
const codeInput = ref(null);
const emailCodeInput = ref(null);

const selectMethod = async (selectedMethod) => {
    if (form.processing || emailSending.value || method.value === selectedMethod) return;
    method.value = selectedMethod;
    form.clearErrors();
    form.code = '';
    form.recovery_code = '';
    form.email_code = '';

    await nextTick();

    if (method.value === 'recovery') {
        recoveryCodeInput.value.focus();
    } else if (method.value === 'email') {
        emailCodeInput.value.focus();
    } else {
        codeInput.value.focus();
    }
};

const sendEmailCode = async () => {
    if (form.processing || emailSending.value || method.value !== 'email') return;
    emailSending.value = true;
    emailError.value = '';
    emailSent.value = false;

    try {
        await window.axios.post(route('two-factor.email.send'));
        form.email_code = '';
        form.clearErrors('email_code');
        emailSent.value = true;
    } catch (error) {
        emailError.value = error.response?.data?.errors?.email?.[0]
            || error.response?.data?.message
            || 'Der E-Mail-Code konnte nicht gesendet werden.';
    } finally {
        emailSending.value = false;
        if (emailSent.value) {
            await nextTick();
            emailCodeInput.value?.focus();
        }
    }
};

const submit = () => {
    if (form.processing || emailSending.value) return;
    form.code = normalizeSecurityCode(form.code);
    form.email_code = normalizeSecurityCode(form.email_code);
    form.post(method.value === 'email'
        ? route('two-factor.email.login')
        : route('two-factor.login'));
};
</script>

<template>
    <Head :title="$t('Zwei-Faktor-Bestätigung')" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <div class="mb-4 text-sm text-gray-600">
            <template v-if="method === 'authenticator'">
                {{ $t('Bitte bestätige den Zugriff auf dein Konto, indem du den Code aus deiner Authenticator-App eingibst.') }}
            </template>
            <template v-else-if="method === 'email'">
                {{ $t('Lass dir einen einmaligen Sicherheitscode an deine verifizierte E-Mail-Adresse senden.') }}
            </template>
            <template v-else>
                {{ $t('Bitte bestätige den Zugriff auf dein Konto, indem du einen deiner Wiederherstellungscodes eingibst.') }}
            </template>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <button type="button" :disabled="form.processing || emailSending" class="rounded-md border px-3 py-2 text-sm" :class="{ 'border-indigo-500 bg-indigo-50': method === 'authenticator' }" @click="selectMethod('authenticator')">
                {{ $t('Authenticator-Code') }}
            </button>
            <button v-if="emailOtpAvailable" type="button" :disabled="form.processing || emailSending" class="rounded-md border px-3 py-2 text-sm" :class="{ 'border-indigo-500 bg-indigo-50': method === 'email' }" @click="selectMethod('email')">
                {{ $t('E-Mail-Code') }}
            </button>
            <button type="button" :disabled="form.processing || emailSending" class="rounded-md border px-3 py-2 text-sm" :class="{ 'border-indigo-500 bg-indigo-50': method === 'recovery' }" @click="selectMethod('recovery')">
                {{ $t('Recovery Code') }}
            </button>
        </div>

        <form @submit.prevent="submit">
            <div v-if="method === 'authenticator'">
                <InputLabel for="code" :value="$t('Code')" />
                <TextInput
                    id="code"
                    ref="codeInput"
                    v-model="form.code"
                    type="text"
                    dir="ltr" inputmode="numeric"
                    class="mt-1 block w-full"
                    autofocus
                    autocomplete="one-time-code"
                />
                <InputError class="mt-2" :message="form.errors.code" />
            </div>

            <div v-else-if="method === 'email'">
                <button
                    type="button"
                    class="mb-4 rounded-md border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-50 disabled:opacity-50"
                    :disabled="emailSending || form.processing"
                    @click="sendEmailCode"
                >
                    {{ $t(emailSent ? 'Neuen E-Mail-Code senden' : 'Code per E-Mail senden') }}
                </button>
                <p v-if="emailSent" role="status" class="mb-3 text-sm text-readable-green">
                    {{ $t('Der Code wurde gesendet und ist 10 Minuten gültig.') }}
                </p>
                <p v-if="emailError" role="alert" class="mb-3 text-sm text-readable-red">{{ emailError }}</p>
                <InputLabel for="email_code" :value="$t('E-Mail-Code')" />
                <TextInput
                    id="email_code"
                    ref="emailCodeInput"
                    :disabled="emailSending || form.processing"
                    v-model="form.email_code"
                    type="text"
                    dir="ltr" inputmode="numeric"
                    class="mt-1 block w-full"
                    autocomplete="one-time-code"
                />
                <InputError class="mt-2" :message="form.errors.email_code" />
            </div>

            <div v-else>
                <InputLabel for="recovery_code" :value="$t('Recovery Code')" />
                <TextInput
                    id="recovery_code"
                    ref="recoveryCodeInput"
                    v-model="form.recovery_code"
                    type="text"
                    class="mt-1 block w-full"
                    autocomplete="one-time-code"
                />
                <InputError class="mt-2" :message="form.errors.recovery_code" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing || emailSending">
                    {{ $t('Log in') }}
                </PrimaryButton>
            </div>
        </form>
    </AuthenticationCard>
</template>
