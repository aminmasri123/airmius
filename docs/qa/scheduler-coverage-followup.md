# T36-03 · Wiederkehrende Läufe

**Aktueller Stand vom 15.12.2026 · Runde 32 lokal bestanden.** Unten folgen die Ergänzungen für alle 38 festen Befehle, beide KI-Worker-Konfigurationen und den Callback. Die Teilabdeckung aus Runde 31 ist als Verlauf dokumentiert.

**15.12.2026 · Runde 31 · Teilbelegt.** [Modul 11](module-11.md) beschreibt die Arbeitsautomatisierung, [Modul 19](module-19.md) den Wiederanlauf der Domain-Outbox mit genau einer Gutschrift. Im Ausgangsstand enthielten die PHP-Tests für 30 der 38 festen Befehle aus [routes/console.php](../../routes/console.php) wörtliche Treffer. Diese Suche umfasst auch Vertragsprüfungen. Sie sagt allein nichts über die tatsächliche Ausführung, Vorfristen oder Wiederholungen aus. Beispielsweise rief der Mitteilungstest den Publisher direkt auf.

Der neue [SchedulerDueEffectsTest](../../tests/Feature/SchedulerDueEffectsTest.php) löst das Laravel-Inventar zur Laufzeit auf. Es enthält 38 feste Befehle, konfigurationsabhängig drei Slots für `airmius:training-ai-worker` und den benannten Callback `prune-training-ai-generations`. Der Test gleicht Befehlsnamen mit Artisan ab. Für die acht folgenden Fälle prüft er zusätzlich den registrierten Aufruf einschließlich Limits, den gesetzten Überlappungsschutz und `isDue` mit kontrollierter Uhr. Dann ruft er den Befehl direkt auf. Das schließt keinen Test konkurrierender Prozesse ein.

## Neue Fachprüfungen

Alle Befehle in der Tabelle tragen das Präfix `airmius:`.

| Befehl | Wirkung und Gegenprobe |
| --- | --- |
| `publish-club-announcements` | Eine Minute zuvor keine Meldung. Bei Frist genau eine Meldung an das verbliebene Mitglied. Autor und inzwischen ausgeschiedenes Mitglied gehen leer aus. Wiederholung ohne Duplikat. |
| `process-member-removals` | Bis eine Minute vor Ablauf bleibt der Vorgang offen. An der Grenze erlischt nur die synthetische Mitgliedschaft in Verein A. B bleibt bestehen. Abschlusszeit und eine Meldung bleiben beim nächsten Lauf unverändert. |
| `send-scheduled-chat-messages` | Vor der Frist geplant, keine Empfangszeile. Danach genau eine Empfangszeile für den Empfänger. Eine weitere Minute später ist der Versandzeitpunkt unverändert. |
| `send-subscription-invoice-emails` | Am Fälligkeitstag keine Erinnerung. Am Folgetag um 08:15 eine Erinnerung und eine Kontomeldung zur richtigen Rechnung. Am nächsten Tag keine weitere. Die bezahlte Rechnung wird ausgelassen. |
| `send-outfit-payment-reminders` | Jeweils um 09:00 an den Tagen 2, 3, 4 und 6 insgesamt 0, 1, 1 und 2 Erinnerungen. Keine Ablauf- oder Löschstufe aufgerufen. |
| `process-inactive-accounts` | Monate 11, 12, 13, 18, 19, 24 und 25. Je eine Meldung pro Stufe, privates Profil ab Monat 24, Vormerkung für Monat 36. Kein Konto anonymisiert. Beide Warnstufen zusätzlich als Probelauf sowie mit abgewiesener Mail, erfolgreichem Folgetag und Wiederholung. |
| `mail-delivery-dispatch` | Vor dem erneuten Versuch bleiben zwei Einträge in der Warteschlange. Beim Termin läuft der echte Job synchron mit simulierter Zustellung. Ein Versuch an die passende Adresse, keine Zustellung nach Adresswechsel oder erneutem Aufruf. |
| `mobile-push-dispatch` | Vor dem Termin bleibt der Eintrag vorgemerkt. Zur Fälligkeit wird das abgemeldete Gerät übersprungen. Wiederholung ohne Versand, Versanddatum oder HTTP-Aufruf. |

## Bestätigter Fehler und Grenzen

