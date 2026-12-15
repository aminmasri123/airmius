<?php

namespace App\Services;

use App\Models\Sponsor;
use App\Models\SponsorActivityLog;
use App\Models\SponsorMembership;
use App\Models\User;
use App\Models\UserRoleApplication;
use App\Support\AppNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SponsorOrganizationService
{
    public function canAccess(User $user, bool $includePending = true): bool
    {
        if ($user->can('system.manage') || $user->hasRole('sponsor_manager')) {
            return true;
        }

        return Sponsor::query()->where('owner_user_id', $user->id)->exists()
            || SponsorMembership::query()->where('user_id', $user->id)
                ->where('status', SponsorMembership::STATUS_ACTIVE)->exists()
            || ($includePending && $this->invitationQuery($user)->exists());
    }

    private function invitationQuery(User $user): Builder
    {
        // Invitations created before registration have no account yet.
        return SponsorMembership::query()
            ->where('status', SponsorMembership::STATUS_PENDING)
            ->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)]);
    }

    public function organizations(User $user)
    {
        if ($user->can('system.manage') || $user->hasRole('sponsor_manager')) {
            return Sponsor::query()->where('scope', 'platform')->orderBy('name')->get();
        }

        return Sponsor::query()
            ->where(function (Builder $query) use ($user): void {
                $query->where('owner_user_id', $user->id)
                    ->orWhereHas('memberships', function (Builder $membership) use ($user): void {
                        $membership->where('status', SponsorMembership::STATUS_ACTIVE)
                            ->where('user_id', $user->id);
                    });
            })
            ->orderBy('name')
            ->get();
    }

    public function resolve(User $user, ?int $requestedId = null, ?Collection $organizations = null): ?Sponsor
    {
        $organizations ??= $this->organizations($user);
        if ($requestedId) {
            return $organizations->firstWhere('id', $requestedId);
        }

        return $organizations->firstWhere('owner_user_id', $user->id) ?? $organizations->first();
    }

    public function role(User $user, Sponsor $sponsor): ?string
    {
        if ($user->can('system.manage') || $user->hasRole('sponsor_manager')) {
            return SponsorMembership::ROLE_OWNER;
        }
        if ((int) $sponsor->owner_user_id === (int) $user->id) {
            return SponsorMembership::ROLE_OWNER;
        }

        $role = SponsorMembership::query()
            ->where('sponsor_id', $sponsor->id)
            ->where('status', SponsorMembership::STATUS_ACTIVE)
            ->where('user_id', $user->id)
            ->value('role');

        // A historic owner row cannot override a completed transfer.
        return $role === SponsorMembership::ROLE_OWNER ? null : $role;
    }

    public function can(User $user, Sponsor $sponsor, string $ability): bool
    {
        $role = $this->role($user, $sponsor);
        if (! $role) {
            return false;
        }

        return in_array($ability, match ($role) {
            SponsorMembership::ROLE_OWNER => ['profile', 'partnerships', 'campaigns', 'finance', 'team', 'view'],
            SponsorMembership::ROLE_ADMINISTRATOR => ['profile', 'partnerships', 'campaigns', 'team', 'view'],
            SponsorMembership::ROLE_CAMPAIGN_MANAGER => ['campaigns', 'view'],
            SponsorMembership::ROLE_FINANCE => ['finance', 'view'],
            default => ['view'],
        }, true);
    }

    public function createForApprovedApplication(UserRoleApplication $application): Sponsor
    {
        return DB::transaction(function () use ($application): Sponsor {
            $application->loadMissing('user');
            $data = $application->application_data ?? [];
            $contactEmail = mb_strtolower((string) ($data['contact_email'] ?? $application->user->email));
            $companyName = trim((string) ($data['company_name'] ?? ''));
            $sponsor = Sponsor::query()
                ->where('owner_user_id', $application->user_id)
                ->first();
            $sponsor ??= Sponsor::query()
                ->where('scope', 'platform')
                ->whereNull('owner_user_id')
                ->where(function (Builder $query) use ($contactEmail, $companyName): void {
                    $query->whereRaw('LOWER(email) = ?', [$contactEmail]);
                    if ($companyName !== '') {
                        $query->orWhere('name', $companyName);
                    }
                })
                ->first();
            $sponsor ??= new Sponsor;
            $approved = $application->status === UserRoleApplication::STATUS_APPROVED;
            $sponsor->fill([
                'scope' => 'platform',
                'club_id' => null,
                'name' => $data['company_name'] ?? $sponsor->name ?? $application->user->name,
                'legal_name' => $data['legal_name'] ?? $sponsor->legal_name,
                'country_code' => strtoupper((string) ($data['country_code'] ?? $sponsor->country_code ?? 'DE')),
                'contact_name' => $data['contact_name'] ?? $sponsor->contact_name ?? $application->user->name,
                'email' => $data['contact_email'] ?? $sponsor->email ?? $application->user->email,
                'owner_user_id' => $application->user_id,
                'website' => $data['website'] ?? $sponsor->website,
                'accepted_rules' => [
                    'legal_accuracy' => (bool) ($data['legal_accuracy'] ?? false),
                    'data_privacy' => (bool) ($data['data_privacy'] ?? false),
                ],
                'verification_status' => $approved ? 'verified' : 'pending_review',
                'verified_by' => $approved ? $application->reviewed_by : null,
                'verified_at' => $approved ? ($application->reviewed_at ?? now()) : null,
            ]);
            $sponsor->save();

            $this->syncOwnerMembership($sponsor, $application->user);
            $this->audit($sponsor, $application->user, 'organization.created', [
                'application_id' => $application->id,
            ]);

            return $sponsor;
        });
    }

    public function syncOwnerMembership(Sponsor $sponsor, User $owner): void
    {
        $this->saveOwnerAccess($sponsor, $owner, SponsorMembership::ROLE_OWNER);
    }

    private function saveOwnerAccess(Sponsor $sponsor, User $user, string $role): void
    {
        // An email can change. Keep the existing account row, including during transfers.
        $email = mb_strtolower($user->email);
        $access = $sponsor->memberships()->where('user_id', $user->id)->first()
            ?? $sponsor->memberships()->firstOrNew(['email' => $email]);
        abort_if($access->user_id && (int) $access->user_id !== (int) $user->id, 409);
        if ($access->email !== $email && $sponsor->memberships()->where('email', $email)->exists()) {
            abort(409);
        }
        $access->fill([
            'email' => $email, 'user_id' => $user->id, 'role' => $role,
            'status' => SponsorMembership::STATUS_ACTIVE, 'accepted_at' => $access->accepted_at ?? now(),
        ])->save();
    }

    public function ensureApprovedOrganization(User $user): ?Sponsor
    {
        $existing = Sponsor::query()
            ->where('owner_user_id', $user->id)
            ->where('scope', 'platform')
            ->first();
        if ($existing) {
            return $existing;
        }

        $application = UserRoleApplication::query()
            ->where('user_id', $user->id)
            ->where('type', UserRoleApplication::TYPE_SPONSOR)
            ->where('status', UserRoleApplication::STATUS_APPROVED)
            ->latest('reviewed_at')
            ->first();

        if (! $application && $user->hasRole('sponsor')) {
            $application = UserRoleApplication::query()
                ->where('user_id', $user->id)
                ->where('type', UserRoleApplication::TYPE_SPONSOR)
                ->whereNotIn('status', [
                    UserRoleApplication::STATUS_REJECTED,
                    UserRoleApplication::STATUS_WITHDRAWN,
                ])
                ->latest('id')
                ->first();
        }

        // Provision only missing legacy companies. A transferred company already
        // consumed this application, even if the original owner has since left.
        if (! $application || SponsorActivityLog::query()
            ->where('actor_user_id', $user->id)
            ->where('action', 'organization.created')
            ->where('metadata->application_id', $application->id)
            ->exists()) {
            return null;
        }

        return $this->createForApprovedApplication($application);
    }

    public function invite(User $actor, Sponsor $sponsor, string $email, string $role): SponsorMembership
    {
        [$membership, $user] = DB::transaction(function () use ($actor, $sponsor, $email, $role): array {
            $sponsor = Sponsor::query()->lockForUpdate()->findOrFail($sponsor->id);
            abort_unless($this->can($actor, $sponsor, 'team'), 403);
            abort_if($role === SponsorMembership::ROLE_OWNER, 422, 'Die Inhaberrolle wird nur über einen bestätigten Inhaberwechsel vergeben.');
            if ($this->role($actor, $sponsor) !== SponsorMembership::ROLE_OWNER && $role === SponsorMembership::ROLE_ADMINISTRATOR) {
                abort(403, 'Nur der Inhaber darf Administratoren ernennen.');
            }

            $normalizedEmail = mb_strtolower(trim($email));
            $existing = SponsorMembership::query()
                ->where('sponsor_id', $sponsor->id)
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()->first();
            abort_if(
                $existing?->status === SponsorMembership::STATUS_ACTIVE,
                422,
                'Diese Person besitzt bereits einen aktiven Zugang.',
            );
            $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
            if ($user) {
                abort_if((int) $sponsor->owner_user_id === (int) $user->id
                    || $sponsor->memberships()->where('user_id', $user->id)->where('status', SponsorMembership::STATUS_ACTIVE)->exists(), 422);
            }
            abort_if($existing?->role === SponsorMembership::ROLE_ADMINISTRATOR
                && $this->role($actor, $sponsor) !== SponsorMembership::ROLE_OWNER, 403);
            $membership = SponsorMembership::query()->updateOrCreate(
                ['sponsor_id' => $sponsor->id, 'email' => $normalizedEmail],
                [
                    'user_id' => $user?->id,
                    'role' => $role,
                    'status' => SponsorMembership::STATUS_PENDING,
                    'invited_by' => $actor->id,
                    'accepted_at' => null,
                ],
            );
            $this->audit($sponsor, $actor, 'member.invited', ['email' => $normalizedEmail, 'role' => $role]);

            return [$membership, $user];
        });

        if ($user) {
            AppNotification::send($user, 'sponsor.team_invitation', [
                'title' => 'Einladung zu '.$sponsor->name,
                'body' => $actor->name.' hat dich in den Sponsor-Arbeitsbereich eingeladen.',
                'url' => route('auth.sponsor-workspace.index', ['sponsor_id' => $sponsor->id]),
                'action_url' => route('auth.sponsor-workspace.index', ['sponsor_id' => $sponsor->id]),
                'mobile_url' => 'airmius://sponsors?sponsor_id='.$sponsor->id,
                'sponsor_id' => $sponsor->id,
                'membership_id' => $membership->id,
            ]);
        }

        return $membership;
    }

    public function answerInvitation(User $user, SponsorMembership $membership, bool $accept): void
    {
        abort_unless($membership->status === SponsorMembership::STATUS_PENDING, 409);
        $changed = $this->invitationQuery($user)->whereKey($membership->id)->update([
            'user_id' => $user->id,
            'status' => $accept ? SponsorMembership::STATUS_ACTIVE : SponsorMembership::STATUS_DECLINED,
            'accepted_at' => $accept ? now() : null,
        ]);
        abort_unless($changed, 403);
        $membership->refresh();
        if ($accept && ! $user->hasRole('sponsor')) {
            $user->assignRole('sponsor');
        }
        $this->audit($membership->sponsor, $user, $accept ? 'member.joined' : 'member.declined', [
            'membership_id' => $membership->id,
        ]);
    }

    private function lockMembership(SponsorMembership $membership): SponsorMembership
    {
        // Use the same lock order as ownership transfers and re-read route-bound records.
        $sponsor = Sponsor::query()->lockForUpdate()->findOrFail($membership->sponsor_id);
        $current = $sponsor->memberships()->lockForUpdate()->findOrFail($membership->id);

        return $current->setRelation('sponsor', $sponsor);
    }

    public function updateRole(User $actor, SponsorMembership $membership, string $role): void
    {
        DB::transaction(function () use ($actor, $membership, $role): void {
            $membership = $this->lockMembership($membership);
            abort_unless($this->can($actor, $membership->sponsor, 'team'), 403);
            abort_if($membership->role === SponsorMembership::ROLE_OWNER || $role === SponsorMembership::ROLE_OWNER, 422);
            if ($this->role($actor, $membership->sponsor) !== SponsorMembership::ROLE_OWNER
                && ($membership->role === SponsorMembership::ROLE_ADMINISTRATOR || $role === SponsorMembership::ROLE_ADMINISTRATOR)) {
                abort(403);
            }
            $previous = $membership->role;
            $membership->update(['role' => $role]);
            $this->audit($membership->sponsor, $actor, 'member.role_changed', [
                'membership_id' => $membership->id,
                'from' => $previous,
                'to' => $role,
            ]);
        });
    }

    public function remove(User $actor, SponsorMembership $membership, bool $confirmed): void
    {
        DB::transaction(function () use ($actor, $membership, $confirmed): void {
            $membership = $this->lockMembership($membership);
            abort_unless($confirmed, 422, 'Bestätigung erforderlich.');
            abort_unless($this->can($actor, $membership->sponsor, 'team'), 403);
            abort_if($membership->role === SponsorMembership::ROLE_OWNER, 422, 'Der Inhaber kann nicht entfernt werden.');
            if ($this->role($actor, $membership->sponsor) !== SponsorMembership::ROLE_OWNER
                && $membership->role === SponsorMembership::ROLE_ADMINISTRATOR) {
                abort(403);
            }
            $metadata = ['membership_id' => $membership->id, 'email' => $membership->email, 'role' => $membership->role];
            $sponsor = $membership->sponsor;
            $removedUser = $membership->user;
            $membership->delete();
            if ($removedUser
                && ! Sponsor::query()->where('owner_user_id', $removedUser->id)->exists()
                && ! SponsorMembership::query()->where('user_id', $removedUser->id)->where('status', SponsorMembership::STATUS_ACTIVE)->exists()
                && ! $removedUser->roleApplications()->where('type', UserRoleApplication::TYPE_SPONSOR)->where('status', UserRoleApplication::STATUS_APPROVED)->exists()) {
                $removedUser->removeRole('sponsor');
            }
            $this->audit($sponsor, $actor, 'member.removed', $metadata);
        });
    }

    public function transferOwnership(User $actor, SponsorMembership $membership, bool $confirmed): void
    {
        abort_unless($confirmed, 422, 'Bestätigung erforderlich.');
        $sponsor = DB::transaction(function () use ($actor, $membership): Sponsor {
            $sponsor = Sponsor::query()->lockForUpdate()->findOrFail($membership->sponsor_id);
            abort_unless((int) $sponsor->owner_user_id === (int) $actor->id, 403);
            $membership = $sponsor->memberships()->lockForUpdate()->findOrFail($membership->id);
            abort_unless(
                $membership->status === SponsorMembership::STATUS_ACTIVE && $membership->user_id,
                422,
                'Der neue Inhaber muss einen aktiven Mitarbeiterzugang besitzen.',
            );
            abort_if((int) $membership->user_id === (int) $actor->id, 422, 'Diese Person ist bereits Inhaber.');

            $this->saveOwnerAccess($sponsor, $actor, SponsorMembership::ROLE_ADMINISTRATOR);
            $membership->update(['role' => SponsorMembership::ROLE_OWNER]);
            $sponsor->update(['owner_user_id' => $membership->user_id]);
            $this->audit($sponsor, $actor, 'organization.owner_transferred', [
                'previous_owner_user_id' => $actor->id,
                'new_owner_user_id' => $membership->user_id,
                'membership_id' => $membership->id,
            ]);

            return $sponsor;
        });

        AppNotification::send($sponsor->owner, 'sponsor.ownership_transferred', [
            'title' => 'Du bist jetzt Inhaber von '.$sponsor->name,
            'body' => 'Die Inhaberschaft des Sponsor-Arbeitsbereichs wurde auf dich übertragen.',
            'url' => route('auth.sponsor-workspace.index', ['sponsor_id' => $sponsor->id]),
            'action_url' => route('auth.sponsor-workspace.index', ['sponsor_id' => $sponsor->id]),
            'mobile_url' => 'airmius://sponsors?sponsor_id='.$sponsor->id,
            'sponsor_id' => $sponsor->id,
        ]);
    }

    public function pendingInvitations(User $user)
    {
        return $this->invitationQuery($user)
            ->with('sponsor:id,name')
            ->latest('id')
            ->get();
    }

    public function audit(Sponsor $sponsor, ?User $actor, string $action, array $metadata = []): SponsorActivityLog
    {
        return SponsorActivityLog::query()->create([
            'sponsor_id' => $sponsor->id,
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
