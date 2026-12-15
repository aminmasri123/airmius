import 'dart:convert';
import 'dart:math' show Random;

import 'airmius_api_client.dart';
import 'airmius_l10n.dart';

bool submissionConfirmationMissing(Object error) =>
    error is AirmiusApiException &&
    (error.statusCode == 0 ||
        error.statusCode == 408 ||
        error.statusCode >= 500 ||
        error.statusCode == 409 &&
            error.body.contains('idempotency_request_processing'));

String submissionRetryHint(AirmiusLanguage language) => switch (language) {
  AirmiusLanguage.de =>
    'Die Bestätigung fehlt. Sende die Eingabe hier unverändert erneut, damit sie nur einmal gespeichert wird.',
  AirmiusLanguage.en =>
    'Confirmation is missing. Retry here without changing your entry to avoid saving it twice.',
  AirmiusLanguage.fr =>
    'Confirmation manquante. Réessaie ici sans modifier ta saisie pour éviter un doublon.',
  AirmiusLanguage.ar =>
    'لم يصل التأكيد. أعد الإرسال هنا دون تغيير البيانات لتجنّب تكرار الحفظ.',
};

// Keep only the last unconfirmed attempt, in memory, separately for each form.
class PendingSubmission {
  String? _body;
  String? _id;

  String forPayload(Map<String, dynamic> payload) {
    final body = jsonEncode(payload);
    if (_body != body) {
      final random = Random.secure();
      _id = List.generate(
        16,
        (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0'),
      ).join();
      _body = body;
    }
    return _id!;
  }

  void clear() {
    _body = null;
    _id = null;
  }
}
