<?php

namespace App\Http\Controllers;

use App\Models\TrainingAiGeneration;
use App\Services\Training\TrainingAiPlanService;
use App\Services\Training\TrainingResourceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TrainingAiGenerationController extends Controller
{
    public function show(Request $request, string $generation = 'latest')
    {
        abort_unless(app(TrainingResourceService::class)->canManageTrainingPlans($request->user()), 403);
        $query = TrainingAiGeneration::where('user_id', $request->user()->id)
            ->where(fn ($q) => $q->whereIn('status', ['queued', 'running'])
                ->orWhere('updated_at', '>=', now()->subDay()));
        $record = $generation === 'latest' ? $query->latest()->first() : $query->whereKey($generation)->firstOrFail();
        if (! $record || ($generation === 'latest' && isset($record->context['saved_plan_id']))) {
            return response()->json(['status' => 'none'])->header('Cache-Control', 'no-store, private');
        }
        $checkpoint = $record->context['checkpoint'] ?? [];
        $hasCheckpoint = ! empty($checkpoint['items']);
        if ($record->status === 'running' && $record->updated_at->lt(now()->subMinutes(12))) {
            TrainingAiGeneration::whereKey($record->id)->where('status', $record->status)
                ->where('updated_at', '<', now()->subMinutes(12))->update([
                    'status' => 'failed',
                    'error' => 'Die Erstellung hat zu lange gedauert und wurde beendet. Bitte versuche es später erneut.',
                ]);
            $record->refresh();
        }
        $plan = $record->status === 'completed' ? app(TrainingAiPlanService::class)->attachSafetyProof($request->user(), $record->result, generationId: $record->id) : null;

        return response()->json(['id' => $record->id, 'created_at' => $record->created_at->toIso8601String(), 'status' => $record->status, 'message' => $record->error, 'plan' => $plan, 'progress' => $hasCheckpoint ? ['completed' => count($checkpoint['items']), 'total' => $checkpoint['total']] : Cache::get('training-ai:progress:'.$record->id)])->header('Cache-Control', 'no-store, private');
    }
}
