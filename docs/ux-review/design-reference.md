# AIRMIUS: bestehende Gestaltung und kompakter Dashboard-Vorschlag

**Aktualisierung:** Die bestätigten Kontrast- und Bedienprobleme wurden nach ausdrücklicher Freigabe direkt im Quelltext behoben. Maßgeblich ist der Abschnitt „Umgesetzte Korrekturen“ am Ende. Frühere Befunde bleiben als Alt/Neu-Nachweis erhalten.

Stand: 28. November 2026. Grundlage ist der lokale Quellstand während dieser Prüfung, kein Produktionsbesuch. Parallel arbeitende Chats können den Quellstand anschließend verändern. „Alt“ bezeichnet hier den gelesenen Bestand, „Neu“ eine Empfehlung, keine bereits implementierte Produktänderung.

## Ergebnis und Umfang

AIRMIUS braucht für diesen Vorschlag keine neue Markenwelt. Das vorhandene grüne Logo und die vorhandene Vital-Palette bilden die Standardansicht. Die ebenfalls bestehende Air-Palette ist im Muster umschaltbar. Dunkler Text auf hellen Akzentfarben erhöht die Lesbarkeit. Die Arbeitsliste erhält mehr Gewicht; große Einführungskarten, mehrfach wiederholte Zusammenfassungen und lange Nebeninformationen treten zurück.

Das eigenständig lokal öffnbare [HTML-Muster](../../artifacts/ux-review/design/index.html) enthält vier Perspektiven, Suche, Prioritätsfilter und erklärende Demo-Dialoge. Logo und Dateien liegen gemeinsam im Artefaktordner. Keine Installation, kein Backend, kein externer Fontabruf. Alle Namen, Zahlen und Aktivitäten sind ausdrücklich Beispieldaten. Fachaktionen sind nicht angebunden. Der Perspektivwechsel ist keine Authentifizierung oder Rechteumschaltung.

Exklusiv bearbeitet wurden diese Dokumentation und `artifacts/ux-review/design/`. Keine App-Quelldatei geändert, kein Deployment, keine Produktionsdaten gelesen. Bei der Suche nach `AGENTS.md` im Repository einschließlich versteckter Pfade und in den übergeordneten Verzeichnissen bis `C:/` wurde keine solche Datei gefunden. Die explizite Schreibbereichsbegrenzung des Auftrags bleibt maßgeblich.

## Alt/Neu mit Quellbelegen

