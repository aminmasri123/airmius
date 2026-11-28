# Marketplace: Bestand und Versand

## Bedienung

Web: Eigene Produkte oder Admin → Produkte → **Bestand und Versand**.
App: Verkaufszentrale oder Admin-Commerce → Produkt → **Bestand und Versand**.

- Standort auswählen oder mit eindeutigem Namen anlegen; Typ Lager/Filiale, Standortland und Lieferländer pflegen.
- Je Artikel bzw. Variante eine Bestandszeile pro Standort. Physischer Bestand enthält reservierte Mengen. Verfügbar = physisch minus reserviert.
- Ein Lager mit DE und FR beliefert beide Länder aus genau einem Pool. Die Länderbestände dürfen nicht addiert werden.
- Standortdaten gelten für alle dort geführten Produkte. Mehrere Zeilen desselben Standorts müssen dieselben Standortdaten enthalten.
- Versandregeln pro Artikel: Name, konkrete Ländergruppe, Betrag in Cent in Artikelwährung. Kleinere Ländergruppen haben Vorrang; bei gleich großen Gruppen entscheidet ihre Reihenfolge. Mit eigenen Regeln sind nur aufgeführte Länder zugelassen. Ohne Regeln gelten die bestehenden Standardtarife.
- Versandgebühr gilt einmal je Warenkorbposition (Artikel/Variante), nicht je Stück. Unterschiedliche Positionen werden addiert; es gibt noch keine automatische Zusammenfassung zu einem Paketpreis.
- Eine Bestellposition wird aus einem Standort mit ausreichend verfügbarem Bestand geliefert. Keine automatische Aufteilung derselben Position auf mehrere Lager.
- Bezahlte Positionen erscheinen unter **Manueller Versand**. Paketdienst, Trackingnummer und optional Tracking-Link erfassen. Keine externen Zugangsdaten und kein Sendcloud-Konto erforderlich. Tracking wird je Position gespeichert und in der App/Bestellübersicht angezeigt.

## Architektur

`MarketplaceLogisticsService` verwaltet Bestände und Versandregeln. Die Käufer-API und beide Oberflächen verwenden dieselben Daten. Varianten erhalten eine aus ihren Attributen berechnete Identität; SKU- und Preisänderungen verändern diese nicht.

Die gewählte Variante und der Lagerbestand werden in Bestellpositionen festgehalten. Standortbestände werden bei Bestellerstellung unter Datenbanksperre reserviert, bei Zahlung verbraucht und bei Storno/Fehlschlag freigegeben. Offene Bestellungen reservieren bis zur Zahlung oder Stornierung; automatische Reservierungsfristen sind nicht eingerichtet.

`ShippingProvider` ist die austauschbare Versandschnittstelle. In `AppServiceProvider` ist zunächst `ManualShippingProvider` gebunden. Eine spätere Sendcloud-Anbindung implementiert diesen Vertrag im Backend; App und Web benötigen keine Anbieter-Zugangsdaten. Externe Labelkosten bleiben von den Kunden-Versandpreisen getrennt.

## Einführung

1. Datenbank sichern und Migration `2026_11_28_000001_add_shared_warehouse_variant_inventory` ausführen, bevor der neue Code genutzt wird.
2. Vorhandene Lieferländer werden übernommen. Bisherige Länderzeilen desselben Produkts und Lagers werden zu einem physischen Bestand summiert. Diese Mengen vor dem Produktivstart mit dem realen Bestand abgleichen.
3. Bestehende variable Artikel benötigen eine ausdrückliche Zuordnung ihrer Bestände zu Varianten und Standorten; die Migration verteilt keine unklaren Mengen auf Varianten.
4. Web-Assets bauen und die neue App-Version veröffentlichen/installieren.

Die Migration ist absichtlich nicht automatisch rückwärts ausführbar: Das Entfernen der Variantenidentitäten würde Bestände und Bestellhistorien zusammenführen. Für einen Rückbau ist ein geprüfter Datenrückbau bzw. eine Wiederherstellung der Sicherung erforderlich.

Tests: `MarketplaceLogisticsTest` prüft gemeinsame Länderpools, Versandpreise, Variantenpreise, Reservierung/Freigabe, Zahlung und manuellen Versand sowie Zugriffsrechte. Flutter: `product_logistics_test.dart`, `guest_marketplace_test.dart`, `marketplace_filters_test.dart`.
