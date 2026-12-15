# Ernährung, Tagesübersicht und Auskunft in Web und App

15.12.2026 · Runde 37 · T02-07, T10-01 bis T10-08, T34-10 und T36-11

## Befunde und Änderungen

Im ersten lokalen Lauf schlugen acht der neun neuen Prüfungen fehl. Ein Tageswechsel in der Kontozeitzone konnte Mahlzeiten und Training verschiedenen Tagen zuordnen. Das Dashboard schnitt die Woche nach 80 Einträgen ab. Öffnete man die Ernährung zum ersten Mal, änderte sich bei identischen Trainingsdaten das bis dahin verwendete Standardtrinkziel. Die Berechtigungsprüfung für Mikronährstoffe lief für jedes Ergebnis erneut.

- [NutritionDiary](../../app/Services/NutritionDiary.php) trennt lokale Tagebucheinträge von UTC-Zeitstempeln. Beide Mitternachtsgrenzen werden getrennt umgerechnet. Summen über sieben Tage schließen den ausgewählten Tag vollständig ein. Details werden nur für den ausgewählten Tag geladen. Getränke tragen zu den Summen bei und zählen separat von Mahlzeiten.
- [NutritionWaterTarget](../../app/Services/NutritionWaterTarget.php) bündelt die bereits verwendete Berechnung für Ernährung, Tagesfortschritt und Erinnerungen. Ohne gespeichertes Ziel gilt auch vor dem ersten Öffnen der bisher im Tagebuch angelegte Automatikmodus. Ein manuell eingestelltes Ziel bleibt bestehen. Beispiel im [Dashboardtest](../../tests/Feature/DashboardDailyFlowTest.php) mit 35 Minuten Lauftraining und 800 ml Wasser. Aus dem früher vorübergehend verwendeten Ziel von 2.500 ml werden durchgehend 2.900 ml. Der Test erwartet 28 Prozent und einen Tageswert von 45 statt 46. Entwürfe, geplante und ausgefallene Einheiten bleiben außen vor. Eine Erinnerung zur lokalen Stunde wird auch beim Wechsel auf Sommerzeit fällig.
- Beim Bearbeiten bleiben ausgelassene Felder erhalten. Ausdrücklich geleerte Nährwerte werden auf null gesetzt, der Trainingsbezug kann entfernt werden. Bei ausgelaufenem Abo bleiben hinterlegte, nun ausgeblendete Mikronährstoffe in der Datenbank. Bei eindeutig zuordenbarer geänderter Menge einer einzelnen Zutat können die Werte proportional angepasst werden. Eine andere Zutat übernimmt sie nicht. Die Berechtigung gilt jeweils für die aktuelle Anfrage.
- Ein simulierter Fehler der Bilderkennung lieferte in beiden Clients HTTP 422 mit dem Code `nutrition_ai_unavailable`. Die geprüfte Antwort und die Warnungen enthielten keinen technischen Fehlertext des Anbieters.
- Der [Exporttest](../../tests/Feature/NutritionExportTest.php) prüft Web und API, zwei Konten, eine fremde Konto-ID, Gastzugriff, gelöschte Einträge, Zusatzfelder, mehrsprachige Texte, Cache-Header und das Weglassen der Option. Vor der Änderung fehlte der geschützte optionale Teil. Der erste Nachlauf zeigte einen Fehler beim Filtern von Zutaten, den eine explizite Rückruffunktion behob. [Webdownloads](nutrition-export-web-r37.md) und [App-Vorschau](nutrition-app-r37.md) wurden gesondert geprüft.

## Messung

[Zwölf Regressionstests](../../tests/Feature/NutritionDiaryContinuityTest.php) prüfen unter anderem 91 Einträge an sieben Tagen, 81 an einem Tag, beide Zeitumstellungen, getrennte Konten, gelöschte Daten und den Tarifwechsel in derselben Sitzung. Der Vergleich benutzt nach dem ersten Aufruf dasselbe Testkonto, SQLite im Speicher, PHP 8.4.27, ein simuliertes Produktergebnis und keine externen Dienste. Für die Ausgabe der Messwerte im Test `QA_DIARY_METRICS=1` setzen.

| Anwendungsfall | Anzahl | SQL vorher | SQL jetzt | ms vorher | ms jetzt | Bytes vorher und jetzt |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Tagebuch im Web | 1 | 67 | 64 | 45,59 | 50,72 | 370 |
| Tagebuch im Web | 60 | 185 | 64 | 108,79 | 55,70 | 22.192 |
| Tagebuch per API | 1 | 16 | 13 | 13,79 | 12,06 | 370 |
| Tagebuch per API | 60 | 134 | 13 | 70,58 | 14,98 | 22.192 |
| Produktsuche per API | 1 | 2 | 2 | 4,69 | 4,67 | 20 |
| Produktsuche per API | 12 | 24 | 2 | 14,03 | 4,32 | 229 |

Die Messzeit umfasst den Aufruf im Test und die Entnahme der Daten. Die Bytes betreffen ausschließlich die serialisierte Ergebnisliste. Jede Zeile ist eine Einzelmessung. Der kleine Webfall war im Nachlauf langsamer. Alle Einträge kamen an, die Zahl der Abfragen blieb bei größeren Listen konstant. Es wurden weder Perzentile noch parallele Produktionslast oder reale Anbieterzeiten gemessen. Der Export baut die gesamte JSON-Antwort im Speicher auf. Besonders große Tagebücher bleiben ein eigener Lastfall.

Der kombinierte Lauf mit Ernährung, Bildanalyse, Rezepten, Dashboard, Erinnerungen, Zeitfenstern, Sprachen und Datenschutz bestand mit 75 Tests und 1.276 Assertions. Weitere Nachweise stehen in [Web](nutrition-web-r37.md), [Flutter](nutrition-app-r37.md) und [Modul 03](module-03.md).
