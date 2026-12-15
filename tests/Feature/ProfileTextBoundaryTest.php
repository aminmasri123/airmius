<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTextBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public static function editors(): array
    {
        return [
            'web' => ['/user/profile-information'],
            'app' => ['/api/v1/me/profile'],
        ];
    }

    #[DataProvider('editors')]
    public function test_profile_text_boundaries_and_existing_club_roles(string $path): void
    {
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $owner = User::factory()->create();
        $member = User::factory()->create(['birth_date' => '1990-01-02']);
        $member->assignRole('player');
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member, ['role' => TeamRoles::PLAYER]);

        $api = $path === '/api/v1/me/profile';
        if ($api) {
            $this->withToken($member->createToken('QA')->plainTextToken);
        } else {
            $this->actingAs($member);
        }

        $profile = [
            'email' => $member->email,
            'birth_date' => '1990-01-02',
            'country' => 'DE',
            'gender' => 'not_specified',
            'profile_visibility' => 'private',
        ];
        $first = 'Zoë'.str_repeat('ü', 117);
        $last = 'É'.str_repeat('ö', 119);
        $prefix = 'A & B <U18> 🏅';
        $bio = $prefix.str_repeat('ä', 1000 - mb_strlen($prefix));

        foreach ([
            ['first_name' => '  ', 'last_name' => ''],
            ['first_name' => $first.'X', 'last_name' => $last.'Y', 'bio' => $bio.'Z'],
        ] as $invalid) {
            $this->putJson($path, $invalid + $profile)->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys($invalid));
            $this->assertSame($member->name, $member->fresh()->name);
        }

        foreach ([['É', 'Ö', '🏅'], [$first, $last, $bio]] as [$given, $family, $text]) {
            $input = ['first_name' => $given, 'last_name' => $family, 'bio' => $text];
            $response = $this->putJson($path, $input + $profile);
            if ($api) {
                $response->assertOk()->assertJsonPath('data.bio', $text)
                    ->assertJsonPath('data.name', $given.' '.$family);
            } else {
                $response->assertSuccessful();
            }
            $updated = $member->fresh();
            $this->assertSame($input, $updated->only(array_keys($input)));
            $this->assertSame($given.' '.$family, $updated->name);
            $this->assertSame(['player'], $updated->getRoleNames()->all());
            $this->assertSame($owner->id, $club->fresh()->owner_id);
            $this->assertDatabaseHas('club_user', [
                'club_id' => $club->id, 'user_id' => $member->id, 'role' => 'member', 'membership_status' => 'active',
            ]);
            $this->assertSame(TeamRoles::PLAYER, $team->users()->findOrFail($member->id)->pivot->role);
        }
    }
}
