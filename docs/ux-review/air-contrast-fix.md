# Air-Kontrast in der Weboberfläche verbessert

Stand: 28.11.2026. Die Empfehlung aus dem Layoutvergleich ist nun für die primären Air-Schaltflächen im Produkt umgesetzt.

`tailwind.config.js` und `resources/design-tokens.json` verwenden als primären Buttontext `#0c1016`, einen bereits vorhandenen dunklen Farbwert. Auch der Hover-Text im Tailwind-Theme erhält diese Farbe. Die blauen Hintergründe bleiben erhalten. Vier fest weiße Beschriftungen bzw. aktive Seitenzahlen in `MailCenterSendersPanel.vue` und `MailCenterDeliveryLog.vue` verwenden nun `text-buttonTextPrimary`, damit sie der ausgewählten Palette folgen.

| Zustand | Vorher | Jetzt |
| --- | --- | --- |
| Normal, Hintergrund `#0ea5e9` | Weiß, 2,77:1 | `#0c1016`, 6,88:1 |
| Hover, Hintergrund `#0284c7` | Weiß, 4,10:1 | `#0c1016`, 4,66:1 |

Damit wird für diese deckenden Farbpaare das Ziel von mindestens 4,5:1 für normalen Text erreicht. Der ursprüngliche Layoutentwurf zeigt alternativ `#102033` auf unverändert hellem Blau (5,94:1). Für das Produkt wurde bewusst der dunklere vorhandene Wert gewählt, weil er zusätzlich auf dem bestehenden dunkleren Hover-Blau ausreichend Kontrast erreicht. Das ist relevant für Komponenten, die beim Hover nur den Hintergrund wechseln.

Nachweise: `tests/Frontend/airThemeContrast.test.mjs` lädt die tatsächliche Tailwind-Konfiguration und die Design-Tokens und berechnet die Kontraste für Normal-/Hoverzustände. Gesamte Node-Frontend-Suite: **161 Tests bestanden**. Abschließender Vite-Build mit separatem Ausgabeordner `artifacts/ux-review/followup-build`: erfolgreich. `git diff --check`: erfolgreich (nur bestehender Zeilenendenhinweis für die fremd bearbeitete Mobile-Testdatei).

Logs: `artifacts/ux-review/frontend-followup.log`, `artifacts/ux-review/build-followup.log`. Keine erneute Browserabnahme und keine vollständige Kontrastzertifizierung aller Themes oder sämtlicher Elemente. Keine Veröffentlichung, keine Änderung produktiver Daten. Bereits vorhandene fremde Änderungen bleiben erhalten.
