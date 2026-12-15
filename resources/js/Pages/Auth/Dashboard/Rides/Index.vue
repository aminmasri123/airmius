<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import Modal from '@/Components/Modal.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import RideLocationField from '@/Components/Rides/RideLocationField.vue'
import RidePriceFields from '@/Components/Rides/RidePriceFields.vue'
import RidePriceSummary from '@/Components/Rides/RidePriceSummary.vue'
import { ridePricingText, rideCurrencyCatalog } from '@/support/ridePricing'
import { useRideLocationCopy } from '@/support/rideLocations'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t, locale } = useI18n()
const tx = (key, fallback, values = {}) => {
    const translated = t(key, values)
    return translated === key ? fallback : translated
}

const props = defineProps({
    rides: { type: Array, default: () => [] },
    pricing_catalog: { type: Object, default: () => ({}) },
    clubs: { type: Array, default: () => [] },
    teams: { type: Array, default: () => [] },
    events: { type: Array, default: () => [] },
    visibilities: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})
const page = usePage()
const pricingCatalog = computed(() => rideCurrencyCatalog(props.pricing_catalog, page.props.auth?.user?.country))

const showCreateModal = ref(false)
const showDeleteModal = ref(false)
const deleteTarget = ref(null)
const deleteConfirmation = ref('')
const editTarget = ref(null)
const requestTarget = ref(null)
const requestMessage = ref('')
const priceAcknowledged = ref(false)
const priceReviewTarget = ref(null)
const priceReviewAcknowledged = ref(false)
const changingSeats = ref(false)
const postSeatChange = (url, data = {}, options = {}) => {
    if (changingSeats.value) return
    changingSeats.value = true
    router.post(url, data, {
        preserveScroll: true,
        ...options,
        onFinish: () => { changingSeats.value = false },
    })
}
const priceText = key => ridePricingText(locale.value, key)
watch(() => requestTarget.value?.pricing?.version, () => { priceAcknowledged.value = false })
watch(() => priceReviewTarget.value?.pricing?.version, () => { priceReviewAcknowledged.value = false })
const openPriceReview = ride => { priceReviewTarget.value = ride; priceReviewAcknowledged.value = false }
const confirmRidePrice = () => {
    if (!priceReviewTarget.value || !priceReviewAcknowledged.value) return
    router.post(route('auth.rides.price.confirm', priceReviewTarget.value.id), { price_version: priceReviewTarget.value.pricing.version, price_acknowledged: true }, { preserveScroll: true, onSuccess: () => { priceReviewTarget.value = null }, onError: () => {
        priceReviewTarget.value = props.rides.find(ride => ride.id === priceReviewTarget.value?.id) || priceReviewTarget.value
        priceReviewAcknowledged.value = false
    } })
}
const declineRidePrice = () => {
    if (!priceReviewTarget.value) return
    postSeatChange(route('auth.rides.leave', priceReviewTarget.value.id), {}, { onSuccess: () => { priceReviewTarget.value = null } })
}
const removeMemberTarget = ref(null)
const showPastRides = ref(false)
const eventFilter = ref('')
const lc = useRideLocationCopy()
const radius = ref(Number(props.filters.radius_km || 0))
const searchError = ref('')
const fromSelection = ref(props.filters.from_lat != null ? { latitude: Number(props.filters.from_lat), longitude: Number(props.filters.from_lng) } : null)
const toSelection = ref(props.filters.to_lat != null ? { latitude: Number(props.filters.to_lat), longitude: Number(props.filters.to_lng) } : null)
const fromQuery = ref(props.filters.from_q || '')
const toQuery = ref(props.filters.to_q || '')
const searchRides = () => {
    searchError.value = ''
    if (radius.value && ((!fromSelection.value && fromQuery.value.trim()) || (!toSelection.value && toQuery.value.trim()) || (!fromSelection.value && !toSelection.value))) { searchError.value = lc('choose'); return }
    router.get(route('auth.rides.index'), { from_q: fromSelection.value?.city ? [fromSelection.value.postal_code, fromSelection.value.city, fromSelection.value.country].filter(Boolean).join(' ') : fromQuery.value, to_q: toSelection.value?.city ? [toSelection.value.postal_code, toSelection.value.city, toSelection.value.country].filter(Boolean).join(' ') : toQuery.value, radius_km: radius.value,
        from_lat: fromSelection.value?.latitude, from_lng: fromSelection.value?.longitude, to_lat: toSelection.value?.latitude, to_lng: toSelection.value?.longitude }, { preserveState: true, preserveScroll: true, replace: true })
}

const joinBlockLabels = computed(() => ({
    driver: tx('rides.blocks.driver', 'Du bist der Fahrer dieser Fahrt.'),
    already_joined: tx('rides.blocks.already_joined', 'Du bist bereits beigetreten.'),
    pending_request: tx('rides.blocks.pending_request', 'Anfrage ausstehend.'),
    full: tx('rides.blocks.full', 'Diese Fahrgemeinschaft ist voll.'),
    past: tx('rides.blocks.past', 'Die Abfahrtszeit liegt in der Vergangenheit.'),
    not_allowed: tx('rides.blocks.not_allowed', 'Du hast keinen Zugriff auf diese Fahrt.'),
    unavailable: tx('rides.blocks.unavailable', 'Diese Fahrt ist aktuell nicht buchbar.'),
}))