| Bereich | Alt: im Quelltext belegt | Neu: Empfehlung und Umsetzung im Muster |
|---|---|---|
| Marke | `resources/js/services/logoAssets.js:1` definiert vorhandene Logoassets und wählt helle/dunkle Varianten. Das geprüfte `public/img/logo/Airmius-Logo-Light.png` zeigt grüne Bildmarke und dunklen Schriftzug. | Originaldatei unverändert kopiert; kein neu gezeichnetes Logo. Weiße Logofläche und proportionale Skalierung. |
| Palette | `tailwind.config.js:25` definiert Air; `resources/design-tokens.json` enthält unter `themes.vital` Grün, Weiß und dunkle Neutraltöne. `resources/css/app.css` setzt die entsprechenden Themevariablen. | Vital als **Vorschlagsstandard**, nicht als Behauptung über den aktiven Produktionsstandard. Air als alternative Vorschau. Keine globale Abschaffung anderer Paletten. |
| Web-Button | `tailwind.config.js:34–40`: Air `buttonPrimary=#0ea5e9`, `buttonTextPrimary=#ffffff`, Hover `#0284c7` und weiterhin Weiß. `resources/js/Components/Admin/Subscriptions/AdminUserSubscriptionsTable.vue:71` verwendet `bg-buttonPrimary` mit `text-buttonTextPrimary`. | Air-Blau bleibt; dunkler Text `#102033`. Im Muster bleibt der Hover-Hintergrund gleich, Unterstreichung ergänzt Feedback. Produktänderung muss alle Zustände separat prüfen. |
| Flutter als Referenz | `mobile/airmius_mobile/lib/core/airmius_theme.dart:9` wählt Schwarz/Weiß anhand der Luminanz; Verwendung unter anderem bei `onPrimary` Zeile 300 und Button-Vordergrund Zeile 413. Air-Farbe ist `#0EA5E9`. | Lesbare Vordergrundfarbe als zentrales Prinzip auch für Web übernehmen. Das Muster verwendet die dunkle Air-Textfarbe statt reinem Schwarz, mit nachgewiesen ausreichendem Kontrast. |
| Admin-Einstieg | `resources/js/Pages/Auth/Dashboard/Admin/Operations/Index.vue:121` beginnt mit dunkler großer Einleitung, danach Bereichsauswahl ab 148, Kennzahlen ab 184, eigener Filterblock ab 203 und Fälle ab 239. Die Seite besitzt bereits Such-/Prioritäts-/Quellenfilter und Fehler-/Ladebehandlung. | Kurze Überschrift, drei Kennzahlen, direkt danach Arbeitsliste mit integriertem Filter. Keine Aussage über gemessene Scrollhöhe der laufenden App. Den vorhandenen Daten- und Fehlerfluss bei einer Umsetzung erhalten. |
| Vereins-Cockpit | `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue:591` Onboarding, ab 636 Kennzahlen, ab 656 Kandidaten, ab 681 Beschaffung; ab 703 nächste Aufgaben/Termine und ab 757 ausführlicher Aufgaben-/Kalenderbereich. Sichtbarkeit hängt teilweise von Berechtigungen und Daten ab. | Eine priorisierte Aufgabenansicht, Termine und Mitglieder als eindeutige Ziele. Onboarding bei Bedarf, Detailverwaltung separat. Nicht pauschal behaupten, dass jeder Verein alle Bereiche sieht. |
| Sponsor-Cockpit | `resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue:87` definiert Übersicht, Kampagnen, Partnerschaften, Material und Team & Zugänge. `v-show` ab 497 und begrenzte Listen (`slice(0,4)` ab 557, Kampagnen `slice(0,6)` ab 638) reduzieren bereits die gleichzeitig sichtbaren Inhalte. | Bestehende Abschnittslogik bewahren, Partnerschaften und Kampagnen als nächste Schritte hervorheben. Kurze Seiten sind hier eine Weiterführung vorhandener Muster. |
| Sportler-Einstieg | `resources/js/Pages/Auth/Dashboard/Index.vue:26` enthält acht Standardwidgets, ab 29 vier Standardschnellaktionen. Ab 74 stehen Trainingskennzahlen. | Training, nächster Termin, Dokumentation zuerst; weniger Standardwidgets ist eine Produktempfehlung, keine vorhandene Rollenlogik. |
| Mobile Referenz | Flutter `dashboard_screen.dart:108` baut Hero, Schnellaktionen, Kennzahlen und Widgets als Spalte auf. Ab 589 passt das Statistikraster Spaltenzahl und Seitenverhältnis an Breite und Textskalierung an. | Mobile Reihenfolge nach Wichtigkeit; Karten werden untereinander angeordnet. Keine festen Kartenhöhen. Das Muster ist eine Web-Empfehlung, keine Pixelkopie der Flutter-App. |
| Zugänglichkeit | `resources/css/app.css:9` Skip-Link, ab 27 sichtbarer Fokus, ab 36 reduzierte Bewegung; bereits vorhanden. | Diese guten Grundlagen behalten. Muster: beschriftete Controls, nativer Dialog, sichtbarer Fokus, Textlabel zusätzlich zur Prioritätsfarbe, mindestens 44 px hohe Controls. |

Dateizeilen beziehen sich auf den zum Lesen verfügbaren Stand und sind keine stabilen IDs. Die Flutter- und Web-Paletten sind nicht vollständig identisch: Flutter definiert unter anderem `contrast`, während Web zusätzlich `vital`, `womanly`, `pulse` und `bazaar` enthält. Eine behauptete vollständige Theme-Parität wäre daher nicht belegt.

## Farben und nachvollziehbare Kontraste

