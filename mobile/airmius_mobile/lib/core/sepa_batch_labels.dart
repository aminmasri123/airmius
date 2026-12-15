const sepaBatchLabels = <String, Map<String, String>>{
  "de": {
    "moreInvoices": "Weitere Rechnungen laden",
    "selectionHelp":
        "Wähle offene Restbeträge, die spätestens am Einzugsdatum fällig sind. Bereits reservierte Rechnungen sind ausgeblendet. Mandate und Bankdaten werden beim Vorbereiten erneut geprüft. Höchstens 200 Rechnungen je Lauf.",
    "exportHelp":
        "Der Download löst keine Bankzahlung aus. Wiederholtes Herunterladen liefert dieselbe Datei. Reiche einen Lauf nur einmal bei der Bank ein; ein Export markiert Rechnungen nicht als bezahlt.",
    "dueDate": "Fällig am",
    "selectedCount": "Ausgewählt",
    "noEligible":
        "Keine passenden offenen Rechnungen in dieser Auswahl. Prüfe Einzugsdatum, Reservierungen und die aktuelle Rechnungsliste.",

    "noticeDeadline": "Spätester Versandtag",
    "noticeExpired":
        "Die Vorabfrist ist abgelaufen. Ein neuer E-Mail-Versand ist gesperrt. Bereits fristgerecht erfolgten Versand nur mit Nachweis dokumentieren; andernfalls den Lauf stornieren und mit späterem Einzugsdatum neu vorbereiten.",
    "retryNoticeHelp":
        "Erneutes Senden berücksichtigt nur vorbereitete, wartende oder gesperrte Nachrichten. Bereits übergebene oder unklare Nachrichten werden nicht erneut versendet. Geänderte Empfänger erfordern einen neuen Lauf; vorher den bisherigen Versand prüfen.",
    "noticeAttention":
        "Mindestens eine Nachricht benötigt Prüfung. Öffne „Nachrichten prüfen“. Bei unklarem Versand oder Zurückweisung zuerst den Mailanbieter und den Empfänger prüfen; kein automatischer Neuversand.",
    "cancelHelp":
        "Der Lauf wird endgültig geschlossen. Die Rechnungen werden für einen neuen Lauf freigegeben. Bereits versendete Vorabinformationen bleiben versendet.",
    "cancelConfirm": "Ich bestätige die Stornierung dieses Laufs.",
    "cancelledHelp":
        "Dieser Lauf ist storniert und kann nicht mehr freigegeben oder exportiert werden.",
    "exportAgain": "Dieselbe Bankdatei erneut herunterladen",
    "exportAgainHelp":
        "Der Download enthält dieselbe Bankdatei und erzeugt keinen neuen Einzug. Nicht erneut bei der Bank einreichen. Ein exportierter Lauf kann hier nicht storniert werden; den Bankstatus separat klären.",
    "retryReason": "Grund für erneuten Einzug",
    "introSingle":
        "Einzel-Freigabe: Prüfe Rechnungen, Empfänger, Beträge und Einzugsdatum vor der Freigabe. Danach Vorabinformationen versenden und die Bankdatei herunterladen.",
    "approvalMode": "Freigaberegel",
    "singleApproval": "Einzel-Freigabe",
    "dualApproval": "Zwei-Personen-Freigabe",
    "approvalHelp":
        "Nur der Vereinsbesitzer kann diese Regel ändern. Einzel-Freigabe erlaubt berechtigten Personen, eigene Entwürfe freizugeben. Die Regel gilt auch für vorhandene Entwürfe. Änderungen und Freigaben werden protokolliert.",
    "reviewApproval":
        "Ich habe Empfänger, Beträge und Einzugsdatum dieses Laufs geprüft und gebe ihn frei.",
    "confirmApproval": "Bestätigen",
    "back": "Abbrechen",
    "title": "Lastschriftläufe",
    "intro":
        "Rechnungen auswählen, durch eine zweite Person freigeben und Vorabinformation dokumentieren. Danach kann die Bankdatei heruntergeladen werden.",
    "load": "Lastschriftläufe öffnen",
    "refresh": "Aktualisieren",
    "empty": "Noch keine Lastschriftläufe.",
    "date": "Einzugsdatum",
    "days": "Vereinbarte Vorabfrist in Tagen",
    "prepare": "Lauf vorbereiten",
    "select": "Offene Rechnungen auswählen",
    "reference": "Referenz",
    "status": "Status",
    "total": "Gesamt",
    "approve": "Freigeben",
    "noticeHelp":
        "Versende die Vorabinformation mit den unten aufgeführten Beträgen, Mandatsreferenzen und dem Einzugsdatum an alle betroffenen Zahler. Hier wird der bereits erfolgte Versand dokumentiert; diese Aktion versendet keine Nachricht.",
    "sentOn": "Versendet am",
    "channel": "Versandweg",
    "evidence": "Versandnachweis / Ablagereferenz",
    "confirm":
        "Ich bestätige den Versand an alle aufgeführten Zahler mit Betrag und Einzugsdatum.",
    "record": "Versand dokumentieren",
    "export": "Bankdatei herunterladen",
    "reason": "Grund für Stornierung",
    "cancel": "Lauf stornieren",
    "error": "Der Vorgang konnte nicht abgeschlossen werden.",
    "more": "Weitere laden",
    "draft": "Entwurf",
    "approved": "Freigegeben",
    "notified": "Vorabinformation dokumentiert",
    "exported": "Exportiert",
    "cancelled": "Storniert",
    "email": "E-Mail",
    "letter": "Brief",
    "portal": "Mitgliederportal",
    "secondPerson": "Eine andere berechtigte Person muss freigeben.",
    "items": "Positionen",
    "saved": "Gespeichert.",
    "prepareMessages": "Vorabinformationen vorbereiten",
    "sendMessages": "Vorabinformationen senden",
    "noticePreview": "Nachrichten prüfen",
    "sendConfirm":
        "Ich habe Inhalte und Empfänger geprüft und bestätige, dass diese Adressen die jeweiligen Beitragszahler erreichen. Jetzt per E-Mail senden.",
    "sendNoticeHelp":
        "Nach dem Versand den Status aktualisieren. „Übergeben“ bestätigt die Annahme durch den Mailtransport, nicht den Empfang. Unklare Ergebnisse vor weiteren Schritten extern prüfen.",
    "mail_prepared": "Vorbereitet",
    "mail_queued": "In Warteschlange",
    "mail_sending": "Wird gesendet",
    "mail_sent": "An Mailtransport übergeben",
    "mail_uncertain": "Versand unklar – extern prüfen",
    "mail_blocked": "Versand gesperrt",
    "mail_cancelled": "Versand abgebrochen",
    "provider_pending": "Zustellmeldung des Anbieters ausstehend",
    "provider_delivered": "Vom Mailanbieter als zugestellt bestätigt",
    "provider_bounced": "Vom Mailanbieter zurückgewiesen",
    "dispatch_blocked": "Rechte, Empfänger, Rechnungen oder Vorabfrist prüfen.",
    "transport_uncertain":
        "Versandergebnis unklar. Kein automatischer Neuversand.",
    "bankResults": "Bankergebnisse",
    "settleItem": "Zahlungseingang bestätigen",
    "returnItem": "Rückgabe erfassen",
    "retryItem": "Erneuten Einzug freigeben",
    "bookedOn": "Buchungsdatum laut Bank",
    "bankReference": "Eindeutige Bank-Buchungsreferenz",
    "returnReason": "Rückgabegrund laut Bank",
    "bankFee": "Bankgebühr (EUR)",
    "feeHelp":
        "Die Gebühr wird nur dokumentiert, nicht gebucht oder dem Mitglied berechnet.",
    "bankConfirm":
        "Ich habe den Bankbeleg, die Position und den Buchungsstand geprüft.",
    "retryConfirm":
        "Ich habe Rückgabegrund und Voraussetzungen für einen neuen Einzug geprüft. Ein neuer Lauf mit Freigabe und Vorabinformation ist erforderlich.",
    "paymentChoice": "Zahlung zuordnen",
    "newPayment": "Neuen Zahlungseingang buchen",
    "existingPayment": "Vorhandene Zahlung",
    "result_settled": "Zahlungseingang bestätigt",
    "result_returned": "Rückgabe erfasst",
    "retryAllowed": "Neuer Lauf freigegeben",
    "returnHelp":
        "Ist der Zahlungseingang schon verbucht, ordne ihn zuerst über „Zahlungseingang bestätigen“ zu. Sonst wird keine vorhandene Zahlung zurückgenommen.",
    "bankHelp":
        "Hier werden belegte Bankergebnisse dokumentiert. Es wird keine Banktransaktion ausgelöst.",
    "paymentReturned": "Zurückgegeben",
  },
  "en": {
    "moreInvoices": "Load more invoices",
    "selectionHelp":
        "Select outstanding balances due on or before collection. Reserved invoices are hidden. Mandates and bank details are checked again when preparing the batch. Maximum 200 invoices per batch.",
    "exportHelp":
        "Downloading does not trigger a bank payment. Repeated downloads return the same file. Submit each batch to the bank only once; exporting does not mark invoices as paid.",
    "dueDate": "Due on",
    "selectedCount": "Selected",
    "noEligible":
        "No matching outstanding invoices in this selection. Check the collection date, reservations and current invoice list.",

    "noticeDeadline": "Latest dispatch date",
    "noticeExpired":
        "The notice period has expired. New email dispatch is blocked. Record an earlier timely dispatch only with evidence; otherwise cancel this batch and prepare a new one with a later collection date.",
    "retryNoticeHelp":
        "Sending again processes only prepared, queued or blocked messages. Accepted or uncertain messages are never resent. Changed recipients require a new batch; check previous dispatch first.",
    "noticeAttention":
        "At least one message needs attention. Open “Review messages”. For uncertain dispatch or a bounce, check the mail provider and recipient first; there is no automatic resend.",
    "cancelHelp":
        "This run will be closed permanently. Its invoices will be released for a new run. Notices already sent remain sent.",
    "cancelConfirm": "I confirm cancellation of this run.",
    "cancelledHelp":
        "This run is cancelled and can no longer be approved or exported.",
    "exportAgain": "Download the same bank file again",
    "exportAgainHelp":
        "The download contains the same bank file and does not create a new debit. Do not submit it to the bank again. An exported run cannot be cancelled here; clarify its status with the bank.",
    "retryReason": "Reason for a new debit",
    "introSingle":
        "Single approval: Check invoices, recipients, amounts and collection date before approval. Then send advance notices and download the bank file.",
    "approvalMode": "Approval rule",
    "singleApproval": "Single approval",
    "dualApproval": "Two-person approval",
    "approvalHelp":
        "Only the club owner can change this rule. Single approval allows authorized users to approve their own drafts, including existing drafts. Changes and approvals are recorded.",
    "reviewApproval":
        "I have checked the recipients, amounts and collection date and approve this batch.",
    "confirmApproval": "Confirm",
    "back": "Cancel",
    "title": "Direct debit batches",
    "intro":
        "Select invoices, obtain approval from a second person and record the advance notice. Then download the bank file.",
    "load": "Open debit batches",
    "refresh": "Refresh",
    "empty": "No debit batches yet.",
    "date": "Collection date",
    "days": "Agreed notice period in days",
    "prepare": "Prepare batch",
    "select": "Select outstanding invoices",
    "reference": "Reference",
    "status": "Status",
    "total": "Total",
    "approve": "Approve",
    "noticeHelp":
        "Send the advance notice with the amounts, mandate references and collection date below to all affected payers. Record the completed dispatch here; this action does not send a message.",
    "sentOn": "Sent on",
    "channel": "Channel",
    "evidence": "Dispatch evidence / filing reference",
    "confirm":
        "I confirm dispatch to all listed payers with the amount and collection date.",
    "record": "Record dispatch",
    "export": "Download bank file",
    "reason": "Cancellation reason",
    "cancel": "Cancel batch",
    "error": "The action could not be completed.",
    "more": "Load more",
    "draft": "Draft",
    "approved": "Approved",
    "notified": "Notice recorded",
    "exported": "Exported",
    "cancelled": "Cancelled",
    "email": "Email",
    "letter": "Letter",
    "portal": "Member portal",
    "secondPerson": "A different authorized person must approve.",
    "items": "Entries",
    "saved": "Saved.",
    "prepareMessages": "Prepare advance notices",
    "sendMessages": "Send advance notices",
    "noticePreview": "Review messages",
    "sendConfirm":
        "I reviewed the content and recipients and confirm that these addresses reach the respective payers. Send by email now.",
    "sendNoticeHelp":
        "Refresh the status after sending. “Accepted” means the mail transport accepted the message, not that it was received. Verify uncertain outcomes externally before proceeding.",
    "mail_prepared": "Prepared",
    "mail_queued": "Queued",
    "mail_sending": "Sending",
    "mail_sent": "Accepted by mail transport",
    "mail_uncertain": "Dispatch uncertain – verify externally",
    "mail_blocked": "Dispatch blocked",
    "mail_cancelled": "Dispatch cancelled",
    "provider_pending": "Awaiting provider delivery feedback",
    "provider_delivered": "Delivery confirmed by mail provider",
    "provider_bounced": "Rejected by mail provider",
    "dispatch_blocked":
        "Check permissions, recipients, invoices and the notice period.",
    "transport_uncertain": "Uncertain dispatch result. No automatic resend.",
    "bankResults": "Bank results",
    "settleItem": "Confirm payment receipt",
    "returnItem": "Record return",
    "retryItem": "Authorize another debit",
    "bookedOn": "Bank booking date",
    "bankReference": "Unique bank booking reference",
    "returnReason": "Return reason from bank",
    "bankFee": "Bank fee (EUR)",
    "feeHelp":
        "The fee is recorded only; it is not posted or charged to the member.",
    "bankConfirm": "I checked the bank evidence, entry and recorded payments.",
    "retryConfirm":
        "I checked the return reason and prerequisites for another debit. A new batch with approval and advance notice is required.",
    "paymentChoice": "Assign payment",
    "newPayment": "Record a new incoming payment",
    "existingPayment": "Existing payment",
    "result_settled": "Payment receipt confirmed",
    "result_returned": "Return recorded",
    "retryAllowed": "New batch authorized",
    "returnHelp":
        "If the incoming payment is already recorded, link it first using “Confirm payment receipt”. Otherwise no existing payment will be reversed.",
    "bankHelp":
        "Document verified bank results here. No bank transaction is initiated.",
    "paymentReturned": "Returned",
  },
  "fr": {
    "moreInvoices": "Charger plus de factures",
    "selectionHelp":
        "Sélectionnez les soldes dus au plus tard à la date de prélèvement. Les factures réservées sont masquées. Les mandats et coordonnées bancaires sont revérifiés à la préparation. Maximum 200 factures par lot.",
    "exportHelp":
        "Le téléchargement ne déclenche aucun paiement bancaire. Un nouveau téléchargement fournit le même fichier. Ne transmettez chaque lot à la banque qu’une fois ; l’export ne marque pas les factures comme payées.",
    "dueDate": "Échéance",
    "selectedCount": "Sélectionnées",
    "noEligible":
        "Aucune facture ouverte correspondante. Vérifiez la date de prélèvement, les réservations et la liste actuelle des factures.",

    "noticeDeadline": "Dernière date d’envoi",
    "noticeExpired":
        "Le délai de préavis est dépassé. Tout nouvel envoi est bloqué. Documentez un envoi antérieur dans les délais uniquement avec un justificatif ; sinon annulez le lot et préparez-en un nouveau avec une date de prélèvement ultérieure.",
    "retryNoticeHelp":
        "Un nouvel envoi traite uniquement les messages préparés, en attente ou bloqués. Les messages acceptés ou incertains ne sont jamais renvoyés. Un destinataire modifié nécessite un nouveau lot ; vérifiez d’abord les envois précédents.",
    "noticeAttention":
        "Au moins un message doit être vérifié. Ouvrez « Vérifier les messages ». En cas d’envoi incertain ou de rejet, vérifiez d’abord le prestataire et le destinataire ; aucun renvoi automatique.",
    "cancelHelp":
        "Ce lot sera clôturé définitivement. Les factures seront libérées pour un nouveau lot. Les avis déjà envoyés restent envoyés.",
    "cancelConfirm": "Je confirme l’annulation de ce lot.",
    "cancelledHelp":
        "Ce lot est annulé et ne peut plus être approuvé ni exporté.",
    "exportAgain": "Télécharger à nouveau le même fichier bancaire",
    "exportAgainHelp":
        "Le téléchargement contient le même fichier bancaire et ne crée aucun nouveau prélèvement. Ne le soumettez pas de nouveau à la banque. Un lot exporté ne peut pas être annulé ici ; vérifiez son statut auprès de la banque.",
    "retryReason": "Motif du nouveau prélèvement",
    "introSingle":
        "Validation individuelle : vérifiez les factures, destinataires, montants et date de prélèvement. Envoyez ensuite les préavis et téléchargez le fichier bancaire.",
    "approvalMode": "Règle de validation",
    "singleApproval": "Validation individuelle",
    "dualApproval": "Validation à deux personnes",
    "approvalHelp":
        "Seul le propriétaire du club peut modifier cette règle. La validation individuelle autorise les personnes habilitées à valider leurs propres brouillons, même existants. Les changements et validations sont consignés.",
    "reviewApproval":
        "J’ai vérifié les destinataires, montants et date de prélèvement et je valide ce lot.",
    "confirmApproval": "Confirmer",
    "back": "Annuler",
    "title": "Lots de prélèvement",
    "intro":
        "Sélectionnez les factures, obtenez une seconde approbation et documentez la notification préalable, puis téléchargez le fichier bancaire.",
    "load": "Ouvrir les lots",
    "refresh": "Actualiser",
    "empty": "Aucun lot de prélèvement.",
    "date": "Date de prélèvement",
    "days": "Délai convenu en jours",
    "prepare": "Préparer le lot",
    "select": "Sélectionner les factures ouvertes",
    "reference": "Référence",
    "status": "État",
    "total": "Total",
    "approve": "Approuver",
    "noticeHelp":
        "Envoyez la notification avec les montants, références de mandat et la date ci-dessous à tous les payeurs concernés. Documentez ici l’envoi effectué ; cette action n’envoie aucun message.",
    "sentOn": "Envoyé le",
    "channel": "Canal",
    "evidence": "Preuve d’envoi / référence du dossier",
    "confirm":
        "Je confirme l’envoi à tous les payeurs avec le montant et la date de prélèvement.",
    "record": "Documenter l’envoi",
    "export": "Télécharger le fichier bancaire",
    "reason": "Motif d’annulation",
    "cancel": "Annuler le lot",
    "error": "L’action n’a pas pu être effectuée.",
    "more": "Charger la suite",
    "draft": "Brouillon",
    "approved": "Approuvé",
    "notified": "Notification documentée",
    "exported": "Exporté",
    "cancelled": "Annulé",
    "email": "E-mail",
    "letter": "Courrier",
    "portal": "Portail membre",
    "secondPerson": "Une autre personne autorisée doit approuver.",
    "items": "Lignes",
    "saved": "Enregistré.",
    "prepareMessages": "Préparer les prénotifications",
    "sendMessages": "Envoyer les prénotifications",
    "noticePreview": "Vérifier les messages",
    "sendConfirm":
        "J’ai vérifié le contenu et les destinataires et confirme que ces adresses permettent de joindre les payeurs concernés. Envoyer maintenant par e-mail.",
    "sendNoticeHelp":
        "Actualisez le statut après l’envoi. « Accepté » signifie accepté par le transport de courrier, et non reçu par le destinataire. Vérifiez les résultats incertains avant de poursuivre.",
    "mail_prepared": "Préparé",
    "mail_queued": "En attente",
    "mail_sending": "Envoi en cours",
    "mail_sent": "Accepté par le transport de courrier",
    "mail_uncertain": "Envoi incertain – vérifier",
    "mail_blocked": "Envoi bloqué",
    "mail_cancelled": "Envoi annulé",
    "provider_pending": "Confirmation de livraison du fournisseur en attente",
    "provider_delivered": "Livraison confirmée par le fournisseur de courrier",
    "provider_bounced": "Rejeté par le fournisseur de courrier",
    "dispatch_blocked":
        "Vérifiez les droits, les destinataires, les factures et le délai de préavis.",
    "transport_uncertain":
        "Résultat d’envoi incertain. Aucun renvoi automatique.",
    "bankResults": "Résultats bancaires",
    "settleItem": "Confirmer l’encaissement",
    "returnItem": "Enregistrer le retour",
    "retryItem": "Autoriser un nouveau prélèvement",
    "bookedOn": "Date comptable de la banque",
    "bankReference": "Référence bancaire unique",
    "returnReason": "Motif de retour fourni par la banque",
    "bankFee": "Frais bancaires (EUR)",
    "feeHelp":
        "Les frais sont uniquement documentés, sans écriture ni facturation au membre.",
    "bankConfirm":
        "J’ai vérifié le justificatif bancaire, la ligne et les paiements enregistrés.",
    "retryConfirm":
        "J’ai vérifié le motif du retour et les conditions d’un nouveau prélèvement. Un nouveau lot avec validation et prénotification est nécessaire.",
    "paymentChoice": "Affecter un paiement",
    "newPayment": "Enregistrer un nouvel encaissement",
    "existingPayment": "Paiement existant",
    "result_settled": "Encaissement confirmé",
    "result_returned": "Retour enregistré",
    "retryAllowed": "Nouveau lot autorisé",
    "returnHelp":
        "Si l’encaissement est déjà enregistré, affectez-le d’abord via « Confirmer l’encaissement ». Sinon, aucun paiement existant ne sera annulé.",
    "bankHelp":
        "Documentez ici les résultats bancaires vérifiés. Aucune transaction bancaire n’est déclenchée.",
    "paymentReturned": "Retourné",
  },
  "ar": {
    "moreInvoices": "تحميل المزيد من الفواتير",
    "selectionHelp":
        "اختر الأرصدة المستحقة في تاريخ التحصيل أو قبله. تُخفى الفواتير المحجوزة. يتم التحقق مجدداً من التفويضات والبيانات المصرفية عند إعداد الدفعة. الحد الأقصى 200 فاتورة.",
    "exportHelp":
        "التنزيل لا ينفذ دفعة مصرفية. التنزيل المتكرر يعيد الملف نفسه. أرسل كل دفعة إلى البنك مرة واحدة فقط؛ التصدير لا يحدد الفواتير كمدفوعة.",
    "dueDate": "تاريخ الاستحقاق",
    "selectedCount": "المحدد",
    "noEligible":
        "لا توجد فواتير مفتوحة مطابقة. تحقق من تاريخ التحصيل والحجوزات وقائمة الفواتير الحالية.",

    "noticeDeadline": "آخر موعد للإرسال",
    "noticeExpired":
        "انتهت مهلة الإشعار. تم حظر إرسال بريد جديد. وثّق الإرسال السابق ضمن المهلة فقط مع دليل؛ وإلا ألغِ الدفعة وأعد إعدادها بتاريخ تحصيل لاحق.",
    "retryNoticeHelp":
        "تعالج إعادة الإرسال الرسائل المعدّة أو المنتظرة أو المحظورة فقط. لا تُرسل الرسائل المقبولة أو غير المؤكدة مجددًا. يتطلب تغيير المستلم دفعة جديدة؛ تحقّق من الإرسال السابق أولًا.",
    "noticeAttention":
        "تحتاج رسالة واحدة على الأقل إلى مراجعة. افتح مراجعة الرسائل. عند غموض الإرسال أو رفضه، تحقّق من مزوّد البريد والمستلم أولًا؛ لا توجد إعادة إرسال تلقائية.",
    "cancelHelp":
        "سيتم إغلاق هذه الدفعة نهائياً وتحرير الفواتير لدفعة جديدة. الإشعارات المرسلة تبقى مرسلة.",
    "cancelConfirm": "أؤكد إلغاء هذه الدفعة.",
    "cancelledHelp": "هذه الدفعة ملغاة ولا يمكن اعتمادها أو تصديرها مجدداً.",
    "exportAgain": "تنزيل الملف البنكي نفسه مجدداً",
    "exportAgainHelp":
        "يحتوي التنزيل على الملف البنكي نفسه ولا ينشئ خصماً جديداً. لا ترسله إلى البنك مجدداً. لا يمكن إلغاء دفعة مصدرة هنا؛ تحقق من حالتها لدى البنك.",
    "retryReason": "سبب الخصم الجديد",
    "introSingle":
        "موافقة فردية: تحقق من الفواتير والمستلمين والمبالغ وتاريخ الخصم قبل الموافقة، ثم أرسل الإشعارات المسبقة ونزّل الملف البنكي.",
    "approvalMode": "قاعدة الموافقة",
    "singleApproval": "موافقة فردية",
    "dualApproval": "موافقة شخصين",
    "approvalHelp":
        "يمكن لمالك النادي فقط تغيير القاعدة. تسمح الموافقة الفردية للمخولين بالموافقة على مسوداتهم، بما فيها المسودات الحالية. يتم تسجيل التغييرات والموافقات.",
    "reviewApproval":
        "راجعت المستلمين والمبالغ وتاريخ الخصم وأوافق على هذه الدفعة.",
    "confirmApproval": "تأكيد",
    "back": "إلغاء",
    "title": "دفعات الخصم المباشر",
    "intro":
        "اختر الفواتير واحصل على اعتماد شخص آخر وسجّل الإشعار المسبق، ثم نزّل ملف البنك.",
    "load": "فتح دفعات الخصم",
    "refresh": "تحديث",
    "empty": "لا توجد دفعات خصم بعد.",
    "date": "تاريخ التحصيل",
    "days": "مهلة الإشعار المتفق عليها بالأيام",
    "prepare": "إعداد الدفعة",
    "select": "اختيار الفواتير المفتوحة",
    "reference": "المرجع",
    "status": "الحالة",
    "total": "الإجمالي",
    "approve": "اعتماد",
    "noticeHelp":
        "أرسل الإشعار المسبق بالمبالغ ومراجع التفويض وتاريخ التحصيل أدناه إلى جميع الدافعين المعنيين. سجّل الإرسال المنجز هنا؛ هذا الإجراء لا يرسل أي رسالة.",
    "sentOn": "تاريخ الإرسال",
    "channel": "طريقة الإرسال",
    "evidence": "إثبات الإرسال / مرجع الحفظ",
    "confirm": "أؤكد الإرسال إلى جميع الدافعين مع المبلغ وتاريخ التحصيل.",
    "record": "توثيق الإرسال",
    "export": "تنزيل ملف البنك",
    "reason": "سبب الإلغاء",
    "cancel": "إلغاء الدفعة",
    "error": "تعذّر إكمال الإجراء.",
    "more": "تحميل المزيد",
    "draft": "مسودة",
    "approved": "معتمدة",
    "notified": "الإشعار موثّق",
    "exported": "مصدّرة",
    "cancelled": "ملغاة",
    "email": "بريد إلكتروني",
    "letter": "رسالة ورقية",
    "portal": "بوابة العضو",
    "secondPerson": "يجب أن يعتمدها شخص آخر مخوّل.",
    "items": "البنود",
    "saved": "تم الحفظ.",
    "prepareMessages": "إعداد الإشعارات المسبقة",
    "sendMessages": "إرسال الإشعارات المسبقة",
    "noticePreview": "مراجعة الرسائل",
    "sendConfirm":
        "راجعت المحتوى والمستلمين وأؤكد أن هذه العناوين تصل إلى دافعي الرسوم المعنيين. أرسل بالبريد الإلكتروني الآن.",
    "sendNoticeHelp":
        "حدّث الحالة بعد الإرسال. تعني «مقبول» أن خدمة البريد قبلت الرسالة، وليس أن المستلم استلمها. تحقّق خارجيًا من النتائج غير المؤكدة قبل المتابعة.",
    "mail_prepared": "مُعدّ",
    "mail_queued": "في قائمة الانتظار",
    "mail_sending": "جارٍ الإرسال",
    "mail_sent": "قبلته خدمة البريد",
    "mail_uncertain": "الإرسال غير مؤكد – تحقّق خارجيًا",
    "mail_blocked": "الإرسال محظور",
    "mail_cancelled": "أُلغي الإرسال",
    "provider_pending": "بانتظار تأكيد التسليم من مزود البريد",
    "provider_delivered": "أكد مزود البريد التسليم",
    "provider_bounced": "رفض مزود البريد الرسالة",
    "dispatch_blocked": "راجع الصلاحيات والمستلمين والفواتير ومدة الإشعار.",
    "transport_uncertain": "نتيجة الإرسال غير مؤكدة. لا إعادة إرسال تلقائية.",
    "bankResults": "النتائج البنكية",
    "settleItem": "تأكيد التحصيل",
    "returnItem": "تسجيل الإرجاع",
    "retryItem": "السماح بخصم جديد",
    "bookedOn": "تاريخ القيد لدى البنك",
    "bankReference": "مرجع القيد البنكي الفريد",
    "returnReason": "سبب الإرجاع حسب البنك",
    "bankFee": "رسوم البنك (يورو)",
    "feeHelp": "تُوثّق الرسوم فقط؛ ولا تُقيّد محاسبيًا أو تُحمّل على العضو.",
    "bankConfirm": "راجعت المستند البنكي والبند والمدفوعات المسجلة.",
    "retryConfirm":
        "راجعت سبب الإرجاع وشروط الخصم الجديد. يلزم إعداد دفعة جديدة مع الموافقة والإشعار المسبق.",
    "paymentChoice": "ربط الدفع",
    "newPayment": "تسجيل تحصيل جديد",
    "existingPayment": "دفع مسجل",
    "result_settled": "تم تأكيد التحصيل",
    "result_returned": "تم تسجيل الإرجاع",
    "retryAllowed": "تم السماح بدفعة جديدة",
    "returnHelp":
        "إذا كان التحصيل مسجلًا بالفعل، فاربطه أولًا عبر «تأكيد التحصيل». وإلا فلن يتم عكس أي دفع مسجل.",
    "bankHelp":
        "وثّق هنا النتائج البنكية المتحقّق منها. لا يتم تنفيذ أي معاملة بنكية.",
    "paymentReturned": "أُعيد",
  },
};
