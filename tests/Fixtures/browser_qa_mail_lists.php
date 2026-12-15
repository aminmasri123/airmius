<?php

use App\Models\MailDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ! in_array($argv[1] ?? null, ['seed-mail-lists', 'seed-revoke-mail-lists'], true)) {
    throw new RuntimeException('An isolated mail list test database is required.');
}

if ($argv[1] === 'seed-revoke-mail-lists') {
    $key = $argv[2] ?? '';
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Invalid fixture key.');
    }
    $manager = User::where('email', "qa-mail-$key@airmius.test")->sole();
    if (! $manager->hasDirectPermission('system.manage') || $manager->roles()->exists()
        || ! MailDelivery::where('mail_type', "qa.$key")->where('created_by', $manager->id)->exists()) {
        throw new RuntimeException('Expected an isolated mail list viewer.');
    }
    $manager->revokePermissionTo('system.manage');
    echo 'QA_MAIL_REVOKED'.PHP_EOL;

    return;
}

$fixture = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $manager = User::factory()->create([
        'name' => 'Alex Mailtest', 'email' => "qa-mail-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $manager->givePermissionTo('system.manage');

    // Only inert log entries. Never dispatch a job, schedule a campaign or resolve a recipient.
    $states = [...array_fill(0, 101, 'failed'), 'queued', 'scheduled', 'cancelled', 'sent', 'resolved'];
    foreach ($states as $number => $status) {
        $delivery = MailDelivery::create([
            'dedupe_key' => "qa.$key.$number", 'mail_type' => "qa.$key", 'created_by' => $manager->id,
            'recipient_name' => "Müller $key $number", 'recipient_email' => "$key-$number@airmius.test",
            'from_address' => "absender-$key@airmius.test", 'primary_category' => 'system', 'mailer' => 'array',
            'status' => $status, 'attempts' => $number === 0 ? 3 : 0,
            'last_attempt_at' => $number === 0 ? now()->subMinutes(3) : null,
            'scheduled_at' => $status === 'scheduled' ? now()->addYear() : null,
            'cancelled_at' => $status === 'cancelled' ? now() : null,
            'next_attempt_at' => $status === 'queued' ? now()->addYear() : null,
            'context' => ['recipient_snapshot' => [['name' => "internal-only-$key"]]],
        ]);
        $oldest ??= $delivery;
    }

    return ['key' => $key, 'oldest' => $oldest->id];
});

echo 'QA_MAIL_LISTS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
