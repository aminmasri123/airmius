<?php

namespace App\Http\Resources\Api\V1;

use App\Support\TeamPostAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeamChoiceResource extends JsonResource
{
    public const MODES = ['labels', 'chat', 'feed', 'training', 'exercise'];

    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $row = [
            'id' => $this->id,
            'club_id' => $this->club_id,
            'name' => $this->name,
            'club_name' => $this->club?->name,
        ];

        switch ($request->input('choices')) {
            case 'training':
                $row['viewer_is_member'] = (bool) $this->viewer_is_member;
                $row['can_manage'] = $viewer->can('update', $this->resource);
                if ($row['viewer_is_member'] || $row['can_manage']) {
                    $row['users'] = $this->users->map(fn ($user) => $user->only(['id', 'name']))->values();
                }
                break;
            case 'exercise':
                $row['can_create_training_exercises'] = TeamResource::canCreateTrainingExercises($this->resource, $viewer);
                break;
            case 'feed':
                $row['can_post'] = TeamPostAccess::selectable($viewer, $this->resource, (bool) $this->viewer_is_member);
                break;
        }

        return $row;
    }
}