const joinStateMeta = computed(() => ({
    driver: {
        icon: 'la-user-check',
        label: tx('rides.states.driver', 'Eigene Fahrt'),
        statusClass: 'border border-air-blue/40 bg-air-blue/10 text-readable-accent',
    },
    pending_request: {
        icon: 'la-hourglass-half',
        label: tx('rides.states.pending', 'Anfrage offen'),
        statusClass: 'border border-air-blue/40 bg-air-blue/10 text-readable-accent',
    },
    full: {
        icon: 'la-exclamation-triangle',
        label: tx('rides.states.full', 'Voll'),
        statusClass: 'border border-error/40 bg-error/10 text-readable-red',
    },
    past: {
        icon: 'la-calendar-times',
        label: tx('rides.states.past', 'Vergangenheit'),
        statusClass: 'border border-border bg-muted text-secondary',
    },
    not_allowed: {
        icon: 'la-lock',
        label: tx('rides.states.not_visible', 'Nicht sichtbar'),
        statusClass: 'border border-border bg-muted text-secondary',
    },
    unavailable: {
        icon: 'la-ban',
        label: tx('rides.states.unavailable', 'Nicht buchbar'),
        statusClass: 'border border-border bg-muted text-secondary',
    },
}))

const joinStateFor = (reason) => joinStateMeta.value[reason] || joinStateMeta.value.unavailable
const joinBlockLegend = computed(() => [
    { reason: 'not_allowed', label: tx('rides.legend.not_allowed', 'Kein Zugriff (Sichtbarkeit/Status).') },
    { reason: 'full', label: tx('rides.legend.full', 'Volle Fahrt.') },
    { reason: 'past', label: tx('rides.legend.past', 'Vergangene Fahrt.') },
    { reason: 'pending_request', label: tx('rides.legend.pending', 'Anfrage ausstehend.') },
])

const form = useForm({
    visibility: 'friends',
    club_id: '',
    team_id: '',
    event_id: '',
    address_details: true,
    destination_street: '',
    destination_house_number: '',
    destination_postal_code: '',
    destination_city: '',
    destination_country: 'DE',
    from: '',
    to: '',
    pickup_name: '',
    pickup_street: '',
    pickup_house_number: '',
    pickup_postal_code: '',
    pickup_city: '',
    pickup_country: 'DE',
    pickup_note: '',
    departure_time: '',
    seats: 3,
    contact_details: '',
    pricing_details: true, cost_mode: '', cost_amount: '', cost_currency: pricingCatalog.value.default_currency || '',
})

const chooseAddress = (prefix, item) => {
    form[prefix === 'pickup' ? 'from' : 'to'] = item.city || item.name
    for (const key of ['street', 'house_number', 'postal_code', 'city', 'country']) form[prefix + '_' + key] = item[key] || ''
    if (prefix === 'pickup') form.pickup_name = item.street ? '' : (item.name || '')
}

const formatDateTime = (value) => {
    if (!value) return tx('rides.not_set', 'Nicht gesetzt')

    const localeCode = ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE'
    return new Intl.DateTimeFormat(localeCode, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value))
}

const eligibleEvents = computed(() => props.events.filter((event) => {
    if (form.visibility === 'team') {
        return form.team_id && Number(event.team_id) === Number(form.team_id)
    }

    if (form.visibility === 'club') {
        return form.club_id && Number(event.club_id) === Number(form.club_id)
    }

    return true
}))

const toDateTimeLocal = (value) => {
    if (!value) return ''

    const date = new Date(value)
    const offset = date.getTimezoneOffset()
    const local = new Date(date.getTime() - offset * 60 * 1000)

    return local.toISOString().slice(0, 16)
}

const visibleRides = computed(() => {
    const now = new Date()

    return [...props.rides]
        .filter((ride) => {
            if (eventFilter.value && Number(ride.event_id) !== Number(eventFilter.value)) {
                return false
            }

            if (showPastRides.value) {
                return true
            }

            if (!ride.departure_time) {
                return true
            }

            return new Date(ride.departure_time) >= now
        })
        .sort((a, b) => {
            if (!a.departure_time) return 1
            if (!b.departure_time) return -1

            return new Date(a.departure_time) - new Date(b.departure_time)
        })
})

const resetForm = () => {
    form.reset()
    form.visibility = 'friends'
    form.seats = 3
    form.pickup_country = 'DE'
    form.event_id = ''
    form.cost_mode = ''
    form.cost_amount = ''
    form.cost_currency = pricingCatalog.value.default_currency || ''
}

const openCreateModal = () => {
    editTarget.value = null
    resetForm()
    showCreateModal.value = true
}

const openEditModal = (ride) => {
    editTarget.value = ride
    form.visibility = ride.visibility || 'friends'
    form.club_id = ride.club_id || ''
    form.team_id = ride.team_id || ''
    form.event_id = ride.event_id || ''
    for (const field of ['street', 'house_number', 'postal_code', 'city', 'country']) form[`destination_${field}`] = ride[`destination_${field}`] || (field === 'country' ? 'DE' : '')
    form.from = ride.from || ''
    form.to = ride.to || ''
    form.pickup_name = ride.pickup_name || ''
    form.pickup_street = ride.pickup_street || ''
    form.pickup_house_number = ride.pickup_house_number || ''
    form.pickup_postal_code = ride.pickup_postal_code || ''
    form.pickup_city = ride.pickup_city || ''
    form.pickup_country = ride.pickup_country || 'DE'
    form.pickup_note = ride.pickup_note || ''
    form.departure_time = toDateTimeLocal(ride.departure_time)
    form.seats = ride.seats || 1
    form.contact_details = ride.contact_details || ''
    form.cost_mode = ride.pricing?.mode || ''
    form.cost_amount = ride.pricing?.amount || ''
    form.cost_currency = ride.pricing?.currency || pricingCatalog.value.default_currency || ''
    form.clearErrors()
    showCreateModal.value = true
}