Im ersten Lauf scheiterte die Inaktivitätswarnung nach dem Speichern des Datums an der fehlenden Mail-Variable in der Callback-Funktion. Nach Übergabe der Variable zeigte eine weitere Gegenprobe ein gespeichertes Warnungsdatum trotz abgelehntem Versand. [ProcessInactiveAccounts](../../app/Console/Commands/ProcessInactiveAccounts.php) setzt Warnstatus, Zähler und Datum jetzt erst nach erfolgreicher Übergabe an den Maildienst. Ein abgelehnter Versuch bleibt innerhalb der geltenden Zeitstufe fällig. Die Fristen und der Ablauf der Einschränkung ab Monat 24 sind unverändert. Alte Warnungsdaten wurden weder abgefragt noch zurückgesetzt. Bei einer Bestandsprüfung sollten bereits gesetzte Warnungsdaten ohne zugehörigen Versandbeleg gesondert geprüft werden. Keine automatische Nachsendung oder Aussage über tatsächlichen Posteingang.

Vier weitere Befehle für Benachrichtigungsübersichten, Wasser, Termine und Lernfreigaben liefen im selben Durchgang über bestehende Tests. Damit wurden in dieser Runde zwölf verschiedene feste Befehle ausgeführt. Die übrigen 26 festen Befehle, die KI-Worker und der Callback wurden nur inventarisiert. Darunter fallen weitere Vereins- und Aboläufe, Arbeitsautomatisierung und Queue, Kommunikation, Sportabgleich, Matching, Monitoring, Providerprüfung, Backups, Aufbewahrung und Outbox. Es gab keinen globalen `schedule:run`, keine echten Provider, keine produktiven Daten und keinen Server-Cronlauf.

## Wiederholung

PHP 8.4.27, PHPUnit 11.5.56, Windows. Eigener zufälliger Testschlüssel, `APP_ENV=testing`, `TEST_TOKEN=qa31scheduler`, SQLite `:memory:`, Array-Mailer, Array-Cache, Array-Session, synchrone Queue und kein Broadcast. Die neuen Tests simulieren Laravel-Mails und Benachrichtigungen und sperren ausgehende HTTP-Aufrufe.

```text
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/SchedulerDueEffectsTest.php tests/Feature/NotificationDigestCommandTest.php tests/Feature/WaterReminderTest.php tests/Feature/EventReminderCommandTest.php tests/Feature/LearningUnlockBoundaryTest.php tests/Feature/ClubMemberRemovalTest.php tests/Feature/ClubAnnouncementApiTest.php
```

**Endlauf 43/43 Tests mit 648 Assertions bestanden**, davon elf neue Testfälle. Keine ausgelassenen Tests. PHP meldete beim Start zwei veraltete lokale INI-Einstellungen für Session-IDs.

## Runde 32 · 15.12.2026 · Lokal bestanden

**T36-03 erfüllt für das lokale Inventar.** Alle 38 festen Befehle wurden mit passenden synthetischen Daten ausgeführt. Vorfrist, fällige Wirkung und Wiederholung wurden geprüft, einschließlich der aktivierten KI-Worker und des Mitternachts-Callbacks. Die 12 Befehle aus Runde 31 sind im Nachlauf enthalten. Dazu kommen die 26 unten benannten Befehle. Der Nachweis bezieht sich auf mindestens einen fachlichen Ablauf je Befehl, ohne Anspruch auf jede Kombination von Optionen, Fristen und Fehlerfällen.

[SchedulerInfrastructureTest](../../tests/Feature/SchedulerInfrastructureTest.php) prüft alle 38 registrierten Zeitpläne mit Laravel `isDue` eine Minute zuvor, zum Termin und eine Minute später. Bei Minutentakt ist auch die benachbarte Minute fällig. Hier schützt die Frist der einzelnen Arbeit vor zu früher Ausführung. Für Befehle ohne zusätzlichen Termin pro Datensatz, etwa Backup, Tagesübersicht und Sportabgleich, liegt die zeitliche Sperre ausschließlich im Zeitplan. Dort prüft der Test die Vorfrist am Scheduler. Die Fachtests rufen die Artisan-Befehle direkt auf und prüfen ihre Wirkung mit Wiederholung. Für Monitore ist ein erneuter Fehlerstatus bei fortbestehendem Fehler beabsichtigt.

### Fachliche Wirkung

[SchedulerWindowEffectsTest](../../tests/Feature/SchedulerWindowEffectsTest.php), [SchedulerRetentionBoundaryTest](../../tests/Feature/SchedulerRetentionBoundaryTest.php), der Infrastrukturtest und die unten ausgewählten bestehenden Fälle ergänzen die Vorbefunde. Alle Kurznamen außer `queue:work` tragen das Präfix `airmius:`.

