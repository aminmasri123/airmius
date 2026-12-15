# T45-06 · Entwurf, Freigabe und Sichtbarkeit

15.12.2026 · Runde 35 · Lokale Prüfung mit künstlichen Konten und Testdateien

## Was sich für den Verein ändert

Im Websiteprojekt lassen sich Dateien vor dem Einreichen speichern, kontrollieren und einzeln entfernen. Die berechtigten Personen des Vereins sehen den gemeinsamen Entwurf. Die zuständige Verwaltung sieht ihn erst mit der Einreichung. Für einen privaten persönlichen Auftrag ohne Verein gilt die Zuordnung zum eigenen Konto. Ein normales Gespräch mit der Verwaltung ist im Entwurf weiterhin gesperrt.

Der Fehler betraf zwei Stellen. Beim Speichern von Anlagen behandelte der Server jeden Versuch wie eine Nachricht. Gleichzeitig filterte die zentrale Auftragsverwaltung Entwürfe bereits heraus, während in der Sponsoringübersicht fremde Entwürfe in der Anzahl und den Auftragsdaten auftauchen konnten. Die [Auftragsauswahl](../../app/Services/WebsiteProjectAccess.php) berücksichtigt jetzt auch in der [Sponsoringübersicht](../../app/Services/SponsorWorkspaceService.php) die aktuelle Vereinszugehörigkeit und Zuständigkeit. Allein eine globale Sponsoringrolle gewährt keinen Zugriff auf fremde Projekte. Ein inaktives ehemaliges Vereinskonto erhält durch das Erstellen des früheren Entwurfs kein dauerhaftes Zugriffsrecht im Arbeitsbereich.

## Schutz beim Speichern und Einreichen

Der [Controller](../../app/Http/Controllers/Api/V1/WebsiteProjectController.php) verwendet für Web und API denselben Ablauf. Die Kennzeichnung `draft_files` erlaubt ausschließlich einen Upload ohne Text in einem bearbeitbaren Entwurf. Die bisherigen Dateigrenzen gelten weiter. Bis zu fünf Dateien mit jeweils bis zu 10 MB je Übertragung und 100 MB insgesamt. Die Einreichung und das Entfernen sperren dieselbe Projektzeile. Die Übertragung prüft den aktuellen Zustand ebenfalls unter dieser Sperre.

Eine wiederholte Übertragung mit dem gleichen Schlüssel wird anhand von Name, Größe und SHA-256-Prüfsumme abgeglichen. Der Schlüssel wird nur der eigenen Sitzung bzw. demselben Konto im bearbeitbaren Entwurf mitgeliefert. Wenn alle Dateien eines Vorgangs entfernt wurden, bleibt intern der belegte Schlüssel erhalten. Dadurch stellt ein verspäteter erneuter Versand die Dateien nicht wieder her. Der gelöschte Vorgang fehlt in Verlauf und Export. Die eigentliche Datei wird erst nach erfolgreichem Datenbankabschluss entfernt. Ein Rollback erhält den Zugriff auf die ursprüngliche Datei.

Die Dateiversion berücksichtigt die IDs aller gespeicherten Anhänge, auch jenseits der ersten Seite. Ein gleichnamiger Ersatz mit gleicher Anzahl ändert die Version. Bei einem veralteten Stand liefert der Server HTTP 409 mit `draft_files_changed`. Ohne Versionsangabe kann ein älterer Client nur einen Entwurf ohne Anhänge einreichen. Ein geänderter Stand erfordert ein erneutes Prüfen und bewusstes Absenden. Die Version gilt für Anhänge. Sie führt keine gleichzeitigen Textänderungen zusammen.

## Prüfnachweise

- [Zusammenarbeit](../../tests/Feature/WebsiteProjectCollaborationTest.php) prüft fehlende Version, gleichnamigen Austausch, verworfenen Entwurf, getrennte Konten, frühere Vereinsverwaltung, Sponsoringrolle, signierte Downloads und Antwort. Zwei neue Tests schlugen vor der Korrektur bei der Dateiberechtigung und der Sichtbarkeit im Sponsoring fehl. Die Gegenprobe für den Inhaberwechsel entfernt auch die frühere aktive Vereinsrolle. Allein die Änderung des Inhaberfelds hebt eine separat zugewiesene Rolle nicht auf.
- [Aufbewahrung](../../tests/Feature/WebsiteProjectFileRetentionTest.php) prüft das Entfernen über Session und API, die Zuordnung zu einem zweiten Projekt, Rückabwicklung, abgelaufenen Dateizugriff nach Entfernung und die Wiederholung eines entfernten Uploads.
- [Weboberfläche](website-draft-web-r35.md) und [verbundener Browserlauf](website-draft-live-r35.md) dokumentieren die Bedienung und den Einreichungsablauf mit zwei geöffneten Sitzungen. [Flutter](website-draft-mobile-r35.md) prüft die Oberfläche und getrennt den Client gegen eine lokale Laravel-Instanz.

Die Tests verwenden simulierte oder lokale Dienste. Die Reihenfolge konkurrierender Schreibvorgänge wurde mit getrennten Ansichten geprüft. SQLite liefert keinen Nachweis für das Sperrverhalten unter gleichzeitiger MariaDB-Last. Externe Pushdienste, native Dateiauswahl auf physischen Geräten und Produktion sind kein Teil dieses Nachweises.