const closeCreateModal = () => {
    showCreateModal.value = false
    editTarget.value = null
    form.clearErrors()
}

// Match the server's ten-minute lead time at the input's one-minute precision.
const earliestDeparture = () => toDateTimeLocal((Math.ceil(Date.now() / 60000) + 10) * 60000)

const submit = (event) => {
    const departure = event.currentTarget.querySelector('#ride-departure')
    departure.min = earliestDeparture()
    if (!departure.reportValidity()) return

    // datetime-local carries the browser's wall time. Laravel stores UTC.
    form.transform(data => ({
        ...data,
        departure_time: data.departure_time ? new Date(data.departure_time).toISOString() : '',
    }))
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            resetForm()
            closeCreateModal()
        },
    }

    if (editTarget.value) {
        form.put(route('auth.rides.update', editTarget.value.id), options)
        return
    }

    form.post(route('auth.rides.store'), options)
}

const visibilityLabel = (value) => props.visibilities.find(visibility => visibility.value === value)?.label || value
const joinBlockLabel = (reason) => joinBlockLabels.value[reason] || tx('Nicht verfügbar.', 'Nicht verfügbar.')
const rideIsFull = (ride) => Number(ride.available_seats ?? Infinity) <= 0 || Number(ride.participants_count) >= Number(ride.seats)
const rideIsPast = (ride) => ride.join_block_reason === 'past' || Date.parse(ride.departure_time) < Date.now()
const canSeeDetails = (ride) => ride.is_driver || ride.is_joined || ride.can_update
const passengers = (ride) => canSeeDetails(ride)
    ? (ride.users || []).filter(member => member.id !== ride.driver_id)
    : []
const approvalBlock = (ride, request) => {
    if (rideIsPast(ride)) return joinBlockLabel('past')
    if (rideIsFull(ride)) return joinBlockLabel('full')
    if (request.price_confirmation_required) return priceText('awaiting_confirmation')
    return ''
}
const joinStatusMeta = (ride) => {
    if (ride.can_join) {
        return null
    }

    return joinStateFor(ride.join_block_reason || 'unavailable')
}

const roleBadgeMeta = (ride) => {
    if (ride.is_driver) {
        return {
            icon: 'la-steering-wheel',
            label: tx('rides.role.driver', 'Fahrer'),
            className: 'border border-air-blue/40 bg-air-blue/10 text-readable-accent',
        }
    }

    if (ride.is_joined) {
        return {
            icon: 'la-check-circle',
            label: tx('rides.role.joined', 'Dabei'),
            className: 'border border-success/40 bg-success/10 text-readable-emerald',
        }
    }

    if (ride.has_pending_request) {
        return {
            icon: 'la-hourglass-half',
            label: tx('rides.states.pending', 'Anfrage offen'),
            className: 'border border-air-blue/40 bg-air-blue/10 text-readable-accent',
        }
    }

    return null
}

const rideCardClass = (ride) => {
    if (rideIsFull(ride)) {
        return 'border-error/40'
    }

    if (ride.has_pending_request || ride.is_driver || ride.is_joined) {
        return 'border-air-blue/40'
    }

    return 'border-border'
}

const rideActionHint = (ride) => {
    if (ride.can_join) {
        return tx('rides.hints.can_join', 'Du kannst eine Anfrage senden. Private Treffpunkt- und Kontaktdaten werden erst nach Annahme sichtbar.')
    }

    if (ride.has_pending_request) {
        return tx('rides.hints.pending', 'Deine Anfrage wartet auf Rückmeldung. Du kannst sie jederzeit zurückziehen.')
    }

    if (ride.is_driver) {
        if (rideIsPast(ride)) return joinBlockLabel('past')
        if (rideIsFull(ride)) return joinBlockLabel('full')
        return ride.pending_requests?.length
            ? tx('rides.hints.driver_pending', 'Prüfe offene Anfragen und halte die Sitzplätze aktuell.')
            : tx('rides.hints.driver', 'Du verwaltest diese Fahrt.')
    }

    if (ride.is_joined) {
        return tx('rides.hints.joined', 'Du bist dabei und siehst die freigegebenen Treffpunkt- und Kontaktdaten.')
    }

    return joinBlockLabel(ride.join_block_reason)
}

const seatBadgeMeta = (ride) => {
    if (rideIsFull(ride)) {
        return {
            icon: 'la-exclamation-circle',
            label: `${ride.participants_count}/${ride.seats} ${tx('rides.seats', 'Plätze')} - ${tx('rides.states.full', 'Voll')}`,
            className: 'border border-error/40 bg-error/10 text-readable-red',
            hint: tx('rides.blocks.full', 'Diese Fahrgemeinschaft ist voll.'),
        }
    }

    if (rideIsPast(ride)) {
        return {
            icon: 'la-calendar-times',
            label: `${ride.participants_count}/${ride.seats} ${tx('rides.seats', 'Plätze')} - ${tx('rides.states.past_short', 'Vergangen')}`,
            className: 'border border-border bg-muted text-secondary',
            hint: joinBlockLabel('past'),
        }
    }

    return {
        icon: 'la-users',
        label: `${ride.participants_count}/${ride.seats} ${tx('rides.seats', 'Plätze')}`,
        className: 'border border-border bg-inputBg text-secondary',
        hint: tx('rides.seat_hint', 'Platzbelegung'),
    }
}

const openRequestModal = (ride) => {
    requestTarget.value = ride
    priceAcknowledged.value = false
    requestMessage.value = ''
}

const closeRequestModal = () => {
    requestTarget.value = null
    requestMessage.value = ''
}