Die verwendeten Werte stammen aus vorhandenen Tokens: Vital `#6CC63A`, Buttontext `#151515`, Haupttext `#262827`, Sekundärtext `#5D625F`, Rand `#D7DED7`, weiche Fläche `#EDEDED`. Der Muster-Seitenhintergrund `#F6F8F5` ist der bestehende Vital-Tabellentoken, bewusst als ruhige Seitenfläche eingesetzt; der ursprüngliche Vital-`bg`-Token ist Weiß. Air verwendet `#F7FBFF`, `#102033`, `#5D6B7E`, `#D7E4EF`, `#EAF4FB`, `#0EA5E9`. Fokusblau `#0369A1` existiert bereits in `.theme-air` in `resources/css/app.css:113`. Prioritätstext `#806000` stammt aus Flutters heller Teilnahmefarbe, die Fläche `#FFFAF0` aus der vorhandenen Champion-Palette. Die Kombination ist eine Empfehlung.

Berechnung: Je sRGB-Kanal zunächst `s = Kanalwert / 255`; anschließend `c = s / 12.92` für `s <= 0.04045`, sonst `c = ((s + 0.055) / 1.055)^2.4`. Relative Luminanz `L = 0.2126R + 0.7152G + 0.0722B`. Kontrast `(max(L1,L2) + 0.05) / (min(L1,L2) + 0.05)`. Berechnet ohne Rundung; Anzeige hier auf zwei Stellen gerundet. Vollständige Ergebnisse und Quellcode liegen in [verification.json](../../artifacts/ux-review/design/verification.json) und [verify.mjs](../../artifacts/ux-review/design/verify.mjs).

| Paar: Vordergrund / Hintergrund | Verhältnis | Einordnung |
|---|---:|---|
| Bestand Air: `#FFFFFF` / `#0EA5E9` | 2,77:1 | Unzureichend für normalen Buttontext |
| Bestand Air Hover: `#FFFFFF` / `#0284C7` | 4,10:1 | Unter 4,5:1 für normalen Text |
| Empfehlung Air: `#102033` / `#0EA5E9` | 5,94:1 | Normaler Text erfüllt 4,5:1 |
| Flutter Air: `#000000` / `#0EA5E9` | 7,58:1 | Berechnete Vordergrundwahl erfüllt 4,5:1 |
| Vital Button: `#151515` / `#6CC63A` | 8,50:1 | Bestehendes Tokenpaar erfüllt 4,5:1 |
| Vital Text: `#262827` / `#FFFFFF` | 14,84:1 | Erfüllt 4,5:1 |
| Vital Sekundärtext: `#5D625F` / `#FFFFFF` | 6,22:1 | Erfüllt 4,5:1 |
| Vital Sekundärtext / `#F6F8F5` | 5,82:1 | Erfüllt 4,5:1 |
| Vital Sekundärtext / `#EDEDED` | 5,31:1 | Erfüllt 4,5:1 |
| Air Text: `#102033` / `#FFFFFF` | 16,45:1 | Erfüllt 4,5:1 |
| Air Sekundärtext: `#5D6B7E` / `#FFFFFF` | 5,43:1 | Erfüllt 4,5:1 |
| Air Sekundärtext / `#EAF4FB` | 4,87:1 | Erfüllt 4,5:1 |
| Priorität: `#806000` / `#FFFAF0` | 5,62:1 | Erfüllt 4,5:1 |
| Air Fokus: `#0369A1` / `#FFFFFF` | 5,93:1 | Deutlich sichtbar auf Weiß |
| Air Kartenrand: `#D7E4EF` / Weiß | 1,29:1 | Nur dekorative Trennung, kein alleiniger Controlrand |
| Vital Kartenrand: `#D7DED7` / Weiß | 1,37:1 | Nur dekorative Trennung, kein alleiniger Controlrand |

Deshalb erhalten Eingaben und Buttons im Muster dunkle Konturen in der jeweiligen Haupttextfarbe. Die hellen Kartenränder kennzeichnen keine interaktiven Eingabeflächen. Berechnete Farbpaare belegen keine vollständige WCAG-Konformität: Fokuszustände, Überlagerungen, Schriftvergrößerung, Screenreader und reale Komponenten müssen gesondert geprüft werden. Als Bewertungsmaßstab gilt 4,5:1 für normalen Text, 3:1 für großen Text; siehe [W3C: Contrast Minimum](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html).

## Empfohlene Informationsarchitektur

