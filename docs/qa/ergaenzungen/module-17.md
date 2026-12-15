# Modul 17 – Sitzung und Einwilligung

## 14.12.2026 – Modul 17, ergänzende Integrationsprüfung (c7b9165e1)

Arabisch-indische und erweiterte arabisch-indische Ziffern für numerische 2FA-Codes in Web und Flutter sowie den Web-Elterncode vereinheitlicht. Webformulare sperren paralleles Anfordern und Bestätigen.

Windows, lokale synthetische Eingaben. T01-10, T32-01 und T46-05 teilweise geprüft. Node --input-type=module mit assert.equal gegen resources/js/services/securityCode.js und flutter test --no-pub --concurrency=1 test/security_code_test.dart bestanden (3 JS-Assertions, 1 Flutter-Test). Eingaben ٠۱۲٣٤٥ → 012345, ۶۷۸۹٠١ → 678901 und 00a-2 unverändert. Offline mit process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Windows-Symlinkfehler bei pub get, weitere Flutter-Tests nicht gestartet. Kein Browser- oder Laravel-Lauf (node_modules und vendor fehlen).

### Statische Nachverfolgung

AirmiusAuthState entfernt den lokalen Challenge-Token auch nach fehlgeschlagenem Server-Logout. Serverseitige Tokenungültigkeit bei Netzfehler ist damit nicht belegt. Recovery-Codes durchlaufen die neue Ziffernumwandlung nicht.

Settings/Index.vue und privacy_consent_center_screen.dart senden beim Gesamtwiderruf all. UserPrivacyController und Api/V1/PrivacyController übergeben den angemeldeten Nutzer an UserPrivacyRightsService::withdrawConsents. Die Transaktion entfernt auch Recruiting-Freigaben für dessen user_id. Die Clients setzen drei Werbe- und Analyseschalter zurück. Beim selektiven Speichern in Flutter erfolgen Settings-Update und Widerruf getrennt. Ein Teilfehler ist eine Prüfhypothese.

### Offen

T02-06, T01-07/12 und T34-10 mit zwei synthetischen Konten prüfen. Während des Widerrufs Sitzung wechseln und den zweiten Request in PrivacyConsentCenterScreen._save unterbrechen. Persistenz, Protokoll und erneutes Laden prüfen. In beiden Dialogen Umfang einschließlich Recruiting abgleichen. Keine vollständige Matrixabnahme, keine Geräte-, RTL-, Rollen- oder Familienprüfung nach Eingrenzung des Auftrags.
