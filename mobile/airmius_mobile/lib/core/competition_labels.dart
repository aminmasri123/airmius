import 'airmius_l10n.dart';

const _labels = {
  'draft': {
    AirmiusLanguage.de: 'Entwurf',
    AirmiusLanguage.en: 'Draft',
    AirmiusLanguage.fr: 'Brouillon',
    AirmiusLanguage.ar: 'مسودة',
  },
  'nominated': {
    AirmiusLanguage.de: 'Nominiert',
    AirmiusLanguage.en: 'Nominated',
    AirmiusLanguage.fr: 'Sélectionné pour la compétition',
    AirmiusLanguage.ar: 'تم الترشيح',
  },
  'pending_confirmation': {
    AirmiusLanguage.de: 'Bestätigung ausstehend',
    AirmiusLanguage.en: 'Awaiting confirmation',
    AirmiusLanguage.fr: 'En attente de confirmation',
    AirmiusLanguage.ar: 'بانتظار التأكيد',
  },
  'confirmed': {
    AirmiusLanguage.de: 'Bestätigt',
    AirmiusLanguage.en: 'Confirmed',
    AirmiusLanguage.fr: 'Inscription confirmée',
    AirmiusLanguage.ar: 'تم تأكيد التسجيل',
  },
  'rejected': {
    AirmiusLanguage.de: 'Abgelehnt',
    AirmiusLanguage.en: 'Rejected',
    AirmiusLanguage.fr: 'Inscription refusée',
    AirmiusLanguage.ar: 'رُفض التسجيل',
  },
  'withdrawn': {
    AirmiusLanguage.de: 'Zurückgezogen',
    AirmiusLanguage.en: 'Withdrawn',
    AirmiusLanguage.fr: 'Inscription retirée',
    AirmiusLanguage.ar: 'سُحب التسجيل',
  },
  'unknown': {
    AirmiusLanguage.de: 'Status unbekannt',
    AirmiusLanguage.en: 'Unknown status',
    AirmiusLanguage.fr: 'Statut inconnu',
    AirmiusLanguage.ar: 'الحالة غير معروفة',
  },
  'license_unchecked': {
    AirmiusLanguage.de: 'Lizenz noch nicht geprüft',
    AirmiusLanguage.en: 'License not yet checked',
    AirmiusLanguage.fr: 'Licence non vérifiée',
    AirmiusLanguage.ar: 'لم يتم التحقق من الترخيص بعد',
  },
  'license_valid': {
    AirmiusLanguage.de: 'Lizenz gültig',
    AirmiusLanguage.en: 'License valid',
    AirmiusLanguage.fr: 'Licence valide',
    AirmiusLanguage.ar: 'الترخيص صالح',
  },
  'license_invalid': {
    AirmiusLanguage.de: 'Lizenz ungültig oder fehlend',
    AirmiusLanguage.en: 'License invalid or missing',
    AirmiusLanguage.fr: 'Licence non valide ou manquante',
    AirmiusLanguage.ar: 'الترخيص غير صالح أو مفقود',
  },
  'license_unknown': {
    AirmiusLanguage.de: 'Lizenzstatus unbekannt',
    AirmiusLanguage.en: 'Unknown license status',
    AirmiusLanguage.fr: 'Statut de la licence inconnu',
    AirmiusLanguage.ar: 'حالة الترخيص غير معروفة',
  },
  'feeDue': {
    AirmiusLanguage.de:
        'Vor der Bestätigung muss das Startgeld als bezahlt erfasst sein.',
    AirmiusLanguage.en:
        'The entry fee must be marked as paid before confirmation.',
    AirmiusLanguage.fr:
        'Le paiement des frais d’inscription doit être enregistré avant la confirmation.',
    AirmiusLanguage.ar: 'يجب تسجيل سداد رسوم الاشتراك قبل تأكيد التسجيل.',
  },
  'planned': {
    AirmiusLanguage.de: 'Geplant',
    AirmiusLanguage.en: 'Planned',
    AirmiusLanguage.fr: 'Prévue',
    AirmiusLanguage.ar: 'مخطط لها',
  },
  'open': {
    AirmiusLanguage.de: 'Offen',
    AirmiusLanguage.en: 'Open',
    AirmiusLanguage.fr: 'Ouverte',
    AirmiusLanguage.ar: 'مفتوحة',
  },
  'closed': {
    AirmiusLanguage.de: 'Geschlossen',
    AirmiusLanguage.en: 'Closed',
    AirmiusLanguage.fr: 'Fermée',
    AirmiusLanguage.ar: 'مغلقة',
  },
  'completed': {
    AirmiusLanguage.de: 'Abgeschlossen',
    AirmiusLanguage.en: 'Completed',
    AirmiusLanguage.fr: 'Terminée',
    AirmiusLanguage.ar: 'مكتملة',
  },
  'cancelled': {
    AirmiusLanguage.de: 'Abgesagt',
    AirmiusLanguage.en: 'Cancelled',
    AirmiusLanguage.fr: 'Annulée',
    AirmiusLanguage.ar: 'ملغاة',
  },
  'start_fee_cents': {
    AirmiusLanguage.de: 'Startgeld (Cent)',
    AirmiusLanguage.en: 'Start fee (cents)',
    AirmiusLanguage.fr: 'Frais d’inscription (centimes)',
    AirmiusLanguage.ar: 'رسوم الاشتراك (بالسنت)',
  },
  'eligibility': {
    AirmiusLanguage.de: 'Startberechtigung prüfen',
    AirmiusLanguage.en: 'Check eligibility',
    AirmiusLanguage.fr: 'Vérifier l’admissibilité',
    AirmiusLanguage.ar: 'التحقق من أهلية المشاركة',
  },
  'paid': {
    AirmiusLanguage.de: 'Startgeld als bezahlt markieren',
    AirmiusLanguage.en: 'Mark fee paid',
    AirmiusLanguage.fr: 'Marquer les frais comme payés',
    AirmiusLanguage.ar: 'تسجيل سداد الرسوم',
  },
  'confirm': {
    AirmiusLanguage.de: 'Meldung bestätigen',
    AirmiusLanguage.en: 'Confirm',
    AirmiusLanguage.fr: 'Confirmer l’inscription',
    AirmiusLanguage.ar: 'تأكيد التسجيل',
  },
};

String competitionLabel(AirmiusLanguage language, String key) {
  final fallback = key.startsWith('license_') ? 'license_unknown' : 'unknown';
  return (_labels[key] ?? _labels[fallback]!)[language]!;
}
