<?php

namespace App\Http\Resources\Api\V1;

use App\Services\Training\TrainingLogAccessService;
use App\Services\Training\TrainingResourceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canViewProtectedCaseFile = $request->user()
            ? app(TrainingLogAccessService::class)->canViewProtectedCaseFile($request->user(), $this->resource)
            : false;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'created_by' => $this->created_by,
            'trainer_id' => $this->trainer_id,
            'team_id' => $this->team_id,
            'training_plan_id' => $canViewProtectedCaseFile ? $this->training_plan_id : null,
            'training_plan_item_id' => $canViewProtectedCaseFile ? $this->training_plan_item_id : null,
            'sport_route_id' => $canViewProtectedCaseFile && $this->relationLoaded('sportRoute') && $this->sportRoute ? $this->sportRoute->id : null,
            'sport_route_track_id' => $canViewProtectedCaseFile && $this->relationLoaded('sportRouteTrack') && $this->sportRouteTrack ? $this->sportRouteTrack->id : null,
            'sport_type' => $this->sport_type,
            'title' => $this->title,
            'status' => $this->status,
            'performed_at' => $this->performed_at?->toJSON(),
            'duration_minutes' => $this->duration_minutes,
            'distance_meters' => $this->distance_meters,
            'calories' => $this->calories,
            'intensity' => $this->intensity,
            'can_feedback' => $canViewProtectedCaseFile && $this->status !== 'draft',
            'notes' => $canViewProtectedCaseFile ? $this->notes : null,
            'trainer_feedback' => $canViewProtectedCaseFile ? $this->trainer_feedback : null,
            'metrics' => $canViewProtectedCaseFile ? $this->metrics : ['privacy_scope' => 'team'],
            'athlete' => $this->whenLoaded('athlete', fn () => $this->athlete->only('id', 'name', 'first_name', 'last_name')),
            'trainer' => $this->whenLoaded('trainer', fn () => $this->trainer->only('id', 'name', 'first_name', 'last_name')),
            'team' => $this->whenLoaded('team', fn () => $this->team->only('id', 'name', 'club_id')),
            'plan' => $canViewProtectedCaseFile ? new TrainingPlanResource($this->whenLoaded('plan')) : null,
            'plan_item' => $canViewProtectedCaseFile && $this->relationLoaded('planItem') && $this->planItem ? [
                'id' => $this->planItem->id,
                'title' => $this->planItem->title,
                'sport_type' => $this->planItem->sport_type,
                'duration_minutes' => $this->planItem->duration_minutes,
                'distance_meters' => $this->planItem->distance_meters,
                'metrics' => $this->planItem->metrics,
            ] : null,
            'sport_route' => $canViewProtectedCaseFile && $this->relationLoaded('sportRoute') && $this->sportRoute
                ? app(TrainingResourceService::class)->routeReference($this->sportRoute)
                : null,
            'sport_route_track' => $canViewProtectedCaseFile && $this->relationLoaded('sportRouteTrack') && $this->sportRouteTrack
                ? app(TrainingResourceService::class)->trackReference($this->sportRouteTrack)
                : null,
            'entries' => $this->whenLoaded('entries', fn () => $this->entries->map(fn ($entry) => [
                'id' => $entry->id,
                'title' => $entry->title,
                'sets' => $entry->sets,
                'reps' => $entry->reps,
                'weight_kg' => $entry->weight_kg,
                'duration_seconds' => $entry->duration_seconds,
                'distance_meters' => $entry->distance_meters,
                'intensity' => $entry->intensity,
                'notes' => $canViewProtectedCaseFile ? $entry->notes : null,
                'metrics' => $canViewProtectedCaseFile ? $entry->metrics : [],
                'sort_order' => $entry->sort_order,
            ])->values()),
            'feedbacks' => $canViewProtectedCaseFile ? $this->whenLoaded('feedbacks', fn () => $this->feedbacks->map(fn ($feedback) => [
                'id' => $feedback->id,
                'body' => $feedback->body,
                'role' => $feedback->role,
                'classification' => $feedback->classification,
                'retention_until' => $feedback->retention_until?->toJSON(),
                'created_at' => $feedback->created_at?->toJSON(),
                'author' => $feedback->author ? [
                    'id' => $feedback->author->id,
                    'name' => trim(($feedback->author->first_name ?? '').' '.($feedback->author->last_name ?? '')) ?: $feedback->author->name,
                ] : null,
            ])->values()) : [],
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
        ];
    }
}
