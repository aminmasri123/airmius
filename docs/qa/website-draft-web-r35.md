# T45-06 · Private Anhänge im Websiteentwurf

15.12.2026 · Runde 35 · Webkomponente im lokalen Arbeitsbaum

## Fachlicher Abgleich

Die Prüfmatrix verlangt zwei Anhänge vor der Einreichung. Der bisherige Nachweis aus [Modul 18, Runde 28](module-18.md) dokumentiert für diesen Zeitpunkt ein fehlendes Dateifeld und HTTP 409 für eine Nachricht mit Anhängen. Die Freigabe für Runde 35 ergänzt einen ausdrücklichen Speichervorgang für Dateien im Entwurf. Die bestehende Sperre für Kommentare gilt weiterhin.

Die Oberfläche nutzt die vom Server gelieferte Berechtigung `can_manage_draft_files` im Status `draft`. Dort erklärt sie, wer die Dateien bis zur Einreichung sehen kann und dass die zuständige Verwaltung beim Absenden Zugriff auf alle gespeicherten Dateien erhält.

- **Dateien privat speichern** überträgt `draft_files=1`, die Dateien und einen `request_key`. Es gibt kein Nachrichtenfeld und keine Statusänderung. Bei einem fehlgeschlagenen Versuch bleibt der Schlüssel für dieselbe Auswahl erhalten.
- **Auswahl verwerfen** löscht die lokale Auswahl. Gab es bereits einen Sendeversuch mit unklarem Ausgang, gleicht die Seite den Entwurf erneut ab. So kann der Benutzer bereits gespeicherte Dateien vor der Einreichung prüfen.
- **Datei entfernen** fragt unter Nennung des Dateinamens nach. Erst die Zustimmung löst das Löschen der einzelnen Datei mit Projekt- und Anhangs-ID aus.
- **Anfrage absenden** bleibt bei laufenden Vorgängen, offener Bearbeitung sowie ausstehender oder ungültiger Dateiauswahl gesperrt. Erst diese Aktion ändert den Status. Die eingereichten Dateien sind im Verlauf weiter verlinkt. Die Löschaktion entfällt.
- Beim Projekt- oder Kontowechsel verwirft die Komponente die bisherigen lokalen Eingaben und lädt neu. Eine späte Antwort für den vorigen Kontext darf die neue Ansicht weder ersetzen noch deren Dateiauswahl löschen.

## Lokale Prüfung

Unter Windows mit lokalem Edge, synthetischen Dateien, Vue-SFC-Kompilierung, Tailwind und abgefangenen Browseranfragen. Das Komponentenverfahren simuliert die Projekt-API und die Inertia-Sitzung. Es verwendet das tatsächlich eingebundene Sprachmodul.

```powershell
$env:TEST_TOKEN='r35-website'
$env:WEBSITE_TEST_CHANNEL='msedge'
node --test --test-concurrency=1 tests/Browser/website-draft-files.test.cjs
```

**10 von 10 Tests bestanden.** Die ersten vier liefen mit 150 % Schrift. Geprüft wurden sechs abgewiesene Dateien, zwei zulässige Dateien mit langem Unicode-Namen, gesperrte Einreichung, Wiederholung bei Verbindungsfehler mit identischem Schlüssel, Abbruch und Bestätigung beim Entfernen, ausdrückliche Einreichung und der verbleibende Downloadlink. Nach dem Speichern lag die Dokumentbreite innerhalb der Fensterbreite. Die sichtbaren Dateiformate stimmen mit der Auswahlliste des Eingabefelds überein.

| Sprache | Breite × Höhe | Ergebnis |
| --- | --- | --- |
| Deutsch | 320 × 640 | Bestanden |
| Französisch | 640 × 320 | Bestanden |
| Arabisch, RTL | 390 × 844 | Bestanden |
| Englisch | 768 × 1024 | Bestanden |

Zwei weitere Tests decken einen verzögerten Upload beim Projektwechsel, eine verspätete Leseantwort nach Kontowechsel sowie einen zunächst unbekannten Speicherstand und einen fehlgeschlagenen Löschversuch mit Wiederholung ab.

## Nachprüfung zu T34-05, T35-12 und T45-06

Am 15.12.2026 blieb beim Nachladen von Seite zwei ein Link von Seite eins bestehen, obwohl der simulierte zweite Bearbeiter die Datei entfernt und die Anfrage eingereicht hatte. Die Oberfläche bezeichnete den alten Anhang als eingereicht. Der Test belegte einen veralteten Link. Ein erfolgreicher Download oder fremder Datenzugriff wurde dadurch nicht nachgewiesen.

Vier neue Gegenproben schlugen vor der Ergänzung fehl und bestanden danach mit demselben Testbefehl.

1. Bei Statuswechsel während des Blätterns verwirft die Komponente die alte Liste und lädt Seite eins neu. Die entfernte Datei verschwindet.
2. Auch bei unverändertem Status und geänderter Dateirevision beginnt die Liste wieder auf Seite eins.
3. Ein Upload ohne eindeutige Bestätigung lässt die Auswahl und die Einreichungssperre bestehen. Beim Neuladen bleibt eine gleichnamige Datei mit anderem Schlüssel von dieser Auswahl getrennt. Erst ein eigener Eintrag mit identischem `request_key` bestätigt den Upload. Im Test wurde genau ein POST gesendet. Eine bewusst neu getroffene Auswahl bleibt ein neuer Upload.
4. Beim Absenden überträgt das Web die zuletzt geladene `draft_files_revision`, sofern vorhanden. Bei HTTP 409 mit `draft_files_changed` lädt es den Entwurf erneut, zeigt die zwischenzeitlich eingestellte Datei und fordert zur Prüfung auf. Erst der zweite ausdrückliche Klick sendet die aktualisierte Revision. Bei fehlender Revision lässt der aktuelle Server nur eine Einreichung ohne Anhänge zu.

Die Sammelfälle T34-05 und T35-12 bleiben für weitere Rückwege offen. Die Tests simulieren verspätete Antworten und parallele Änderungen, keine Offline-Sitzung über einen vollständigen Browserneustart.

**Grenzen.** Der Komponententest belegt die Bedienung und die gesendeten Felder. Echte Dateispeicherung, autorisierte Downloads, Posteingang, Benachrichtigungen und Antwort der Verwaltung sind Gegenstand der getrennten Laravel- und Browserprüfung. Keine Aussage über native Geräte oder echte Dateien von Vereinsmitgliedern.

## Dateien

- `resources/js/Components/Commerce/WebsiteProjectConversation.vue`
- `resources/js/composables/useWebsiteProjectCopy.js`
- `tests/Browser/website-draft-files.test.cjs`
- `docs/qa/website-draft-web-r35.md`