| Perspektive | Erste Frage | Primärer Einstieg | Vertiefung |
|---|---|---|---|
| Admin | Was muss ich bearbeiten? | Offene Vorgänge mit Priorität und Status | Vereine, Sponsoren, Nutzer; vorhandene Berechtigungsfilter beibehalten |
| Verein | Was steht für unseren Verein an? | Aufgaben und nächste Termine | Mitglieder, Finanzen, Beschaffung, Kandidaten |
| Sponsor | Was braucht meine nächste Entscheidung? | Kampagnen und Partnerschaften | Material, Ergebnisse, Team & Zugänge |
| Sportler | Was mache ich als Nächstes? | Training und Terminantwort | Trainingsplan, Ernährung, Dateien |

Desktop: Navigation links, kompakter Kontextkopf, höchstens drei zusammenfassende Kennzahlen im Muster, Arbeitsliste links und kurze Zugriffe rechts. Unter 1100 px fließen die Nebenbereiche unter die Liste, unter 760 px wird alles einspaltig; Kennzahlen bleiben als kurze Dreiergruppe. Die linke Navigation im Muster enthält nur Sprungziele derselben Seite, keine simulierte globale Produktnavigation. Mobil sind alle zugehörigen Inhalte direkt im Seitenfluss erreichbar. Eine reale Produktnavigation muss bestehende Funktionsbereiche weiterhin zugänglich halten.

Im Produkt sollten Listen zunächst eine begrenzte Menge mit „Alle anzeigen“ und klarer Gesamtzahl darstellen, Suche/Filter beibehalten und Zustände bei Navigation erhalten. Das Muster enthält absichtlich nur drei lokale Beispiele und demonstriert keine Pagination. Keine Informationen durch kleinere Schrift verstecken; lange Erklärungen in aufklappbare Hilfen, kritische Fehler und erforderliche Schritte stets sichtbar. Rollenrechte bleiben serverseitig maßgeblich.

## Prüfung und Grenzen

Ausgeführt: `node artifacts/ux-review/design/verify.mjs` vom Repository-Hauptverzeichnis. Erfolgreich geprüft: JavaScript-Syntax, eindeutige HTML-IDs, auflösbare interne Sprungziele, vorhandene lokale Logodatei, keine externen Ressourcen oder Netzwerkaufrufe im Muster. Kontraste unabhängig aus den Hexwerten berechnet. Die bewusst schwachen historischen Air-Textpaare und dekorativen Ränder werden im Ergebnis als `pass: false` dokumentiert; das Skript verschleiert sie nicht.

Eine Browserprüfung wurde versucht: `cua.createBrowserTab('edge', ...)` meldete „Browser is not available: edge“, die anschließende Inventur lieferte `browsers: []`. Daher keine behaupteten Screenshots, gemessenen Seitenhöhen, Viewport-Checks oder interaktiven Browserergebnisse. Die responsive Gestaltung und Funktionen wurden im Quelltext geprüft; tatsächliches Rendering bleibt offen. Figtree ist als bevorzugte Schrift eingetragen, ohne lokale Fontdatei fällt die Offline-Vorschau auf die Systemschrift zurück.

Vor einer Produktübernahme konkret prüfen: 1440×900 und 390×844 sowie 320 px Breite, 200 % Textvergrößerung, Tastaturbedienung inklusive Dialog/Escape/Fokusrückkehr, Suche mit null Treffern, alle vier Perspektiven und beide Paletten, lange Vereinsnamen, echte Lade-/Fehlerzustände und tatsächliche Rollenrechte. Keine quantifizierte Verbesserung der Seitenlänge behauptet; dazu sind identische Daten und Viewports im Alt-/Neu-Lauf nötig.

### Nachprüfung auf „weiter“

Beim erneuten Versuch war ein In-App-Browser verfügbar. Dieser lehnte die lokale `file:`-Adresse ausdrücklich aufgrund seiner URL-Sicherheitsrichtlinie ab (nur HTTP/HTTPS zugelassen, keine Umgehung über alternative Browseroberflächen). Nach der Ablehnung wurde kein alternativer Browserzugang versucht. Die visuelle Prüfung bleibt deshalb offen; dies ist eine Zugriffsbeschränkung des Prüfwerkzeugs, kein nachgewiesener Fehler des HTML-Musters. Dateibestand und statische Prüfungen wurden erneut kontrolliert. Zur manuellen Ansicht `artifacts/ux-review/design/index.html` aus dem Dateisystem öffnen; `airmius-logo.png` muss im selben Ordner bleiben.

