# Mahlzeiten im Web · Runde 37

15.12.2026 · T35-12, T35-01 und T35-02 · Lokaler Windows-Arbeitsstand. Der Nachweis gilt für das Web-Tagebuch einschließlich Laravel und Leseabgleich über die mobile JSON-API. Die drei Querschnittsfälle bleiben für andere Formulare teilweise offen.

## Befunde und Änderungen

- **T35-12.** Der erste Edge-Lauf bei 320 px verließ den 29.03.2026 trotz eingetragenem Titel und Kalorien ohne Rückfrage. Die direkte Schaltfläche „Neu“ führte ebenfalls unmittelbar zum Zurücksetzen. Beim Wechsel zum Ideenbereich blieb die alte Bearbeitungs-ID für einen Trainingsvorschlag im Formular. Die aktive [Inertia-Seite](../../resources/js/Pages/Auth/Dashboard/Nutrition/Index.vue) verwendet jetzt `useDraftLeave`. Bei abgelehntem Wechsel setzt sie auch die Datumsauswahl zurück. Ein bestätigter Tabwechsel beendet die Bearbeitung. Ein Trainingsvorschlag beginnt als eigene Mahlzeit. „Abbrechen“ führt zur Übersicht und „Neu“ zu einem leeren Formular. Der Vergleich mit dem ursprünglichen Stand bleibt im Speicher der Seite.
- **T35-01.** Der Editor prüft Pflichttext und Unicode-Länge mit der gemeinsamen Eingabehilfe, begrenzt die numerischen Felder und erlaubt bis zu 30 Zutatenzeilen. Ungültige Eingaben lassen sich nicht durch Zuklappen der Details übergehen. Das Buchungsdatum ist direkt im Formular sichtbar. Bei Serverfehlern öffnen sich die Details. Die zentrale Formularhilfe markiert das betroffene Feld und zeigt den bereinigten Servertext bereits an. Der bisherige allgemeine Doppelhinweis entfällt.
- **T35-02.** Der Tagebuch-Eintrag verwendete `truncate`. Ein langer Name konnte dadurch seine unterscheidbare Endung verlieren. Der Titel darf nun umbrechen. Bei Bearbeitung vergleicht der Client jedes Feld mit dem geladenen Eintrag und schickt nur Änderungen per PATCH. So ersetzt eine Umbenennung insbesondere keine gefilterten Zutaten samt möglichen ausgeblendeten Mikronährstoffen.

## Verbundene Nachweise

Für jede Breite legte `seed-members` ein neues synthetisches Konto an. Die [neue Browserprüfung](../../tests/Browser/nutrition-meal-draft-live.spec.mjs) zeichnet alle Schreibanfragen des jeweiligen Testlaufs auf und liest die beiden Tage mit derselben Sitzung über `/api/v1/nutrition` zurück.

| Fall | Geprüfter Ablauf |
| --- | --- |
| T35-12 | Pfeil zum nächsten Tag, direkte Datumsauswahl und Tab „Ideen“ ablehnen. Titel und Tag bleiben erhalten. Tageswechsel bestätigen und leeres Formular am 30.03. vorfinden. Im Browserverlauf Abbruch, bestätigtes Zurück und abgelehntes Vorwärts prüfen. Keine Schreibanfrage. Beim Bearbeiten „Neu“ und „Abbrechen“ jeweils ablehnen und bestätigen. Wiederöffnen zeigt den gespeicherten Eintrag. |
| T35-01 | Leerer Titel, Leerzeichen und unsichtbare Randzeichen blockiert. Ein Zeichen zulässig. Titel, Zutat, Menge und Notiz mit 161, 121, 81 und 1201 Codepoints blockiert. Die Eingaben bleiben vollständig korrigierbar. Grenzwerte 160, 120, 80 und 1200 gespeichert. Fehlendes Datum und 20001 kcal, 1001 g Protein, 10001 ml Wasser ungültig. 20000 kcal, 1000 g und 10000 ml zulässig. Für eine reale Laravel-Ablehnung verlängert der Test ausschließlich den ersten synthetischen POST beim Transport auf 161 Zeichen. Das Feld meldet die Grenze 160, der Eintrag bleibt ungespeichert, der Entwurf erhalten. Wiederholung mit Originalwert erfolgreich. |
| T35-02 | Durchgängige Zeichenfolgen mit Ä, é und abschließendem Emoji in vier Feldern. Vollständiger Titel ohne horizontales oder vertikales Abschneiden. Erneut öffnen und alle vier Werte vergleichen. Der erste PATCH enthält genau `title`. Zweiter PATCH mit Verschieben auf den 29.03., 0 kcal und geleertem Protein und Trainingsbezug. API liefert 0 g und `null`, der 30.03. ist wieder leer. Erneut geöffneter Editor und leeres Folgeformular übernehmen den 29.03. |

