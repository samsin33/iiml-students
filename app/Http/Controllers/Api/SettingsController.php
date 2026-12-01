<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Services\AI\RecommendationService;
use App\Services\RiskScoring\StudentSnapshotService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly RecommendationService $recommendations,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    /**
     * Save settings and recalculate every analytics snapshot with the new thresholds and weights.
     */
    public function update(UpdateSettingsRequest $request, StudentSnapshotService $snapshots): JsonResponse
    {
        $this->settings->update($request->settings());
        $snapshots->recalculateAll();

        return response()->json(['data' => $this->payload(), 'message' => 'Settings saved. Risk scores and analytics were recalculated.']);
    }

    public function reset(StudentSnapshotService $snapshots): JsonResponse
    {
        $this->settings->reset();
        $snapshots->recalculateAll();

        return response()->json(['data' => $this->payload(), 'message' => 'Settings were reset to the defaults and analytics were recalculated.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'settings' => $this->settings->current()->toArray(),
            'defaults' => $this->settings->defaults(),
            'advanced' => $this->settings->advancedParameters(),
            'ai' => $this->recommendations->status(),
        ];
    }
}
