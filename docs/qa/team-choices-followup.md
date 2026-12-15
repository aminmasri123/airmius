# T36-11 · Teamauswahl in der App

Stand 15.12.2026, Runde 33. **Teilbelegt**. Die Teamübersicht blättert seit [Runde 32](session-and-team-followup.md). Andere App-Seiten nutzten weiterhin nur die erste Seite. Beim Wechsel des Vereins konnte eine verspätete Antwort die aktuelle Liste überschreiben.

## Verhalten für Mitglieder

Beim Anlegen eines Chats lädt die App die Teamauswahl erst, wenn der Reiter „Team“ geöffnet wird. Der Dialog bleibt bei einem Fehler der Freundesliste benutzbar. Ab neun Teams kann man nach Team- oder Vereinsname suchen. Für den Teamchat ist die Mitgliedschaft im Team erforderlich. Für einen Beitrag an ein Team gelten die Veröffentlichungsrechte des Vereins. Dieselbe Regel prüft der Server beim Speichern erneut.

Beim Wechsel des Vereins in einer Sammelbestellung werden Team und Produkt zurückgesetzt. Nur die Antwort auf die letzte Vereinswahl darf den Zustand ändern. Bei einem Verbindungsfehler lässt sich die Abfrage wiederholen. Die App prüft die Auswahl vor dem Absenden. Eine fehlerhafte Folgeseite erscheint nicht als vollständige Liste.

## Messung

Der [Laravel-Test](../../tests/Feature/TeamListPerformanceTest.php) verwendet 51 gleichnamige Teams, darunter 15 mit je 20 Spielern. Die zweite Seite enthält genau das Team mit der letzten ID. Die Messwerte stammen aus einem lokalen SQLite-Lauf mit eingeschaltetem Abfrageprotokoll für ein Mitglied. Jede Zeile bezieht sich auf den ersten Abruf mit 50 Einträgen. Testnamen und Rechnerlast beeinflussen Größe und Laufzeit.

| Antwort | Bytes | SQL-Abfragen |
| --- | ---: | ---: |
| Volle Teamübersicht | 226.047 | 47 |
| Team- und Vereinsname mit IDs | 5.654 | 6 |
| Trainingszuordnung | 8.538 | 14 |
| Übungsbibliothek | 7.554 | 14 |
| Feed | 6.503 | 13 |

Für die Namensliste entfallen im Beispiel rund 97,5 % der übertragenen Daten. Für die Zuweisung eines Trainings erhalten berechtigte Teammitglieder oder Verwalter aus dem bisherigen Kader nur IDs und Namen. Keine Auswahlliste enthält Rollenanfragen oder den vollständigen Vereinsdatensatz. Die normale Teamübersicht behält ihre bisherige Antwort. Nach dem Wechsel zum Status „ehemalig“ liefert keiner der fünf Abrufmodi die Teams des früheren Vereins. Ein direkter Abruf für diesen Verein wird abgewiesen.

## App- und Prüfgrenzen

[Sechs Flutter-Tests](../../mobile/airmius_mobile/test/team_choices_test.dart) prüfen fünf Auswahlvarianten, Überschneidungen, falsche Vereinszuordnung, eine wiederholte erste oder fehlgeschlagene zweite Seite sowie die Wiederholung im Feed. Auf 320 Pixeln sind Team 51 im Chat und dessen Zuordnung in der Sammelbestellung geprüft. Ein verspäteter Erfolg und ein verspäteter Fehler des ersten Vereins lassen die aktuelle Bestellung unverändert. Der Testtransport prüft die gesendeten IDs für Verein, Team und Produkt. Es wurde keine echte Bestellung ausgelöst.

Die Auswahl lädt die kompakten Seiten nacheinander. Die Zahl der Aufrufe wächst mit den zugänglichen Teams. Die Tests ersetzen keine Messung großer Bestände auf einem echten Mobilgerät oder unter parallelem Produktionsverkehr. Sie belegen auch keine Vollständigkeit der separaten Produkt- und Vereinslisten der Sammelbestellung. Die API und die mobilen Dialoge wurden getrennt geprüft.
