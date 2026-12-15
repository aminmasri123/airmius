<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_index_paginates_list_events_but_keeps_calendar_month_complete(): void
    {
        Carbon::setTestNow('2026-05-16 10:00:00');

        $user = User::factory()->create();

        foreach (range(1, 35) as $index) {
            Event::create([
                'user_id' => $user->id,
                'title' => 'Mai Event '.$index,
                'type' => 'training',
                'visibility' => 'public',
                'status' => 'scheduled',
                'start_time' => Carbon::parse('2026-05-16 12:00:00')->addHours($index),
                'location' => 'Halle '.$index,
            ]);
        }

        Event::create([
            'user_id' => $user->id,
            'title' => 'Juni Event',
            'type' => 'training',
            'visibility' => 'public',
            'status' => 'scheduled',
            'start_time' => '2026-06-20 12:00:00',
        ]);

        $this->actingAs($user)
            ->get(route('auth.events.index', ['calendar_month' => '2026-05']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Events/Index')
                ->has('events.data', 24)
                ->has('calendarEvents', 35)
                ->where('eventStats.upcoming', 36)
                ->where('calendar.month', '2026-05')
                ->where('filters.calendar_month', '2026-05'));
    }

    public function test_calendar_can_show_old_events_while_the_default_list_stays_upcoming(): void
    {
        Carbon::setTestNow('2026-10-12 10:00:00');
        $user = User::factory()->create();

        Event::create([
            'user_id' => $user->id,
            'title' => 'Altes Training',
            'type' => 'training',
            'visibility' => 'public',
            'status' => 'scheduled',
            'start_time' => '2026-03-12 18:00:00',
        ]);
        Event::create([
            'user_id' => $user->id,
            'title' => 'Nächstes Training',
            'type' => 'training',
            'visibility' => 'public',
            'status' => 'scheduled',
            'start_time' => '2026-10-13 18:00:00',
        ]);

        $this->actingAs($user)
            ->get(route('auth.events.index', ['calendar_month' => '2026-03']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events.data', 1)
                ->where('events.data.0.title', 'Nächstes Training')
                ->has('calendarEvents', 1)
                ->where('calendarEvents.0.title', 'Altes Training')
                ->where('filters.period', 'upcoming'));
    }

    public function test_calendar_grid_includes_ongoing_events_on_web_and_mobile(): void
    {
        $user = User::factory()->create();
        foreach (['2026-02-23 00:00:00', '2026-03-01 09:00:00'] as $end) {
            Event::create([
                'user_id' => $user->id, 'title' => $end, 'type' => 'training',
                'visibility' => 'private', 'status' => 'scheduled',
                'start_time' => '2026-02-22 18:00:00', 'end_time' => $end,
            ]);
        }
        $this->actingAs($user)->get(route('auth.events.index', ['calendar_month' => '2026-03']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('calendarEvents', 1)
                ->where('calendarEvents.0.title', '2026-03-01 09:00:00'));
        $this->getJson('/api/v1/events?calendar_month=2026-03')->assertOk()
            ->assertJsonCount(1, 'calendar_events')->assertJsonPath('calendar_events.0.title', '2026-03-01 09:00:00');
    }

    public function test_overnight_events_and_local_midnight_agree_in_lists_calendar_and_today_count(): void
    {
        Carbon::setTestNow('2026-03-31 22:30:00');
        $user = User::factory()->create(['timezone' => 'Europe/Berlin']);
        foreach ([
            ['Overnight', '2026-03-31 21:00:00', '2026-03-31 22:05:00'],
            ['Midnight', '2026-03-31 20:00:00', '2026-03-31 22:00:00'],
            ['No end', '2026-03-31 19:00:00', null],
            ['Tomorrow', '2026-04-01 22:00:00', null],
        ] as [$title, $start, $end]) {
            Event::create([
                'user_id' => $user->id, 'title' => $title, 'type' => 'training',
                'visibility' => 'private', 'status' => 'scheduled', 'start_time' => $start, 'end_time' => $end,
            ]);
        }
        $this->actingAs($user)->get(route('auth.events.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-04')
                ->where('eventStats.today', 1)->has('events.data', 2)
                ->where('events.data.0.title', 'Overnight')->where('events.data.1.title', 'Tomorrow'));
        $this->get(route('auth.events.index', ['period' => 'past']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 2)->where('events.data.0.title', 'Midnight'));
        $user->update(['timezone' => 'UTC']);
        $this->withHeader('X-Airmius-Utc-Offset-Minutes', '120')
            ->getJson('/api/v1/events?period=upcoming')->assertOk()
            ->assertJsonPath('calendar.month', '2026-04')->assertJsonPath('event_stats.today', 1)
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Overnight');
        $this->getJson('/api/v1/events?period=past')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Midnight');
    }

    public function test_local_day_at_clock_change_uses_offset_at_midnight(): void
    {
        Carbon::setTestNow('2026-03-29 12:00:00');
        $user = User::factory()->create(['timezone' => 'Europe/Berlin']);
        foreach (['2026-03-28 22:30:00', '2026-03-28 23:00:00', '2026-03-29 22:00:00'] as $start) {
            Event::create([
                'user_id' => $user->id, 'title' => $start, 'type' => 'training',
                'visibility' => 'private', 'status' => 'scheduled', 'start_time' => $start,
            ]);
        }
        $this->actingAs($user)->withHeader('X-Airmius-Utc-Offset-Minutes', '120')
            ->getJson('/api/v1/events?period=upcoming')->assertOk()
            ->assertJsonPath('event_stats.today', 1)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', '2026-03-28 23:00:00');
    }

    public function test_realtime_partial_reload_omits_static_event_form_catalogs(): void
    {
        $user = User::factory()->create();

        Event::create([
            'user_id' => $user->id,
            'title' => 'Partial Event',
            'type' => 'training',
            'visibility' => 'public',
            'status' => 'scheduled',
            'start_time' => now()->addDay(),
        ]);

        $assetVersion = (string) app(HandleInertiaRequests::class)->version(request());

        $this->actingAs($user)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $assetVersion,
                'X-Inertia-Partial-Component' => 'Auth/Dashboard/Events/Index',
                'X-Inertia-Partial-Data' => 'events,calendarEvents,eventStats,nextEvent,calendar',
            ])
            ->get(route('auth.events.index'))
            ->assertOk()
            ->assertJsonMissingPath('props.clubs')
            ->assertJsonMissingPath('props.teams')
            ->assertJsonMissingPath('props.sports')
            ->assertJsonMissingPath('props.eventDefaults')
            ->assertJsonMissingPath('props.eventCreation')
            ->assertJsonPath('props.events.data.0.title', 'Partial Event');
    }
}