| Befehl | Vorfrist, Wirkung und Wiederholung |
| --- | --- |
| `dispatch-work-automation-jobs`, `queue:work database --queue=work-automation --once --sleep=0 --tries=1 --timeout=60` | Minute vor dem Termin, Termin und Folgeminute mit echtem Datenbank-Worker. Die Warteschlange ist nach jedem Durchgang leer, die eine Erinnerung geht an den vorgesehenen Empfänger. |
| `process-club-deletions` | Eine Stunde vor der Sieben-Tage-Warnung keine Erinnerung, zum Termin einmaliger Zeitstempel. Vor der 30-Tage-Frist bleibt der Verein bestehen, danach fehlt nur der Testverein. Weitere Stunde ohne Änderung an Eigentümer oder zweitem Verein. Vorhandene Tests decken zusätzlich Widerruf, Dateien und Wiederanlauf nach Fehler ab. |
| `send-membership-billing-reminders`, `process-membership-terminations` | 31, 30 und 29 Tage vor Ende insgesamt null, eine und eine Warnung. Vortag, Endtag und Folgetag ergeben einmal den Wechsel zu `former` und eine Abschlussmeldung. Zweiter Verein und Rechnungshistorie bleiben erhalten. |
| `generate-recurring-contribution-invoices`, `process-club-dunning` | Am Vortag keine Rechnung, am 1. April einmal 25 EUR mit Folgetermin 1. Mai. An derselben Rechnung nach 6, 7 und 8 Tagen genau eine Mahnstufe und eine Meldung. |
| `process-scheduled-membership-transitions` | Am 31. Oktober noch alter Mitgliedstyp, am 1. November Wechsel und erneuter Aufruf ohne weiteren Wechsel. |
| `send-scheduled-communications` | Eine Minute zuvor geplant, ab Termin einmal versendet. Im nächsten Lauf weiterhin genau eine simulierte Zustellung an das ausgewählte Mitglied. |
| `process-subscription-lifecycle` | Persönliches Abo eine Sekunde vor Ende und im Probelauf unverändert. Um 08:45 einmal beendet, Folgetag keine zweite Meldung. Das eine Sekunde später endende Vereinsabo bleibt bis zum nächsten Lauf bestehen. |
| `sync-sport-integrations` | Zeitplan 06:00 und 18:00. Getrenntes Konto ohne Abruf. Zwei lokale Antworten mit derselben externen ID ergeben eine Aktivität und den jeweils aktuellen Abgleichzeitpunkt. Separater Ausfallfall für den Wechsel zum nächsten Konto. |
| `prepare-outfit-deliveries`, `process-outfit-subscription-lifecycle` | Vortag keine Lieferung. Letzte bezahlte Box um 08:30 nur einmal, Ende um 08:40, keine Folgelieferung im nächsten Monat. Auch zwei noch bezahlte Monate und unbezahltes Abo geprüft. |
| `send-sport-matching-reminders` | 24 Stunden und fünf Minuten, 24 Stunden, zwei Stunden und fünf Minuten, zwei Stunden sowie 115 Minuten vor Beginn. Einmal je Erinnerungsschwelle. |
| `monitor-learning-health`, `monitor-operations` | Kritisches Lernereignis und lokale Testprotokollzeile ergeben nach 0, 23 und 24 Stunden Fehlerstatus, nach 25 und 26 Stunden Erfolg. Das Lernereignis bleibt erhalten. |
| `check-ai-provider-tokens` | Synthetische Restlaufzeiten 8, 6 und 6 Tage ergeben keine, eine und weiterhin eine lokale Adminmeldung. Kein Kontakt zum Anbieter. |
| `backup-database`, `prune-database-backups` | Zwei Aufrufe um 02:30 in derselben Sekunde ergeben ein lesbares SQLite-Abbild mit Prüfwert 42 und korrekter SHA-256 im Manifest. Um 03:00 mit genau 30 Tagen bleiben beide Dateien erhalten. Am Folgetag und bei Wiederholung fehlen beide, die synthetische Quelle bleibt lesbar. |
| `prune-ad-events` | Nach exakt 180 Tagen noch vorhanden, am Folgetag nur der ältere Eintrag entfernt. Das jüngere Ereignis bleibt auch beim zweiten Aufruf. |
| `prune-club-audit-logs` | Genau sieben Tage alte Einträge bleiben. Am Folgetag Vorschau und Ausführung mit Limit eins. Zwei Aufrufe für zwei Einträge, danach Leerlauf. Vereinsfremde Aktivität bleibt. |
| `prune-website-requests`, `prune-recruiting-interests` | Vortag ohne Wirkung. Um 03:48 nur Projektanfrage, um 03:50 erst das abgelaufene Interesse entfernt. Wiederholungen lassen Konto und Ausschreibung bestehen. |
| `prune-expired-stories` | Vor Ablauf vier Dateien. Bei Fälligkeit einmal privates Original und Vorschaubild entfernt, aktive Story mit beiden Dateien bleibt. |
| `dispatch-domain-outbox` | Vier Minuten nach Unterbrechung noch kein Job. Nach sechs Minuten erzeugen zwei Aufrufe einen Job. Zweimalige Verarbeitung ergibt nur eine Gutschrift und Meldung. |
| `prune-platform-delivery` | Exaktes Ablaufdatum des Schlüssels und Grenzen von 30 bzw. 90 Tagen bleiben erhalten. Am Folgetag verfallen nur Schlüssel, veröffentlichter und endgültig fehlgeschlagener Eintrag. Der offene Vorgang bleibt nach Wiederholung. |

