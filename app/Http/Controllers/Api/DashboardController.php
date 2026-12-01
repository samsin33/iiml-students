<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Services\Analytics\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * KPIs and chart data for the dashboard, computed for the applied filters.
     */
    public function __invoke(AnalyticsFilterRequest $request, DashboardService $dashboard): JsonResponse
    {
        $filters = $request->filters();

        return response()->json([
            'data' => $dashboard->build($filters),
            'meta' => ['filters' => $filters->toArray(), 'generated_at' => now()->toIso8601String()],
        ]);
    }
}