## Erneute Gesamtprüfung auf „prüfe erneut alle Seiten“

Alle **138 Vue-Dateien unter `resources/js/Pages` und 421 gemeinsame Komponenten** wurden vollständig eingelesen, mit dem Vue-SFC-Parser geprüft und nach Kontrast-/Layoutmustern durchsucht. Keine SFC-Parsefehler. Das ist weder ein vollständiger Vue-Build noch ein Laufzeit- oder Funktionstest. Die 138 Dateien enthalten Partials und sind nicht gleichbedeutend mit 138 eindeutig aufrufbaren Routen. Zusätzlich wurden 24 Blade-Dateien und 387 Flutter-Screendateien inventarisiert, aber nicht vollständig fachlich oder visuell geprüft.

Die lückenlose Dateiliste mit Ergebnissen je Seite steht in [page-audit.md](../../artifacts/ux-review/design/page-audit.md). [page-audit.json](../../artifacts/ux-review/design/page-audit.json) enthält Dateihashes, Fundzeilen und Ausschnitte; reproduzierbar mit `node artifacts/ux-review/design/audit-pages.mjs`. Die automatischen Markierungen sind Prüfkandidaten. „Kein Treffer“ ist ausdrücklich keine UX-Freigabe. Quelltexte aus parallel laufenden Arbeiten wurden weder geändert noch zurückgesetzt.

### Aktuelle, konkret belegte Befunde

| Priorität | Befund | Beleg | Empfehlung |
|---|---|---|---|
| P1 | Drei wählbare Paletten unterschreiten für normalen primären Buttontext 4,5:1: Sprint **3,77:1**, Pulse **3,56:1**, Bazaar **2,36:1**. | `tailwind.config.js:118`/`:121`, `:160`/`:163`, `:202`/`:205`; dieselben Werte in `resources/design-tokens.json`. Tatsächliche Verwendung etwa `resources/js/Components/Admin/Subscriptions/AdminUserSubscriptionsTable.vue:71` beim Speichern-Button. | Vordergrund/Hintergrund gemeinsam korrigieren; Normal-, Hover-, Fokus- und deaktivierte Zustände separat prüfen. Bei hellen Akzenten dunkle Vordergrundfarbe bevorzugen. Nicht bloß Air testen. |
| P1 | Die sechs anklickbaren Schritte des Mitglieder-Regelassistenten verlieren auf kleinen Breiten ihre sichtbaren Textlabels. Der einzige Text im Button ist `hidden ... sm:block`; ein `aria-label` fehlt. Übrig bleibt jeweils ein sehr flacher Balken. | `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue:3159–3168`. `@click` springt direkt zum Schritt. | Jedem Schritt einen dauerhaften zugänglichen Namen und eine ausreichend große Trefferfläche geben; mobil zumindest Nummer plus kurzer Titel bzw. „Schritt X von 6“ und Vor/Zurück anzeigen. Die konkrete Screenreader-Ausgabe bleibt im Browser zu verifizieren. |
| P2 | „Punkt entfernen“ auf der Sportkarte ist als `h-5 w-5` spezifiziert, also nominal 20×20 px. Ein zugänglicher Name ist vorhanden, die Trefferfläche bleibt klein. | `resources/js/Pages/Auth/Dashboard/SportMap/Index.vue:822–830`. | Trefferfläche vergrößern, Markerüberlappung prüfen. Kein pauschaler WCAG-Verstoß allein aus der Größe behauptet, da Abstand und Ausnahmen nicht gerendert geprüft wurden. |
| P2 | Relevante Sponsorstatus werden teilweise mit 10 px angezeigt. | `resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue:563`, `:611`, `:743` – Deal-, Brief- und Deliverable-Status. | Statuslabels auf mindestens 12–14 px als Designziel bringen und Platz durch kürzere Karten schaffen. Kleine Schrift ist für sich kein Beleg eines WCAG-Verstoßes. |
| P2 | Das Vereinsprofil enthält viele nacheinander angeordnete Informations- und Verwaltungsbereiche. Die tatsächliche Länge hängt von Mitgliedschaft, Rechten und Daten ab. | `resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue:843` Kopf; `:985` Kennzahlen; `:1000` Mitgliederbereich; `:1033` Mitglieder/Verwaltung; `:1104` Pausen; `:1119` Änderungen; `:1170` Kontakte; `:1278` Jobs; `:1317` Bearbeitung. | Übersicht, Mitgliederanliegen und Verwaltung klar trennen. Erst mit identischem Rollen-/Datenzustand entscheiden, welche Bereiche eingeklappt oder ausgelagert werden. |

