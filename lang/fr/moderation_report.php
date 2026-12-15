<?php

return [
    'title' => 'Décision de modération de la publication',
    'post' => 'Publication',
    'reason' => 'Motif',
    'appeal' => 'Recours',
    'submit_appeal' => 'Déposer un recours',
    'decision' => 'Décision sur le recours',
    'accept' => 'Accepter le recours',
    'reject' => 'Rejeter le recours',
    'remove_post' => 'La publication sera masquée. Son auteur recevra une notification et pourra déposer un recours.',
    'confirm_post' => 'Masquer la publication',
    'report_status' => [
        'open' => 'Ouvert',
        'actioned' => 'Traité',
        'dismissed' => 'Classé sans suite',
    ],
    'report_reason' => [
        'insult' => 'Insulte',
        'bullying' => 'Harcèlement',
        'hate' => 'Discours haineux',
        'sexual' => 'Contenu sexuel',
        'violence' => 'Violence',
        'threat' => 'Menace',
        'image_rights' => 'Droit à l’image',
        'spam' => 'Spam',
        'other' => 'Autre',
    ],
    'status' => [
        'pending' => 'Recours en cours d’examen',
        'accepted' => 'Recours accepté',
        'rejected' => 'Recours rejeté',
    ],
    'notifications' => [
        'removed' => 'Décision de modération pour la publication nº :post',
        'appeal_decided' => 'Décision du recours pour la publication nº :post',
    ],
];
