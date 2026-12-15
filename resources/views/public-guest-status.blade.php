@php
    $index = ['de' => 0, 'en' => 1, 'fr' => 2, 'ar' => 3][$locale] ?? 1;
    $headings = [
        'club' => ['Aufnahmeantrag', 'Membership application', 'Demande d’adhésion', 'طلب العضوية'],
        'course' => ['Kursbuchung', 'Course booking', 'Inscription au cours', 'حجز الدورة'],
    ];
    $states = [
        'pending' => ['In Prüfung', 'Under review', 'En cours d’examen', 'قيد المراجعة'],
        'approved' => ['Angenommen', 'Approved', 'Acceptée', 'مقبول'],
        'declined' => ['Abgelehnt', 'Declined', 'Refusée', 'مرفوض'],
        'information_requested' => ['Rückfrage des Vereins', 'The club needs more information', 'Le club demande des précisions', 'يطلب النادي معلومات إضافية'],
        'withdrawn' => ['Zurückgezogen', 'Withdrawn', 'Retirée', 'تم السحب'],
        'waitlisted' => ['Auf der Warteliste', 'On the waiting list', 'Sur liste d’attente', 'في قائمة الانتظار'],
        'active' => ['Eingeschrieben', 'Enrolled', 'Inscription confirmée', 'تم التسجيل'],
        'completed' => ['Abgeschlossen', 'Completed', 'Terminée', 'مكتمل'],
        'left' => ['Kurs verlassen', 'Left the course', 'Cours quitté', 'تمت مغادرة الدورة'],
        'cancelled' => ['Storniert', 'Cancelled', 'Annulée', 'ملغى'],
        'refunded' => ['Erstattet', 'Refunded', 'Remboursée', 'تم الاسترداد'],
        'revoked' => ['Zugang entzogen', 'Access revoked', 'Accès révoqué', 'تم إلغاء الوصول'],
    ];
    $unavailable = ['Status nicht verfügbar', 'Status unavailable', 'Statut indisponible', 'الحالة غير متاحة'];
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $headings[$kind][$index] }} · Airmius</title>
    <style>
        body { margin: 0; padding: 1rem; font: 1rem/1.5 system-ui,sans-serif; background: #07101d; color: #fff; }
        main { margin: 8vh auto; max-width: 32rem; padding: clamp(1rem, 5vw, 2rem); background: #122235; border-radius: 1rem; overflow-wrap: anywhere; }
        strong { color: #94ccff; } h1 { font-size: 1.5rem; } p { font-size: 1.25rem; }
    </style>
</head>
<body>
    <main>
        <strong>Airmius</strong>
        <h1>{{ $headings[$kind][$index] }}</h1>
        <p>{{ ($states[$status] ?? $unavailable)[$index] }}</p>
    </main>
</body>
</html>
