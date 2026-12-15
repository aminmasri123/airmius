# Runde 34 · Vereinsprofil und Teamanlage auf kleinen Bildschirmen

Stand 15.12.2026 im lokalen Arbeitsbaum. T35-02 und T35-04 sind für die folgenden Wege belegt. Beide Sammelfälle bleiben für weitere Bereiche teilbelegt.

## T35-02 · Identitäten und Export

Im verbundenen Edge-Lauf reichte der lange Vereinsname bei 320 × 640 und 640 × 320 über den sichtbaren Kopf des Vereinsprofils hinaus. Bei 320 Pixeln kürzte die Seitenleiste auch die Namen in Administration, Mitgliederliste und Teamverweis. Eine reine Prüfung des gespeicherten Werts oder der Dokumentbreite hätte das übersehen. Der Test vergleicht die Textgeometrie mit dem sichtbaren Bereich und den Grenzen abschneidender Elternelemente.

Der Profilkopf lässt jetzt nur das Logo ins Titelbild hineinragen. Die Namen können umbrechen, die Spalten und Aktionselemente passen sich der verfügbaren Breite an.

1. Je Lauf mit einem neu erzeugten Besitzerkonto Vor- und Nachnamen im eigenen Profil gespeichert. Der Name enthielt »Zoë«, »Müller«, 83 weitere É und das Ende »Nord🏃«. Den Datenschutzexport über den Browser heruntergeladen und die drei JSON-Werte für Vorname, Nachname und vollständigen Namen exakt verglichen.
2. Den ungetrennten Vereinsnamen mit »MünchenÉ« und »Süd🏅« gespeichert, das Profil neu geladen und Eingabewert, Überschrift sowie Personenverweise geprüft.
3. Ein Tennisteam mit langem Namen von »ÖquipeÉ« bis »Nord🏆« erstellt. Über die Liste ins Teamprofil und über den Vereinslink zurück gewechselt. Die vollständigen Namen in Liste, Profilen und Seitenleiste blieben lesbar.
4. Mit separater Mitgliedssitzung erneut das Vereinsprofil geprüft. Der Name und der Personenverweis waren lesbar. Die Schaltflächen zur Teamgründung und zum Speichern des Vereinsprofils fehlten wie vorgesehen.

## T35-04 · Eingabe, Abbruch, Auswahl und Weiterleitung

In Edge wurde der Teamdialog mit Fokus im Namensfeld per Escape geschlossen und erneut geöffnet. Danach folgten Eingabe, Sportartsuche, Auswahl und Speichern. Der Dialog und die geprüften Listen und Profile hatten keinen horizontalen Überstand von mehr als einem CSS-Pixel. **4/4** Durchläufe bei 320 × 640, 640 × 320, 768 × 1024 und 1440 × 900. Das Wurzelelement verwendete 150 % Schriftgröße, gemessen mit 24 CSS-Pixeln.

In Flutter meldete der ursprüngliche Dialog bei 160 % Schrift und simulierter Tastatur unten 14 Pixel Überlauf im Hochformat und 102 Pixel im Querformat. Nach der ersten Korrektur lief die nachgelagerte Aktion »Team öffnen« im Hochformat rechts noch 23 Pixel über. Jetzt scrollen Dialogtitel, Felder und Schaltflächen zusammen. Die Auswahllisten erlauben mehrzeilige Einträge. Auf schmalen Flächen kann die Aktion in der Erfolgsmeldung umbrechen und bleibt bis zur Bedienung verfügbar.

Die beiden neuen Widgettests verwenden 320 × 640 mit 240 Pixeln Tastaturabstand und 640 × 320 mit 130 Pixeln Abstand. Sie prüfen Abbrechen ohne Schreibvorgang, erneutes Öffnen, den mehrzeiligen Vereinsnamen, den Ausschluss einer reinen Mitgliedschaft, Tastatureingabe, Auswahl von Tennis und eine erreichbare Speichertaste über dem unteren Bildschirmrand der Eingabe. Genau eine Teamgründung mit passendem Verein, Sport und Namen erreicht das Testdouble. »Team öffnen« führt in den Kader des neu erstellten Teams.

## Testumgebung und Befehle

Windows, lokaler Edge, Laravel mit PHP 8.4 und separater SQLite im Prüfverzeichnis `tmp/qa15-nutrition`, Loopback-Port 44913. Der Test verlangt den Header `X-Airmius-Browser-QA: isolated-sqlite`, nutzt `seed-members` und blockiert externe Browseranfragen und WebSockets. Die temporären Build- und Konfigurationsdateien gehören zum lokalen Spiegel. Im regulären Browserprüfstand nutzt dieselbe Spec standardmäßig den Runner `scripts/browser-qa.mjs` und dessen konfigurierte Bildschirmgrößen.

```powershell
$env:TEST_TOKEN='r34-responsive-clubs'
node tmp/qa15-nutrition/responsive34build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/responsive34.config.cjs club-team-responsive-live.spec.mjs --project=narrow --project=landscape --project=desktop --project=tablet
```

In `mobile/airmius_mobile` bestanden **16/16** Widgettests einschließlich der vorhandenen Teamnavigation, Vereinsabgrenzung und Teamgründung durch Trainer. Die Analyse meldete keine Probleme.

```powershell
$env:TEST_TOKEN='r34-clubs-widget'
flutter test --no-pub --concurrency=1 test/team_responsive_profile_test.dart test/team_navigation_followup_test.dart test/team_workspace_scope_test.dart test/widget_test.dart --name 'team dialog|trainer creates a team inline|team profile and roster|team switch drops cached|team list and reload|T36-11 scroll to team|team navigation keeps|a mismatched club and team|unavailable planning scope|team calendar starts'
flutter analyze --no-pub lib/screens/teams_center_screen.dart test/team_responsive_profile_test.dart
```

**Grenzen.** Deutsche Oberfläche mit synthetischen Konten. Im Web wurde der personenbezogene JSON-Export geprüft. Weitere Exportarten, andere Dialoge und Sprachen bleiben offen. Flutter verwendet einen simulierten Bildschirmtastaturabstand und einen lokalen API-Ersatz. Keine Prüfung auf einem Gerät, mit nativer Tastatur oder mit einer an Laravel angeschlossenen App. Die Rollengegenprobe betrifft die angebotenen Wege, keine erneute Prüfung aller API-Berechtigungen.