Die vier in Runde 31 zusammengefassten Fälle wurden erneut geprüft. Bei `send-notification-digests` zeigt die 18-Uhr-Regel das Startfenster, zwei ungelesene Einträge ergeben eine einzige Zustellung. Bei `send-water-reminders` und `send-event-reminders` wurden zusätzlich 09:55, 10:00 und 10:05 UTC mit derselben Person geprüft. Vorher kein Eintrag, danach je genau eine Erinnerung. Bei `send-learning-drip-notifications` bleibt die Freigabe eine Sekunde vorher gesperrt und greift exakt am Termin einmal je berechtigter Einschreibung.

### Dynamische Einträge

- `training-ai-worker` läuft minütlich. Getestet wurden gemeinsam `shared-1/2/3` und getrennt `short-1`, `short-2`, `long`. Für jeden Slot liegt ein um eine Minute verzögerter Auftrag in der echten SQLite-Warteschlange. Der Worker lässt ihn bis zur Freigabe liegen. Bei belegter Dateisperre bleibt er ebenfalls unangetastet. Nach Freigabe genau ein Ergebnis je Slot, auch wenn derselbe Auftrag nochmals zugestellt wird. Danach keine offenen oder fehlgeschlagenen Jobs. Die Berechtigungsabfrage und die Textgenerierung sind simuliert, die tatsächliche Worker-Schleife ist pro Aufruf auf einen Durchgang begrenzt. Bei deaktivierter Konfiguration sind keine Slots registriert.
- `prune-training-ai-generations` ist um 23:59 noch nicht fällig. Zweimalige Ausführung des registrierten Callbacks um 00:00 entfernt nur abgeschlossene und fehlgeschlagene Ergebnisse älter als einen Tag. Ausstehende, laufende und genau einen Tag alte Ergebnisse bleiben erhalten.

### Drei bestätigte und korrigierte Fehler

1. [PrepareOutfitDeliveries](../../app/Console/Commands/PrepareOutfitDeliveries.php) verschob beim Planen der letzten bezahlten Lieferung um 08:30 das bereits festgelegte Vertragsende um einen Monat. Dadurch konnte der 08:40-Lauf die Kündigung wiederholt übergehen. Das Ende bleibt jetzt fest und ein weiterer Liefertermin wird nur innerhalb des bezahlten Zeitraums gesetzt. Bereits verschobene Alttermine wurden nicht verändert.
2. [ProcessSubscriptionLifecycle](../../app/Console/Commands/ProcessSubscriptionLifecycle.php) verglich die Uhrzeit einer Kündigung mit Mitternacht. Am Morgen fällige Kündigungen blieben um 08:45 liegen. Der Vergleich für persönliche und Vereinsabos nutzt jetzt den tatsächlichen Startzeitpunkt. Rechnungs- und Mahnfristen bleiben tagesbezogen.
3. [PruneClubAuditLogs](../../app/Console/Commands/PruneClubAuditLogs.php) erfasste trotz `--limit=1` beide abgelaufenen Testeinträge in einem Lauf. Vorschau und Ausführung beachten jetzt dasselbe Gesamtlimit, zuerst die ältesten Einträge. Bei mehr als 5.000 fälligen Einträgen pro Tag sollte der Betrieb den Rückstand beobachten. Es gab keinen Eingriff in Bestandsdaten.

### Reproduktion und Grenzen

