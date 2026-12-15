# Einwilligungen bei Konto- und Sitzungswechsel

15.12.2026 · Runde 25 · Ergänzung zu [Modul 17](module-17.md) und zur [Prüfhypothese vom 14.12.2026](ergaenzungen/module-17.md). Lokaler Arbeitsbaum, Windows, ausschließlich synthetische Konten. Schwerpunkt T02-06, ergänzende Sitzungstests im Datenschutzbereich.

## Bestätigte Befunde

- **Selektives Speichern.** Flutter änderte die ausgewählten Einstellungen per `PATCH /api/v1/settings`. Erst eine zweite Anfrage an `/api/v1/privacy/withdraw-consents` protokollierte die entzogenen Einwilligungen. Im Test schlug die zweite Anfrage mit HTTP 503 fehl. Die erste Änderung war bereits gespeichert. Der Server verzeichnete nach einer alleinigen Einstellungsänderung im Web oder in der App keinen Eintrag `privacy.consent_withdrawn`. Die gesonderte Protokollierung der Produktanalyse deckte die Werbeschalter nicht ab.
- **Gesamtwiderruf.** Der Dialog wurde mit Konto A geöffnet. Die App wechselte vor der Bestätigung zu Konto B. Der synthetische Transport erfasste anschließend den Widerruf von `all` mit der Anmeldung von B. Der zweite Aufruf beim selektiven Speichern verwendete dagegen weiterhin die Anmeldung von A.
- **Reichweite.** Die frühere Dokumentation in Modul 17 trifft auf die Bestätigungsdialoge zu. Web und Flutter nennen die Profilfreigaben im Recruiting ausdrücklich. Die drei einzelnen Schalter betreffen personalisierte Anzeigen, Werbemessung und Produktanalyse. Sie steuern keine Recruiting-Freigaben.

## Korrekturen

Die gemeinsame Einstellungsaktion liest die aktuellen Werte mit einer Zeilensperre. Sie protokolliert die ausdrücklich übermittelten, von aktiv auf inaktiv geänderten Schalter in derselben Transaktion wie die Einstellungsänderungen. Ein erzwungener Fehler beim Schreiben dieses Eintrags rollte auch die Profiländerung und das Ereignis der Produktanalyse zurück. Der anschließende Versuch gelang. Bereits abgeschaltete Kategorien erzeugen beim erneuten selektiven Aufruf älterer Apps keinen zweiten Widerrufseintrag. Ein ausdrücklicher Gesamtwiderruf bleibt auch bei drei inaktiven Schaltern möglich.

Flutter speichert geänderte Felder mit einer Anfrage. Die Ansicht ist an die aktuelle Sitzung gebunden. Bei einem Wechsel wird ein offener Bestätigungsdialog geschlossen. Das neue Konto lädt seine eigenen Daten. Bereits versandte Aufträge können für das ursprüngliche Konto abschließen. Ihre verspäteten Ergebnisse lösen im neuen Konto keine weitere Änderung und keine Erfolgsmeldung aus.

Der Test mit zwei Bewerbungen bestätigt, dass die eigene Profilfreigabe beim selektiven Speichern erhalten bleibt. Der Gesamtwiderruf entfernt die eigenen freigegebenen Profilfelder und den Freigabezeitpunkt. Bewerbung, Status, Kontaktentscheidung und die Freigabe des zweiten Kontos bleiben erhalten.

## Ausgeführte Prüfungen

- Vorher scheiterten die drei neuen Flutter-Tests und die drei neuen Laravel-Tests. Der erste PHP-Nachlauf verglich einmal einen noch ungefüllten Fabrikwert mit dem gespeicherten Standardwert der Profilsichtbarkeit. Der Test liest den Ausgangswert jetzt aus der Datenbank.
- PHP 8.4.27, PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result --no-coverage` mit `SelectiveConsentHandoffTest`, `PrivacyRightsProcessTest`, `ProductAnalyticsPrivacyTest`, `PrivacyCenterTest`, `AdConversionConsentTest`, `RecruitingOpportunityContextTest`, `SettingsIsolationTest` und `SettingsLazyLoadingTest`. 42 Tests und 644 Assertions bestanden. Zwei bekannte PHP-Startwarnungen zu alten Session-INI-Optionen.
- Flutter mit `--no-pub --concurrency=1` für `privacy_consent_handoff_test.dart`, `privacy_center_withdraw_test.dart`, `privacy_withdraw_dialog_test.dart` und `settings_isolation_test.dart`. 11/11 bestanden, einschließlich englischem Kontowechsel und arabischem RTL-Dialog bei 1,6-facher Schriftgröße. Zusätzlich `widget_test.dart --plain-name "privacy center"` 1/1. Analyse der drei geänderten Dart-Dateien ohne Befund.
- Edge über Playwright mit `-c tmp/qa15-nutrition/routes.config.cjs tests/Browser/consent-handoff-live.spec.mjs`, lokaler Instanz `127.0.0.1:44913` und dem bestehenden Seed `seed-routes`. 3/3 bestanden bei 1440 × 900, 768 × 1024 und 390 × 844. Personalisierten Anzeigen und Produktanalyse zugestimmt, nur Anzeigen ausgeschaltet, nach Neuladen die Analyse weiterhin aktiv. Bestätigungstext auf alle vier Folgen geprüft. Abbruch ohne Anfrage. Nach Bestätigung genau ein Gesamtwiderruf und dauerhaft deaktivierte Analyse.

Die Serveränderung muss vor der neuen App verfügbar sein, damit einzelne Abschaltungen im selben Schritt protokolliert werden. Keine Datenbankmigration und keine neuen personenbezogenen Felder. Getrennte lokale Web-, Server- und Widgettests. Keine reale App-Sitzung, keine parallelen Geräte, kein Nachweis zur Ungültigkeit alter Sitzungstokens nach Netzfehler oder zum physischen App-Neustart. Die Fälle T01-07, T01-12 und T34-10 werden durch diesen Teillauf nicht vollständig neu bewertet.
