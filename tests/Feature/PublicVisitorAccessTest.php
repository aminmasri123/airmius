<?php

namespace Tests\Feature;

use App\Mail\PublicGuestConfirmation;
use App\Models\Club;
use App\Models\ClubMembershipRequest;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\Sponsor;
use App\Models\User;
use App\Notifications\MyCustomResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicVisitorAccessTest extends TestCase
{
    use RefreshDatabase;

    private const APPLICANT = ['name' => 'Laura Gast', 'email' => 'laura.gast@example.test'];

    private function proof(string $path, array $payload): array
    {
        Mail::fake();
        $response = $this->postJson($path, $payload)->assertStatus(202);
        $mail = Mail::sent(PublicGuestConfirmation::class)->sole();
        $this->assertTrue($mail->hasTo($payload['email']));
        $this->assertStringNotContainsString($mail->code, $response->getContent());
        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);

        return ['challenge' => $response->json('data.challenge'), 'confirmation_code' => $mail->code];
    }

    private function club(): Club
    {
        return Club::factory()->create([
            'membership_requests_enabled' => true, 'verification_status' => 'verified', 'is_listed' => true,
            'membership_application_fields' => ['first_name' => 'required', 'last_name' => 'required', 'email' => 'required'],
        ]);
    }

    private function course(array $overrides = []): LearningCourse
    {
        return LearningCourse::create(array_merge([
            'user_id' => User::factory()->create()->id, 'title' => 'QA Kurs', 'category' => 'training',
            'language' => 'de', 'level' => 'beginner', 'status' => 'published',
            'published_at' => now()->subDay(), 'is_public' => true, 'is_free' => true,
        ], $overrides));
    }

    public function test_hidden_club_cannot_be_discovered_via_sponsors_or_applications(): void
    {
        $club = $this->club();
        $club->update(['is_listed' => false]);
        Sponsor::create(['scope' => 'club', 'club_id' => $club->id, 'name' => 'Test Sponsor', 'verification_status' => 'verified']);
        $this->get('/sponsoren')->assertOk()->assertDontSee('Test Sponsor');
        $this->getJson('/api/v1/public/sponsors')->assertOk()->assertJsonCount(0, 'data');
        $path = '/api/v1/public/clubs/'.$club->id.'/membership-applications';
        $this->postJson($path, self::APPLICANT)->assertNotFound();
        $club->update(['is_listed' => true, 'verification_status' => 'pending']);
        $this->postJson($path, self::APPLICANT)->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => self::APPLICANT['email']]);
    }

    public function test_application_is_atomic_token_gives_only_status_and_email_cannot_rewrite_request(): void
    {
        Notification::fake();
        $club = $this->club();
        $path = '/api/v1/public/clubs/'.$club->id.'/membership-applications';
        $proof = $this->proof($path, self::APPLICANT);
        $this->postJson($path, self::APPLICANT + $proof)->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => self::APPLICANT['email']]);
        $payload = self::APPLICANT + ['application_data' => ['gender' => 'not_specified'], 'message' => 'Private Nachricht'];
        $response = $this->postJson($path, $payload + $proof)->assertCreated()->assertJsonPath('data.status', 'pending');
        $application = ClubMembershipRequest::findOrFail($response->json('data.id'));
        $application->update(['review_note' => 'Intern']);
        $this->assertArrayNotHasKey('public_status_token', $application->toArray());
        $this->getJson($response->json('data.status_url'))->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertExactJson(['data' => ['id' => $application->id, 'club_id' => $club->id, 'status' => 'pending']]);
        $this->getJson($response->json('data.status_url').'x')->assertNotFound();
        $this->postJson($path, array_merge($payload, ['email' => strtoupper($payload['email']), 'message' => 'Fremder Text']))
            ->assertUnprocessable()->assertJsonMissingPath('data.status_token');
        $this->assertSame('Private Nachricht', $application->fresh()->message);
        $this->assertDatabaseCount('club_membership_requests', 1);
    }

    public function test_free_booking_only_guest_and_later_password_reset_requires_the_mailbox_token(): void
    {
        Notification::fake();
        $course = $this->course();
        $path = '/api/v1/public/learning/courses/'.$course->id.'/bookings';
        $proof = $this->proof($path, self::APPLICANT);
        $result = $this->postJson($path, self::APPLICANT + $proof)->assertCreated()->assertJsonPath('data.activated', true);
        $this->assertGuest();
        $user = User::where('email', self::APPLICANT['email'])->sole();
        $this->assertNull($user->email_verified_at);
        $enrollment = LearningEnrollment::where('user_id', $user->id)->sole();
        $this->assertArrayNotHasKey('public_status_token', $enrollment->toArray());
        $this->getJson($result->json('data.status_url'))->assertOk()->assertExactJson([
            'data' => ['id' => $enrollment->id, 'status' => 'active'],
        ]);
        $this->getJson($result->json('data.status_url').'x')->assertNotFound();
        $this->postJson($path, self::APPLICANT)->assertUnprocessable()->assertJsonMissingPath('data.status_token');

        $credentials = ['email' => $user->email, 'password' => 'LocalPass987!', 'password_confirmation' => 'LocalPass987!'];
        $this->post('/forgot-password', ['email' => $user->email]);
        $this->post('/reset-password', $credentials + ['token' => $result->json('data.status_token')])->assertSessionHasErrors();
        $this->assertFalse(Hash::check($credentials['password'], $user->fresh()->password));
        Notification::assertSentTo($user, MyCustomResetPassword::class, function ($notification) use ($credentials) {
            $this->post('/reset-password', $credentials + ['token' => $notification->token])->assertSessionHasNoErrors();

            return true;
        });
        $this->assertTrue(Hash::check($credentials['password'], $user->fresh()->password));
        $this->assertSame($user->id, $enrollment->fresh()->user_id);
        $this->assertDatabaseCount('learning_enrollments', 1);
    }

    public function test_code_is_bound_to_guest_target_and_expiry(): void
    {
        $path = '/api/v1/public/learning/courses/'.$this->course()->id.'/bookings';
        $proof = $this->proof($path, self::APPLICANT);
        $this->postJson($path, ['confirmation_code' => '00000000'] + self::APPLICANT + $proof)
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation_code');
        $this->postJson($path, ['email' => 'another@example.test'] + self::APPLICANT + $proof)
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation_code');
        $this->postJson('/api/v1/public/clubs/'.$this->club()->id.'/membership-applications', self::APPLICANT + $proof)
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation_code');
        $this->travel(11)->minutes();
        $this->postJson($path, self::APPLICANT + $proof)->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => self::APPLICANT['email']]);
        $this->assertDatabaseMissing('users', ['email' => 'another@example.test']);
        $this->assertDatabaseCount('learning_enrollments', 0);
    }

    public function test_email_and_confirmation_limits_and_private_status_in_four_languages(): void
    {
        Notification::fake();
        $path = '/api/v1/public/learning/courses/'.$this->course()->id.'/bookings';
        for ($i = 0; $i < 3; $i++) {
            $proof = $this->proof($path, self::APPLICANT);
        }
        $this->postJson($path, self::APPLICANT)->assertTooManyRequests();
        $this->travel(61)->seconds();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($path, ['confirmation_code' => '00000000'] + self::APPLICANT + $proof)->assertUnprocessable();
        }
        $this->postJson($path, self::APPLICANT + $proof)->assertTooManyRequests();
        $this->assertDatabaseMissing('users', ['email' => self::APPLICANT['email']]);
        $this->travel(11)->minutes();
        $proof = $this->proof($path, self::APPLICANT);
        $link = $this->postJson($path, self::APPLICANT + $proof)->assertCreated()->json('data.status_url');
        foreach (['de' => 'Eingeschrieben', 'en' => 'Enrolled', 'fr' => 'Inscription confirmée', 'ar' => 'تم التسجيل'] as $locale => $label) {
            $url = $link.'?view=html&locale='.$locale;
            $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee($label)
                ->assertDontSee(self::APPLICANT['email'])->assertDontSee(self::APPLICANT['name']);
            $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'active');
        }
    }

    public function test_guest_cannot_activate_paid_future_hidden_closed_or_revoked_courses(): void
    {
        Notification::fake();
        foreach ([
            [['is_free' => false, 'price_cents' => 1300], 403],
            [['published_at' => now()->addDay()], 404],
            [['is_public' => false], 404],
            [['registration_deadline_at' => now()->subDay()], 422],
        ] as [$values, $expected]) {
            $course = $this->course($values);
            $path = '/api/v1/public/learning/courses/'.$course->id.'/bookings';
            $proof = $expected === 422 ? $this->proof($path, self::APPLICANT) : [];
            $this->postJson($path, self::APPLICANT + $proof)->assertStatus($expected);
            $this->assertDatabaseMissing('users', ['email' => self::APPLICANT['email']]);
        }
        $user = User::factory()->create(self::APPLICANT);
        $course = $this->course();
        $revoked = LearningEnrollment::create(['user_id' => $user->id, 'learning_course_id' => $course->id, 'status' => 'revoked']);
        $this->postJson('/api/v1/public/learning/courses/'.$course->id.'/bookings', self::APPLICANT)
            ->assertUnprocessable()->assertJsonMissingPath('data.status_token');
        $this->assertSame('revoked', $revoked->fresh()->status);
        $this->assertNull($revoked->fresh()->public_status_token);
    }
}
