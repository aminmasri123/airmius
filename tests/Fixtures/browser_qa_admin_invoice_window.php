<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\AdminInvoiceWindow;

// The shared login fixture verifies the isolated database, CLI mode and test credentials.
require __DIR__.'/browser_qa_admin_subscription_lists.php';

DB::transaction(function () use ($fixture) {
    $actor = User::where('email', $fixture['admin'])->firstOrFail();
    AdminInvoiceWindow::insert($actor, 500);
});
