# Admin-Einstieg: Umsetzung und Prüfung

Stand: 28.11.2026

## Bereich und Regeln

Keine AGENTS.md im Projekt (ohne Abhängigkeiten/Worktrees) oder den geprüften übergeordneten Verzeichnissen gefunden. Ausgangsstatus: nur `.tools/` untracked. Exklusiv geändert wurde `resources/js/Pages/Auth/Dashboard/Admin/Operations/Index.vue`; gemeinsame Layouts, globale Styles, Routen, Berechtigungen und Flutter-Dateien wurden nur gelesen. Keine produktiven Datenänderungen, kein Deployment.

## Reale Einstiegspunkte und Referenz

`useAirmiusShellNavigation.js` wählt `/admin/operations` als Operations-Einstieg bei `admin.operations.view`; andere Berechtigungen führen weiterhin zu ihren bestehenden Fachbereichen. `/admin/operations` rendert die hier geänderte Seite über `AdminOperationsController`; Arbeitsräume und Ziel-URLs kommen weiterhin vom Server. Die allgemeine Rollenübersicht unter Workspaces ist keine exklusive Admin-Startseite und wurde nicht verändert.

Flutter: `AdminCenterScreen` führt zu `AdminWorkspaceScreen`. Dessen sichtbare, beschriftete und berechtigungsabhängige Bereichsauswahl dient als Referenz. Keine zusätzlichen privilegierten Ziele wurden clientseitig ergänzt.

## Befunde und Änderungen

- Horizontales Band mit mindestens 15rem breiten Arbeitsräumen versteckte weitere Bereiche auf Mobilgeräten. Jetzt ein sichtbares Raster: eine Spalte mobil, drei ab mittlerer Breite, ohne feste Mindestbreite.
- Kompakterer Kopf und zweispaltige Kennzahlen auf kleinen Geräten sparen Platz.
- Tabs haben jetzt roving tabindex, zugeordnetes Panel, Ladezustand und Pfeiltasten/Home/End; Pfeilrichtung berücksichtigt RTL. Fokus wird mit der Auswahl verschoben.
- Ausgewählter Bereich verwendet fest aufeinander abgestimmte Slate-Hintergrund-/Textfarben, unabhängig von `.theme-dark`, `.theme-air` oder anderen globalen Theme-Variablen. Der zusätzliche sichtbare Fokusrahmen ist ausschließlich lokal definiert. Kein unpassendes `dark:` für die neue Auswahlgestaltung.
- Filterbeschriftungen bleiben sichtbar; die starre Mindestbreite entfällt. Reset verwendet den vorhandenen übersetzten Schlüssel `Filter zurücksetzen`. Trefferzahl wird als Status angekündigt.
- Fehlgeschlagene Aktualisierungen zeigen Fehler, Cache-Hinweis und Wiederholen auch dann, wenn ältere Daten bereits vorhanden sind.
- Falltitel umbrechen statt abgeschnitten zu werden; Fachbereichslinks haben mindestens 44px Höhe.
- Bestehende Datenprojektion, Übersetzungen, serverseitige Freigaben, Cache, Lazy Loading und Fachlinks bleiben erhalten.

## Verifikation

- Vite-Produktionsbuild nach Änderungen erfolgreich; abschließender Build mit separatem Ausgabeordner unter `artifacts/ux-review/admin/build`. Log: `artifacts/ux-review/admin/build.log`. Hinweis des Tools: Browserslist-Daten sind veraltet.
- `node artifacts/ux-review/admin/check-navigation.mjs`: sechs Fälle erfolgreich (LTR/RTL, Wraparound, Home/End, Fokus und Auswahl). Dies ist ein isolierter Logikcheck, kein Browser-/Screenreader-Test.
- `git diff --check`: erfolgreich.
- Bestehender `AdminOperationsCenterTest` versucht: Standard-PHP ohne mbstring scheitert. Auch mit aktivierten Erweiterungen bzw. QA-php.ini scheitert PHPUnit vor den Tests mit „Cannot open bootstrap script … vendor/autoload.php“, obwohl der Pfad im Dateisystem vorhanden ist. Kein erfolgreicher Berechtigungs-/Backend-Test behauptet. Log: `artifacts/ux-review/admin/php-test.log`.
- Der erste Build schrieb nach public/build. Eigene erzeugte Dateien wurden entfernt und die zuvor sauberen versionierten Build-Dateien exakt aus HEAD wiederhergestellt. Keine beabsichtigten Änderungen in public/build.

## Grenzen

Keine authentifizierte Browserprüfung, Screenshots, reale Größenmessung, Screenreaderprüfung oder vollständige Kontrastprüfung aller bestehenden Elemente. Die lokale Farbpaarung der aktiven Tabs ist explizit hell auf dunkel; bestehende Kennzahlen-, Prioritäts- und globale Themefarben wurden nicht umgestaltet. Die nicht operativen Admin-Fallback-Einstiege und globale Navigation sind unverändert, da sie außerhalb dieses exklusiven Implementierungsbereichs liegen. Neue allgemeine Admin-Hub-Routen wurden nicht eingeführt.