## Umgebung und Befehle

Lokaler Teilbuild, Edge über Playwright, PHP 8.4.27, isolierte SQLite unter `tmp/qa15-nutrition`, Port 44913, Prüfung von `/up` auf `X-Airmius-Browser-QA: isolated-sqlite`. Test-Mailer, gesperrte Fremdanfragen und simulierte Lebensmittelsuche und Bildanalyse. Keine externen Konten oder Provider. Die lokalen Hilfsdateien gehören zum separaten Testspiegel. Im regulären QA-Aufbau verwenden die Specs den Standard-Runner und seine isolierten Testkonten.

```powershell
$env:TEST_TOKEN='r37-nutrition'
node tmp/qa15-nutrition/nutrition37build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/responsive34.config.cjs nutrition-meal-draft-live.spec.mjs --project=narrow --project=landscape --project=tablet --project=desktop --max-failures=1
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/diary37.config.cjs diary37-live.spec.mjs --project=narrow --project=landscape --project=tablet --project=desktop --max-failures=1
node --test tmp/qa15-nutrition/recipe37.cjs
php vendor/bin/phpunit --do-not-cache-result tests/Feature/NutritionFeatureTest.php tests/Feature/NutritionRecipeSubmissionTest.php tests/Feature/AccessibilitySmokeTest.php tests/Feature/LocalizationIntegrityTest.php
```

- Der neue Ablauf bestand bei 320 × 640, 640 × 320, 768 × 1024 und 1440 × 900. Vier von vier erfolgreich in 52,3 Sekunden, einschließlich abgelehntem Neuladen per `window.location.reload()`, abgelehntem `history.back()`, bestätigtem `page.goBack()` und abgelehntem `history.forward()`. Alle sichtbaren Eingabefelder und Aktionen im erneut geöffneten Editor lagen horizontal innerhalb des Fensters.
- Die [bestehende Prüfung T10-01 bis T10-08](../../tests/Browser/nutrition-diary-live.spec.mjs) lief auf denselben vier Breiten erfolgreich. Lokale Testkopie nur mit angepasstem Pfad zur Testanmeldung. Die Prüfung umfasst Lebensmittel, Portionskorrektur, getrennte Tage, abgelehnten Trainerzugriff, Barcode, Bildvorschlag mit bestätigtem Verwerfen des bisherigen Produkts, Ziele und Wasser.
- Die [Rezeptprüfung](../../tests/Browser/nutrition-recipe.cjs) mit Vue und simuliertem Router bestand bei 1280 und 360 px. Lokale Testkopie ausschließlich mit Browserkanal Edge.
- PHP mit `APP_ENV=testing`, SQLite `:memory:`, leerer DB-URL, Mailer, Sitzung und Cache im Speicher sowie synchroner Queue. Beim ersten Teillauf fehlte der Anwendungsschlüssel. Nachlauf mit flüchtigem Testschlüssel bestanden, 24 Tests und 387 Assertions.

## Grenzen

Der Schutz für Vor- und Zurückbewegungen innerhalb desselben Dokuments verwendet abbrechbare Ereignisse der Navigation API. Browser ohne diesen Mechanismus, erzwungenes Beenden und Wiederherstellung nach Prozessende sind offen. Keine dauerhafte Ablage privater Entwürfe. Der Lauf prüft die deutsche Oberfläche, die Webliste und die API. Kein Nachweis für Exporte, alle Sprachvarianten, physische Mobilgeräte oder einen echten Anbieter. Die Prüfung zur Umbenennung belegt den sparsamen PATCH. Ein realer Tarifwechsel während einer offenen Webbearbeitung war nicht Gegenstand dieses Laufs.
