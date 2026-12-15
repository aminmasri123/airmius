# T34-10 · Sichtbarkeit von Vereinskonten in der Auszahlungsverwaltung

15.12.2026 · Runde 39, Arbeitsbaum `chat-upload-hotfix`. Ergänzender Nachweis zu T33-15 für den Web-GET `/admin/commerce/club-payouts` und die zugehörige Inertia-Seite.

## Befund

`ClubPayoutController::index` gab für jedes offene oder bestätigte Vereinskonto den Inhaber und die vollständige IBAN aus. Auch bei einer leeren Liste von Verkaufspositionen oder beim Blättern waren unbenötigte Konten in der Inertia-Antwort enthalten. Die Vue-Seite zeigte nur Teile davon an und suchte für vorbereitete Positionen zunächst das erste bestätigte Konto eines Vereins. Die drei neuen Laravel-Tests schlugen vor der Korrektur fehl.

## Änderung

* Die Kontoprüfung umfasst jeweils 20 offene Konten. Bei einer zulässigen Prüfung bleiben Inhaber und IBAN sichtbar. Wer ein Konto selbst eingereicht hat, sieht für diesen Prüfauftrag Verein, Status und den Hinweis auf eine zweite Person. Das bereits bestehende Verbot der Eigenprüfung gilt weiter.
* Verkaufspositionen behalten die Seitengröße 50. Eine unvorbereitete Position benötigt für ein bestätigtes Konto nur ID, Vereinszuordnung, Vereinsname und Status. Vollständige Bankdaten erscheinen für bestätigte Konten ausschließlich bei einer vorbereiteten Position der aktuellen Seite, deren Verein und hinterlegte Konto-ID beide übereinstimmen. Bereits bezahlte Positionen rechtfertigen keine Anzeige.
* Die Ansicht verwendet bei vorbereiteten Positionen exakt das zugeordnete bestätigte Konto. Bei einer abweichenden Zuordnung zeigt sie einen Prüfhinweis ohne Zahlungsaktion. Die beiden Seitennavigationen erhalten jeweils die andere Seite. Für veraltete Seitenzahlen wird die letzte belegte Seite geladen.
* Der Zugriff bleibt an `subscriptions.manage` gebunden. Kontohinterlegung, Prüfung, Zahlungsvorbereitung, Freigabe und Buchungslogik blieben serverseitig unverändert. Es wurden weder Bestandsdaten noch Rollen geändert.

## Lokale Prüfungen

PHP 8.4.27 mit PHPUnit 11.5.56, isolierter Testschlüssel, `APP_ENV=testing`, SQLite `:memory:`, leere DB-URL, Mail und Cache im Speicher. Die synthetischen Kontowerte dienen der Prüfung der tatsächlich an den Browser serialisierten Daten. Der Bestandsfall erzeugt nur lokale Testbuchungen in der flüchtigen Datenbank. Es gab keine Bank- oder Anbieteraufrufe und keine tatsächlichen Zahlungen.

```powershell
# In der vorbereiteten isolierten Testumgebung, pro Lauf ein neuer TEST_TOKEN
$env:TEST_TOKEN='r39payvis02'
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap scripts/qa-route-observer.php --do-not-cache-result --filter '/ClubPayoutVisibilityTest|ClubPayoutAccountTest|test_admin_screen_requires_the_right_permission with data set #0/' tests/Feature/ClubPayoutVisibilityTest.php tests/Feature/ClubPayoutAccountTest.php tests/Feature/UiEntryPointTest.php

# Lokale Playwright-Konfiguration mit drei Edge-Projekten, ohne Webserver
node node_modules/@playwright/test/cli.js test -c tmp/qa39lists/playwright.config.cjs tests/Browser/club-payout-visibility.spec.cjs --output tmp/qa39lists/payout-results --max-failures=1
```

**Laravel 5/5, 199 Assertions.** Die Antworten wurden mit fehlendem Recht, offenem Eigen- und Fremdantrag, bestätigtem Konto ohne Position, fremder Verknüpfung, zwei Konten desselben Vereins, ersetztem bzw. abgelehntem Konto, abgeschlossener Position und einer Position der Folgeseite geprüft. Weitere Prüfungen umfassten 21 offene Konten, 51 offene Positionen, beide Linkrichtungen, veraltete Seiten und das Wegfallen der letzten Prüfung. Der vorhandene Test zur einmaligen Buchung und der Inertia-Berechtigungstest bestanden ebenfalls. Beim CLI-Start erschienen zwei Hinweise zu veralteten Session-Einstellungen.

**Edge 3/3** bei 1440 × 900, 768 × 1024 und 390 × 844. Die echte Vue-Komponente wurde mit synthetischen Props und lokalem Inertia-Ersatz montiert. Der Test prüft die Eigenprüfung, eine zulässige Bestätigung, die passende Kontonummer bei mehreren Konten, den Schutz bei abweichendem Verein, die erforderliche Bankreferenz, beide Navigationslinks sowie die IDs für Vorbereitung und Verwerfen. Der Ersatz zeichnet nur die vorgesehenen Aktionen auf. Netzwerkzugriffe sind gesperrt.

## Grenzen

Der Browserlauf prüft die Komponente getrennt vom Laravel-Lauf, ohne angemeldete Echtserversitzung oder vollständige Layoutprüfung. Für tatsächlich sichtbare und berechtigte Prüfungen und Zahlungsvorbereitungen sind die Bankdaten weiterhin Teil der jeweiligen Antwort. Andere Web- und API-Antworten, Flutter, Logs, frühere Browserdaten und T34-10 insgesamt werden durch diese Einzelprüfung nicht abgedeckt.
