# Airmius – UI/UX-Richtlinien

## Gemeinsame Bausteine und Konventionen

| Bereich | Maßgebliche Stellen |
| --- | --- |
| Web-Rahmen und Navigation | [AppLayout.vue](../resources/js/Layouts/AppLayout.vue) mit Rollen- und Arbeitsbereichskontext. Öffentliche Ansichten liegen unter [Pages/Guest](../resources/js/Pages/Guest). |
| Web-Themes und Layout | [design-tokens.json](../resources/design-tokens.json), [Tailwind](../tailwind.config.js), [app.css](../resources/css/app.css) und vorhandene Themes, unter anderem Dark, Air und Vital. |
| Formulare und Dialoge | [Gemeinsame UI-Komponenten](../resources/js/Components/UI), [DateInput](../resources/js/Components/DateInput.vue), [DialogModal](../resources/js/Components/DialogModal.vue), [ConfirmationModal](../resources/js/Components/ConfirmationModal.vue) und [Formularfeedback](../resources/js/services/formFeedback.js). |
| Flutter | [Theme](../mobile/airmius_mobile/lib/core/airmius_theme.dart), [Accessibility Scope](../mobile/airmius_mobile/lib/core/airmius_accessibility_scope.dart), [Widgets](../mobile/airmius_mobile/lib/widgets) und [Navigation/Deep Links](../mobile/airmius_mobile/lib/navigation). |
| Übersetzungen | [Vue-Kataloge](../resources/js/lang), [Servertexte](../lang), [Flutter-Lokalisierung](../mobile/airmius_mobile/lib/core/airmius_l10n.dart). DE, EN, FR und AR mit RTL prüfen. |

## Gestaltung und Bedienung

- Bestehende Komponenten, Theme-Tokens und semantische Farben zuerst einsetzen. Ein Arbeitsbereich zeigt seine Rolle, den aktuellen Vereins-/Teamkontext und die nächste fachliche Aktion eindeutig. Gleichartige Aktionen erhalten konsistente Bezeichnungen und Zustände.
- Desktop nutzt vorhandene Navigation und Platz für Tabellen oder geteilte Ansichten. Auf dem Tablet Werkzeuge, Filter und Aktionen bei geänderter Spaltenzahl und Ausrichtung erreichbar halten. Auf dem Smartphone Inhalte priorisieren und einspaltig anordnen. Dichte Tabellen brauchen einen bewusst begrenzten Scrollbereich oder eine nutzbare kompakte Ansicht. Die Seite selbst soll ohne horizontalen Überlauf bedienbar bleiben.
- Für betroffene Ansichten Laden, leere Daten, Fehler, Erfolg, fehlende Berechtigung und Tarifgrenzen prüfen. Zustände mit verständlichem Text vermitteln. Nach Fehlern Wiederholung und Korrektur ermöglichen. Validierungsfehler dem Feld zuordnen und Eingaben bei korrigierbaren Fehlern bewahren.
- Formulare haben sichtbare Labels, klare Pflichtfelder und Feldhinweise. Beim Speichern Fortschritt und Doppelklickschutz anzeigen. Für folgenreiche Aktionen Klartext zur Auswirkung und das vorhandene Bestätigungsmuster verwenden. Dialoge bekommen einen zugänglichen Namen, sinnvollen Startfokus, Schließen per Tastatur, wo fachlich möglich, und Rückgabe des Fokus.
- WCAG-2.2-AA als Ziel der bestehenden Abnahme führen. Tastatur und Screenreader, sichtbaren und unverdeckten Fokus, Reflow und Textvergrößerung, ausreichende Kontraste, Touch-Ziele, reduzierte Bewegung und Statusmeldungen in den betroffenen Themes gegenprüfen. Farbkommunikation zusätzlich mit Text oder Symbolen stützen. [Abnahmebedingungen](../resources/release/platform_release_gates.json).
- Daten, Uhrzeit und Währungen im fachlich vorgesehenen Kontext anzeigen. Zeitzonen etwa für Event- und Kalenderdarstellung durchreichen. Übersetzungen, variable Textlängen, arabische RTL-Ausrichtung, Eingaben und gemischte Inhalte kontrollieren.
- Fachberechtigungen im Backend absichern und passende Aktionen im UI widerspiegeln. Rollenwechsel, direkter Link, Rücknavigation und Rechteentzug prüfen. Vertrauliche Inhalte in Vorschau, Listen und Fehlermeldungen berücksichtigen.

## Abnahme auf Web und App

Für responsive Webänderungen bei etwa 360–390 px, 768 px und 1280 px prüfen, zusätzlich an tatsächlich betroffenen Breakpoints. Wesentliche Navigation, Dialoge und breite Tabellen auch im Querformat ausprobieren. Für Flutter je nach Änderung Textskalierung, System-Zurück, Safe Areas, Tastatur, Deep Links und Berechtigungsdialoge auf relevanten Plattformen prüfen. Resultate und getestete Größen in [TEST_RESULTS.md](TEST_RESULTS.md) festhalten.

Für die bisherige Gestaltung und die beschlossene Air-Farbkorrektur siehe [Designvergleich](ux-review/design-reference.md) und [Air-Kontrastkorrektur](ux-review/air-contrast-fix.md). Der Vergleich enthält Entwürfe. Der Korrekturbericht beschreibt den übernommenen Stand für die betroffenen Buttons.
