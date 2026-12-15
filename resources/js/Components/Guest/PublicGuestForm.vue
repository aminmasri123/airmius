<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    id: { type: Number, required: true },
    kind: { type: String, required: true },
})
const { locale } = useI18n()
const messages = {
    de: {
        club: 'Mitgliedschaft als Gast beantragen', course: 'Kostenlos als Gast einschreiben',
        intro: 'Für eine neue E-Mail-Adresse legen wir nach der Bestätigung ein Konto an. Bestehende Mitglieder melden sich bitte an.',
        first: 'Vorname', last: 'Nachname', email: 'E-Mail-Adresse', gender: 'Geschlecht',
        genders: ['Keine Angabe', 'Weiblich', 'Männlich', 'Divers'],
        send: 'Bestätigungscode anfordern', code: 'Achtstelliger Code aus der E-Mail', valid: 'Der Code gilt 10 Minuten.',
        edit: 'Angaben ändern oder Code neu anfordern', policy: 'Datenschutz', confirm: 'Bestätigen und absenden',
        error: 'Bitte prüfe deine Angaben und versuche es erneut.', invalid: 'Der Code ist ungültig oder abgelaufen.',
        account: 'Für diese Adresse ist eine Anmeldung erforderlich.', limit: 'Zu viele Anfragen. Bitte versuche es später erneut.',
        applied: 'Dein Antrag wartet auf Prüfung.', booked: 'Deine Einschreibung ist bestätigt.',
        status: 'Privater Statuslink', hint: 'Speichere den Link für dich. Mit deiner E-Mail-Adresse kannst du jetzt ein Passwort anfordern.',
        password: 'Passwort einrichten',
    },
    en: {
        club: 'Apply for membership as a guest', course: 'Enrol for free as a guest',
        intro: 'We create an account for a new email address after confirmation. Existing members should sign in.',
        first: 'First name', last: 'Last name', email: 'Email address', gender: 'Gender',
        genders: ['Prefer not to say', 'Female', 'Male', 'Diverse'],
        send: 'Request confirmation code', code: 'Eight-digit code from your email', valid: 'The code is valid for 10 minutes.',
        edit: 'Edit details or request another code', policy: 'Privacy', confirm: 'Confirm and submit',
        error: 'Please check your details and try again.', invalid: 'The code is invalid or has expired.',
        account: 'Please sign in with this address.', limit: 'Too many requests. Please try again later.',
        applied: 'Your application is awaiting review.', booked: 'Your enrolment is confirmed.',
        status: 'Private status link', hint: 'Keep this link private. You can now request a password using your email address.',
        password: 'Set a password',
    },
    fr: {
        club: 'Demander une adhésion en tant qu’invité', course: 'S’inscrire gratuitement en tant qu’invité',
        intro: 'Un compte sera créé pour toute nouvelle adresse après confirmation. Les membres existants doivent se connecter.',
        first: 'Prénom', last: 'Nom', email: 'Adresse e-mail', gender: 'Genre',
        genders: ['Non précisé', 'Femme', 'Homme', 'Autre'],
        send: 'Demander un code de confirmation', code: 'Code à huit chiffres reçu par e-mail', valid: 'Le code est valable 10 minutes.',
        edit: 'Modifier ou demander un nouveau code', policy: 'Confidentialité', confirm: 'Confirmer et envoyer',
        error: 'Vérifiez vos données et réessayez.', invalid: 'Le code est incorrect ou expiré.',
        account: 'Veuillez vous connecter avec cette adresse.', limit: 'Trop de demandes. Réessayez plus tard.',
        applied: 'Votre demande est en attente de vérification.', booked: 'Votre inscription est confirmée.',
        status: 'Lien privé de suivi', hint: 'Conservez ce lien privé. Vous pouvez maintenant demander un mot de passe avec votre adresse e-mail.',
        password: 'Définir un mot de passe',
    },
    ar: {
        club: 'طلب العضوية كضيف', course: 'التسجيل مجانًا كضيف',
        intro: 'ننشئ حسابًا لعنوان البريد الجديد بعد التأكيد. إذا كان لديك حساب، فسجّل الدخول.',
        first: 'الاسم الأول', last: 'اسم العائلة', email: 'البريد الإلكتروني', gender: 'الجنس',
        genders: ['أفضل عدم الإجابة', 'أنثى', 'ذكر', 'آخر'],
        send: 'طلب رمز التأكيد', code: 'رمز من ثمانية أرقام أُرسل إلى بريدك', valid: 'الرمز صالح لمدة 10 دقائق.',
        edit: 'تعديل البيانات أو طلب رمز جديد', policy: 'الخصوصية', confirm: 'تأكيد وإرسال',
        error: 'تحقق من بياناتك وحاول مجددًا.', invalid: 'الرمز غير صحيح أو منتهي الصلاحية.',
        account: 'سجّل الدخول بهذا البريد.', limit: 'طلبات كثيرة. حاول لاحقًا.',
        applied: 'طلبك قيد المراجعة.', booked: 'تم تأكيد تسجيلك.',
        status: 'رابط الحالة الخاص', hint: 'احتفظ بالرابط لنفسك. يمكنك الآن طلب كلمة مرور عبر بريدك الإلكتروني.',
        password: 'إعداد كلمة المرور',
    },
}
const copy = computed(() => messages[locale.value] || messages.en)
const first = ref('')
const last = ref('')
const email = ref('')
const gender = ref('not_specified')
const code = ref('')
const challenge = ref('')
const status = ref('')
const error = ref('')
const busy = ref(false)
const edit = () => {
    code.value = ''
    challenge.value = ''
    error.value = ''
}
const submit = async () => {
    if (busy.value || status.value) return
    busy.value = true
    error.value = ''
    const club = props.kind === 'club'
    const path = club ? '/clubs/' + props.id + '/membership-applications' : '/learning/courses/' + props.id + '/bookings'
    try {
        const response = await window.axios.post('/api/v1/public' + path, {
            name: first.value + ' ' + last.value,
            email: email.value,
            ...(club ? { application_data: { first_name: first.value, last_name: last.value, gender: gender.value } } : {}),
            ...(challenge.value ? { confirmation_code: code.value, challenge: challenge.value } : {}),
        })
        const result = response.data.data
        if (response.status === 202 && result.challenge) {
            challenge.value = result.challenge
            return
        }
        const url = new URL(result.status_url, window.location.origin)
        if (response.status !== 201 || url.origin !== window.location.origin) throw new Error()
        url.searchParams.set('view', 'html')
        url.searchParams.set('locale', locale.value)
        status.value = url.pathname + url.search
        code.value = challenge.value = email.value = first.value = last.value = ''
    } catch (failure) {
        const response = failure.response
        const errors = response?.data?.errors || response?.data?.error?.details?.errors
        error.value = response?.status === 429 ? 'limit' : errors?.email ? 'account'
            : errors?.confirmation_code || errors?.challenge ? 'invalid' : 'error'
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <details class="rounded-2xl border border-border bg-card p-4 text-start text-sm text-primary [overflow-wrap:anywhere]" data-guest-form>
        <summary class="cursor-pointer py-2 font-bold text-readable-accent">{{ copy[kind] }}</summary>
        <div v-if="status" role="status" class="mt-3 space-y-3">
            <p class="font-bold">{{ kind === 'club' ? copy.applied : copy.booked }}</p>
            <p>{{ copy.hint }}</p>
            <a class="block font-bold text-link underline" :href="status" target="_blank" rel="noopener noreferrer">{{ copy.status }}</a>
            <a class="block font-bold text-link underline" :href="route('password.request')">{{ copy.password }}</a>
        </div>
        <form v-else class="mt-2 grid max-w-lg gap-3" @submit.prevent="submit" :aria-busy="busy">
            <p>{{ copy.intro }} <a :href="route('policy.show', { locale })" class="text-link underline" target="_blank" rel="noopener noreferrer">{{ copy.policy }}</a></p>
            <template v-if="!challenge">
                <label>{{ copy.first }}
                    <input :disabled="busy" v-model.trim="first" autocomplete="given-name" required maxlength="120" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                </label>
                <label>{{ copy.last }}
                    <input :disabled="busy" v-model.trim="last" autocomplete="family-name" required maxlength="120" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                </label>
                <label>{{ copy.email }}
                    <input :disabled="busy" v-model.trim="email" type="email" autocomplete="email" required maxlength="255" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                </label>
                <label v-if="kind === 'club'">{{ copy.gender }}
                    <select :disabled="busy" v-model="gender" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                        <option v-for="(value, index) in ['not_specified', 'female', 'male', 'diverse']" :key="value" :value="value">{{ copy.genders[index] }}</option>
                    </select>
                </label>
            </template>
            <template v-else>
                <p role="status"><bdi>{{ email }}</bdi> · {{ copy.valid }}</p>
                <label>{{ copy.code }}
                    <input :disabled="busy" v-model.trim="code" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{8}" required maxlength="8" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                </label>
                <button type="button" class="py-2 text-start font-semibold text-link underline" :disabled="busy" @click="edit">{{ copy.edit }}</button>
            </template>
            <p v-if="error" role="alert" class="font-semibold text-readable-red">{{ copy[error] }}</p>
            <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-3 font-bold text-buttonTextPrimary disabled:opacity-60" :disabled="busy">
                {{ challenge ? copy.confirm : copy.send }}
            </button>
        </form>
    </details>
</template>
