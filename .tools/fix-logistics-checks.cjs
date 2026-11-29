const fs=require('fs');const root='.tools/logistics-release/';
const rows=[
['Bestand und Versand','Stock and shipping','Stock et livraison','المخزون والشحن'],
['← Zurück zu meinen Produkten','← Back to my products','← Retour à mes produits','← العودة إلى منتجاتي'],
['Bestände werden je Standort geführt. Mehrere Lieferländer greifen auf denselben Bestand zu. Standortänderungen gelten für alle Artikel dieses Standorts.','Stock is managed per location. Multiple delivery countries share the same stock. Location changes apply to all products at that location.','Le stock est géré par site. Plusieurs pays de livraison partagent le même stock. Les modifications du site concernent tous ses articles.','يُدار المخزون لكل موقع. تشترك عدة دول توصيل في المخزون نفسه. تنطبق تغييرات الموقع على جميع منتجاته.'],
['Lager und Filialen','Warehouses and branches','Entrepôts et agences','المستودعات والفروع'],
['Standort auswählen','Select location','Choisir un site','اختر الموقع'],
['Neuen Standort anlegen','Create a location','Créer un site','إنشاء موقع'],
['Standorttyp','Location type','Type de site','نوع الموقع'],
['Lager','Warehouse','Entrepôt','مستودع'],['Filiale','Branch','Agence','فرع'],
['Standortland (z. B. DE)','Location country (e.g. DE)','Pays du site (p. ex. DE)','بلد الموقع (مثلاً DE)'],
['Lieferländer (z. B. DE, FR, AT)','Delivery countries (e.g. DE, FR, AT)','Pays de livraison (p. ex. DE, FR, AT)','دول التوصيل (مثلاً DE, FR, AT)'],
['Artikel / Variante','Product / variant','Article / variante','المنتج / الخيار'],
['Gesamter Artikel','Entire product','Article entier','المنتج بالكامل'],
['Variante auswählen','Select variant','Choisir une variante','اختر الخيار'],
['Physischer Bestand','Physical stock','Stock physique','المخزون الفعلي'],
['Lieferzeit (Tage)','Delivery time (days)','Délai de livraison (jours)','مدة التوصيل (أيام)'],
['Bestandszeile entfernen','Remove stock row','Supprimer la ligne de stock','إزالة صف المخزون'],
['+ Standort / Variante hinzufügen','+ Add location / variant','+ Ajouter un site / une variante','+ إضافة موقع / خيار'],
['Ländergruppen wie Europa legst du mit konkreten Ländercodes fest. Kleinere Gruppen haben Vorrang. Bei eigenen Regeln sind nur die aufgeführten Länder erlaubt. Ohne Regeln gelten die Standardtarife. Der Preis gilt pro Artikelposition, unabhängig von der Stückzahl.','Define groups such as Europe using country codes. Smaller groups take priority. Custom rules allow only the listed countries. Without rules, standard rates apply. The price applies per order line, regardless of quantity.','Définissez les groupes comme l’Europe avec des codes pays. Les petits groupes sont prioritaires. Les règles personnalisées autorisent uniquement les pays indiqués. Sans règle, les tarifs standard s’appliquent. Le prix s’applique par ligne, indépendamment de la quantité.','حدد مجموعات مثل أوروبا باستخدام رموز الدول. للمجموعات الأصغر الأولوية. تسمح القواعد المخصصة بالدول المذكورة فقط. دون قواعد تسري الأسعار الافتراضية. السعر لكل بند طلب بغض النظر عن الكمية.'],
['Europa','Europe','Europe','أوروبا'],['DE, FR, AT, BE','DE, FR, AT, BE','DE, FR, AT, BE','DE, FR, AT, BE'],
['Preis in Cent','Price in cents','Prix en centimes','السعر بالسنت'],
['Regel entfernen','Remove rule','Supprimer la règle','إزالة القاعدة'],
['+ Versandregel','+ Shipping rule','+ Règle de livraison','+ قاعدة شحن'],
['Gespeichert.','Saved.','Enregistré.','تم الحفظ.'],
['Wird gespeichert …','Saving…','Enregistrement…','جارٍ الحفظ…'],
['Bestand und Versand speichern','Save stock and shipping','Enregistrer le stock et la livraison','حفظ المخزون والشحن'],
['Manueller Versand · bezahlte Artikel','Manual shipping · paid products','Expédition manuelle · articles payés','الشحن اليدوي · المنتجات المدفوعة'],
['Etikett beim Paketdienst kaufen und Versand hier erfassen. Jede Bestellposition bleibt ihrem Standort zugeordnet.','Purchase a label from the carrier and record shipping here. Each order line stays assigned to its location.','Achetez une étiquette auprès du transporteur et enregistrez l’expédition ici. Chaque ligne de commande reste affectée à son site.','اشترِ ملصق الشحن من شركة النقل وسجّل الشحنة هنا. يظل كل بند طلب مرتبطاً بموقعه.'],
['Versand bearbeiten','Edit shipping','Modifier l’expédition','تعديل الشحن'],
['Vorbereitet','Prepared','Préparé','مجهز'],['Versendet','Shipped','Expédié','تم الشحن'],['Zugestellt','Delivered','Livré','تم التسليم'],
['Paketdienst','Carrier','Transporteur','شركة الشحن'],['Trackingnummer','Tracking number','Numéro de suivi','رقم التتبع'],
['Tracking-Link (optional)','Tracking link (optional)','Lien de suivi (facultatif)','رابط التتبع (اختياري)'],
['Versand speichern','Save shipping','Enregistrer l’expédition','حفظ الشحن'],
['Keine bezahlten Lieferungen vorhanden.','No paid shipments available.','Aucune livraison payée disponible.','لا توجد شحنات مدفوعة.']
];
for(const [i,locale] of ['de','en','fr','ar'].entries()){const p=root+'resources/js/lang/auto/'+locale+'.json';const data=JSON.parse(fs.readFileSync(p,'utf8'));for(const row of rows)data.auto[row[0]]=row[i];fs.writeFileSync(p,JSON.stringify(data,null,2)+'\n');}
const p=root+'tests/Feature/MobileCommerceProductVariantsTest.php';let s=fs.readFileSync(p,'utf8');s=s.replace("        $this->assertSame($payload['variants'], MarketplaceProduct::findOrFail($id)->variants);",()=>`        $storedVariants = MarketplaceProduct::findOrFail($id)->variants;
        $this->assertCount(48, array_unique(array_column($storedVariants, 'key')));
        foreach ($storedVariants as $variant) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $variant['key']);
        }
        $this->assertSame($payload['variants'], array_map(function (array $variant): array {
            unset($variant['key']);
            return $variant;
        }, $storedVariants));`);fs.writeFileSync(p,s);
console.log('Added four-language shipping catalog and variant identity assertions.');