const sendRideRequest = () => {
    if (!requestTarget.value || !priceAcknowledged.value) return

    postSeatChange(route('auth.rides.join', requestTarget.value.id), {
        message: requestMessage.value,
        price_version: requestTarget.value.pricing?.version ?? 0, price_acknowledged: true,
    }, {
        preserveScroll: true,
        onSuccess: () => closeRequestModal(),
        onError: () => {
            requestTarget.value = props.rides.find(ride => ride.id === requestTarget.value?.id) || requestTarget.value
            priceAcknowledged.value = false
        },
    })
}

const leaveRide = (ride) => {
    postSeatChange(route('auth.rides.leave', ride.id))
}

const approveRequest = (ride, request) => {
    if (approvalBlock(ride, request)) return
    postSeatChange(route('auth.rides.requests.approve', [ride.id, request.id]))
}

const rejectRequest = (ride, request) => {
    postSeatChange(route('auth.rides.requests.reject', [ride.id, request.id]))
}

const openRemoveMemberModal = (ride, member) => {
    removeMemberTarget.value = { ride, member }
}

const closeRemoveMemberModal = () => {
    removeMemberTarget.value = null
}

const removeAcceptedMember = () => {
    if (!removeMemberTarget.value) return

    router.delete(route('auth.rides.members.destroy', [
        removeMemberTarget.value.ride.id,
        removeMemberTarget.value.member.id,
    ]), {
        preserveScroll: true,
        onSuccess: () => closeRemoveMemberModal(),
    })
}

const openDeleteModal = (ride) => {
    deleteTarget.value = ride
    deleteConfirmation.value = ''
    showDeleteModal.value = true
}

const closeDeleteModal = () => {
    showDeleteModal.value = false
    deleteTarget.value = null
    deleteConfirmation.value = ''
}

const confirmDeleteRide = () => {
    if (!deleteTarget.value || deleteConfirmation.value !== 'DELETE') return

    router.delete(route('auth.rides.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => closeDeleteModal(),
    })
}
</script>

