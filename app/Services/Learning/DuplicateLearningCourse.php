<?php

namespace App\Services\Learning;

use App\Models\LearningCourse;
use Illuminate\Support\Facades\DB;

class DuplicateLearningCourse
{
    public function handle(LearningCourse $source, string $title): LearningCourse
    {
        return DB::transaction(function () use ($source, $title) {
            $source->load(['sections.lessons', 'assignments', 'quizzes.questions']);
            // Only authored content belongs to the new draft. Never inherit access or review state.
            $copy = LearningCourse::create([
                ...$source->only([
                    'user_id', 'club_id', 'subtitle', 'description', 'category', 'offer_type', 'sport_type',
                    'level', 'language', 'cover_image', 'learning_goals', 'requirements', 'target_groups',
                    'sales_points', 'faq_items', 'guarantee_text', 'tags', 'is_free', 'price_cents',
                    'currency', 'capacity', 'estimated_minutes', 'certificate_logo_url',
                    'certificate_signature_name', 'certificate_footer_text',
                ]),
                'title' => $title,
                'status' => 'draft',
                'is_public' => false,
            ]);
            $ids = [];
            foreach ($source->sections as $section) {
                $chapter = $copy->sections()->create($section->only(['title', 'description', 'position']));
                foreach ($section->lessons as $lesson) {
                    abort_unless((int) $lesson->learning_course_id === $source->id, 409);
                    $ids[$lesson->id] = $chapter->lessons()->create([
                        ...$lesson->only($lesson->getFillable()),
                        'learning_course_id' => $copy->id,
                    ])->id;
                }
            }
            foreach (['assignments', 'quizzes'] as $relation) {
                foreach ($source->{$relation} as $item) {
                    $lessonId = $item->learning_lesson_id;
                    abort_if($lessonId && ! isset($ids[$lessonId]), 409);
                    $new = $copy->{$relation}()->create([
                        ...$item->only($item->getFillable()),
                        'learning_lesson_id' => $lessonId ? $ids[$lessonId] : null,
                        'revision' => 1,
                    ]);
                    if ($relation === 'quizzes') {
                        foreach ($item->questions as $question) {
                            $new->questions()->create($question->only($question->getFillable()));
                        }
                    }
                }
            }

            return $copy;
        });
    }
}
