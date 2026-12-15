const labels = {
    draft: { de: 'Entwurf', en: 'Draft', fr: 'Brouillon', ar: 'مسودة' },
    nominated: { de: 'Nominiert', en: 'Nominated', fr: 'Sélectionné pour la compétition', ar: 'تم الترشيح' },
    pending_confirmation: { de: 'Bestätigung ausstehend', en: 'Awaiting confirmation', fr: 'En attente de confirmation', ar: 'بانتظار التأكيد' },
    confirmed: { de: 'Bestätigt', en: 'Confirmed', fr: 'Inscription confirmée', ar: 'تم تأكيد التسجيل' },
    rejected: { de: 'Abgelehnt', en: 'Rejected', fr: 'Inscription refusée', ar: 'رُفض التسجيل' },
    withdrawn: { de: 'Zurückgezogen', en: 'Withdrawn', fr: 'Inscription retirée', ar: 'سُحب التسجيل' },
    unknown: { de: 'Status unbekannt', en: 'Unknown status', fr: 'Statut inconnu', ar: 'الحالة غير معروفة' },
    license_unchecked: { de: 'Lizenz noch nicht geprüft', en: 'License not yet checked', fr: 'Licence non vérifiée', ar: 'لم يتم التحقق من الترخيص بعد' },
    license_valid: { de: 'Lizenz gültig', en: 'License valid', fr: 'Licence valide', ar: 'الترخيص صالح' },
    license_invalid: { de: 'Lizenz ungültig oder fehlend', en: 'License invalid or missing', fr: 'Licence non valide ou manquante', ar: 'الترخيص غير صالح أو مفقود' },
    license_unknown: { de: 'Lizenzstatus unbekannt', en: 'Unknown license status', fr: 'Statut de la licence inconnu', ar: 'حالة الترخيص غير معروفة' },
    feeDue: { de: 'Vor der Bestätigung muss das Startgeld als bezahlt erfasst sein.', en: 'The entry fee must be marked as paid before confirmation.', fr: 'Le paiement des frais d’inscription doit être enregistré avant la confirmation.', ar: 'يجب تسجيل سداد رسوم الاشتراك قبل تأكيد التسجيل.' },
    planned: { de: 'Geplant', en: 'Planned', fr: 'Prévue', ar: 'مخطط لها' },
    open: { de: 'Offen', en: 'Open', fr: 'Ouverte', ar: 'مفتوحة' },
    closed: { de: 'Geschlossen', en: 'Closed', fr: 'Fermée', ar: 'مغلقة' },
    completed: { de: 'Abgeschlossen', en: 'Completed', fr: 'Terminée', ar: 'مكتملة' },
    cancelled: { de: 'Abgesagt', en: 'Cancelled', fr: 'Annulée', ar: 'ملغاة' },
    cents: { de: 'Cent', en: 'Cents', fr: 'centimes', ar: 'سنت' },
    eligibility: { de: 'Startberechtigung prüfen', en: 'Check Eligibility', fr: 'Vérifier l’admissibilité', ar: 'التحقق من أهلية المشاركة' },
    paid: { de: 'Startgeld als bezahlt markieren', en: 'Mark Fee Paid', fr: 'Marquer les frais comme payés', ar: 'تسجيل سداد الرسوم' },
    confirm: { de: 'Meldung bestätigen', en: 'Confirm Registration', fr: 'Confirmer l’inscription', ar: 'تأكيد التسجيل' },
}

export function competitionLabel(locale, key) {
    const label = Object.hasOwn(labels, key) ? labels[key] : labels[String(key).startsWith('license_') ? 'license_unknown' : 'unknown']
    return label[locale] ?? label.en
}

export function registrationSummary(locale, row, showFee) {
    const parts = [competitionLabel(locale, row.status)]
    if (row.license_status?.trim()) parts.push(competitionLabel(locale, 'license_' + row.license_status))
    if (showFee && row.start_fee_cents != null) parts.push(row.start_fee_cents + ' ' + competitionLabel(locale, 'cents'))
    return parts.join(' · ')
}
