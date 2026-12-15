import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

enum MediaPickerFailure {
  cameraDenied,
  cameraUnavailable,
  image,
  files;

  String message(AirmiusLanguage language) {
    final (de, en, fr, ar) = switch (this) {
      cameraDenied => (
        'Der Kamerazugriff ist deaktiviert. Du kannst ihn in den App-Einstellungen erlauben oder ein Bild aus der Galerie wählen.',
        'Camera access is off. You can enable it in the app settings or choose an image from the gallery.',
        'L’accès à la caméra est désactivé. Vous pouvez l’autoriser dans les réglages de l’application ou choisir une image dans la galerie.',
        'الوصول إلى الكاميرا معطل. يمكنك السماح به في إعدادات التطبيق أو اختيار صورة من المعرض.',
      ),
      cameraUnavailable => (
        'Die Kamera ist nicht verfügbar. Versuche es erneut oder wähle ein Bild aus der Galerie.',
        'The camera is unavailable. Try again or choose an image from the gallery.',
        'La caméra est indisponible. Réessayez ou choisissez une image dans la galerie.',
        'الكاميرا غير متاحة. حاول مجددًا أو اختر صورة من المعرض.',
      ),
      image => (
        'Das Bild konnte nicht geöffnet werden. Prüfe den Zugriff in den App-Einstellungen oder wähle ein anderes Bild.',
        'Could not open the image. Check access in the app settings or choose another image.',
        'Impossible d’ouvrir l’image. Vérifiez les autorisations dans les réglages de l’application ou choisissez une autre image.',
        'تعذر فتح الصورة. تحقق من الأذونات في إعدادات التطبيق أو اختر صورة أخرى.',
      ),
      files => (
        'Die Dateiauswahl ist fehlgeschlagen. Versuche es erneut oder wähle eine andere Datei.',
        'File selection failed. Try again or choose another file.',
        'La sélection du fichier a échoué. Réessayez ou choisissez un autre fichier.',
        'تعذر اختيار الملف. حاول مجددًا أو اختر ملفًا آخر.',
      ),
    };
    return switch (language) {
      AirmiusLanguage.de => de,
      AirmiusLanguage.en => en,
      AirmiusLanguage.fr => fr,
      AirmiusLanguage.ar => ar,
    };
  }
}

/// A cancelled native chooser is not an error. Reopen a chooser only when the
/// user requests it and the same session and route are still active.
Future<T?> pickMediaWithRecovery<T>(
  BuildContext context, {
  required Future<T?> Function() files,
  Future<T?> Function()? camera,
  String? fileLabel,
  MediaPickerFailure fileFailure = MediaPickerFailure.files,
  bool Function()? stillCurrent,
}) async {
  final auth = AirmiusServicesScope.of(context).authState;
  final actor = auth.user?.id;
  final token = auth.session?.token;
  final route = ModalRoute.of(context);
  final retry = AirmiusScope.of(context).t('common.retry');
  bool current() =>
      context.mounted &&
      (route?.isCurrent ?? true) &&
      auth.user?.id == actor &&
      auth.session?.token == token &&
      (stillCurrent?.call() ?? true);
  var useCamera = camera != null;
  while (current()) {
    try {
      final result = await (useCamera ? camera!() : files());
      return current() ? result : null;
    } on Exception catch (error) {
      if (!context.mounted || !current()) return null;
      final denied =
          error is PlatformException &&
          (error.code.startsWith('camera_access_denied') ||
              error.code == 'camera_access_restricted');
      final again = await showMediaPickerError(
        context,
        !useCamera
            ? fileFailure
            : denied
            ? MediaPickerFailure.cameraDenied
            : MediaPickerFailure.cameraUnavailable,
        alternative: useCamera ? fileLabel : retry,
      );
      if (!again) return null;
      useCamera = false;
    }
  }
  return null;
}

/// True only when the user explicitly chooses the alternative source.
Future<bool> showMediaPickerError(
  BuildContext context,
  MediaPickerFailure failure, {
  String? alternative,
}) async {
  final scope = AirmiusScope.of(context);
  return await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          scrollable: true,
          content: Text(failure.message(scope.language)),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: Text(scope.t('common.close')),
            ),
            if (alternative != null)
              FilledButton(
                onPressed: () => Navigator.pop(context, true),
                child: Text(alternative),
              ),
          ],
        ),
      ) ??
      false;
}
