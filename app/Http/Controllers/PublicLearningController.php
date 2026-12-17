<?php

namespace App\Http\Controllers;

use App\Models\LearningAssignment;
use App\Models\LearningCertificate;
use App\Models\LearningCourse;
use App\Models\LearningCourseReview;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Models\LearningLessonComment;
use App\Models\LearningLessonNote;
use App\Models\LearningLessonProgress;
use App\Models\LearningQuiz;
use App\Models\LearningQuizAttempt;
use App\Models\LearningSecurityEvent;
use App\Models\UserBadge;
use App\Services\AirmiusPdfDocument;
use App\Services\Learning\AssessmentSchema;
use App\Services\Learning\AssignmentAssessmentService;
use App\Services\Learning\CertificateLogo;
use App\Services\Learning\CertificateVerificationService;
use App\Services\Learning\LearningContinuation;
use App\Services\Learning\LearningEnrollmentService;
use App\Services\Learning\LearningParticipationService;
use App\Services\Learning\LearningProgressService;
use App\Services\LearningCourseTranslationService;
use App\Support\AppNotification;
use App\Support\MinorSafety;
use App\Support\ProtectedDocumentDownload;
use App\Support\SupportedLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class PublicLearningController extends Controller
{
    private const CERTIFICATE_NOT_FOUND = 'Certificate not found.';

    public function __construct(
        private readonly LearningEnrollmentService $learningEnrollment,
        private readonly LearningProgressService $learningProgress,
        private readonly LearningCourseTranslationService $courseTranslations,
    ) {}

    /**
     * Public learning catalogue for native clients. The response deliberately
     * contains only published course-card data; enrollment and lesson actions
     * remain protected by the existing authenticated routes.
     */
    public function indexJson(Request $request): JsonResponse
    {
        $locale = $this->courseTranslations->requestedLocale();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'level' => ['nullable', 'string', 'max:80'],
            'price' => ['nullable', Rule::in(['free', 'paid'])],
            'language' => ['nullable', Rule::in(['de', 'en', 'fr', 'ar'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $courses = LearningCourse::query()
            ->with(['tutor:id,name'])
            ->withCount(['sections', 'lessons'])
            ->withCount(['reviews as reviews_count' => fn ($query) => $query->where('status', 'published')])
            ->withAvg(['reviews as average_rating' => fn ($query) => $query->where('status', 'published')], 'rating')
            ->publishedPublic()
            ->preferredForLocale($filters['language'] ?? $locale)
            ->when($filters['language'] ?? null, fn ($query, $value) => $query->where('language', $value))
            ->when($filters['q'] ?? null, function ($query, string $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('subtitle', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('sport_type', 'like', "%{$search}%")
                        ->orWhereHas('tutor', fn ($tutor) => $tutor->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['level'] ?? null, fn ($query, string $level) => $query->where('level', $level))
            ->when(($filters['price'] ?? null) === 'free', fn ($query) => $query->where('is_free', true))
            ->when(($filters['price'] ?? null) === 'paid', fn ($query) => $query->where('is_free', false))
            ->orderByDesc('featured_at')
            ->latest('published_at')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 24, ['*'], 'page', $filters['page'] ?? 1);

        $data = collect($courses->items())->map(function (LearningCourse $course): array {
            $course = $this->courseTranslations->decorate($course);

            return [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'subtitle' => $course->subtitle,
                'description' => $course->description,
                'category' => $course->category,
                'sport_type' => $course->sport_type,
                'level' => $course->level,
                'language' => $course->language,
                'content_direction' => $course->content_direction,
                'is_locale_fallback' => (bool) $course->is_locale_fallback,
                'cover_image' => $course->cover_image,
                'is_free' => (bool) $course->is_free,
                'price_cents' => $course->price_cents,
                'currency' => $course->currency,
                'average_rating' => $course->average_rating ? round((float) $course->average_rating, 1) : null,
                'reviews_count' => (int) ($course->reviews_count ?? 0),
                'estimated_minutes' => $course->estimated_minutes,
                'sections_count' => (int) ($course->sections_count ?? 0),
                'lessons_count' => (int) ($course->lessons_count ?? 0),
                'tutor' => $course->tutor ? [
                    'id' => $course->tutor->id,
                    'name' => $course->tutor->name,
                ] : null,
                'show_url' => $this->courseTranslations->canonicalUrl($course),
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'facets' => [
                'categories' => LearningCourse::query()
                    ->publishedPublic()
                    ->preferredForLocale($locale)
                    ->distinct()
                    ->pluck('category')
                    ->filter()
                    ->values(),
                'levels' => LearningCourse::query()
                    ->publishedPublic()
                    ->preferredForLocale($locale)
                    ->distinct()
                    ->pluck('level')
                    ->filter()
                    ->values(),
            ],
            'meta' => [
                'current_page' => $courses->currentPage(),
                'last_page' => $courses->lastPage(),
                'per_page' => $courses->perPage(),
                'total' => $courses->total(),
            ],
        ]);
    }

    public function index(Request $request)
    {
        $locale = $this->courseTranslations->requestedLocale();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'level' => ['nullable', 'string', 'max:80'],
            'price' => ['nullable', Rule::in(['free', 'paid'])],
            'language' => ['nullable', Rule::in(['de', 'en', 'fr', 'ar'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $courses = fn () => LearningCourse::query()
            ->with(['tutor:id,name,profile_photo_path', 'marketplaceProducts' => fn ($query) => $query->where('status', 'published')->latest('id')])
            ->withCount(['sections', 'lessons', 'enrollments'])
            ->withCount(['reviews as reviews_count' => fn ($query) => $query->where('status', 'published')])
            ->withAvg(['reviews as average_rating' => fn ($query) => $query->where('status', 'published')], 'rating')
            ->publishedPublic()
            ->preferredForLocale($filters['language'] ?? $locale)
            ->when($filters['language'] ?? null, fn ($query, $value) => $query->where('language', $value))
            ->when($filters['q'] ?? null, function ($query, string $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('subtitle', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('sport_type', 'like', "%{$search}%")
                        ->orWhereHas('tutor', fn ($tutor) => $tutor->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['level'] ?? null, fn ($query, string $level) => $query->where('level', $level))
            ->when(($filters['price'] ?? null) === 'free', fn ($query) => $query->where('is_free', true))
            ->when(($filters['price'] ?? null) === 'paid', fn ($query) => $query->where('is_free', false))
            ->orderByDesc('featured_at')
            ->latest('published_at')
            ->latest('id')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (LearningCourse $course) => $this->courseCard(
                $this->courseTranslations->decorate($course, $locale),
            ));

        return Inertia::render('Guest/E-Learning', [
            'creatorLabel' => __('creator.title'),
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'learningProducts' => [],
            'learningCourses' => $courses,
            'filters' => $filters,
            'facets' => fn () => [
                'categories' => LearningCourse::query()->publishedPublic()->preferredForLocale($locale)->distinct()->pluck('category')->filter()->values(),
                'levels' => LearningCourse::query()->publishedPublic()->preferredForLocale($locale)->distinct()->pluck('level')->filter()->values(),
            ],
        ]);
    }

    public function show(Request $request, LearningCourse $course)
    {
        abort_unless(
            $course->status === 'published'
                && $course->is_public
                && (! $course->published_at || $course->published_at->lte(now())),
            404,
        );

        $enrollment = $request->user()
            ? LearningEnrollment::query()
                ->with('certificate')
                ->where('learning_course_id', $course->id)
                ->where('user_id', $request->user()->id)
                ->where('status', 'active')
                ->first()
            : null;
        $isTutor = $request->user() && (int) $request->user()->id === (int) $course->user_id;
        $localizedVariant = $this->courseTranslations->publishedVariantForLocale(
            $course,
            $this->courseTranslations->requestedLocale(),
        );

        if ($localizedVariant && ! $enrollment && ! $isTutor) {
            return redirect()->to($this->courseTranslations->canonicalUrl($localizedVariant), 301);
        }

        $course->load([
            'tutor:id,name,profile_photo_path',
            ...($isTutor || $enrollment ? [
                ...LearningLesson::readerNotes($request->user()),
                'sections.lessons.comments.user:id,name,profile_photo_path',
                'sections.lessons.comments.replies.user:id,name,profile_photo_path',
            ] : []),
            'sections.lessons.assignments.submissions' => fn ($query) => $request->user()
                ? $query->where('user_id', $request->user()->id)
                : $query->whereRaw('1 = 0'),
            'quizzes.questions',
            'quizzes.lesson',
            'marketplaceProducts' => fn ($query) => $query->where('status', 'published')->latest('id'),
            'reviews' => fn ($query) => $query->with('user:id,name,profile_photo_path')->where('status', 'published')->latest()->limit(8),
            'assignments.submissions' => fn ($query) => $request->user()
                ? $query->where('user_id', $request->user()->id)
                : $query->whereRaw('1 = 0'),
            'translationVariants:id,user_id,title,language,status,is_public,published_at,translation_group',
        ]);
        $course->loadCount(['sections', 'lessons', 'enrollments']);
        $course->loadCount(['reviews as reviews_count' => fn ($query) => $query->where('status', 'published')]);
        $course->loadAvg(['reviews as average_rating' => fn ($query) => $query->where('status', 'published')], 'rating');
        $canUseLearningRoom = $this->canUseLearningRoom($request, $course, $enrollment);
        $lessonProgress = $enrollment
            ? LearningLessonProgress::query()
                ->where('learning_enrollment_id', $enrollment->id)
                ->get()
                ->keyBy('learning_lesson_id')
            : collect();
        $completedLessonIds = $lessonProgress
            ->where('completed', true)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();
        $quizAttempts = $enrollment
            ? LearningQuizAttempt::query()
                ->where('learning_enrollment_id', $enrollment->id)
                ->latest('id')
                ->get()
                ->unique('learning_quiz_id')
                ->keyBy('learning_quiz_id')
            : collect();
        $myReview = $request->user()
            ? LearningCourseReview::query()
                ->where('learning_course_id', $course->id)
                ->where('user_id', $request->user()->id)
                ->first()
            : null;
        $course = $this->courseTranslations->decorate($course);

        $leftEnrollment = $request->user() ? LearningEnrollment::where('user_id', $request->user()->id)->where('learning_course_id', $course->id)->where('status', 'left')->first() : null;

        return Inertia::render('Guest/LearningCourseShow', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'course' => $this->courseDetail($course, $canUseLearningRoom, $completedLessonIds, $quizAttempts, $lessonProgress, $enrollment, $isTutor),
            'enrollment' => $enrollment ? $this->enrollmentResource($enrollment) : null,
            'canUseLearningRoom' => $canUseLearningRoom,
            'leftEnrollmentId' => $leftEnrollment?->id,
            'accessRevoked' => $request->user() && LearningEnrollment::where('user_id', $request->user()->id)->where('learning_course_id', $course->id)->whereIn('status', LearningEnrollment::BLOCKED_STATUSES)->exists(),
            'myReview' => $myReview,
            'translations' => $this->courseTranslations->variants($course, true)->all(),
            'seo' => [
                'canonical' => $this->courseTranslations->canonicalUrl($course),
                'canonical_locale' => $course->language,
                'alternates' => $this->courseTranslations->alternates($course),
            ],
        ]);
    }

    public function updateParticipation(Request $request, LearningEnrollment $enrollment)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['leave', 'hide', 'show', 'resume'])]]);
        $result = app(LearningParticipationService::class)->update($request->user(), $enrollment, $data['action']);

        return $request->expectsJson() ? response()->json(['data' => $result->only(['id', 'status', 'hidden_at', 'left_at'])]) : back();
    }

    public function enroll(Request $request, LearningCourse $course)
    {
        abort_unless($course->status === 'published' && $course->is_public && (! $course->published_at || $course->published_at->lte(now())), 404);
        abort_if(! $course->is_free, 403, __('learning.errors.paid_course'));
        abort_if((int) $course->user_id === (int) $request->user()->id, 422, __('learning.errors.tutor_self_enroll'));

        $result = $this->learningEnrollment->activate($request->user(), $course, 'self');

        if ($result['activated']) {
            $this->sendLearningMail($course->tutor, 'Neue Einschreibung: '.$course->title, [
                'Hallo '.$course->tutor?->name.',',
                $request->user()->name.' hat sich in deinen Kurs "'.$course->title.'" eingeschrieben.',
                'Studio: '.route('auth.learning.studio.index', ['course' => $course->id]),
            ]);
        }

        return back()->with('success', __('learning.responses.enrolled'));
    }

    public function completeLesson(Request $request, LearningCourse $course, LearningLesson $lesson)
    {
        $this->authorizeParticipant($request, $course, $lesson);

        $enrollment = LearningEnrollment::query()
            ->where('learning_course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_unless($enrollment, 403);

        $badgeIdsBefore = UserBadge::query()
            ->where('user_id', $request->user()->id)
            ->pluck('id');
        $this->learningProgress->completeLesson($course, $enrollment, $lesson);

        if ($request->expectsJson()) {
            $enrollment = $enrollment->fresh()->load('certificate');
            $newBadges = UserBadge::query()
                ->where('user_id', $request->user()->id)
                ->whereNotIn('id', $badgeIdsBefore)
                ->with('badge:id,key,name,description,icon,actor_type,trigger,threshold')
                ->latest('id')
                ->get();

            return response()->json([
                'data' => [
                    ...$this->enrollmentResource($enrollment),
                    'lesson_id' => $lesson->id,
                    'completion_requirements' => $this->learningProgress->requirements($course, $enrollment),
                    'new_badges' => $newBadges->map(fn (UserBadge $award) => [
                        'id' => $award->id,
                        'reason' => $award->reason,
                        'awarded_at' => optional($award->created_at)->toIso8601String(),
                        'badge' => $award->badge ? [
                            'id' => $award->badge->id,
                            'key' => $award->badge->key,
                            'name' => $award->badge->name,
                            'description' => $award->badge->description,
                            'icon' => $award->badge->icon,
                        ] : null,
                    ])->values(),
                ],
                'message' => __('learning.responses.lesson_completed'),
            ]);
        }

        return back()->with('success', __('learning.responses.lesson_completed'));
    }

    public function trackLessonProgress(Request $request, LearningCourse $course, LearningLesson $lesson)
    {
        $this->authorizeParticipant($request, $course, $lesson);

        $enrollment = LearningEnrollment::query()
            ->where('learning_course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_unless($enrollment, 403);

        $data = $request->validate([
            'watch_seconds' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $progress = $this->learningProgress->trackLesson(
            $course,
            $enrollment,
            $lesson,
            $data['watch_seconds'],
        );

        return response()->json([
            'completed' => (bool) $progress->completed,
            'watch_seconds' => (int) $progress->watch_seconds,
            'watch_percent' => $this->watchPercent($lesson, $progress),
            'progress_percent' => (int) $enrollment->fresh()->progress_percent,
        ]);
    }

    public function courseVideo(Request $request, LearningCourse $course, string $name)
    {
        $user = $request->user('sanctum');
        abort_if($user && ! MinorSafety::hasResolvedGuardianConsent($user), 403);
        if (! $user || (int) $course->user_id !== (int) $user->id) {
            abort_unless(LearningCourse::publishedPublic()->whereKey($course->id)->exists(), 404);
            $enrollment = $user ? LearningEnrollment::query()
                ->where('learning_course_id', $course->id)->where('user_id', $user->id)
                ->where('status', 'active')->first() : null;
            $lessons = $course->lessons()->where('video_url', route('api.v1.learning.courses.video', [$course, $name]))->get();
            abort_unless($lessons->contains(fn (LearningLesson $lesson) =>
                ($lesson->is_preview || $enrollment) && ! $this->learningProgress->dripLocked($lesson, $enrollment)
            ), 403);
        }

        $path = 'learning/courses/'.$course->id.'/lesson_video/'.$name;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function streamLessonVideo(Request $request, LearningCourse $course, LearningLesson $lesson)
    {
        abort_unless($lesson->learning_course_id === $course->id, 404);

        if (! $request->hasValidSignature()) {
            $this->logLearningSecurityEvent($request, $course, $lesson, 'video_signature_invalid', 'warning');
            abort(403, 'Dieser Video-Link ist abgelaufen. Bitte lade die Kursseite neu.');
        }

        $enrollment = null;

        if ((int) $course->user_id !== (int) $request->user()?->id) {
            $enrollment = LearningEnrollment::query()
                ->where('learning_course_id', $course->id)
                ->where('user_id', $request->user()?->id)
                ->where('status', 'active')
                ->first();

            if (! $enrollment) {
                $this->logLearningSecurityEvent($request, $course, $lesson, 'video_access_denied', 'warning');
                abort(403);
            }

            if ($this->learningProgress->dripLocked($lesson, $enrollment)) {
                $this->logLearningSecurityEvent($request, $course, $lesson, 'video_drip_locked', 'warning');
                abort(403, 'Diese Lektion wird später freigeschaltet.');
            }
        }

        $path = $this->publicStoragePathFromUrl($lesson->video_url);

        if (! $path || ! Storage::disk('public')->exists($path)) {
            $this->logLearningSecurityEvent($request, $course, $lesson, 'video_file_missing', 'critical', [
                'video_url' => $lesson->video_url,
                'storage_path' => $path,
            ]);
            abort(404);
        }

        return Storage::disk('public')->response($path, basename($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function submitAssignment(Request $request, LearningCourse $course, LearningAssignment $assignment)
    {
        abort_unless($assignment->learning_course_id === $course->id, 404);
        abort_unless($request->user(), 403);

        $enrollment = LearningEnrollment::query()
            ->where('learning_course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_unless($enrollment, 403);

        if ($assignment->learning_lesson_id) {
            $lesson = LearningLesson::query()->whereKey($assignment->learning_lesson_id)->firstOrFail();
            abort_unless($lesson->learning_course_id === $course->id, 404);
            abort_if($this->learningProgress->dripLocked($lesson, $enrollment), 403, __('learning.errors.assignment_locked'));
        }

        $submission = app(AssignmentAssessmentService::class)->submit($request, $course, $assignment, $enrollment);

        return back()->with('success', __('learning.responses.assignment_submitted'));
    }

    public function submitQuiz(Request $request, LearningCourse $course, LearningQuiz $quiz)
    {
        abort_unless($quiz->learning_course_id === $course->id, 404);
        abort_unless($request->user(), 403);

        $enrollment = LearningEnrollment::query()
            ->where('learning_course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_unless($enrollment, 403);

        if ($quiz->learning_lesson_id) {
            $lesson = LearningLesson::query()->whereKey($quiz->learning_lesson_id)->firstOrFail();
            abort_unless($lesson->learning_course_id === $course->id, 404);
            abort_if($this->learningProgress->dripLocked($lesson, $enrollment), 403, __('learning.errors.quiz_locked'));
        }

        $data = $request->validate([
            'answers' => ['required', 'array'],
            'quiz_revision' => ['nullable', 'integer', 'min:1'],
        ]);

        $attempt = $this->learningProgress->submitQuiz(
            $course,
            $enrollment,
            $quiz,
            $request->user(),
            $data['answers'],
            $data['quiz_revision'] ?? null,
        );

        return back()->with(
            'success',
            $attempt->review_status === 'pending' ? __('learning_assessment.pending_review') : ($attempt->passed ? __('learning.responses.quiz_passed') : __('learning.responses.quiz_failed')),
        );
    }

    public function storeReview(Request $request, LearningCourse $course)
    {
        abort_unless($course->status === 'published' && $course->is_public && (! $course->published_at || $course->published_at->lte(now())), 404);
        abort_unless($request->user(), 403);
        abort_unless(
            LearningEnrollment::query()->where('learning_course_id', $course->id)->where('user_id', $request->user()->id)->where('status', 'active')->exists(),
            403
        );

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:1500'],
        ]);

        $review = LearningCourseReview::query()->updateOrCreate([
            'learning_course_id' => $course->id,
            'user_id' => $request->user()->id,
        ], [
            'rating' => $data['rating'],
            'body' => $data['body'] ?? null,
            'status' => 'published',
        ]);

        if ((int) $course->user_id !== (int) $request->user()->id) {
            AppNotification::sendLocalized(
                $course->user_id,
                'learning.review.created',
                'learning.notifications.review_created_title',
                'learning.notifications.review_created_body',
                [
                    'student' => $request->user()->name,
                    'course' => $course->title,
                    'rating' => (int) $data['rating'],
                ],
                ['course_id' => $course->id, 'review_id' => $review->id],
                ['dedupe_key' => sprintf(
                    'learning-review:%d:%s',
                    $review->id,
                    $review->updated_at?->format('Uu') ?: 'created',
                )],
            );
            $this->sendLearningMail($course->tutor, 'Neue Kursbewertung: '.$course->title, [
                'Hallo '.$course->tutor?->name.',',
                $request->user()->name.' hat deinen Kurs "'.$course->title.'" mit '.(int) $data['rating'].' von 5 bewertet.',
                'Studio: '.route('auth.learning.studio.index', ['course' => $course->id]),
            ]);
        }

        return back()->with('success', __('learning.responses.review_saved'));
    }

    public function storeNote(Request $request, LearningCourse $course, LearningLesson $lesson)
    {
        $this->authorizeParticipant($request, $course, $lesson);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $note = LearningLessonNote::query()->create([
            'learning_lesson_id' => $lesson->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        if ((int) $course->user_id !== (int) $request->user()->id) {
            AppNotification::sendLocalized(
                $course->user_id,
                'learning.note.created',
                'learning.notifications.note_created_title',
                'learning.notifications.note_created_body',
                [
                    'student' => $request->user()->name,
                    'lesson' => $lesson->title,
                    'course' => $course->title,
                ],
                [
                    'course_id' => $course->id,
                    'lesson_id' => $lesson->id,
                    'note_id' => $note->id,
                    'url' => route('auth.learning.studio.index', ['course' => $course->id]),
                ],
                ['dedupe_key' => 'learning-note:'.$note->id.':created'],
            );
        }

        return back()->with('success', __('learning.responses.note_saved'));
    }

    public function storeComment(Request $request, LearningCourse $course, LearningLesson $lesson)
    {
        $this->authorizeParticipant($request, $course, $lesson);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
        ]);

        $comment = LearningLessonComment::query()->create([
            'learning_lesson_id' => $lesson->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'visibility' => 'course',
        ]);

        if ((int) $course->user_id !== (int) $request->user()->id) {
            AppNotification::sendLocalized(
                $course->user_id,
                'learning.question.created',
                'learning.notifications.question_created_title',
                'learning.notifications.question_created_body',
                ['student' => $request->user()->name, 'course' => $course->title],
                [
                    'course_id' => $course->id,
                    'lesson_id' => $lesson->id,
                    'comment_id' => $comment->id,
                    'url' => route('auth.learning.studio.index', ['course' => $course->id]),
                ],
                ['dedupe_key' => 'learning-question:'.$comment->id.':created'],
            );
            $this->sendLearningMail($course->tutor, 'Neue Kursfrage: '.$course->title, [
                'Hallo '.$course->tutor?->name.',',
                $request->user()->name.' hat eine Frage zur Lektion "'.$lesson->title.'" gestellt.',
                '"'.$data['body'].'"',
                'Antworten: '.route('auth.learning.studio.index', ['course' => $course->id]),
            ]);
        }

        return back()->with('success', __('learning.responses.question_published'));
    }

    public function myCourses(Request $request)
    {
        $enrollments = LearningEnrollment::query()
            ->with([
                'course.tutor:id,name,profile_photo_path',
                'course.sections',
                'course.lessons',
                'course.sections.lessons',
                'lessonProgress',
                'course.marketplaceProducts' => fn ($query) => $query->where('status', 'published')->latest('id'),
                'certificate',
            ])
            ->where('user_id', $request->user()->id)
            ->latest('updated_at')
            ->get()
            ->map(fn (LearningEnrollment $enrollment) => [
                'id' => $enrollment->id,
                'status' => $enrollment->status,
                'hidden_at' => optional($enrollment->hidden_at)->toIso8601String(),
                'left_at' => optional($enrollment->left_at)->toIso8601String(),
                'progress_percent' => $enrollment->progress_percent,
                'started_at' => optional($enrollment->started_at)->toIso8601String(),
                'completed_at' => optional($enrollment->completed_at)->toIso8601String(),
                'next_lesson' => app(LearningContinuation::class)->lesson($enrollment),
                'course' => $enrollment->course ? $this->courseCard($enrollment->course) : null,
                'certificate' => $enrollment->certificate ? [
                    'code' => $enrollment->certificate->code,
                    'issued_at' => optional($enrollment->certificate->issued_at)->toIso8601String(),
                    'download_url' => route('auth.learning.certificates.show', $enrollment->certificate),
                    'verify_url' => route('guest.learning.certificates.verify', $enrollment->certificate->code),
                ] : null,
            ])
            ->filter(fn (array $enrollment) => (bool) $enrollment['course'])
            ->values();

        return Inertia::render('Auth/Dashboard/Learning/MyCourses', [
            'creatorLabel' => __('creator.title'),
            'canReviewQuality' => $request->user()->hasVerifiedEmail() && $request->user()->can('subscriptions.manage'),
            'enrollments' => $enrollments,
        ]);
    }

    public function downloadCertificate(Request $request, LearningCertificate $certificate)
    {
        if ((int) $certificate->user_id !== (int) $request->user()->id) {
            $this->logLearningSecurityEvent($request, $certificate->course, null, 'certificate_access_denied', 'warning', [
                'certificate_id' => $certificate->id,
            ]);
            abort(403);
        }

        $certificate->load(['course.tutor:id,name', 'user:id,name', 'enrollment']);
        abort_unless($certificate->enrollment?->status === 'active', 403);
        if (! app(CertificateVerificationService::class)->valid($certificate)) {
            $this->logLearningSecurityEvent($request, $certificate->course, null, 'certificate_incomplete_denied', 'warning', [
                'certificate_id' => $certificate->id,
                'enrollment_id' => $certificate->learning_enrollment_id,
            ]);
            abort(403);
        }

        $locale = SupportedLocale::normalize($certificate->course?->language) ?? SupportedLocale::DEFAULT;
        $label = fn (string $key, array $replace = []): string => __("learning.certificate.{$key}", $replace, $locale);
        $pdf = new AirmiusPdfDocument;
        $pdf->certificateHeader($label('title'), 'Airmius Lernplattform');
        $logo = $certificate->course ? app(CertificateLogo::class)->bytes($certificate->course) : null;
        if ($logo !== null) {
            $pdf->image($logo, 447, 732, 90, 50);
        }
        $pdf->text($label('participant'), 58, 589, 10, false, AirmiusPdfDocument::SLATE);
        $pdf->fitText($certificate->user?->name ?: $label('default_participant'), 58, 552, 479, 29, true);
        $pdf->fitText($label('completion_statement'), 58, 518, 479, 12, false, AirmiusPdfDocument::SLATE);
        $pdf->fillColor(...AirmiusPdfDocument::SURFACE)->rect(58, 384, 479, 110, true);
        $pdf->fillColor(111, 189, 55)->rect(58, 384, 3, 110, true);
        $pdf->text($label('course'), 76, 471, 10, false, AirmiusPdfDocument::SLATE);
        $pdf->fitText($certificate->course?->title ?: $label('default_course'), 76, 436, 443, 25, true);
        $pdf->fitText($certificate->course?->subtitle ?: ($certificate->course?->description ?: $label('default_description')), 76, 408, 443, 11, false, AirmiusPdfDocument::SLATE);
        $pdf->certificateNote($certificate->course?->certificate_footer_text ?: $label('default_footer'));
        $pdf->fitText($label('status').': '.$label('completed').'  |  '.$label('progress').': '.(string) ($certificate->enrollment?->progress_percent ?: 100).'%', 58, 299, 479, 10, true, AirmiusPdfDocument::SLATE);
        $pdf->fitText($certificate->course?->certificate_signature_name ?: ($certificate->course?->tutor?->name ?: $label('default_tutor')), 58, 225, 275, 14, true);
        $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(58, 214, 333, 214);
        $pdf->text($label('course_lead'), 58, 198, 9, false, AirmiusPdfDocument::SLATE);
        $pdf->text($certificate->issued_at->format('d.m.Y'), 375, 225, 14, true);
        $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(375, 214, 537, 214);
        $pdf->text($label('issued'), 375, 198, 9, false, AirmiusPdfDocument::SLATE);
        $pdf->fitText($label('certificate_id', ['code' => $certificate->code]), 58, 157, 350, 9, false, AirmiusPdfDocument::MUTED);
        $verifyUrl = route('guest.learning.certificates.verify', $certificate->code);
        $pdf->fitText($label('verify_online'), 58, 141, 350, 9, false, AirmiusPdfDocument::SLATE);
        $pdf->qrCode($verifyUrl, 437, 65, 100);
        $pdf->text($label('scan_to_verify'), 437, 53, 8, false, AirmiusPdfDocument::SLATE);
        ProtectedDocumentDownload::audit(
            null,
            $request->user(),
            ProtectedDocumentDownload::PURPOSE_CERTIFICATE,
            'learning_certificate',
            $certificate,
        );

        return response($pdf->certificateFooter($label('congratulations'), true)->render(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$certificate->code.'.pdf"',
        ]);
    }

    public function verifyCertificate(string $code)
    {
        $certificate = LearningCertificate::query()
            ->with(['course.tutor:id,name,profile_photo_path', 'user:id,name', 'enrollment'])
            ->where('code', Str::upper($code))
            ->first();

        if (! $certificate || ! app(CertificateVerificationService::class)->valid($certificate)) {
            return Inertia::render('Guest/LearningCertificateVerify', [
                'canLogin' => Route::has('login'), 'canRegister' => Route::has('register'), 'certificate' => null,
                'verificationError' => ['title' => __('learning.certificate.invalid_title'), 'body' => __('learning.certificate.invalid_body')],
            ])->toResponse(request())->setStatusCode(404);
        }

        return Inertia::render('Guest/LearningCertificateVerify', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'certificate' => [
                'code' => $certificate->code,
                'verified' => true,
                'completion_status' => 'passed',
                'issued_at' => optional($certificate->issued_at)->toIso8601String(),
                'student_name' => $certificate->user?->name,
                'course_title' => $certificate->course?->title,
                'course_subtitle' => $certificate->course?->subtitle,
                'course_language' => $certificate->course?->language ?: SupportedLocale::DEFAULT,
                'content_direction' => SupportedLocale::direction($certificate->course?->language),
                'course_url' => $certificate->course ? $this->courseTranslations->canonicalUrl($certificate->course) : null,
                'progress_percent' => $certificate->enrollment?->progress_percent ?: 100,
                'tutor' => $certificate->course?->tutor,
            ],
        ]);
    }

    /**
     * Return the same public certificate verification data for native clients.
     * Only completed, active certificates are exposed; private account fields
     * and download permissions remain protected by the existing routes.
     */
    public function verifyCertificateJson(string $code)
    {
        $certificate = LearningCertificate::query()
            ->with(['course.tutor:id,name', 'user:id,name', 'enrollment'])
            ->where('code', Str::upper($code))
            ->first();

        if (! $certificate || ! app(CertificateVerificationService::class)->valid($certificate)) {
            return response()->json([
                'message' => self::CERTIFICATE_NOT_FOUND,
                'message_text' => __('platform.learning.certificate_not_found'),
            ], 404);
        }

        return response()->json([
            'data' => [
                'code' => $certificate->code,
                'verified' => true,
                'completion_status' => 'passed',
                'issued_at' => optional($certificate->issued_at)->toIso8601String(),
                'student_name' => $certificate->user?->name,
                'course_title' => $certificate->course?->title,
                'course_subtitle' => $certificate->course?->subtitle,
                'course_language' => $certificate->course?->language ?: SupportedLocale::DEFAULT,
                'content_direction' => SupportedLocale::direction($certificate->course?->language),
                'progress_percent' => $certificate->enrollment?->progress_percent ?: 100,
                'tutor' => $certificate->course?->tutor,
            ],
        ]);
    }

    private function authorizeParticipant(Request $request, LearningCourse $course, LearningLesson $lesson): void
    {
        abort_unless($lesson->learning_course_id === $course->id, 404);
        abort_unless($request->user(), 403);

        if ((int) $course->user_id === (int) $request->user()->id) {
            return;
        }

        $enrollment = LearningEnrollment::query()
            ->where('learning_course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_unless($enrollment, 403);
        abort_if($this->learningProgress->dripLocked($lesson, $enrollment), 403, __('learning.errors.lesson_locked'));
    }

    private function canUseLearningRoom(Request $request, LearningCourse $course, ?LearningEnrollment $enrollment): bool
    {
        if (! $request->user()) {
            return false;
        }

        return $course->user_id === $request->user()->id || (bool) $enrollment;
    }

    private function courseCard(LearningCourse $course): array
    {
        $marketplaceProduct = $course->marketplaceProducts->first();

        return [
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'subtitle' => $course->subtitle,
            'description' => $course->description,
            'category' => $course->category,
            'sport_type' => $course->sport_type,
            'level' => $course->level,
            'language' => $course->language,
            'content_direction' => $course->content_direction
                ?? SupportedLocale::direction($course->language),
            'is_locale_fallback' => (bool) ($course->is_locale_fallback ?? false),
            'cover_image' => $course->cover_image,
            'learning_goals' => $course->learning_goals ?: [],
            'sales_points' => $course->sales_points ?: [],
            'faq_items' => $course->faq_items ?: [],
            'guarantee_text' => $course->guarantee_text,
            'quality_status' => $course->quality_status,
            'featured_at' => optional($course->featured_at)->toIso8601String(),
            'is_free' => $course->is_free,
            'price_cents' => $course->price_cents,
            'currency' => $course->currency,
            'average_rating' => $course->average_rating ? round((float) $course->average_rating, 1) : null,
            'reviews_count' => (int) ($course->reviews_count ?? 0),
            'purchase_url' => ! $course->is_free && $marketplaceProduct
                ? route('guest.marketplace.products.show', $marketplaceProduct)
                : null,
            'estimated_minutes' => $course->estimated_minutes,
            'sections_count' => $course->sections_count ?? ($course->relationLoaded('sections') ? $course->sections->count() : 0),
            'lessons_count' => $course->lessons_count ?? ($course->relationLoaded('lessons') ? $course->lessons->count() : 0),
            'enrollments_count' => $course->enrollments_count ?? 0,
            'tutor' => $course->tutor ? [
                'id' => $course->tutor->id,
                'name' => $course->tutor->name,
                'profile_photo_url' => $course->tutor->profile_photo_url,
                'profile_photo_thumb' => $course->tutor->profile_photo_thumb,
            ] : null,
            'show_url' => $this->courseTranslations->canonicalUrl($course),
        ];
    }

    private function courseDetail(LearningCourse $course, bool $canUseLearningRoom, array $completedLessonIds = [], $quizAttempts = null, $lessonProgress = null, ?LearningEnrollment $enrollment = null, bool $bypassDrip = false): array
    {
        $quizAttempts = $quizAttempts ?: collect();
        $lessonProgress = $lessonProgress ?: collect();

        return [
            ...$this->courseCard($course),
            'requirements' => $course->requirements ?: [],
            'target_groups' => $course->target_groups ?: [],
            'tags' => $course->tags ?: [],
            'assignments' => $course->assignments
                ->map(fn (LearningAssignment $assignment) => $this->assignmentResource($assignment, $canUseLearningRoom, $enrollment))
                ->values(),
            'completion_requirements' => $enrollment
                ? $this->learningProgress->requirements($course, $enrollment)
                : null,
            'sections' => $course->sections->map(fn ($section) => [
                'id' => $section->id,
                'title' => $section->title,
                'description' => $section->description,
                'position' => $section->position,
                'lessons' => $section->lessons
                    ->map(fn (LearningLesson $lesson) => $this->lessonResource($lesson, $canUseLearningRoom || $lesson->is_preview, $completedLessonIds, $canUseLearningRoom, $lessonProgress->get($lesson->id), $enrollment, $bypassDrip))
                    ->values(),
            ])->values(),
            'quizzes' => $course->quizzes
                ->map(function ($quiz) use ($canUseLearningRoom, $quizAttempts, $enrollment, $bypassDrip) {
                    $lesson = $quiz->lesson;
                    $dripLocked = $lesson && ! $bypassDrip && $this->learningProgress->dripLocked($lesson, $enrollment);

                    return [
                        'id' => $quiz->id,
                        'learning_course_id' => $quiz->learning_course_id,
                        'learning_lesson_id' => $quiz->learning_lesson_id,
                        'title' => $quiz->title,
                        'description' => $quiz->description,
                        'pass_percent' => $quiz->pass_percent,
                        'revision' => $quiz->revision,
                        'locked' => (bool) $dripLocked,
                        'available_at' => $lesson ? optional($this->learningProgress->dripAvailableAt($lesson, $enrollment))->toIso8601String() : null,
                        'attempt' => $this->quizAttemptResource($quizAttempts->get($quiz->id)),
                        'questions' => $canUseLearningRoom && ! $dripLocked
                            ? $quiz->questions->map(fn ($question) => app(AssessmentSchema::class)->publicQuestion($question->toArray()))->values()
                            : [],
                    ];
                })
                ->values(),
            'reviews' => $course->reviews
                ->map(fn (LearningCourseReview $review) => [
                    'id' => $review->id,
                    'rating' => $review->rating,
                    'body' => $review->body,
                    'created_at' => optional($review->created_at)->toIso8601String(),
                    'user' => [
                        'name' => $review->user?->name,
                        'profile_photo_path' => $review->user?->profile_photo_path,
                    ],
                ])
                ->values(),
        ];
    }

    private function lessonResource(LearningLesson $lesson, bool $includeContent, array $completedLessonIds = [], bool $includeCommunity = false, ?LearningLessonProgress $progress = null, ?LearningEnrollment $enrollment = null, bool $bypassDrip = false): array
    {
        $dripLocked = ! $bypassDrip && $this->learningProgress->dripLocked($lesson, $enrollment);
        $availableAt = $this->learningProgress->dripAvailableAt($lesson, $enrollment);
        $resource = [
            'id' => $lesson->id,
            'learning_course_id' => $lesson->learning_course_id,
            'learning_course_section_id' => $lesson->learning_course_section_id,
            'title' => $lesson->title,
            'type' => $lesson->type,
            'summary' => $lesson->summary,
            'duration_minutes' => $lesson->duration_minutes,
            'position' => $lesson->position,
            'is_preview' => $lesson->is_preview,
            'unlock_after_days' => (int) ($lesson->unlock_after_days ?: 0),
            'available_at' => optional($availableAt)->toIso8601String(),
            'drip_locked' => $dripLocked,
            'completed' => in_array((int) $lesson->id, $completedLessonIds, true),
            'watch_seconds' => (int) ($progress?->watch_seconds ?: 0),
            'watch_percent' => $this->watchPercent($lesson, $progress),
            'locked' => ! $includeContent || $dripLocked,
        ];

        if ($includeContent && ! $dripLocked) {
            $resource['content'] = $lesson->content;
            $resource['video_url'] = $lesson->video_url;
            $resource['secure_video_url'] = $this->publicStoragePathFromUrl($lesson->video_url)
                ? URL::temporarySignedRoute('auth.learning.lessons.video', now()->addMinutes(15), [$lesson->learning_course_id, $lesson->id])
                : null;
            $resource['attachments'] = $lesson->attachments ?: [];
            $resource['assignments'] = $lesson->assignments
                ->map(fn (LearningAssignment $assignment) => $this->assignmentResource($assignment, $includeCommunity, $enrollment))
                ->values();
        }

        if ($includeCommunity && ! $dripLocked) {
            $resource['notes'] = $lesson->noteItems();
            $resource['comments'] = $lesson->comments
                ->whereNull('parent_id')
                ->sortByDesc('created_at')
                ->map(fn (LearningLessonComment $comment) => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'status' => $comment->status ?: 'open',
                    'created_at' => optional($comment->created_at)->toIso8601String(),
                    'user' => [
                        'name' => $comment->user?->name,
                        'profile_photo_path' => $comment->user?->profile_photo_path,
                    ],
                    'replies' => $comment->replies
                        ->sortBy('created_at')
                        ->map(fn (LearningLessonComment $reply) => [
                            'id' => $reply->id,
                            'body' => $reply->body,
                            'created_at' => optional($reply->created_at)->toIso8601String(),
                            'user' => [
                                'name' => $reply->user?->name,
                                'profile_photo_path' => $reply->user?->profile_photo_path,
                            ],
                        ])
                        ->values(),
                ])
                ->values();
        }

        return $resource;
    }

    private function assignmentResource(LearningAssignment $assignment, bool $includeSubmission = false, ?LearningEnrollment $enrollment = null): array
    {
        $submission = $includeSubmission ? $assignment->submissions->first() : null;
        $locked = ! $includeSubmission || ($enrollment && $assignment->lesson && $this->learningProgress->dripLocked($assignment->lesson, $enrollment));

        return [
            'id' => $assignment->id,
            'learning_lesson_id' => $assignment->learning_lesson_id,
            'title' => $assignment->title,
            'instructions' => $locked ? null : $assignment->instructions,
            'locked' => (bool) $locked,
            'revision' => $assignment->revision,
            'questions' => $locked ? [] : collect($assignment->questions ?: [])->map(fn ($q) => app(AssessmentSchema::class)->publicQuestion($q))->values(),
            'points' => $assignment->points,
            'grading_mode' => $assignment->grading_mode,
            'pass_percent' => $assignment->pass_percent,
            'due_after_days' => $assignment->due_after_days,
            'due_at' => $assignment->dueAt($enrollment)?->toIso8601String(),
            'is_required' => $assignment->is_required,
            'submission' => $submission ? [
                'id' => $submission->id,
                'status' => $submission->status,
                'score' => $submission->score,
                'grading_snapshot' => $submission->grading_snapshot,
                'feedback' => $submission->feedback,
                'attachment_url' => $submission->attachment_url,
                'body' => $submission->body,
                'answers' => $submission->answers,
                'submitted_at' => optional($submission->submitted_at)->toIso8601String(),
                'graded_at' => optional($submission->graded_at)->toIso8601String(),
            ] : null,
        ];
    }

    private function enrollmentResource(LearningEnrollment $enrollment): array
    {
        return [
            'id' => $enrollment->id,
            'status' => $enrollment->status,
            'progress_percent' => $enrollment->progress_percent,
            'started_at' => optional($enrollment->started_at)->toIso8601String(),
            'completed_at' => optional($enrollment->completed_at)->toIso8601String(),
            'certificate' => $enrollment->certificate ? [
                'code' => $enrollment->certificate->code,
                'issued_at' => optional($enrollment->certificate->issued_at)->toIso8601String(),
                'download_url' => route('auth.learning.certificates.show', $enrollment->certificate),
                'verify_url' => route('guest.learning.certificates.verify', $enrollment->certificate->code),
            ] : null,
        ];
    }

    private function quizAttemptResource(?LearningQuizAttempt $attempt): ?array
    {
        if (! $attempt) {
            return null;
        }

        return [
            'id' => $attempt->id,
            'score_percent' => $attempt->score_percent,
            'passed' => $attempt->passed,
            'review_status' => $attempt->review_status,
            'feedback' => $attempt->feedback,
            'submitted_at' => optional($attempt->submitted_at)->toIso8601String(),
        ];
    }

    private function watchPercent(LearningLesson $lesson, ?LearningLessonProgress $progress): int
    {
        $durationSeconds = max(0, (int) $lesson->duration_minutes * 60);

        if (! $durationSeconds || ! $progress) {
            return 0;
        }

        return min(100, (int) round(((int) $progress->watch_seconds / $durationSeconds) * 100));
    }

    private function publicStoragePathFromUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $marker = '/storage/';
        $position = strpos($path, $marker);

        if ($position === false) {
            return null;
        }

        return ltrim(substr($path, $position + strlen($marker)), '/');
    }

    private function sendLearningMail($user, string $subject, array $lines): void
    {
        if (! $user?->email) {
            return;
        }

        try {
            Mail::raw(implode("\n\n", [...$lines, 'Viele Grüße', 'Airmius']), function ($message) use ($user, $subject) {
                $message->to($user->email)->subject($subject);
            });
        } catch (Throwable) {
            // Mail delivery must not block learning workflows.
        }
    }

    private function logLearningSecurityEvent(Request $request, ?LearningCourse $course, ?LearningLesson $lesson, string $type, string $severity = 'warning', array $context = []): void
    {
        try {
            LearningSecurityEvent::query()->create([
                'learning_course_id' => $course?->id,
                'learning_lesson_id' => $lesson?->id,
                'user_id' => $request->user()?->id,
                'type' => $type,
                'severity' => $severity,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
                'context' => $context,
            ]);
        } catch (Throwable) {
            // Monitoring must never block learning workflows.
        }
    }
}
