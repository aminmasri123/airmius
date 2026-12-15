<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\PublicGuestConfirmation;
use App\Models\Activity;
use App\Models\Club;
use App\Models\ClubMembershipRequest;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\User;
use App\Services\ClubMembershipLifecycleService;
use App\Services\Learning\LearningEnrollmentService;
use App\Support\TransactionalMail;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicSelfServiceController extends Controller
{
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const FILE_RULES = ['nullable', 'array', 'max:3'];
    private const FILE_ITEM_RULES = ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'];

    public function storeMembershipApplication(
        Request $request,
        Club $club,
        ClubMembershipLifecycleService $memberships,
    ): JsonResponse {
        $this->ensureHuman($request);
        abort_unless($club->is_listed && $club->verification_status === 'verified' && $club->membership_requests_enabled, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'club_membership_type_id' => ['nullable', Rule::exists('club_membership_types', 'id')
                ->where('club_id', $club->id)->where('is_active', true)->where('is_public', true)],
            'message' => ['nullable', 'string', 'max:2000'],
            'application_data' => ['nullable', 'array', 'max:30'],
            'accepted_documents' => ['nullable', 'array'],
            'accepted_documents.*' => ['boolean'],
            'preferred_payment_method' => ['nullable', 'string', 'max:100'],
            'requested_billing_interval' => ['nullable', 'string', 'max:100'],
            'consent_version' => ['nullable', 'string', 'max:80'],
            'consent_signature' => ['nullable', 'string', 'max:255'],
            'attachments' => self::FILE_RULES,
            'attachments.*' => self::FILE_ITEM_RULES,
        ]);

        if ($challenge = $this->confirmAddress($request, $data['email'], 'club:'.$club->id)) {
            return $challenge;
        }

        return DB::transaction(function () use ($request, $data, $club, $memberships): JsonResponse {
            $club = Club::query()->verified()->where('is_listed', true)->where('membership_requests_enabled', true)
                ->lockForUpdate()->findOrFail($club->id);
            $user = $this->publicUser($data['email'], $data['name'], $data['phone'] ?? null);
            $payload = [
                ...$data,
                'type' => 'membership',
                'application_data' => [
                    ...($data['application_data'] ?? []),
                    'public_form' => true,
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'attachment_count' => count($request->file('attachments', [])),
                ],
            ];

            $membershipRequest = $memberships->submitMembership($club, $user, $payload, $request->ip(), $request->userAgent());
            $token = $this->ensureToken($membershipRequest);

            Activity::query()->create([
                'user_id' => $user->id,
                'club_id' => $club->id,
                'type' => 'public.membership_application.submitted',
                'subject_type' => ClubMembershipRequest::class,
                'subject_id' => $membershipRequest->id,
                'data' => [
                    'source' => 'public_self_service',
                    'attachment_count' => count($request->file('attachments', [])),
                    'has_message' => filled($data['message'] ?? null),
                ],
            ]);

            return $this->privateResponse([
                'id' => $membershipRequest->id,
                'status' => $membershipRequest->status,
                'status_token' => $token,
                'status_url' => route('api.v1.public.membership-applications.status', ['token' => $token]),
            ], 201);
        });
    }

    public function membershipApplicationStatus(Request $request, string $token): JsonResponse|Response
    {
        $membershipRequest = ClubMembershipRequest::query()
            ->where('public_status_token', $token)
            ->where('type', 'membership')
            ->first();

        return $this->statusResponse($request, 'club', $membershipRequest ? [
            'id' => $membershipRequest->id,
            'club_id' => $membershipRequest->club_id,
            'status' => $membershipRequest->status,
        ] : null);
    }

    public function storeCourseBooking(
        Request $request,
        LearningCourse $course,
        LearningEnrollmentService $enrollments,
    ): JsonResponse {
        $this->ensureHuman($request);
        abort_unless(LearningCourse::query()->publishedPublic()->whereKey($course->id)->exists(), 404);
        abort_unless($course->is_free, 403, __('learning.errors.paid_course'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachments' => self::FILE_RULES,
            'attachments.*' => self::FILE_ITEM_RULES,
        ]);

        if ($challenge = $this->confirmAddress($request, $data['email'], 'course:'.$course->id)) {
            return $challenge;
        }

        return DB::transaction(function () use ($request, $data, $course, $enrollments): JsonResponse {
            $course = LearningCourse::query()->publishedPublic()->lockForUpdate()->findOrFail($course->id);
            abort_unless($course->is_free, 403, __('learning.errors.paid_course'));
            $user = $this->publicUser($data['email'], $data['name'], $data['phone'] ?? null);
            abort_if((int) $course->user_id === (int) $user->id, 422, __('learning.errors.tutor_self_enroll'));

            $result = $enrollments->activate($user, $course, 'public_self_service', true);
            $enrollment = $result['enrollment'];
            $token = $this->ensureToken($enrollment);

            Activity::query()->create([
                'user_id' => $user->id,
                'club_id' => $course->club_id,
                'type' => 'public.learning_booking.submitted',
                'subject_type' => LearningEnrollment::class,
                'subject_id' => $enrollment->id,
                'data' => [
                    'source' => 'public_self_service',
                    'course_id' => $course->id,
                    'attachment_count' => count($request->file('attachments', [])),
                    'has_notes' => filled($data['notes'] ?? null),
                ],
            ]);

            return $this->privateResponse([
                'id' => $enrollment->id,
                'status' => $enrollment->status,
                'activated' => $result['activated'],
                'status_token' => $token,
                'status_url' => route('api.v1.public.learning.bookings.status', ['token' => $token]),
            ], 201);
        });
    }

    public function courseBookingStatus(Request $request, string $token): JsonResponse|Response
    {
        $enrollment = LearningEnrollment::query()
            ->where('public_status_token', $token)
            ->first();

        return $this->statusResponse($request, 'course', $enrollment ? [
            'id' => $enrollment->id,
            'status' => $enrollment->status,
        ] : null);
    }

    private function statusResponse(Request $request, string $kind, ?array $data): JsonResponse|Response
    {
        if ($request->query('view') === 'html' && ! $request->wantsJson()) {
            $locale = $request->query('locale');

            return response()->view('public-guest-status', [
                'kind' => $kind,
                'status' => $data['status'] ?? null,
                'locale' => in_array($locale, ['de', 'en', 'fr', 'ar'], true) ? $locale : app()->getLocale(),
            ], $data ? 200 : 404, self::PRIVATE_HEADERS);
        }
        abort_if(! $data, 404);

        return $this->privateResponse($data);
    }

    private function privateResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, self::PRIVATE_HEADERS);
    }

    private function ensureHuman(Request $request): void
    {
        if (filled($request->input('website'))) {
            throw ValidationException::withMessages(['website' => __('validation.prohibited')]);
        }
    }

    // Guest submissions run before registration. A code proves control of
    // this address for this target only. It never authenticates the visitor.
    private function confirmAddress(Request $request, string $email, string $target): ?JsonResponse
    {
        $email = Str::lower(trim($email));
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'E-Mail'])]);
        }
        $input = $request->validate([
            'challenge' => ['nullable', 'required_with:confirmation_code', 'string', 'max:2048'],
            'confirmation_code' => ['nullable', 'required_with:challenge', 'digits:8'],
        ]);
        $recipient = hash('sha256', $email);
        $binding = hash('sha256', 'public-guest:'.$target.':'.$recipient);
        if (blank($input['challenge'] ?? null)) {
            $limit = 'public-guest:send:'.$recipient;
            abort_if(RateLimiter::tooManyAttempts($limit, 3), 429);
            RateLimiter::hit($limit, 600);
            $transport = app(TransactionalMail::class)->transportFor('system');
            $driver = config('mail.mailers.'.$transport['mailer'].'.transport');
            abort_if(in_array($driver, ['log', 'failover', 'roundrobin'], true), 503);
            $code = (string) random_int(10000000, 99999999);
            $mail = new PublicGuestConfirmation($code);
            if ($transport['address']) {
                $mail->from($transport['address'], $transport['name']);
            }
            Mail::mailer($transport['mailer'])->to($email)->send($mail);

            return $this->privateResponse([
                'challenge' => Crypt::encryptString(implode('|', [$binding, now()->addMinutes(10)->timestamp, hash('sha256', $code)])),
            ], 202);
        }

        $limit = 'public-guest:verify:'.$binding;
        abort_if(RateLimiter::tooManyAttempts($limit, 5), 429);
        try {
            $proof = explode('|', Crypt::decryptString($input['challenge']));
        } catch (DecryptException) {
            $proof = [];
        }
        if (count($proof) !== 3 || ! hash_equals($binding, $proof[0]) || (int) $proof[1] <= now()->timestamp
            || ! hash_equals($proof[2], hash('sha256', (string) $input['confirmation_code']))) {
            RateLimiter::hit($limit, 600);
            throw ValidationException::withMessages(['confirmation_code' => match (app()->getLocale()) {
                'de' => 'Der Code ist ungültig oder abgelaufen.',
                'fr' => 'Le code est incorrect ou expiré.',
                'ar' => 'الرمز غير صحيح أو منتهي الصلاحية.',
                default => 'The code is invalid or has expired.',
            }]);
        }

        return null;
    }

    private function publicUser(string $email, string $name, ?string $phone): User
    {
        $email = Str::lower(trim($email));
        // A public form cannot establish ownership of an existing account.
        $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->exists();
        $user = $existing ? null : User::query()->createOrFirst(
            ['email' => $email],
            ['name' => $name, 'phone' => $phone, 'password' => Hash::make(Str::random(40))],
        );
        if (! $user?->wasRecentlyCreated) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'E-Mail'])]);
        }

        return $user;
    }

    private function ensureToken(ClubMembershipRequest|LearningEnrollment $model): string
    {
        if (blank($model->public_status_token)) {
            $model->forceFill(['public_status_token' => Str::random(48)])->save();
        }

        return $model->public_status_token;
    }
}
