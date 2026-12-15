<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubMemberCardToken;
use App\Models\ClubUser;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\User;
use App\Support\ClubActiveMembership;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use App\Support\ClubRoles;
use App\Support\EventAttendance;
use App\Support\MinorSafety;
use App\Support\UploadStorage;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClubMemberCardController extends Controller
{
    private const TOKEN_TTL_MINUTES = 5;

    private const ROTATION_GRACE_SECONDS = 30;

    public function show(Request $request, Club $club)
    {
        $member = $this->activeMember($request, $club);
        $token = $this->rotateToken($club, (int) $request->user()->id);

        return response()->json([
            'data' => $this->cardPayload($club, $member, $token),
        ]);
    }

    public function rotate(Request $request, Club $club)
    {
        $member = $this->activeMember($request, $club);
        $token = $this->rotateToken($club, (int) $request->user()->id, $request->boolean('revoke_previous'));

        return response()->json(['data' => $this->cardPayload($club, $member, $token)]);
    }

    public function updateDesign(Request $request, Club $club): JsonResponse
    {
        $member = $this->activeMember($request, $club);
        abort_unless((bool) $member->pivot?->exists, 422, 'Die Kartengestaltung ist nach der Kontoverknüpfung verfügbar.');
        $data = $request->validate([
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'text_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'style' => ['required', 'string', Rule::in(['classic', 'sport', 'minimal'])],
            'show_profile_photo' => ['required', 'boolean'],
            'show_member_number' => ['required', 'boolean'],
        ]);

        DB::table('club_user')
            ->where('club_id', $club->id)
            ->where('user_id', $request->user()->id)
            ->update([
                'member_card_design' => json_encode($this->normalizeDesign($data)),
                'updated_at' => now(),
            ]);

        $member->pivot->member_card_design = $this->normalizeDesign($data);
        $token = $this->rotateToken($club, (int) $request->user()->id);

        return response()->json([
            'data' => $this->cardPayload($club, $member, $token),
        ]);
    }

    public function verify(Request $request, Club $club)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:24', 'max:160'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
        ]);

        $event = null;
        if (! empty($data['event_id'])) {
            $event = Event::query()->with('team')->findOrFail((int) $data['event_id']);
            abort_unless((int) $event->resolvedClub()?->id === (int) $club->id, 404);
            abort_unless(EventAttendance::canManage($request->user(), $event), 403);
            abort_unless($event->qr_check_in_enabled, 422, 'Der QR-Check-in ist für diesen Termin nicht aktiviert.');
            abort_if($event->status === 'cancelled' || $event->completed_at, 422, 'Für diesen Termin ist kein Check-in mehr möglich.');
        } else {
            $isOwner = (int) $club->owner_id === (int) $request->user()->id;
            abort_unless(
                $isOwner
                    || ClubPermissions::allows($club, $request->user(), ClubPermissions::MEMBERS_MANAGE)
                    || ClubPermissions::allows($club, $request->user(), ClubPermissions::EVENTS_EDIT),
                403
            );
        }

        $cardToken = ClubMemberCardToken::query()
            ->with('user:id,name,email')
            ->where('club_id', $club->id)
            ->where('token_hash', hash('sha256', $data['token']))
            ->where(fn ($query) => $query
                ->whereNull('revoked_at')
                ->orWhere('revoked_at', '>', now()))
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($cardToken, 422, 'Der Mitgliedskarten-Code ist ungültig oder abgelaufen.');

        $member = $this->activeMemberForUser($club, (int) $cardToken->user_id);
        abort_unless($member, 422, 'Die Mitgliedschaft ist nicht aktiv.');
        abort_unless(MinorSafety::hasResolvedGuardianConsent($member), 422, __('guardian.validation.consent_required'));

        $checkIn = null;
        if ($event) {
            abort_unless(
                EventAttendance::allowedUserIds($event)->contains((int) $cardToken->user_id),
                422,
                'Dieses Mitglied gehört nicht zum ausgewählten Termin.'
            );

            $checkIn = DB::transaction(function () use ($event, $cardToken, $request, $club) {
                $participant = EventParticipant::query()
                    ->where('event_id', $event->id)
                    ->where('user_id', $cardToken->user_id)
                    ->lockForUpdate()
                    ->first();
                $before = $participant ? EventAttendance::state($participant) : null;
                $alreadyCheckedIn = (bool) $participant?->checked_in_at;
                $values = [
                    'event_id' => $event->id,
                    'user_id' => $cardToken->user_id,
                    'status' => 'yes',
                    'rsvp_status' => 'yes',
                    'attendance_status' => 'present',
                    'eligible_at' => $participant?->eligible_at ?: now(),
                    'attendance_verified_at' => now(),
                    'attendance_verified_by' => $request->user()->id,
                    'response_mode' => 'member_card',
                    'responded_at' => now(),
                    'checked_in_at' => $participant?->checked_in_at ?: now(),
                    'check_in_method' => 'member_card',
                ];

                if ($participant) {
                    $participant->forceFill($values)->save();
                } else {
                    $participant = EventParticipant::query()->create($values);
                }

                EventAttendance::recordCorrection($event, $participant, $before, $request->user(), 'member_card');
                ClubAuditLog::record($club, $request->user(), 'club.event.check_in_completed', $participant, [
                    'event_id' => $event->id,
                    'user_id' => $cardToken->user_id,
                    'check_in_method' => 'member_card',
                    'already_checked_in' => $alreadyCheckedIn,
                ]);

                return $participant->setAttribute('already_checked_in', $alreadyCheckedIn);
            });
        }

        $cardToken->forceFill(['last_used_at' => now()])->save();

        return response()->json([
            'data' => [
                'verified' => true,
                'member' => [
                    'id' => $cardToken->user->id,
                    'name' => $cardToken->user->name,
                    'member_number' => $member->pivot?->member_number,
                    'role' => ClubRoles::primary(ClubRoles::normalize($member->pivot?->role, $member->pivot?->roles ?? [])),
                    'membership_status' => $member->pivot?->membership_status,
                ],
                'event' => $event ? [
                    'id' => $event->id,
                    'title' => $event->title,
                    'checked_in_at' => $checkIn?->checked_in_at?->toIso8601String(),
                    'already_checked_in' => (bool) $checkIn?->getAttribute('already_checked_in'),
                ] : null,
                'token_expires_at' => $cardToken->expires_at->toIso8601String(),
            ],
        ]);
    }

    private function activeMember(Request $request, Club $club)
    {
        $member = $this->activeMemberForUser($club, (int) $request->user()->id);
        abort_unless($member, 403);

        return $member;
    }

    private function activeMemberForUser(Club $club, int $userId)
    {
        $member = $club->users()->where('users.id', $userId)->first();
        if ($member && ClubActiveMembership::allows($club, $userId)) {
            if (! ClubActiveMembership::directMemberIsActive($club, $member)) {
                $member->pivot->membership_status = 'active';
            }

            return $member;
        }

        $external = ClubActiveMembership::externalMember($club, $userId);
        if ($external) {
            $member = $external->linkedUser()->first();
            if (! $member) {
                return null;
            }

            return $this->memberWithVirtualPivot(
                $member,
                $club,
                $external->role ?: 'member',
                $external->member_number,
            );
        }

        if (! ClubActiveMembership::allows($club, $userId)) {
            return null;
        }

        $member = User::query()->find($userId);

        return $member
            ? $this->memberWithVirtualPivot($member, $club, 'member')
            : null;
    }

    private function memberWithVirtualPivot(User $member, Club $club, string $role, ?string $memberNumber = null): User
    {
        $member->setRelation('pivot', new ClubUser([
            'club_id' => $club->id,
            'user_id' => $member->id,
            'role' => $role,
            'roles' => [$role],
            'membership_status' => 'active',
            'member_number' => $memberNumber,
        ]));

        return $member;
    }

    private function rotateToken(Club $club, int $userId, bool $revokePrevious = false): ClubMemberCardToken
    {
        return DB::transaction(function () use ($club, $userId, $revokePrevious): ClubMemberCardToken {
            // Keep overlapping scans during automatic refresh. An explicit replacement
            // also invalidates tokens still inside the previous refresh window.
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail([
                'id', 'birth_date', 'guardian_consent_at', 'guardian_consent_rejected_at', 'guardian_consent_revoked_at',
            ]);
            abort_unless(MinorSafety::hasResolvedGuardianConsent($user), 403, __('guardian.validation.consent_required'));
            ClubMemberCardToken::query()
                ->where('club_id', $club->id)
                ->where('user_id', $userId)
                ->where(function ($query) use ($revokePrevious) {
                    $query->whereNull('revoked_at');
                    if ($revokePrevious) {
                        $query->orWhere('revoked_at', '>', now());
                    }
                })
                ->update(['revoked_at' => $revokePrevious ? now() : now()->addSeconds(self::ROTATION_GRACE_SECONDS)]);

            return ClubMemberCardToken::query()->create([
                'club_id' => $club->id,
                'user_id' => $userId,
                'token_hash' => hash('sha256', $plain = bin2hex(random_bytes(32))),
                'expires_at' => now()->addMinutes(self::TOKEN_TTL_MINUTES),
            ])->setAttribute('plain_token', $plain);
        });
    }

    private function cardPayload(Club $club, $member, ClubMemberCardToken $token): array
    {
        $plainToken = (string) $token->getAttribute('plain_token');
        $qrSvg = (new Writer(new ImageRenderer(
            new RendererStyle(256, 4),
            new SvgImageBackEnd,
        )))->writeString($plainToken);

        return [
            'club' => [
                'id' => $club->id,
                'name' => $club->name,
                'logo_url' => UploadStorage::url($club->logo),
            ],
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'member_number' => $member->pivot?->member_number,
                'role' => ClubRoles::primary(ClubRoles::normalize($member->pivot?->role, $member->pivot?->roles ?? [])),
                'membership_status' => $member->pivot?->membership_status ?: 'active',
            ],
            'design' => $this->normalizeDesign($member->pivot?->member_card_design),
            'can_customize' => (bool) $member->pivot?->exists,
            'token' => [
                'value' => $plainToken,
                'expires_at' => $token->expires_at->toIso8601String(),
                'expires_in_seconds' => max(0, now()->diffInSeconds($token->expires_at, false)),
                'qr_svg_data_uri' => 'data:image/svg+xml;base64,'.base64_encode($qrSvg),
            ],
            'visible_claims' => ['name', 'club', 'member_number', 'role', 'membership_status', 'expires_at'],
            'hidden_claims' => ['email', 'address', 'payment_status', 'guardian_contact', 'medical_notes'],
        ];
    }

    private function normalizeDesign(mixed $design): array
    {
        $design = is_array($design) ? $design : [];

        return [
            'accent_color' => $this->hexColor($design['accent_color'] ?? null, '#60A5FA'),
            'background_color' => $this->hexColor($design['background_color'] ?? null, '#17253A'),
            'text_color' => $this->hexColor($design['text_color'] ?? null, '#FFFFFF'),
            'style' => in_array($design['style'] ?? null, ['classic', 'sport', 'minimal'], true)
                ? $design['style']
                : 'classic',
            'show_profile_photo' => array_key_exists('show_profile_photo', $design)
                ? (bool) $design['show_profile_photo']
                : true,
            'show_member_number' => array_key_exists('show_member_number', $design)
                ? (bool) $design['show_member_number']
                : true,
        ];
    }

    private function hexColor(mixed $value, string $fallback): string
    {
        $value = is_string($value) ? strtoupper($value) : '';

        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : $fallback;
    }
}
