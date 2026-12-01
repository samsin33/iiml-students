<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Http\Requests\LearningGapRequest;
use App\Services\Analytics\AnomalyDetectionService;
use App\Services\Analytics\CorrelationService;
use App\Services\Analytics\LearningGapService;
use App\Services\Analytics\PerformanceAnalyticsService;
use App\Services\RiskScoring\RiskAnalysisService;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function overview(AnalyticsFilterRequest $request, PerformanceAnalyticsService $analytics): JsonResponse
    {
        return $this->respond($request, $analytics->overview($request->filters()));
    }

    public function subjects(AnalyticsFilterRequest $request, PerformanceAnalyticsService $analytics): JsonResponse
    {
        return $this->respond($request, $analytics->subjects($request->filters()));
    }

    public function classes(AnalyticsFilterRequest $request, PerformanceAnalyticsService $analytics): JsonResponse
    {
        return $this->respond($request, $analytics->classes($request->filters()));
    }

    public function trends(AnalyticsFilterRequest $request, PerformanceAnalyticsService $analytics): JsonResponse
    {
        return $this->respond($request, $analytics->trends($request->filters()));
    }

    public function learningGaps(LearningGapRequest $request, LearningGapService $gaps): JsonResponse
    {
        return $this->respond($request, $gaps->analyze(
            $request->filters(),
            $request->severity(),
            (int) ($request->validated('page') ?? 1),
            (int) ($request->validated('per_page') ?? 25),
        ));
    }

    public function riskDistribution(AnalyticsFilterRequest $request, RiskAnalysisService $risk): JsonResponse
    {
        return $this->respond($request, $risk->distribution($request->filters()));
    }

    public function anomalies(AnalyticsFilterRequest $request, AnomalyDetectionService $anomalies): JsonResponse
    {
        return $this->respond($request, $anomalies->detect($request->filters()));
    }

    public function correlations(AnalyticsFilterRequest $request, CorrelationService $correlations): JsonResponse
    {
        return $this->respond($request, $correlations->analyze($request->filters()));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function respond(AnalyticsFilterRequest $request, array $data): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => ['filters' => $request->filters()->toArray(), 'generated_at' => now()->toIso8601String()],
        ]);
    }
}
