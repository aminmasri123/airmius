<?php

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ($argv[1] ?? null) !== 'seed-editorial-lists') {
    throw new RuntimeException('An isolated editorial test database is required.');
}

$fixture = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $editor = User::factory()->create([
        'name' => 'Alex Redaktion', 'email' => "qa-editor-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $editor->assignRole('redaktor');
    if (! $editor->can('blog.update') || $editor->can('blog.publish')) {
        throw new RuntimeException('Expected an editor without release rights.');
    }

    foreach (range(0, 63) as $number) {
        $post = BlogPost::create([
            'author_id' => $editor->id, 'slug' => "qa-$key-$number",
            'title' => $number === 63 ? 'Autre série' : "Chronique $key · $number",
            'content_locale' => $number === 61 ? 'de' : 'fr', 'status' => $number === 62 ? 'review' : 'draft',
            'content' => '<p>La saison commence avec <strong>une équipe</strong>.</p>',
            'excerpt' => 'Échange sur les prochains entraînements.',
        ]);
        $oldest ??= $post;
    }

    return ['key' => $key, 'post' => $oldest->id];
});

echo 'QA_EDITORIAL_LISTS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
