<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Folder;
use App\Models\Role;
use App\Models\User;
use App\Services\ClubService;
use App\Services\DefaultFolderStructureService;
use App\Services\UserRoleAssignmentService;
use App\Support\ClubFileAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class DefaultFolderStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'coach', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'club_owner', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_club_creation_provisions_multilingual_default_folders_with_audiences(): void
    {
        $owner = User::factory()->create();

        $club = app(ClubService::class)->create($owner, [
            'name' => 'SV Musterstadt',
            'country' => 'DE',
            'city' => 'Berlin',
        ]);

        $topFolders = Folder::query()
            ->where('club_id', $club->id)
            ->whereNull('parent_id')
            ->get()
            ->keyBy('system_key');

        $this->assertCount(7, $topFolders);
        $this->assertSame(27, Folder::query()->where('club_id', $club->id)->count());

        $this->assertSame(ClubFileAudience::BOARD, $topFolders['club_finance']->audience);
        $this->assertSame(ClubFileAudience::BOARD, $topFolders['club_members']->audience);
        $this->assertSame(ClubFileAudience::TRAINERS, $topFolders['club_training']->audience);
        $this->assertSame(ClubFileAudience::MEMBERS, $topFolders['club_events']->audience);

        $finance = $topFolders['club_finance'];

        App::setLocale('de');
        $this->assertSame('Finanzen', $finance->name);

        App::setLocale('en');
        $this->assertSame('Finance', $finance->name);

        App::setLocale('fr');
        $this->assertSame('Finances', $finance->name);

        App::setLocale('ar');
        $this->assertSame('المالية', $finance->name);
    }

    public function test_renaming_default_folder_locks_custom_name_and_remains_idempotent(): void
    {
        $owner = User::factory()->create();
        $club = app(ClubService::class)->create($owner, [
            'name' => 'TV Beispiel',
            'country' => 'DE',
        ]);

        $finance = Folder::query()
            ->where('club_id', $club->id)
            ->where('system_key', 'club_finance')
            ->firstOrFail();

        $this->actingAs($owner)
            ->put(route('auth.folders.update', $finance), [
                'name' => 'Buchhaltung 2026',
            ])
            ->assertRedirect();

        $finance->refresh();
        $this->assertTrue($finance->is_custom_name);
        $this->assertSame('club_finance', $finance->system_key);

        App::setLocale('en');
        $this->assertSame('Buchhaltung 2026', $finance->name);

        // Re-running provisioning must not create a duplicate finance folder
        $created = app(DefaultFolderStructureService::class)->provisionForClub($club, $owner);
        $this->assertSame(0, $created);
        $this->assertSame(27, Folder::query()->where('club_id', $club->id)->count());
    }

    public function test_club_folder_visibility_enforces_board_trainer_and_member_audiences(): void
    {
        $owner = User::factory()->create();
        $trainer = User::factory()->create();
        $member = User::factory()->create();

        $club = app(ClubService::class)->create($owner, [
            'name' => 'FC Sichtbarkeit',
            'country' => 'DE',
        ]);

        $club->users()->attach($trainer->id, ['role' => 'trainer', 'roles' => ['trainer']]);
        $club->users()->attach($member->id, ['role' => 'member', 'roles' => ['member']]);

        $finance = Folder::query()->where('club_id', $club->id)->where('system_key', 'club_finance')->firstOrFail();
        $training = Folder::query()->where('club_id', $club->id)->where('system_key', 'club_training')->firstOrFail();
        $events = Folder::query()->where('club_id', $club->id)->where('system_key', 'club_events')->firstOrFail();

        // Owner/board can access all
        $this->assertTrue(ClubFileAudience::allowsFolder($finance, $owner));
        $this->assertTrue(ClubFileAudience::allowsFolder($training, $owner));
        $this->assertTrue(ClubFileAudience::allowsFolder($events, $owner));

        // Trainer can access training & events, but not finance
        $this->assertFalse(ClubFileAudience::allowsFolder($finance, $trainer));
        $this->assertTrue(ClubFileAudience::allowsFolder($training, $trainer));
        $this->assertTrue(ClubFileAudience::allowsFolder($events, $trainer));

        // Regular member can access events, but not finance or training
        $this->assertFalse(ClubFileAudience::allowsFolder($finance, $member));
        $this->assertFalse(ClubFileAudience::allowsFolder($training, $member));
        $this->assertTrue(ClubFileAudience::allowsFolder($events, $member));

        // Direct HTTP access to restricted folders returns 403
        $this->actingAs($member)
            ->get(route('auth.files.index', ['scope' => 'club', 'club_id' => $club->id, 'folder_id' => $finance->id]))
            ->assertForbidden();

        $this->actingAs($member)
            ->get(route('auth.files.index', ['scope' => 'club', 'club_id' => $club->id, 'folder_id' => $training->id]))
            ->assertForbidden();

        $this->actingAs($trainer)
            ->get(route('auth.files.index', ['scope' => 'club', 'club_id' => $club->id, 'folder_id' => $finance->id]))
            ->assertForbidden();
    }

    public function test_assigning_coach_role_provisions_personal_trainer_folders(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $user = User::factory()->create();

        app(UserRoleAssignmentService::class)->assign($admin, $user, ['coach']);

        $topFolders = Folder::query()
            ->where('user_id', $user->id)
            ->whereNull('club_id')
            ->whereNull('parent_id')
            ->get()
            ->keyBy('system_key');

        $this->assertCount(6, $topFolders);
        $this->assertSame(24, Folder::query()->where('user_id', $user->id)->whereNull('club_id')->count());

        App::setLocale('de');
        $this->assertSame('Trainingspläne', $topFolders['trainer_plans']->name);

        App::setLocale('en');
        $this->assertSame('Training Plans', $topFolders['trainer_plans']->name);

        App::setLocale('fr');
        $this->assertSame('Plans d’entraînement', $topFolders['trainer_plans']->name);

        App::setLocale('ar');
        $this->assertSame('خطط التدريب', $topFolders['trainer_plans']->name);
    }

    public function test_backfill_command_provisions_existing_clubs_and_trainers_idempotently(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);

        $trainer = User::factory()->create();
        $trainer->assignRole('coach');

        $this->assertSame(0, Folder::query()->where('club_id', $club->id)->count());
        $this->assertSame(0, Folder::query()->where('user_id', $trainer->id)->whereNull('club_id')->count());

        $this->artisan('airmius:provision-default-folders')
            ->assertSuccessful();

        $this->assertSame(27, Folder::query()->where('club_id', $club->id)->count());
        $this->assertSame(24, Folder::query()->where('user_id', $trainer->id)->whereNull('club_id')->count());

        // Second run creates 0 duplicates
        $this->artisan('airmius:provision-default-folders')
            ->assertSuccessful();

        $this->assertSame(27, Folder::query()->where('club_id', $club->id)->count());
        $this->assertSame(24, Folder::query()->where('user_id', $trainer->id)->whereNull('club_id')->count());
    }
}
