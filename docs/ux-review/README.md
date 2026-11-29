# AIRMIUS: Admin zuerst

Stand: 28.11.2026. Die Untersuchung nutzt das vorhandene Laravel/Vue-Projekt und die Flutter-App unter `mobile/airmius_mobile`. Die vom Auftrag genannte Umsetzung von 80 % ist eine Ausgangsangabe, keine nachgemessene Funktionsabdeckung.

## Getrennte Arbeitsbereiche

Die drei Chats arbeiten im bestehenden Checkout mit getrennten Zuständigkeiten, nicht in isolierten Git-Worktrees. Dadurch stehen Änderungen unmittelbar gemeinsam zur Verfügung.

| Chat | Zuständigkeit | Ergebnis |
| --- | --- | --- |
| Admin-Oberfläche und Navigation optimieren | Admin-Einstieg und spezifische Komponenten | [Umsetzung](admin-implementation.md) |
| App-Abgleich und UX-Layoutvergleich | App-Referenz, Farben, Alt/Neu und Layoutmuster | [Designvergleich](design-reference.md), `artifacts/ux-review/design/` |
| Webseiten und Funktionen systematisch prüfen | Routeninventar, Rollen, Tests und Abdeckung | [Funktionsprüfung](functional-audit.md), `artifacts/ux-review/qa/` |

Die erste Umsetzung, der Designvergleich und das Funktionsaudit sind abgeschlossen; die dokumentierten Prüfgrenzen bleiben bestehen. Die Gesamtprüfung ist keine vollständige Browser- oder Produktionsfreigabe.

## Fortsetzung: bestätigte Befunde beheben

- [Air-Kontrastkorrektur](air-contrast-fix.md): tatsächliche Web-Tokens und vier Admin-Mailcenter-Beschriftungen korrigiert; 161 Frontendtests und Build bestanden.
- [Login-Sperrentests](lockout-test-fix.md): Datenbankfixtures repariert, 13 Authentifizierungs-/Resettests mit 110 Assertions bestanden.
- [GPX-Import und Export](gpx-fix.md): fehlende Web-/API-Endpunkte einschließlich Sichtbarkeitsschutz ergänzt; 55 Tests mit 1.032 Assertions bestanden, drei zusätzlich ausgewählte SMTP-Fälle übersprungen. Sichtbare Importformularanbindung bleibt offen.

## Abnahmekriterien

- Administratoren erkennen ihren Bereich und erreichen die erlaubten Fachbereiche ohne versteckte horizontale Navigation.
- Ein kompakter Einstieg priorisiert offene Arbeit. Umfangreiche Listen, Filter und Details bleiben erreichbar.
- Tastaturfokus ist sichtbar; Bereichswechsel funktionieren mit Tastatur und Touch.
- Ladefehler werden verständlich angezeigt. Bereits geladene Inhalte dürfen einen fehlgeschlagenen Aktualisierungsversuch nicht verdecken.
- Die mobile Darstellung wird bei schmaler Breite und vergrößertem Text geprüft. Tabellen dürfen gezielt horizontal scrollen, die gesamte Seite soll dies nicht benötigen.
- Statusinformationen besitzen lesbare Bezeichnungen zusätzlich zur Farbe.
- Rollen und Berechtigungen bleiben serverseitig geschützt. Die neue Navigation darf keine zusätzlichen Rechte verleihen.
- Testberichte unterscheiden Quellprüfung, automatisierte Tests, Browserprüfung und externe bzw. produktive Integrationen.

Für normalen Text gilt als Kontrastziel mindestens 4,5:1; für große Schrift 3:1 ([W3C, Contrast Minimum](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html)). Für wichtige Touch-Bedienelemente wird eine komfortable Größe von 44–48 CSS-Pixeln empfohlen. Das ist ein Gestaltungsziel; WCAG 2.2 AA fordert grundsätzlich 24 × 24 CSS-Pixel mit definierten Ausnahmen ([W3C, Target Size Minimum](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum)).

## Grenzen

`docs/native-admin-parity.md` beschreibt ausdrücklich nur teilweise Web-/Flutter-Parität. Ein übernommenes App-Muster ist daher noch kein Nachweis, dass alle zugehörigen Webfunktionen vollständig oder fehlerfrei sind. Ein erfolgreicher Build ersetzt ebenso wenig eine Prüfung angemeldeter Nutzerabläufe, realer Geräte oder externer Anbieter.
