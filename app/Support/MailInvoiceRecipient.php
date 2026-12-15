<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\User;

final class MailInvoiceRecipient
{
    /** A delayed delivery must still belong to the intended recipient. */
    public static function find(int $invoiceId, int $userId): ?Invoice
    {
        $recipient = User::find($userId);

        return $recipient ? Invoice::query()->ownedBy($recipient)->find($invoiceId) : null;
    }
}
