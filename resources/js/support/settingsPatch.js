const fields = {
    address: ['country', 'street', 'house_number', 'postal_code', 'city', 'state', 'event_radius_km', 'event_default_sport_ids'],
    theme: ['theme'],
    footer: ['app_footer_navigation'],
    modules: ['enabled_navigation_modules'],
    notifications: ['notification_channels', 'notification_quiet_time'],
    privacy: ['default_post_visibility', 'profile_visibility', 'direct_message_privacy', 'friend_request_privacy',
        'ads_personalization_consent', 'ads_measurement_consent', 'product_analytics_consent'],
}

const same = (left, right) => JSON.stringify(left) === JSON.stringify(right)

export function settingsPatch(section, saved, draft) {
    const patch = {}
    for (const key of fields[section]) {
        if (key === 'notification_channels') {
            const changed = Object.entries(draft[key]).filter(([name, value]) => saved[key]?.[name] !== value)
            if (changed.length) patch[key] = Object.fromEntries(changed)
        } else if (!same(saved[key], draft[key])) {
            patch[key] = draft[key]
        }
    }
    return patch
}

// Reconcile new values from another session while retaining local, unsaved edits.
export function reconcileSettings(form, saved, sent, fresh) {
    for (const [key, value] of Object.entries(fresh)) {
        if (key === 'notification_channels') {
            reconcileSettings(form[key], saved[key], sent[key] ?? {}, value)
        } else if (same(form[key], Object.hasOwn(sent, key) ? sent[key] : saved[key])) {
            form[key] = value
        }
    }
}
