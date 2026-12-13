export const roomText = (locale, key) => {
    const index = ['de', 'en', 'fr', 'ar'].indexOf(locale.split('-')[0])
    return labels[key]?.[index === -1 ? 0 : index] ?? key
}

const labels = {
    previous: ['Vorherige Lektion', 'Previous lesson', 'Leçon précédente', 'الدرس السابق'],
    next: ['Nächste Lektion', 'Next lesson', 'Leçon suivante', 'الدرس التالي'],
    tasks: ['Aufgaben', 'Assignments', 'Devoirs', 'الواجبات'],
    about: ['Über den Kurs', 'About the course', 'À propos du cours', 'عن الدورة'],
    required: ['Pflichtaufgabe', 'Required', 'Obligatoire', 'إلزامي'],
    optional: ['Optional', 'Optional', 'Facultatif', 'اختياري'],
    open: ['Offen', 'Open', 'À faire', 'مفتوح'],
    submitted: ['Eingereicht', 'Submitted', 'Envoyé', 'تم التسليم'],
    passed: ['Bestanden', 'Passed', 'Validé', 'ناجح'],
    needs_revision: ['Überarbeitung nötig', 'Revision needed', 'À réviser', 'يحتاج إلى مراجعة'],
    rejected: ['Abgelehnt', 'Rejected', 'Refusé', 'مرفوض'],
    failed: ['Nicht bestanden', 'Failed', 'Non validé', 'غير ناجح'],
}