<template>
    <Head :title="tx('Fahrgemeinschaften', 'Fahrgemeinschaften')" />

    <div class="mx-auto max-w-6xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-primary">{{ tx('Fahrgemeinschaften', 'Fahrgemeinschaften') }}</h1>
                <p class="mt-1 text-sm text-secondary">{{ tx('Organisiere gemeinsame Fahrten zu Training, Events und Vereinsaktivitäten.', 'Organisiere gemeinsame Fahrten zu Training, Events und Vereinsaktivitäten.') }}</p>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                <label class="flex min-w-56 flex-col gap-1 text-xs font-semibold text-secondary">
                    {{ tx('Termin filtern', 'Termin filtern') }}
                    <select v-model="eventFilter" class="rounded-lg border-border bg-card text-sm text-primary">
                        <option value="">{{ tx('Alle Termine', 'Alle Termine') }}</option>
                        <option v-for="event in events" :key="event.id" :value="event.id">
                            {{ event.title }} · {{ formatDateTime(event.start_time) }}
                        </option>
                    </select>
                </label>
                <label class="inline-flex items-center justify-between gap-3 rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-secondary">
                    <input v-model="showPastRides" type="checkbox" class="h-4 w-4 rounded border-border" />
                    {{ tx('Vergangene Fahrten anzeigen', 'Vergangene Fahrten anzeigen') }}
                </label>

                <button
                    type="button"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover sm:w-auto"
                    @click="openCreateModal"
                >
                    <i class="las la-plus text-lg" aria-hidden="true"></i>
                    {{ lc('offer') }}
                </button>
            </div>
        </div>

        <form class="grid items-end gap-4 rounded-2xl border border-border bg-card p-4 sm:grid-cols-3" @submit.prevent="searchRides">
            <RideLocationField :model-value="fromQuery" :label="tx('Start: PLZ oder Stadt', 'Start: PLZ oder Stadt')" area @update:model-value="fromQuery = $event; fromSelection = null" @select="fromSelection = $event" />
            <RideLocationField :model-value="toQuery" :label="tx('Ziel: PLZ oder Stadt', 'Ziel: PLZ oder Stadt')" area @update:model-value="toQuery = $event; toSelection = null" @select="toSelection = $event" />
            <label class="text-sm text-primary">{{ lc('radius') }}<select v-model="radius" class="mt-2 w-full rounded-xl border-border bg-inputBg"><option :value="0">{{ lc('exact') }}</option><option v-for="km in [5, 10, 25]" :key="km" :value="km">{{ km }} km</option></select></label>
            <p v-if="searchError" role="alert" class="text-sm text-readable-red sm:col-span-3">{{ searchError }}</p>
            <p v-if="radius" class="text-sm text-secondary sm:col-span-3">{{ lc('hint') }}</p>
            <div class="flex gap-2"><button class="rounded-xl bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary">{{ tx('Fahrten suchen', 'Fahrten suchen') }}</button><button type="button" class="rounded-xl border border-border px-3 py-3 text-primary" @click="fromQuery = ''; toQuery = ''; fromSelection = null; toSelection = null; radius = 0; searchRides()">{{ tx('Zurücksetzen', 'Zurücksetzen') }}</button></div>
            <p class="text-sm text-secondary sm:col-span-3">{{ visibleRides.length }} {{ tx('Fahrten gefunden', 'Fahrten gefunden') }}</p>
        </form>

        <div class="rounded-lg border border-border bg-card p-3 text-xs text-secondary">
            <p class="font-semibold text-primary">{{ tx('Anzeige-Hinweise:', 'Anzeige-Hinweise:') }}</p>
            <ul class="mt-2 space-y-1">
                <li v-for="item in joinBlockLegend" :key="item.reason" class="flex items-start gap-2">
                    <span class="mt-0.5 inline-flex items-center rounded-full border px-2 py-1 text-[11px] font-semibold" :class="joinStateFor(item.reason).statusClass">
                        <i :class="['las', joinStateFor(item.reason).icon]"></i>
                    </span>
                    <span>{{ item.label }}</span>
                </li>
            </ul>
        </div>

        <Modal :show="showCreateModal" max-width="2xl" aria-labelledby="ride-form-title" @close="closeCreateModal">
            <form class="max-h-[calc(100dvh-3.5rem)] overflow-y-auto p-1 pe-2" @submit.prevent="submit">
                <div class="sticky top-0 z-10 border-b border-border bg-card pb-4 pe-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('carpool') }}</p>
                            <h2 id="ride-form-title" class="mt-1 text-lg font-semibold text-primary">{{ editTarget ? lc('editRide') : lc('newRide') }}</h2>
                            <p class="mt-1 text-sm text-secondary">
                                {{ lc('intro') }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mt-4 grid gap-3 md:grid-cols-2">
                <div>
                    <label for="ride-visibility" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('visibility') }}</label>
                    <select id="ride-visibility" v-model="form.visibility" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required @change="form.club_id = ''; form.team_id = ''; form.event_id = ''">
                        <option v-for="visibility in visibilities" :key="visibility.value" :value="visibility.value">
                            {{ visibility.label }}
                        </option>
                    </select>
                    <p class="mt-1 text-xs text-secondary">
                        {{ visibilities.find((visibility) => visibility.value === form.visibility)?.description }}
                    </p>
                    <p v-if="form.errors.visibility" class="mt-1 text-xs text-readable-red">{{ form.errors.visibility }}</p>
                </div>

                <div v-if="form.visibility === 'club'">
                    <label for="ride-club_id" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('club') }}</label>
                    <select id="ride-club_id" v-model="form.club_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required @change="form.event_id = ''">
                        <option value="">{{ lc('select') }}</option>
                        <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                    </select>
                    <p v-if="form.errors.club_id" class="mt-1 text-xs text-readable-red">{{ form.errors.club_id }}</p>
                </div>

                <div v-if="form.visibility === 'team'">
                    <label for="ride-team_id" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('team') }}</label>
                    <select id="ride-team_id" v-model="form.team_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required @change="form.event_id = ''">
                        <option value="">{{ lc('select') }}</option>
                        <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                    </select>
                    <p v-if="form.errors.team_id" class="mt-1 text-xs text-readable-red">{{ form.errors.team_id }}</p>
                </div>

                <RidePriceFields :form="form" :catalog="pricingCatalog" :editing="Boolean(editTarget)" />
                <div>
                    <label for="ride-seats" class="text-xs font-semibold uppercase tracking-wide text-secondary">
                        {{ lc('seats') }}
                    </label>
                    <input id="ride-seats" v-model="form.seats" type="number" :min="editTarget?.participants_count || 1" max="20" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required />
                    <p v-if="form.errors.seats" class="mt-1 text-xs text-readable-red">{{ form.errors.seats }}</p>
                </div>

                <div>
                    <label for="ride-event" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('event') }}</label>
                    <select id="ride-event" v-model="form.event_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                        <option value="">{{ lc('noEvent') }}</option>
                        <option v-for="event in eligibleEvents" :key="event.id" :value="event.id">
                            {{ event.title }} · {{ formatDateTime(event.start_time) }}
                        </option>
                    </select>
                    <p v-if="form.errors.event_id" class="mt-1 text-xs text-readable-red">{{ form.errors.event_id }}</p>
                </div>

                <div>
                    <RideLocationField v-model="form.from" :label="lc('from') + ' · ' + lc('address')" required @select="chooseAddress('pickup', $event)" />
                    <p v-if="form.errors.from" class="mt-1 text-xs text-readable-red">{{ form.errors.from }}</p>
                </div>

                <div>
                    <RideLocationField v-model="form.to" :label="lc('to') + ' · ' + lc('address')" required @select="chooseAddress('destination', $event)" />
                    <p v-if="form.errors.to" class="mt-1 text-xs text-readable-red">{{ form.errors.to }}</p>
                </div>

                <div>
                    <label for="ride-departure" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('departure') }}</label>
                    <input id="ride-departure" v-model="form.departure_time" type="datetime-local" :min="earliestDeparture()" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" required />
                    <p v-if="form.errors.departure_time" class="mt-1 text-xs text-readable-red">{{ form.errors.departure_time }}</p>
                </div>

                <div class="md:col-span-2 rounded-lg border border-border bg-bg p-4">
                    <h3 class="text-sm font-semibold text-primary">{{ lc('pickup') }}</h3>
                    <p class="mt-1 text-xs text-secondary">
                        {{ lc('pickupHint') }}
                    </p>

                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                        <div>
                            <label for="ride-pickup_name" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('pickupName') }}</label>
                            <input
                                id="ride-pickup_name" v-model="form.pickup_name"
                                class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"
                                :placeholder="lc('pickupExample')"
                            />
                            <p v-if="form.errors.pickup_name" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_name }}</p>
                        </div>

                        <div>
                            <label for="ride-pickup_city" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('city') }}</label>
                            <input id="ride-pickup_city" v-model="form.pickup_city" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="lc('city')" />
                            <p v-if="form.errors.pickup_city" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_city }}</p>
                        </div>

                        <div>
                            <label for="ride-pickup_postal_code" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('postcode') }}</label>
                            <input id="ride-pickup_postal_code" v-model="form.pickup_postal_code" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="lc('postcode')" />
                            <p v-if="form.errors.pickup_postal_code" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_postal_code }}</p>
                        </div>

                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('country') }}</label>
                            <CountrySelect v-model="form.pickup_country" :label="lc('country')" required />
                            <p v-if="form.errors.pickup_country" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_country }}</p>
                        </div>

                        <div>
                            <label for="ride-pickup_street" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('streetOptional') }}</label>
                            <input id="ride-pickup_street" v-model="form.pickup_street" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="lc('street')" />
                            <p v-if="form.errors.pickup_street" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_street }}</p>
                        </div>

                        <div>
                            <label for="ride-pickup_house_number" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('numberOptional') }}</label>
                            <input id="ride-pickup_house_number" v-model="form.pickup_house_number" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="lc('number')" />
                            <p v-if="form.errors.pickup_house_number" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_house_number }}</p>
                        </div>

                        <div class="md:col-span-2">
                            <label for="ride-pickup_note" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('pickupNote') }}</label>
                            <input
                                id="ride-pickup_note" v-model="form.pickup_note"
                                class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"
                                :placeholder="lc('pickupNoteExample')"
                            />
                            <p v-if="form.errors.pickup_note" class="mt-1 text-xs text-readable-red">{{ form.errors.pickup_note }}</p>
                        </div>
                    </div>
                </div>

                <fieldset class="md:col-span-2 space-y-3 rounded-xl border border-border bg-bg p-4"><legend class="px-2 font-semibold text-primary">{{ lc('destination') }}</legend><p class="text-sm text-secondary">{{ lc('destinationHint') }}</p><div class="grid gap-4 md:grid-cols-2">
