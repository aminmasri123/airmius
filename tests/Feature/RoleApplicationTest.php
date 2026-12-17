<?php

namespace Tests\Feature;

use App\Models\Sport;
use App\Models\SportSkill;
use App\Models\User;
use App\Models\UserRoleApplication;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SportSkillSeeder;
use Database\Seeders\SportsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainer_approval_survives_a_new_web_login_and_preserves_unicode(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('player');
        $admin = User::factory()->create(['two_factor_secret' => 'test', 'two_factor_confirmed_at' => now()]);
        $admin->assignRole('admin');
        $this->actingAs($user);
        $form = route('auth.trainer-applications.create');
        $this->get($form)->assertOk();
        $this->assertCount(0, $user->roleApplications);
        $note = str_repeat('äÉ🏀م', 500);
        $this->postJson(route('auth.role-applications.store'), ['type' => 'trainer', 'message' => $note.'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->assertSame(0, $user->roleApplications()->count());
        $this->post(route('auth.role-applications.store'), ['type' => 'trainer', 'message' => $note])->assertRedirect();
        $this->get($form)->assertOk()->assertInertia(fn ($page) => $page
            ->where('application.status', 'pending')->where('application.message', $note));
        $this->get(route('auth.trainer-cockpit.index'))->assertForbidden();
        $application = $user->roleApplications()->sole();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.approve', $application))->assertRedirect();
        $this->post('/logout');
        $this->assertGuest();
        auth()->forgetGuards();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('approved', $application->fresh()->status);
        $this->get($form)->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Dashboard/RoleApplications/Trainer')->where('application.status', 'approved'));
        $this->get(route('auth.trainer-cockpit.index'))->assertOk();
    }

    public function test_rejection_preserves_an_independent_coach_role_and_explains_the_decision(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $coach = User::factory()->create();
        $coach->assignRole('coach');
        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/role-applications', ['type' => 'trainer'])->assertCreated();
        $request = $coach->roleApplications()->sole();
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        Sanctum::actingAs($admin);
        $url = '/api/v1/admin/trainer-applications/'.$request->id.'/reject';
        foreach (['', '   ', str_repeat('a', 2001)] as $invalid) {
            $this->putJson($url, ['review_notes' => $invalid])->assertUnprocessable();
            $this->assertSame('pending', $request->fresh()->status);
        }
        $this->putJson($url, ['review_notes' => 'Nachweis fehlt'])->assertOk();
        Sanctum::actingAs($coach->fresh());
        $this->getJson('/api/v1/role-applications')->assertOk()
            ->assertJsonPath('data.0.status', 'rejected')->assertJsonPath('data.0.review_notes', 'Nachweis fehlt');
        $this->assertTrue($coach->fresh()->hasRole('coach'));
    }

    public function test_admin_notification_opens_only_the_requested_trainer_application(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $user = User::factory()->create();
        $application = UserRoleApplication::query()->create([
            'user_id' => $user->id, 'type' => 'trainer', 'status' => 'pending',
            'application_data' => ['experience' => 'Five years'],
        ]);
        $data = \App\Support\NotificationRouting::normalizeActionData('role.application_review_requested', [
            'application_id' => $application->id, 'application_type' => 'trainer',
        ]);
        $this->assertSame('airmius://admin/trainer-applications?application_id='.$application->id, $data['mobile_url']);
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/trainer-applications?application_id='.$application->id)->assertForbidden();
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/trainer-applications?application_id='.$application->id)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $application->id)
            ->assertJsonPath('data.0.application_data.experience', 'Five years');
        $this->getJson('/api/v1/admin/trainer-applications?application_id='.($application->id + 100))
            ->assertOk()->assertJsonCount(0, 'data');
    }


    public function test_athlete_has_no_new_trainer_access_while_application_is_pending(): void
    {
        $this->seed(RolesPermissionsSeeder::class);

        $athlete = User::factory()->create();
        $athlete->assignRole('player');

        $response = $this->actingAs($athlete)->post(route('auth.role-applications.store'), [
            'type' => 'trainer',
            'message' => 'Ich trainiere seit mehreren Jahren.',
        ]);

        $response->assertRedirect();
        $athlete->refresh();

        $this->assertFalse($athlete->hasRole('coach'));
        $this->assertDatabaseHas('user_role_applications', [
            'user_id' => $athlete->id,
            'type' => UserRoleApplication::TYPE_TRAINER,
            'status' => UserRoleApplication::STATUS_PENDING,
            'role_activated' => false,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $athlete->id,
            'type' => 'role.application_submitted',
        ]);
    }

    public function test_mobile_athlete_can_submit_the_same_trainer_application(): void
    {
        $this->seed(RolesPermissionsSeeder::class);

        $athlete = User::factory()->create();
        $athlete->assignRole('player');
        Sanctum::actingAs($athlete);

        $response = $this->postJson('/api/v1/role-applications', [
            'type' => 'trainer',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.application.type', 'trainer')
            ->assertJsonPath('data.application.status', 'pending');

        $this->assertFalse($athlete->fresh()->hasRole('coach'));
        $this->getJson('/api/v1/trainer-cockpit')->assertForbidden();
        $this->postJson('/api/v1/role-applications', ['type' => 'trainer'])->assertOk();
        $application = $athlete->roleApplications()->sole();
        $url = '/api/v1/admin/trainer-applications/'.$application->id.'/approve';
        $this->putJson($url)->assertForbidden();
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        Sanctum::actingAs($admin);
        $this->putJson($url)->assertOk()->assertJsonPath('data.application.status', 'approved');
        Sanctum::actingAs($athlete->fresh());
        $this->assertTrue($athlete->fresh()->hasRole('coach'));
        $this->getJson('/api/v1/trainer-cockpit')->assertOk();
    }

    public function test_sponsor_application_still_requires_explicit_confirmations(): void
    {
        Sanctum::actingAs(User::factory()->create());
        foreach ([[], ['legal_accuracy' => false, 'data_privacy' => false]] as $confirmations) {
            $this->postJson('/api/v1/role-applications', [
                'type' => 'sponsor',
                'application_data' => $confirmations,
            ])->assertUnprocessable()->assertJsonValidationErrors([
                'application_data.legal_accuracy', 'application_data.data_privacy',
            ]);
        }
    }

    public function test_registered_user_can_apply_as_sponsor_and_access_is_granted_only_after_review(): void
    {
        $this->seed(RolesPermissionsSeeder::class);

        $applicant = User::factory()->create();
        $applicant->assignRole('player');
        Sanctum::actingAs($applicant);

        $response = $this->postJson('/api/v1/role-applications', [
            'type' => 'sponsor',
            'message' => 'Wir möchten regionale Vereine unterstützen.',
            'application_data' => [
                'company_name' => 'Airmius Partner GmbH',
                'legal_name' => 'Airmius Partner GmbH',
                'website' => 'https://partner.example',
                'country_code' => 'DE',
                'contact_name' => 'Pat Partner',
                'contact_email' => 'partner@example.test',
                'interests' => 'Jugendsport',
                'goals' => 'Langfristige Partnerschaften',
                'legal_accuracy' => true,
                'data_privacy' => true,
            ],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.application.type', 'sponsor')
            ->assertJsonPath('data.application.status', 'pending');
        $this->assertFalse($applicant->fresh()->hasRole('sponsor'));

        $admin = User::factory()->create([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $admin->assignRole('admin');
        $application = UserRoleApplication::query()->where('type', UserRoleApplication::TYPE_SPONSOR)->firstOrFail();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.sponsor-applications.approve', $application), [
                'review_notes' => 'Unternehmensangaben geprüft.',
            ])
            ->assertRedirect();

        $this->assertTrue($applicant->fresh()->hasRole('sponsor'));
        $this->assertSame(UserRoleApplication::STATUS_APPROVED, $application->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $applicant->id,
            'type' => 'role.application_status_updated',
        ]);
    }

    public function test_open_sponsor_application_is_updated_instead_of_duplicated(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $applicant = User::factory()->create();
        Sanctum::actingAs($applicant);

        $payload = [
            'type' => 'sponsor',
            'application_data' => [
                'company_name' => 'Erste Marke',
                'country_code' => 'DE',
                'contact_name' => 'Pat Partner',
                'contact_email' => 'partner@example.test',
                'legal_accuracy' => true,
                'data_privacy' => true,
            ],
        ];

        $this->postJson('/api/v1/role-applications', $payload)->assertCreated();
        $payload['application_data']['company_name'] = 'Aktualisierte Marke';
        $this->postJson('/api/v1/role-applications', $payload)->assertOk();

        $this->assertDatabaseCount('user_role_applications', 1);
        $this->assertSame('Aktualisierte Marke', UserRoleApplication::query()->firstOrFail()->application_data['company_name']);
    }

    public function test_applicant_can_withdraw_a_pending_sponsor_application_and_submit_again(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $applicant = User::factory()->create();
        Sanctum::actingAs($applicant);

        $payload = [
            'type' => 'sponsor',
            'application_data' => [
                'company_name' => 'Erste Marke',
                'country_code' => 'DE',
                'contact_name' => 'Pat Partner',
                'contact_email' => 'partner@example.test',
                'legal_accuracy' => true,
                'data_privacy' => true,
            ],
        ];

        $this->postJson('/api/v1/role-applications', $payload)->assertCreated();
        $application = UserRoleApplication::query()->firstOrFail();

        $this->deleteJson('/api/v1/role-applications/'.$application->id)
            ->assertOk()
            ->assertJsonPath('data.application.status', UserRoleApplication::STATUS_WITHDRAWN);

        $this->assertSame(UserRoleApplication::STATUS_WITHDRAWN, $application->fresh()->status);

        $payload['application_data']['company_name'] = 'Neuer Antrag';
        $this->postJson('/api/v1/role-applications', $payload)
            ->assertCreated()
            ->assertJsonPath('data.application.status', UserRoleApplication::STATUS_PENDING);

        $this->assertDatabaseCount('user_role_applications', 2);
    }

    public function test_another_user_cannot_withdraw_a_sponsor_application(): void
    {
        $application = UserRoleApplication::query()->create([
            'user_id' => User::factory()->create()->id,
            'type' => UserRoleApplication::TYPE_SPONSOR,
            'status' => UserRoleApplication::STATUS_PENDING,
            'requested_at' => now(),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson('/api/v1/role-applications/'.$application->id)->assertForbidden();
        $this->assertSame(UserRoleApplication::STATUS_PENDING, $application->fresh()->status);
    }

    public function test_mobile_trainer_application_stores_multiple_sports_and_specialties(): void
    {
        $this->seed([
            RolesPermissionsSeeder::class,
            SportsSeeder::class,
            SportSkillSeeder::class,
        ]);

        $athlete = User::factory()->create();
        $athlete->assignRole('player');
        Sanctum::actingAs($athlete);

        $sports = Sport::query()->orderBy('id')->limit(2)->get();
        $skills = SportSkill::query()
            ->whereIn('sport_id', $sports->pluck('id'))
            ->orderBy('id')
            ->limit(3)
            ->get();

        $response = $this->postJson('/api/v1/role-applications', [
            'type' => 'trainer',
            'application_data' => [
                'sports' => $sports->pluck('name')->implode(', '),
                'sport_ids' => $sports->pluck('id')->values()->all(),
                'specialties' => $skills->pluck('name')->implode(', '),
                'sport_skill_ids' => $skills->pluck('id')->values()->all(),
                'experience' => '10 Jahre Jugendtraining',
            ],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.application.application_data.sport_ids', $sports->pluck('id')->values()->all())
            ->assertJsonPath('data.application.application_data.sport_skill_ids', $skills->pluck('id')->values()->all());

        $this->assertDatabaseHas('user_role_applications', [
            'user_id' => $athlete->id,
            'type' => UserRoleApplication::TYPE_TRAINER,
            'status' => UserRoleApplication::STATUS_PENDING,
        ]);
        $this->assertSame(
            $sports->pluck('id')->values()->all(),
            UserRoleApplication::query()->firstOrFail()->application_data['sport_ids'],
        );
    }

    public function test_athlete_can_register_a_club_and_is_activated_as_owner_immediately(): void
    {
        $this->seed(RolesPermissionsSeeder::class);

        $athlete = User::factory()->create();
        $athlete->assignRole('player');

        $response = $this->actingAs($athlete)->post(route('auth.clubs.store'), [
            'name' => 'Airmius Testverein',
            'sport_type' => 'fussball',
            'country' => 'DE',
        ]);

        $response->assertRedirect();
        $this->assertTrue($athlete->fresh()->hasRole('club_owner'));
        $this->assertDatabaseHas('clubs', [
            'name' => 'Airmius Testverein',
            'owner_id' => $athlete->id,
            'verification_status' => 'pending_verification',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $athlete->id,
            'type' => 'club.registration_submitted',
        ]);
    }

    public function test_rejecting_an_application_removes_only_the_role_activated_by_that_application(): void
    {
        $this->seed(RolesPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->forceFill([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ])->save();
        $athlete = User::factory()->create();
        $athlete->assignRole('player');

        $this->actingAs($athlete)->post(route('auth.role-applications.store'), [
            'type' => 'trainer',
        ]);
        $application = UserRoleApplication::query()->firstOrFail();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.reject', $application), [
                'review_notes' => 'Bitte reiche noch einen Nachweis ein.',
            ])
            ->assertRedirect();

        $this->assertSame(UserRoleApplication::STATUS_REJECTED, $application->fresh()->status);
        $this->assertFalse($athlete->fresh()->hasRole('coach'));
        $this->assertDatabaseHas('notifications', [
            'user_id' => $athlete->id,
            'type' => 'role.application_status_updated',
        ]);
    }

    public function test_system_manager_cannot_approve_their_own_trainer_application(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $admin = User::factory()->create([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $admin->assignRole('admin');

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])->post(route('auth.role-applications.store'), [
            'type' => 'trainer',
        ])->assertRedirect();
        $application = UserRoleApplication::query()->where('user_id', $admin->id)->firstOrFail();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.approve', $application))
            ->assertStatus(422);
        $this->assertDatabaseHas('user_role_applications', [
            'id' => $application->id,
            'status' => UserRoleApplication::STATUS_PENDING,
            'reviewed_by' => null,
        ]);
    }

    public function test_admin_can_revoke_an_approved_trainer_application_and_remove_coach_role(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $admin = User::factory()->create([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $admin->assignRole('admin');

        $coach = User::factory()->create();
        $coach->assignRole('player');
        $coach->assignRole('coach');

        $application = UserRoleApplication::query()->create([
            'user_id' => $coach->id,
            'type' => UserRoleApplication::TYPE_TRAINER,
            'status' => UserRoleApplication::STATUS_APPROVED,
            'role_activated' => true,
            'requested_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'reviewed_by' => $admin->id,
        ]);

        // Missing review notes fails validation
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.revoke', $application), ['review_notes' => ''])
            ->assertSessionHasErrors('review_notes');
        $this->assertTrue($coach->fresh()->hasRole('coach'));

        // Valid revocation removes coach role and marks application rejected
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.revoke', $application), [
                'review_notes' => 'Trainerlizenz abgelaufen.',
            ])
            ->assertRedirect();

        $application->refresh();
        $this->assertSame(UserRoleApplication::STATUS_REJECTED, $application->status);
        $this->assertFalse($application->role_activated);
        $this->assertSame('Trainerlizenz abgelaufen.', $application->review_notes);
        $this->assertFalse($coach->fresh()->hasRole('coach'));
        $this->assertTrue($coach->fresh()->hasRole('player'));
        $this->assertDatabaseHas('notifications', [
            'user_id' => $coach->id,
            'type' => 'role.application_status_updated',
        ]);

        // Revoking a non-approved application returns 409
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.revoke', $application), [
                'review_notes' => 'Erneut widerrufen',
            ])
            ->assertStatus(409);

        // A rejected trainer application can be approved afterwards
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.trainer-applications.approve', $application), [
                'review_notes' => 'Lizenz wurde nachgereicht.',
            ])
            ->assertRedirect();

        $application->refresh();
        $this->assertSame(UserRoleApplication::STATUS_APPROVED, $application->status);
        $this->assertSame('Lizenz wurde nachgereicht.', $application->review_notes);
        $this->assertTrue($coach->fresh()->hasRole('coach'));
    }
}