Windows, PHP 8.4.27, PHPUnit 11.5.56. **105/105 Tests, 1.495 Assertions**, darunter 23 neue Tests. Getrennte KI-Queues zusätzlich **4/4 mit 258 Assertions**, abgeschaltete Worker **1/1 mit einer Assertion**. Keine Skips. Die beiden lokalen PHP-Hinweise zu veralteten Session-INI-Werten bestehen fort.

<details>
<summary>PowerShell-Aufruf aus dem Projektverzeichnis mit PHP 8.4 im PATH</summary>

```powershell
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:TEST_TOKEN = 'qa32scheduler'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:BROADCAST_CONNECTION = 'null'
$env:AIRMIUS_AI_SPLIT_QUEUES = 'false'
$env:AIRMIUS_AI_SCHEDULER_WORKERS = 'true'
$core = 'SchedulerInfrastructureTest SchedulerWindowEffectsTest SchedulerRetentionBoundaryTest SchedulerDueEffectsTest NotificationDigestCommandTest WaterReminderTest EventReminderCommandTest LearningUnlockBoundaryTest ClubMemberRemovalTest ClubAnnouncementApiTest ClubAuditRetentionTest SubscriptionLifecycleContractTest'.Split(' ')
$others = 'WorkAutomationJobTest ClubOrganizationFlowTest ClubDeletionLifecycleTest ClubRoleAccessReviewReminderTest ClubMembershipTerminationTest ClubContributionProrationTest ClubMembershipChangeRequestTest ClubDunningTest MobileAdminMailApiTest SportProviderResilienceTest OutfitSubscriptionModuleTest SportMatchingRecruitingLocalizationContractTest LearningStudioTest CheckAiProviderTokensCommandTest AgencyAdsOptimizationContractTest RecruitingPipelineContractTest FeedTest TrainingGamificationIntegrationTest PlatformDeliveryRetentionTest'.Split(' ')
$cases = 'schedule_dispatch_is_due_only due_command_and_database_worker scheduled_two_recipient_job_only cancel_keeps_data_after_deadline due_deletion_erases_owned_data failed_erasure_rolls_back upcoming_membership membership_finance leaving_one_club_preserves_other under_year_entry_generates rule_can_start_billing_from_next_period future_type_change_is_applied_once dunning_stage_cannot_run_early due_scheduled_communications_are_sent_once lifecycle_command_finalizes_due_cancellation_once timeout_does_not_skip_the_next_account_in_the_scheduled_sync scheduler_command_plans_due_outfit_deliveries scheduler_skips_unpaid_active_outfit_subscriptions lifecycle_command_finalizes_due_outfit matching_reminders_are_localized_for_each_participant learning_monitor_command_reports_missing_video_files missing_provider_alert_is_sent_at_most_once_per_day ad_event_retention_is_previewable_and_bounded agency_workflow_resets_retention prune_command_deletes_expired_club_entries_only pipeline_rejects_non_managers_and_prunes_expired_data prune_expired_stories_command_removes_expired_media worker_interruption_after_training_reward_recovers retention_prunes_only_expired_or_out_of_policy_delivery_data'.Split(' ')
$files = ($core + $others) | ForEach-Object { "tests/Feature/$_.php" }
$filter = '(' + ($core -join '|') + '|test_(' + ($cases -join '|') + '))'
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped @files --filter $filter

$env:TEST_TOKEN = 'qa32split2'
$env:AIRMIUS_AI_SPLIT_QUEUES = 'true'
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/SchedulerInfrastructureTest.php

$env:TEST_TOKEN = 'qa32off'
$env:AIRMIUS_AI_SPLIT_QUEUES = 'false'
$env:AIRMIUS_AI_SCHEDULER_WORKERS = 'false'
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/SchedulerInfrastructureTest.php --filter test_worker_slots_respect_locks
```

</details>

Die Tests verwenden ausschließlich synthetische Daten in SQLite im Speicher und isolierte Testdateien. Für den Backup-Test dient eine eigene lokale SQLite-Datei mit einer Prüftabelle als Quelle. Kein globaler `schedule:run`, Hostinger-Cron, Versand, echter Provider, Produktionssystem, MySQL-Lauf oder parallel gestarteter Prozess. Die Dateisperre wurde gezielt belegt. Ein Konkurrenztest unter Last, Backup-Verschlüsselung, Wiederherstellung eines Produktivsystems und Zustellung an echte Endgeräte bleiben außerhalb dieses lokalen Prüffalls.
