<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\File;
use App\Models\Friendship;
use App\Models\Invoice;
use App\Models\LearningCourse;
use App\Models\MarketplaceProduct;
use App\Models\Team;
use App\Models\User;
use App\Services\GlobalSearchService;
use App\Services\SearchModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_opens_a_specific_older_invoice_inside_the_permitted_club(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $second = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($other, ['role' => 'member', 'membership_status' => 'active']);
        $invoice = Invoice::create([
            'club_id' => $club->id, 'user_id' => $owner->id,
            'number' => 'AIRM-OLDEST', 'title' => 'Jahresbeitrag',
            'amount' => 100, 'status' => 'open', 'source' => 'membership',
            'due_date' => now()->addWeek(), 'issued_at' => now(),
        ]);
        foreach (range(1, 61) as $index) {
            $invoice->replicate()->fill(['number' => 'AIRM-NEW-'.$index])->save();
        }
        $this->actingAs($owner)->getJson('/search?q=AIRM-OLDEST')
            ->assertOk()->assertJsonPath('results.0.url', route('auth.club-memberships.index', [
                'club_id' => $club->id, 'tab' => 'invoices', 'invoice_id' => $invoice->id,
            ]));
        $path = "/api/v1/clubs/{$club->id}/billing/invoices/{$invoice->id}";
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonPath('data.club_id', $club->id)
            ->assertJsonPath('data.number', 'AIRM-OLDEST')
            ->assertJsonCount(0, 'data.payments');
        $this->getJson("/api/v1/clubs/{$second->id}/billing/invoices/{$invoice->id}")
            ->assertNotFound();
        $this->actingAs($other)->getJson($path)->assertForbidden();
    }

    public function test_club_finance_managers_can_find_their_invoices(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id, 'name' => 'Search Club']);
        $invoice = Invoice::query()->create([
            'club_id' => $club->id,
            'user_id' => $owner->id,
            'number' => 'AIR-SEARCH-4711',
            'title' => 'Herbstbeitrag',
            'amount' => 49.90,
            'status' => 'open',
            'source' => 'membership',
            'due_date' => now()->addWeek(),
            'issued_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/search?q=4711')
            ->assertOk()
            ->assertJsonPath('results.0.type', 'invoice')
            ->assertJsonPath('results.0.id', $invoice->id)
            ->assertJsonPath('results.0.club_id', $club->id);

        $this->actingAs($outsider)
            ->getJson('/api/v1/search?q=4711')
            ->assertOk()
            ->assertJsonMissing(['type' => 'invoice', 'id' => $invoice->id]);
    }

    public function test_web_and_mobile_search_exclude_private_and_unpublished_courses(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $visible = LearningCourse::create([
            'user_id' => $owner->id, 'title' => 'QAvisibility public course',
            'slug' => 'qa-visibility-public', 'status' => 'published',
            'is_public' => true, 'published_at' => now(),
        ]);
        foreach ([['draft', true], ['archived', true], ['published', false]] as $index => [$status, $public]) {
            LearningCourse::create([
                'user_id' => $owner->id, 'title' => 'QAvisibility hidden '.$index,
                'slug' => 'qa-visibility-hidden-'.$index, 'status' => $status,
                'is_public' => $public, 'published_at' => now(),
            ]);
        }
        $this->actingAs($viewer);
        foreach ([route('auth.search', ['q' => 'QAvisibility']), '/api/v1/search?q=QAvisibility'] as $url) {
            $results = collect($this->getJson($url)->assertOk()->json('results'));
            $this->assertSame([$visible->id], $results->where('type', 'course')->pluck('id')->all());
        }
    }

    public function test_global_search_is_not_available_to_guests(): void
    {
        $this->getJson(route('auth.search', ['q' => 'Run']))->assertUnauthorized();
        $this->getJson('/api/v1/search?q=Run')->assertUnauthorized();
    }

    public function test_global_search_requires_at_least_two_characters(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->getJson(route('auth.search', ['q' => 'a']))
            ->assertOk()
            ->assertJsonPath('results', [])
            ->assertJsonPath('meta.minimum_length', 2)
            ->assertJsonPath('meta.count', 0)
            ->assertJsonPath('meta.version', GlobalSearchService::VERSION);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        foreach (['private', 'no-store', 'no-cache', 'must-revalidate', 'max-age=0'] as $directive) {
            $this->assertStringContainsString($directive, $cacheControl);
        }

        $this->actingAs($user)
            ->getJson(route('auth.search', ['q' => str_repeat('a', 101)]), ['X-Locale' => 'de'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.q.0', 'Der Suchbegriff darf höchstens 100 Zeichen lang sein.');
    }

    public function test_search_routes_use_the_dedicated_rate_limiter(): void
    {
        foreach (['auth.search', 'api.v1.search'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route);
            $this->assertContains('throttle:global-search', $route->gatherMiddleware());
        }
    }

    public function test_empty_and_unknown_queries_return_no_results_and_punctuation_matches_literally(): void
    {
        $viewer = User::factory()->create();
        User::factory()->create(['name' => 'Ordinary visible athlete', 'profile_visibility' => 'public']);
        $literal = User::factory()->create(['name' => 'Athlete %_! test', 'profile_visibility' => 'public']);

        $this->actingAs($viewer);
        foreach (['', 'unbekannt-440239', '☃?#'] as $term) {
            $this->getJson(route('auth.search', ['q' => $term]))
                ->assertOk()
                ->assertJsonPath('results', [])
                ->assertJsonPath('meta.count', 0);
        }

        $this->getJson(route('auth.search', ['q' => '%_']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $literal->id);
    }

    public function test_global_search_returns_users_clubs_and_teams_for_layout_contract(): void
    {
        $user = User::factory()->create([
            'name' => 'Runner Current',
            'email' => 'current-runner@example.test',
        ]);

        $matchedUser = User::factory()->create([
            'name' => 'Runner Match',
            'email' => 'runner-match@example.test',
        ]);

        $clubOwner = User::factory()->create();
        $club = Club::factory()->create([
            'name' => 'Runner Club',
            'owner_id' => $clubOwner->id,
            'verification_status' => 'verified',
        ]);
        $club->users()->syncWithoutDetaching([
            $user->id => ['role' => 'member', 'roles' => ['member']],
        ]);

        $team = Team::factory()->create([
            'club_id' => $club->id,
            'name' => 'Runner Team',
            'sport_type' => 'strassenlauf',
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('auth.search', ['q' => 'Runner']))
            ->assertOk();

        $results = collect($response->json('results'));

        $this->assertGreaterThanOrEqual(3, $results->count());
        $this->assertTrue($results->contains(fn (array $result) => $result['type'] === 'user' && $result['id'] === $matchedUser->id));
        $this->assertFalse($results->contains(fn (array $result) => $result['type'] === 'user' && $result['id'] === $user->id));
        $this->assertTrue($results->contains(fn (array $result) => $result['type'] === 'club' && $result['id'] === $club->id));
        $this->assertTrue($results->contains(fn (array $result) => $result['type'] === 'team' && $result['id'] === $team->id));
        $this->assertSame(route('auth.teams.join-requests.store', $team->id), $results->firstWhere('type', 'team')['join_url']);
        $this->assertArrayNotHasKey('email', $results->firstWhere('type', 'user'));
    }

    public function test_email_discoverability_is_reserved_for_user_managers(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create([
            'name' => 'Completely Different Name',
            'email' => 'hidden-search-address@example.test',
            'profile_visibility' => 'public',
        ]);

        $ordinaryResults = collect($this->actingAs($viewer)
            ->getJson(route('auth.search', ['q' => 'hidden-search-address@example.test']))
            ->assertOk()
            ->json('results'));

        $this->assertFalse($ordinaryResults->contains('id', $target->id));

        Permission::findOrCreate('users.view', 'web');
        $viewer->givePermissionTo('users.view');

        $managedResults = collect($this->actingAs($viewer->fresh())
            ->getJson(route('auth.search', ['q' => 'hidden-search-address@example.test']))
            ->assertOk()
            ->json('results'));

        $managedUser = $managedResults->firstWhere('id', $target->id);
        $this->assertNotNull($managedUser);
        $this->assertArrayNotHasKey('email', $managedUser);
    }

    public function test_search_returns_localized_module_destinations_without_exposing_admin_modules(): void
    {
        $viewer = User::factory()->create();

        $training = collect($this->actingAs($viewer)
            ->getJson(route('auth.search', ['q' => 'Training']))
            ->assertOk()
            ->json('results'))
            ->firstWhere('module_key', 'training');

        $this->assertNotNull($training);
        $this->assertSame('module', $training['type']);
        $this->assertSame('Funktion', $training['type_label']);
        $this->assertSame(route('auth.training.index'), $training['url']);
        $this->assertSame('las la-dumbbell', $training['icon']);

        $ordinaryAdminResults = collect($this->actingAs($viewer)
            ->getJson(route('auth.search', ['q' => 'Nutzer']))
            ->assertOk()
            ->json('results'));
        $this->assertFalse($ordinaryAdminResults->contains('module_key', 'users'));

        Permission::findOrCreate('users.view', 'web');
        $viewer->givePermissionTo('users.view');

        $managedAdminResults = collect($this->actingAs($viewer->fresh())
            ->getJson(route('auth.search', ['q' => 'Nutzer']))
            ->assertOk()
            ->json('results'));
        $this->assertSame(
            route('members.index'),
            $managedAdminResults->firstWhere('module_key', 'users')['url'] ?? null,
        );

        $arabicTraining = collect($this->actingAs($viewer->fresh())
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/search?q='.rawurlencode('التدريب'))
            ->assertOk()
            ->json('results'))
            ->firstWhere('module_key', 'training');

        $this->assertSame(trans('search.modules.training', [], 'ar'), $arabicTraining['title']);
        $this->assertSame(trans('search.types.module', [], 'ar'), $arabicTraining['type_label']);
    }

    public function test_web_and_mobile_search_link_to_the_same_sections_and_keep_old_clients_compatible(): void
    {
        $viewer = User::factory()->create();
        $this->actingAs($viewer);
        foreach ([
            'Familienkalender' => ['family_calendar', 'auth.family-calendar.index'],
            'Glocke' => ['notifications', 'auth.notifications.index'],
            'Übungen' => ['exercises', 'auth.training.exercises.index'],
            'Abwesenheit' => ['availability', 'auth.training.availability'],
            'Tarife' => ['subscriptions', 'guest.pricing'],
            'Marktplatz' => ['marketplace', 'guest.marketplace'],
            'Gym Mode' => ['training', 'auth.training.index'],
        ] as $query => [$key, $route]) {
            $web = $this->getJson(route('auth.search', ['q' => $query]))->assertOk();
            $mobile = $this->getJson('/api/v1/search?module_links=2&q='.rawurlencode($query))->assertOk();
            $result = collect($web->json('results'))->firstWhere('module_key', $key);
            $this->assertSame(route($route), $result['url'] ?? null, $query);
            $this->assertSame($result, collect($mobile->json('results'))->firstWhere('module_key', $key));
        }

        $this->getJson('/api/v1/search?q=Familienkalender')->assertOk()->assertJsonMissing(['module_key' => 'family_calendar']);
        $this->getJson('/api/v1/search?q=Training')->assertOk()->assertJsonFragment(['module_key' => 'training', 'id' => 100001]);
    }

    public function test_ride_search_respects_the_same_policy_as_the_destination(): void
    {
        $parent = User::factory()->create(['birth_date' => '1985-01-01']);
        $outsider = User::factory()->create(['birth_date' => '1985-01-01']);
        $pending = User::factory()->create(['birth_date' => now()->subYears(12)->toDateString()]);
        $parent->assignRole(Role::findOrCreate('parent', 'web'));
        $pending->assignRole(Role::findOrCreate('minor_pending_consent', 'web'));
        foreach ([route('auth.search', ['q' => 'Mitfahrten']), '/api/v1/search?module_links=2&q=Mitfahrten'] as $url) {
            $this->actingAs($parent)->getJson($url)->assertOk()
                ->assertJsonFragment(['module_key' => 'rides', 'url' => route('auth.rides.index')]);
            $this->actingAs($outsider)->getJson($url)->assertOk()->assertJsonMissing(['module_key' => 'rides']);
        }
        $this->assertFalse(
            app(SearchModuleCatalog::class)->search($pending, 'Mitfahrten', 4)->contains('module_key', 'rides')
        );
    }

    public function test_module_search_keeps_a_bounded_query_budget(): void
    {
        $viewer = User::factory()->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $results = app(GlobalSearchService::class)->search($viewer, 'Training');
        $selects = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_starts_with(strtolower(ltrim($query['query'])), 'select'))
            ->count();
        DB::disableQueryLog();

        $this->assertTrue($results->contains('module_key', 'training'));
        $this->assertLessThanOrEqual(16, $selects, "Module search used {$selects} SELECTs.");
    }

    public function test_every_module_destination_is_resolvable_in_each_supported_locale(): void
    {
        $admin = User::factory()->create();
        Role::findOrCreate('super_admin', 'web');
        $admin->assignRole('super_admin');
        $catalog = app(SearchModuleCatalog::class);
        $expectedKeys = array_keys(require lang_path('de/search.php'));
        $this->assertContains('modules', $expectedKeys);

        $moduleKeys = array_keys((require lang_path('de/search.php'))['modules']);
        $this->assertCount(34, $moduleKeys);

        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            app()->setLocale($locale);
            $translations = (require lang_path("{$locale}/search.php"))['modules'];
            $this->assertSame($moduleKeys, array_keys($translations), "{$locale} module keys differ.");

            foreach ($moduleKeys as $moduleKey) {
                $results = $catalog->search($admin, $translations[$moduleKey], 4);
                $this->assertTrue(
                    $results->contains('module_key', $moduleKey),
                    "{$locale} module {$moduleKey} is not resolvable.",
                );
            }
        }

        app()->setLocale('de');
    }

    public function test_private_profiles_are_hidden_from_strangers_in_web_and_mobile_search(): void
    {
        $viewer = User::factory()->create(['name' => 'Search Viewer']);
        $privateUser = User::factory()->create([
            'name' => 'Private Search Profile',
            'email' => 'private-search@example.test',
            'profile_visibility' => 'private',
        ]);

        foreach ([
            route('auth.search', ['q' => 'Private Search']),
            '/api/v1/search?q=Private%20Search',
        ] as $endpoint) {
            $results = collect($this->actingAs($viewer)
                ->getJson($endpoint)
                ->assertOk()
                ->json('results'));

            $this->assertFalse($results->contains('id', $privateUser->id));
        }

        Friendship::create([
            'user_id' => $viewer->id,
            'friend_id' => $privateUser->id,
        ]);
        Friendship::create([
            'user_id' => $privateUser->id,
            'friend_id' => $viewer->id,
        ]);

        $this->assertFalse(collect($this->actingAs($viewer)
            ->getJson('/api/v1/search?q=Private%20Search')
            ->assertOk()->json('results'))->contains('id', $privateUser->id));
        $privateUser->update(['profile_visibility' => 'friends']);

        $friendResult = collect($this->actingAs($viewer)
            ->getJson('/api/v1/search?q=Private%20Search')
            ->assertOk()
            ->json('results'))
            ->firstWhere('id', $privateUser->id);

        $this->assertNotNull($friendResult);
        $this->assertArrayNotHasKey('email', $friendResult);
    }

    public function test_mobile_search_returns_visible_events_courses_products_and_files(): void
    {
        $user = User::factory()->create(['name' => 'Search Owner']);

        $event = Event::create([
            'user_id' => $user->id,
            'title' => 'Launch Training',
            'type' => 'training',
            'visibility' => 'public',
            'status' => 'scheduled',
            'start_time' => now()->addDay(),
        ]);
        $course = LearningCourse::create([
            'user_id' => $user->id,
            'title' => 'Launch Course',
            'slug' => 'launch-course',
            'subtitle' => 'Course for the search contract',
            'status' => 'published',
            'is_public' => true,
            'published_at' => now(),
        ]);
        $product = MarketplaceProduct::create([
            'user_id' => $user->id,
            'title' => 'Launch Product',
            'description' => 'Searchable product',
            'status' => 'published',
            'moderation_status' => 'approved',
        ]);
        $file = File::create([
            'user_id' => $user->id,
            'display_name' => 'Launch Document.pdf',
            'path' => 'files/launch-document.pdf',
            'type' => 'application/pdf',
            'size' => 1200,
        ]);
        $foreignFile = File::create([
            'user_id' => User::factory()->create()->id,
            'display_name' => 'Launch Document private.pdf',
            'path' => 'files/launch-document-private.pdf',
            'type' => 'application/pdf',
            'size' => 1200,
        ]);

        $results = collect($this->actingAs($user)
            ->getJson('/api/v1/search?q=Launch')
            ->assertOk()
            ->json('results'));

        foreach ([
            ['type' => 'event', 'id' => $event->id],
            ['type' => 'course', 'id' => $course->id],
            ['type' => 'product', 'id' => $product->id],
            ['type' => 'file', 'id' => $file->id],
        ] as $expected) {
            $this->assertTrue(
                $results->contains(fn (array $result) => $result['type'] === $expected['type'] && $result['id'] === $expected['id']),
                "Missing {$expected['type']} search result."
            );
        }
        $this->assertFalse($results->contains(fn (array $result) => $result['id'] === $foreignFile->id));
        $this->assertTrue($results->every(fn (array $result) => filled($result['url'] ?? null)));
        $this->assertSame(
            route('guest.learning.courses.show', $course),
            $results->firstWhere('type', 'course')['url']
        );

        $arabicCourse = collect($this->actingAs($user)
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/search?q=Launch')
            ->assertOk()
            ->json('results'))
            ->firstWhere('type', 'course');

        $this->assertSame(trans('search.types.course', [], 'ar'), $arabicCourse['type_label']);
    }

    public function test_private_events_are_not_discoverable_by_strangers(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $privateEvent = Event::create([
            'user_id' => $owner->id,
            'title' => 'Hidden Recovery Session',
            'type' => 'training',
            'visibility' => 'private',
            'status' => 'scheduled',
            'start_time' => now()->addDay(),
        ]);

        $results = collect($this->actingAs($viewer)
            ->getJson(route('auth.search', ['q' => 'Hidden Recovery']))
            ->assertOk()
            ->json('results'));

        $this->assertFalse($results->contains(
            fn (array $result) => $result['type'] === 'event' && $result['id'] === $privateEvent->id
        ));
    }

    public function test_results_are_interleaved_and_capped_per_type(): void
    {
        $viewer = User::factory()->create(['name' => 'Search Viewer']);

        foreach (range(1, 5) as $index) {
            User::factory()->create([
                'name' => sprintf('Balanced Athlete %02d', $index),
                'profile_visibility' => 'public',
            ]);
            LearningCourse::create([
                'user_id' => $viewer->id,
                'title' => sprintf('Balanced Course %02d', $index),
                'slug' => "balanced-course-{$index}",
                'status' => 'published',
                'is_public' => true,
                'published_at' => now()->subMinutes($index),
            ]);
            MarketplaceProduct::create([
                'user_id' => $viewer->id,
                'title' => sprintf('Balanced Product %02d', $index),
                'status' => 'published',
                'moderation_status' => 'approved',
            ]);
        }

        $response = $this->actingAs($viewer)
            ->getJson(route('auth.search', ['q' => 'Balanced']))
            ->assertOk()
            ->assertJsonPath('meta.per_type_limit', GlobalSearchService::PER_TYPE_LIMIT)
            ->assertJsonPath('meta.count', 12);

        $results = collect($response->json('results'));
        $this->assertSame(
            ['user', 'course', 'product', 'user', 'course', 'product'],
            $results->take(6)->pluck('type')->all()
        );

        foreach (['user', 'course', 'product'] as $type) {
            $this->assertCount(
                GlobalSearchService::PER_TYPE_LIMIT,
                $results->where('type', $type)
            );
        }
    }
}
