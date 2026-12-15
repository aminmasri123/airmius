<?php

use App\Mail\PublicGuestConfirmation;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Club;
use App\Models\Event;
use App\Models\LearningCourse;
use App\Models\Sponsor;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

if (PHP_SAPI === 'cli-server' && app()->environment('browser-qa') && ($_SERVER['HTTP_X_AIRMIUS_QA_PUBLIC'] ?? '') === 'local') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake) {
        app()->terminating(function () use ($state) {
            foreach (Mail::sent(PublicGuestConfirmation::class) as $mail) {
                $email = $mail->to[0]['address'] ?? '';
                if (preg_match('/\Aqa-public-(club|course)-[a-f0-9]{10}@airmius\.test\z/', $email)) {
                    file_put_contents($state.'/'.hash('sha256', $email).'.guest-code', $mail->code, LOCK_EX);
                }
            }
        });
    }

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-public' || ! app()->environment('browser-qa')
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('Expected an isolated browser QA instance.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(5));
    $author = User::factory()->create([
        'name' => 'QA Redaktion '.$id, 'email' => 'qa-public-'.$id.'@airmius.test',
        'birth_date' => '1985-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $author->assignRole('player');
    $author->givePermissionTo('blog.view');
    $sport = Sport::query()->where('is_active', true)->where('slug', 'fussball')->firstOrFail();
    $club = Club::create([
        'owner_id' => $author->id, 'name' => 'QA Sport '.$id, 'country' => 'DE', 'city' => 'Stadt'.$id,
        'street' => 'Privatweg '.$id, 'sport_type' => $sport->slug, 'verification_status' => 'verified',
        'is_listed' => true, 'teams_are_listed' => false, 'membership_requests_enabled' => true,
        'membership_application_fields' => ['first_name' => 'required', 'last_name' => 'required', 'email' => 'required'],
    ]);
    $hidden = Club::create([
        'owner_id' => $author->id, 'name' => 'Intern '.$id, 'country' => 'DE', 'city' => 'Verborgen'.$id,
        'verification_status' => 'verified', 'is_listed' => false, 'membership_requests_enabled' => true,
    ]);
    foreach ([$club, $hidden] as $entity) {
        Sponsor::create([
            'club_id' => $entity->id, 'scope' => 'club', 'verification_status' => 'verified',
            'name' => 'Partner '.$entity->name, 'website' => route('guest.clubs.show', $entity),
            'contact_name' => 'Interner Kontakt '.$id, 'email' => $author->email,
        ]);
    }
    $event = Event::create([
        'user_id' => $author->id, 'club_id' => $club->id, 'title' => 'Sportfest '.$id, 'type' => 'training',
        'visibility' => 'public', 'status' => 'scheduled', 'start_time' => now()->addWeek(),
        'end_time' => now()->addWeek()->addHour(), 'location_city' => $club->city, 'location_country' => 'DE',
        'notes' => 'Interne Notiz '.$id,
    ]);
    $private = Event::create([
        'user_id' => $author->id, 'title' => 'Privattermin '.$id, 'type' => 'training', 'visibility' => 'private',
        'status' => 'scheduled', 'start_time' => now()->addDay(), 'end_time' => now()->addDay()->addHour(),
    ]);
    $course = LearningCourse::create([
        'user_id' => $author->id, 'title' => 'Gastkurs '.$id, 'category' => 'training', 'language' => 'de',
        'level' => 'beginner', 'status' => 'published', 'is_public' => true, 'published_at' => now(),
        'is_free' => true, 'price_cents' => 0, 'currency' => 'EUR',
    ]);
    $category = BlogCategory::create(['name' => 'Sportwissen '.$id, 'slug' => 'sportwissen-'.$id, 'is_active' => true]);
    $group = Str::uuid()->toString();
    $cover = 'test-cover-'.$id.'.png';
    file_put_contents(public_path($cover), base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    foreach (['de' => 'Training', 'en' => 'Practice'] as $language => $title) {
        BlogPost::factory()->published()->create([
            'author_id' => $author->id, 'published_by' => $author->id, 'blog_category_id' => $category->id,
            'category' => $category->name, 'content_locale' => $language, 'translation_group' => $group,
            'title' => $title.' '.$id, 'slug' => $language.'-'.$id, 'cover_image' => url('/'.$cover),
            'content' => '<p>'.$title.' '.$id.'</p><a href="/vereine/'.$club->id.'">'.$club->name.'</a>',
            'published_at' => now()->subMinute(),
        ]);
    }
    $draft = BlogPost::factory()->create([
        'author_id' => $author->id, 'blog_category_id' => $category->id, 'category' => $category->name,
        'title' => 'Entwurf '.$id, 'slug' => 'draft-'.$id, 'status' => 'draft',
    ]);

    return [
        'id' => $id, 'email' => $author->email, 'sport' => $sport->slug, 'club' => $club->id, 'hidden' => $hidden->id,
        'event' => $event->id, 'private' => $private->id, 'course' => $course->id, 'preview' => route('blogs.preview', $draft),
    ];
});
echo 'BROWSER_QA_PUBLIC='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