### Verbesserungen und verworfene Fehlalarme

- **Air korrigiert:** Der aktuelle Standardtext ist `#0C1016` auf `#0EA5E9`, Kontrast **6,88:1**. Der vorhandene Test `node --test tests/Frontend/airThemeContrast.test.mjs` wurde ausgeführt: **1 Test bestanden**, einschließlich Hoverkombinationen und Abgleich von Design-Tokens/Tailwind. Die frühere 2,77:1-Angabe beschreibt nur den vorherigen Quellstand.
- **Admin Operations kompakter:** Ab Zeile 139 ist der Header jetzt `px-4 py-4`, die Überschrift `text-2xl`; der Filterbereich verwendet `min-w-0` statt einer starren großen Mindestbreite. Diese Quelländerungen sind belegt, eine gemessene Reduktion der Scrollhöhe nicht.
- **Ernährung ist bereits unterteilt:** Trotz 19 section-Tags steuert `activeSection` die Ansichten heute, hinzufügen, trinken, Ziele und Ideen (`Nutrition/Index.vue:885`, `:1028`, `:1256`, `:1557`, `:1665`). Nicht als 19 gleichzeitig sichtbare Blöcke bewerten.
- **Mitglieder und Sponsoren:** Viele Abschnitte sind bedingt oder in Tabs/Schritten organisiert. Die hohe Templatezeilenzahl ist kein eigenständiger UX-Fehler.
- **Regex-Fehlalarm verworfen:** `Sponsors/Index.vue:796` enthält im selben Ausdruck `bg-buttonPrimary` und `text-white`, aber in unterschiedlichen Zweigen: Annehmen nutzt korrekt `text-buttonTextPrimary`, Ablehnen `bg-error text-white`. Kein Beleg für weißen Text auf primärer Fläche an dieser Stelle.

### Reichweite des Ergebnisses

Dies ist eine vollständige **statische Web-Dateiprüfung mit gezielter Kontextprüfung der Befunde**, keine vollständige visuelle Abnahme aller Seiten. Die zuvor dokumentierte Browsersperre wurde nicht umgangen. Nicht belegt sind Bildschirmdarstellung bei bestimmten Viewports, vollständige Tastatur-/Screenreaderbedienung, alle Routenzugänge, Rollenberechtigungen oder Backend-Funktionen. Für eine vollständige Abnahme braucht es einen regulär erreichbaren Teststand und repräsentative Konten/Daten je Rolle. Die aktuelle Bestandsliste dient dafür als nachvollziehbare Prüfliste.

## Umgesetzte Korrekturen

Der Nutzer hat anschließend ausdrücklich Änderungen an App-Quelldateien beauftragt; die frühere Beschränkung auf Dokumentation wurde damit für diese Korrekturen aufgehoben.

- `tailwind.config.js` und `resources/design-tokens.json`: Sprint nutzt für primäre Buttons den vorhandenen dunkleren Grünton `#047857`, Pulse den vorhandenen Orangeton `#C2410C`. Weiß bleibt damit lesbar. Bazaar behält seine orange Fläche und verwendet `#172033` als Textfarbe, auch beim Hover. Andere Akzenttokens bleiben erhalten.
- `ClubMemberships/Index.vue`: Regelassistent zeigt alle Schrittnamen auch mobil, zwei/drei/sechs responsive Spalten, mindestens 44 px hohe Buttons und `aria-current="step"` für den aktuellen Schritt.
- `SportMap/Index.vue`: Entfernen-Button von 20 auf 44 px vergrößert und nach außen versetzt; dunkler roter Hintergrund mit weißem Symbol. Vorhandene Ereignisbehandlung und Beschriftung bleiben erhalten. Markerüberlappung muss weiterhin visuell geprüft werden.
- `SponsorWorkspace/Index.vue`: Die drei 10-px-Statuslabels verwenden nun `text-xs` (standardmäßig 12 px).

