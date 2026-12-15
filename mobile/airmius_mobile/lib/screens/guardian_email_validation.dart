import '../core/airmius_l10n.dart';

String? guardianEmailError(
  AirmiusScope scope,
  String? accountEmail,
  String guardianEmail,
) {
  final guardian = guardianEmail.trim().toLowerCase();
  if (guardian.isEmpty) return scope.t('profileGate.minorValidation');
  if (guardian != accountEmail?.trim().toLowerCase()) return null;

  return switch (scope.language) {
    AirmiusLanguage.de =>
      'Die E-Mail-Adresse der erziehungsberechtigten Person muss sich von deiner eigenen unterscheiden.',
    AirmiusLanguage.en =>
      'Your guardian must use a different email address from yours.',
    AirmiusLanguage.fr =>
      'L’adresse e-mail du responsable légal doit être différente de la vôtre.',
    AirmiusLanguage.ar => 'يجب أن يختلف البريد الإلكتروني لولي الأمر عن بريدك.',
  };
}
