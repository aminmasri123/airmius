# Ergänzung zu Modul 19 · Historischer Befund

Die drei Prüfzweige aus Runde 41 enthalten denselben alten Vermerk. Er beschreibt die damalige Oberfläche und den separaten Jetstream-Zugang. Seit [Runde 43](../club-keys-r43.md) steht berechtigten Vereinsverantwortlichen die persönliche, auf den gewählten Verein beschränkte Schlüsselverwaltung zur Verfügung. Die generische Jetstream-Ausgabe bleibt deaktiviert.

## Wortlaut vor der Produktentscheidung

**Selbstverwaltung deaktiviert.** Wie in [Modul 17](module-17.md) vermerkt ist `Features::api()` in `config/jetstream.php` nicht aktiviert. Die vorhandenen Dateien `resources/js/Pages/API/Index.vue` und `API/Partials/ApiTokenManager.vue` ergeben daher keinen freigegebenen Einstieg. Die in `JetstreamServiceProvider` aufgeführten generischen Rechte enthalten die externen Mitgliedsrechte nicht. Für alle 13 getesteten Tarifvarianten fehlt die Erstellungsroute. GET und POST auf `/user/api-tokens` ergeben jeweils 404 und erzeugen kein Token. Es wurde keine Funktion aktiviert. Die programmgesteuerte Vergabe und der Widerruf im Laravel-Test belegen keinen Ablauf zur Erstellung, einmaligen Anzeige oder Verwaltung über die Oberfläche.