Validierung: **11 Kontrasttests bestanden**, einschließlich aller zehn Paletten, Normal-/Hoverzustände und Tokenabgleich. Neuer Regressionstest: `tests/Frontend/themeButtonContrast.test.mjs`. Vollständiger Vite-Produktionsbuild erfolgreich, **1184 Module**, Ausgabe separat im Prüfartefaktbereich statt in `public/build`. Anschließend 138 Seiten und 421 Komponenten erneut statisch geprüft: keine SFC-Parsefehler. `git diff --check` ohne Whitespacefehler. Vite meldet lediglich veraltete Browserslist-Kompatibilitätsdaten. Kein Deployment vorgenommen. Eine echte visuelle Browserprüfung bleibt offen.

Die strukturelle Empfehlung zum Vereinsprofil bleibt eine Empfehlung: Ohne gemessenen Rollen-/Datenzustand wurde keine umfangreiche fachliche Umstrukturierung vorgenommen.

## Nachbesserung nach Screenshot vom 29. November 2026

Der Screenshot zeigt einen von der ersten Prüfung nicht erfassten Fehler: `Training/LogCreate.vue` verwendete fest helle Texte wie `text-amber-100` auf transparent getönten Flächen. Die Korrektur allein der primären Button-Tokens war deshalb unzureichend. Die frühere Aussage zu bestandenen Button-Kontrasttests darf nicht als Freigabe aller Seiten verstanden werden.

Die Nachbesserung führt in `resources/contrast-colors.cjs` gemeinsame, flächenabhängige Vordergrundfarben ein und bindet sie als Tailwind-Plugin ein. Farbige Beschriftungen in Seiten und Komponenten verwenden jetzt `text-readable-*`; die dekorativen Hintergrund-/Akzentfarben bleiben getrennt. Auf hellen Themes werden dunkle Farbtöne, auf dunklem Theme helle Farbtöne eingesetzt. Opaque Standardflächen etablieren ihren eigenen lokalen Farbkontext; Theme-Karten setzen ihn wieder auf ihre Palette zurück. Der Sponsor-Fotobanner erhält einen expliziten dunklen Textkontext. `text-on-accent` wählt Schwarz oder Weiß anhand des besseren berechneten Kontrasts, unabhängig vom primären Button-Token. Direkt eingefärbte Buttons und ihre expliziten Hoverflächen wurden ebenfalls berücksichtigt.

Dies betrifft nicht nur die Trainingsauswahl, sondern unter anderem Hinweise, Statuschips, Links und Steuerelemente in Admin, Verein, Sponsor, Sportkarte, Recruiting, Commerce, Gastseiten und gemeinsamen Komponenten. Alle sieben aktiven Trainingsarten und die Schrittleiste werden separat geprüft. Der Suchlauf umfasst nun **140 Seitendateien und 421 Komponenten**; der Bestand hat sich durch parallele Arbeit erweitert.

Validierung am 29. November: **184 Frontend-Tests bestanden**; vollständiger Vite-Build erfolgreich; keine SFC-Parsefehler. Der neue Test `contextualContrast.test.mjs` prüft 17 Farbfamilien, zehn Themes, fünf neutrale Flächen, drei Tönungsfarben und sechs Deckkraftstufen einschließlich Hover sowie explizite Hintergrundkontexte und tatsächlich von Tailwind erzeugte CSS-Regeln. Damit wird die konkrete Klasse des Screenshotfehlers wesentlich breiter abgedeckt als im vorherigen Button-Test. Logs: `artifacts/ux-review/design/frontend-validation.log` und `build-validation.log`.

Grenze: Keine Behauptung einer vollständigen visuellen/WCAG-Abnahme. Bildhintergründe, komplexe überlagerte Verläufe, benutzerdefinierte Vereinsfarben und sämtliche Laufzeitzustände können aus dieser Farbmatrix nicht pauschal freigegeben werden. Der Screenshot wurde als Fehlerbeleg verwendet; die laufende Website wurde nicht verändert oder veröffentlicht. Die visuellen Ergebnisse nach Deployment müssen am regulären Teststand geprüft werden.