<label class="text-sm text-primary">{{ lc('postcode') }} *<input v-model="form.destination_postal_code" required maxlength="30" class="mt-2 w-full rounded-xl border-border bg-inputBg" /><span v-if="form.errors.destination_postal_code" class="text-readable-red">{{ form.errors.destination_postal_code }}</span></label>
<label class="text-sm text-primary">{{ lc('city') }} *<input v-model="form.destination_city" required maxlength="255" class="mt-2 w-full rounded-xl border-border bg-inputBg" /><span v-if="form.errors.destination_city" class="text-readable-red">{{ form.errors.destination_city }}</span></label>
<div><CountrySelect v-model="form.destination_country" :label="lc('country') + ' *'" required /><p v-if="form.errors.destination_country" class="text-readable-red">{{ form.errors.destination_country }}</p></div>
<label class="text-sm text-primary">{{ lc('streetOptional') }}<input v-model="form.destination_street"  maxlength="255" class="mt-2 w-full rounded-xl border-border bg-inputBg" /><span v-if="form.errors.destination_street" class="text-readable-red">{{ form.errors.destination_street }}</span></label>
<label class="text-sm text-primary">{{ lc('numberOptional') }}<input v-model="form.destination_house_number"  maxlength="40" class="mt-2 w-full rounded-xl border-border bg-inputBg" /><span v-if="form.errors.destination_house_number" class="text-readable-red">{{ form.errors.destination_house_number }}</span></label></div></fieldset>
                <div class="md:col-span-2">
                    <label for="ride-contact_details" class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ lc('contact') }}</label>
                    <textarea
                        id="ride-contact_details" v-model="form.contact_details"
                        rows="3"
                        class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"
                        :placeholder="lc('contactExample')"
                    ></textarea>
                    <p class="mt-1 text-xs text-secondary">{{ lc('contactPrivacy') }}</p>
                    <p v-if="form.errors.contact_details" class="mt-1 text-xs text-readable-red">{{ form.errors.contact_details }}</p>
                </div>

                <div class="md:col-span-2">
                    <button class="w-full rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-60" :disabled="form.processing">
                        {{ form.processing ? lc('savingRide') : (editTarget ? lc('saveRide') : lc('offer')) }}
                    </button>
                </div>
                </div>
            </form>
        </Modal>

        <Modal :show="showDeleteModal" max-width="md" @close="closeDeleteModal">
            <div v-if="deleteTarget" class="space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-red">Fahrgemeinschaft löschen</p>
                    <h2 class="mt-1 text-lg font-bold text-primary">
                        {{ deleteTarget.from }} -> {{ deleteTarget.to }}
                    </h2>
                    <p class="mt-2 text-sm text-secondary">
                        Diese Fahrt wird dauerhaft gelöscht. Beigetretene Mitfahrer verlieren den Zugriff auf Kontakt- und Treffpunktdaten.
                    </p>
                </div>

                <div class="rounded-lg border border-error/30 bg-error/10 p-3 text-sm text-readable-red">
                    Bitte gib <strong>DELETE</strong> ein, um die Aktion zu bestätigen.
                </div>

                <label class="block">
                    <span class="text-sm font-semibold text-primary">Bestätigung</span>
                    <input
                        v-model="deleteConfirmation"
                        class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        placeholder="DELETE"
                        autocomplete="off"
                    >
                </label>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        @click="closeDeleteModal"
                    >
                        Abbrechen
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="deleteConfirmation !== 'DELETE'"
                        @click="confirmDeleteRide"
                    >
                        Endgültig löschen
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="Boolean(priceReviewTarget)" max-width="md" @close="priceReviewTarget = null">
            <div v-if="priceReviewTarget" class="space-y-4">
                <h2 class="text-lg font-semibold">{{ priceText('changed') }}</h2>
                <p>{{ priceReviewTarget.from }} → {{ priceReviewTarget.to }}</p>
                <RidePriceSummary :pricing="priceReviewTarget.pricing" />
                <p v-if="$page.props.errors.price_version" role="alert" class="text-readable-red">{{ $page.props.errors.price_version }}</p>
                <label class="flex items-start gap-2"><input v-model="priceReviewAcknowledged" type="checkbox" /><span>{{ priceText('acknowledge') }}</span></label>
                <button type="button" :disabled="!priceReviewAcknowledged" class="rounded-lg bg-buttonPrimary px-4 py-2 text-buttonTextPrimary disabled:opacity-50" @click="confirmRidePrice">{{ priceText('confirm') }}</button>
                <p class="text-sm text-secondary">{{ priceText('decline_hint') }}</p>
                <button type="button" :disabled="changingSeats" class="rounded-lg border border-error p-3 text-readable-red" @click="declineRidePrice">{{ priceText('decline') }}</button>
            </div>
        </Modal>

        <Modal :show="Boolean(requestTarget)" max-width="md" @close="closeRequestModal">
            <div v-if="requestTarget" class="space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">Mitfahranfrage</p>
                    <h2 class="mt-1 text-lg font-bold text-primary">
                        {{ requestTarget.from }} -> {{ requestTarget.to }}
                    </h2>
                    <p class="mt-2 text-sm text-secondary">
                        Deine Anfrage wird an den Fahrer gesendet. Kontaktdaten und genaue Treffpunktdetails siehst du erst nach Annahme.
                    </p>
                </div>

                <RidePriceSummary :pricing="requestTarget.pricing" />
                <p v-if="$page.props.errors.price_version" role="alert" class="text-readable-red">{{ $page.props.errors.price_version }}</p>
                <label class="flex items-start gap-2"><input v-model="priceAcknowledged" type="checkbox" class="mt-1" /><span>{{ priceText("acknowledge") }}</span></label>
                <label class="block">
                    <span class="text-sm font-semibold text-primary">Nachricht optional</span>
                    <textarea
                        v-model="requestMessage"
                        rows="4"
                        class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        placeholder="z. B. Ich kann am Treffpunkt sein."
                    ></textarea>
                </label>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        @click="closeRequestModal"
                    >
                        Abbrechen
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary"
                        :disabled="!priceAcknowledged || changingSeats"
                        @click="sendRideRequest"
                    >
                        Anfrage senden
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="Boolean(removeMemberTarget)" max-width="md" @close="closeRemoveMemberModal">
            <div v-if="removeMemberTarget" class="space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-red">Mitfahrer entfernen</p>
                    <h2 class="mt-1 text-lg font-bold text-primary">
                        {{ removeMemberTarget.member.name }}
                    </h2>
                    <p class="mt-2 text-sm text-secondary">
                        Diese Person wird aus der Fahrgemeinschaft
                        <span class="font-semibold text-primary">{{ removeMemberTarget.ride.from }} -> {{ removeMemberTarget.ride.to }}</span>
                        entfernt und bekommt eine Benachrichtigung.
                    </p>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        @click="closeRemoveMemberModal"
                    >
                        Abbrechen
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white"
                        @click="removeAcceptedMember"
                    >
                        Entfernen
                    </button>
                </div>
            </div>
        </Modal>

        <section class="grid gap-4 md:grid-cols-2">
            <article v-for="ride in visibleRides" :key="ride.id" class="min-w-0 rounded-lg border bg-card p-5 [overflow-wrap:anywhere]" :class="rideCardClass(ride)">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ ride.from }} -> {{ ride.to }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ [ride.pickup_postal_code, ride.pickup_city, ride.pickup_country].filter(Boolean).join(" ") }} → {{ [ride.destination_postal_code, ride.destination_city, ride.destination_country].filter(Boolean).join(" ") }}</p>
                    <p v-if="ride.is_driver && !ride.area_search_ready" class="mt-1 text-sm text-secondary">{{ lc('unmapped') }}</p>
                    <p v-if="canSeeDetails(ride) && ride.destination_private_label" class="mt-1 text-sm text-secondary">{{ ride.destination_private_label }}</p>
                        <p class="mt-1 text-sm text-secondary">{{ formatDateTime(ride.departure_time) }}</p>
                    </div>
                    <span
                        class="inline-flex items-center rounded-full px-2 py-1 text-xs font-semibold"
                        :class="seatBadgeMeta(ride).className"
                        :title="seatBadgeMeta(ride).hint"
                    >
                        <i :class="['las', seatBadgeMeta(ride).icon]" aria-hidden="true"></i>
                        <span class="ml-1">{{ seatBadgeMeta(ride).label }}</span>
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span
                        v-if="roleBadgeMeta(ride)"
                        class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-semibold"
                        :class="roleBadgeMeta(ride).className"
                    >
                        <i :class="['las', roleBadgeMeta(ride).icon]" aria-hidden="true"></i>
                        {{ roleBadgeMeta(ride).label }}
                    </span>
                    <span class="rounded-full bg-muted px-2 py-1 text-xs font-semibold text-secondary">
                        {{ visibilityLabel(ride.visibility) }}
                    </span>
                    <span v-if="ride.club" class="rounded-full bg-muted px-2 py-1 text-xs font-semibold text-secondary">
                        {{ ride.club.name }}
                    </span>
                    <span v-if="ride.team" class="rounded-full bg-muted px-2 py-1 text-xs font-semibold text-secondary">
                        {{ ride.team.name }}
                    </span>
                    <span v-if="ride.event" class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-1 text-xs font-semibold text-secondary">
                        <i class="las la-calendar" aria-hidden="true"></i>
                        {{ ride.event.title }}
                    </span>
                </div>

                <div class="mt-4 space-y-2 text-sm">
                    <p class="text-secondary">
                        Fahrer:
                        <span class="font-semibold text-primary">{{ ride.driver?.name || 'Unbekannt' }}</span>
                    </p>
                    <p role="status" class="text-secondary">
                        {{ tx('team_home.free_seats', 'Freie Plätze') }}
                        <strong class="text-primary">{{ ride.available_seats ?? Math.max(0, ride.seats - ride.participants_count) }}</strong>
                    </p>
                    <div v-if="passengers(ride).length" class="flex flex-wrap gap-2">
                        {{ tx('Mitfahrer:', 'Mitfahrer:') }}
                        <span
                            v-for="member in passengers(ride)"
                            :key="member.id"
                            class="inline-flex items-center gap-2 rounded-full border border-border bg-inputBg px-3 py-1 text-xs font-semibold text-primary"
                        >
                            {{ member.name }}
                            <button
                                v-if="member.can_remove"
                                type="button"
                                class="text-readable-red hover:text-error/80"
                                :aria-label="`${member.name} entfernen`"
                                @click="openRemoveMemberModal(ride, member)"
                            >
                                <i class="las la-times text-base"></i>
                            </button>
                        </span>
                    </div>
                    <p class="text-secondary">
                        Treffpunkt:
                        <span class="font-semibold text-primary">
                            {{ (canSeeDetails(ride) && ride.pickup_private_label) || ride.pickup_public_label || 'Keine Angabe' }}
                        </span>
                    </p>
                    <p class="text-secondary">
                        Kontakt:
                        <span class="font-semibold text-primary">
                            {{ canSeeDetails(ride) ? (ride.contact_details || 'Keine Angabe') : 'Nach Beitritt sichtbar' }}
                        </span>
                    </p>
                </div>

                <RidePriceSummary class="mt-4" :pricing="ride.pricing" />
                <button v-if="ride.pricing?.requires_confirmation" type="button" class="mt-3 rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary" @click="openPriceReview(ride)">{{ priceText("confirm") }}</button>
                <div v-if="ride.is_driver && ride.pending_requests?.length" class="mt-4 rounded-lg border border-air-blue/30 bg-air-blue/10 p-3">
                    <h3 class="text-sm font-semibold text-primary">Offene Anfragen</h3>
                    <div class="mt-3 space-y-3">
                        <div v-for="request in ride.pending_requests" :key="request.id" class="rounded-lg border border-border bg-card p-3">
                            <div class="flex flex-col flex-wrap gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <p class="font-semibold text-primary">{{ request.name }}</p>
                                    <p v-if="request.message" class="mt-1 text-sm text-secondary">{{ request.message }}</p>
                                    <p v-else class="mt-1 text-xs text-secondary">Keine Nachricht angegeben.</p>
                                    <p v-if="request.price_confirmation_required" class="mt-1 text-sm text-readable-amber">{{ priceText("awaiting_confirmation") }}</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                                        :disabled="changingSeats || Boolean(approvalBlock(ride, request))"
                                        :title="approvalBlock(ride, request) || tx('Annehmen', 'Annehmen')"
                                        @click="approveRequest(ride, request)"
                                    >
                                        <i class="las la-check" aria-hidden="true"></i>
                                        {{ tx('Annehmen', 'Annehmen') }}
                                    </button>
                                    <button :disabled="changingSeats" class="inline-flex items-center gap-1 rounded-lg border border-error/40 px-3 py-2 text-xs font-semibold text-readable-red disabled:opacity-50" @click="rejectRequest(ride, request)">
                                        <i class="las la-times" aria-hidden="true"></i>
                                        {{ tx('Ablehnen', 'Ablehnen') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="mt-4 text-xs text-secondary">
                    {{ rideActionHint(ride) }}
                </p>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button
                        v-if="ride.can_update"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        @click="openEditModal(ride)"
                    >
                        Bearbeiten
                    </button>
                    <button
                        v-if="!ride.is_joined && ride.can_join"
                        class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                        @click="openRequestModal(ride)"
                    >
                        Anfrage senden
                    </button>
                    <button
                        v-else-if="ride.has_pending_request"
                        :disabled="changingSeats"
                        class="inline-flex items-center gap-2 rounded-lg border border-air-blue/40 px-4 py-2 text-sm font-semibold text-readable-accent"
                        type="button"
                        @click="leaveRide(ride)"
                    >
                        <i class="las la-hourglass-half" aria-hidden="true"></i>
                        Anfrage zurückziehen
                    </button>
                    <span
                        v-else-if="!ride.is_joined && joinStatusMeta(ride)"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold"
                        :class="joinStatusMeta(ride).statusClass"
                        role="status"
                        :aria-label="joinStatusMeta(ride).label"
                        :title="joinStatusMeta(ride).label"
                    >
                        <i :class="['las', joinStatusMeta(ride).icon]" aria-hidden="true"></i>
                        <span>{{ joinStatusMeta(ride).label }}</span>
                    </span>
                    <button
                        v-else-if="!ride.is_driver"
                        :disabled="changingSeats"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        @click="leaveRide(ride)"
                    >
                        Verlassen
                    </button>
                    <button
                        v-if="ride.can_delete"
                        class="rounded-lg border border-error/40 px-4 py-2 text-sm font-semibold text-readable-red hover:bg-error/10"
                        @click="openDeleteModal(ride)"
                    >
                        Löschen
                    </button>
                </div>
            </article>

            <div v-if="!visibleRides.length" class="rounded-lg border border-border bg-card p-8 text-center text-secondary md:col-span-2">
                Noch keine Fahrgemeinschaften vorhanden.
            </div>
        </section>
    </div>
</template>
