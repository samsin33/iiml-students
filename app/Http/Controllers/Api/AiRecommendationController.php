<?php

namespace App\Http\Controllers\Api;

use App\Enums\RecommendationScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiRecommendationResource;
use App\Models\AiRecommendation;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\AI\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AiRecommendationController extends Controller
{
    public function __construct(private readonly RecommendationService $recommendations) {}

    /**
     * Provider configuration status (never includes credentials).
     */
    public function status(): JsonResponse
    {
        return response()->json(['data' => $this->recommendations->status()]);
    }

    public function testConnection(): JsonResponse
    {
        return response()->json(['data' => $this->recommendations->testConnection(), 'message' => 'Gemini responded successfully.']);
    }

    /**
     * History of generated recommendations and insights, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::enum(RecommendationScope::class)],
            'per_page' => ['nullable', 'integer', 'between:5,100'],
        ]);

        $history = AiRecommendation::query()
            ->with('student:id,student_code,name', 'schoolClass:id,name')
            ->when($validated['scope'] ?? null, fn ($query, string $scope) => $query->where('scope', $scope))
            ->latest('generated_at')
            ->latest('id')
            ->paginate($validated['per_page'] ?? 15);

        return AiRecommendationResource::collection($history);
    }

    public function show(AiRecommendation $recommendation): AiRecommendationResource
    {
        return new AiRecommendationResource($recommendation->load('student:id,student_code,name', 'schoolClass:id,name'));
    }

    public function latestForStudent(Student $student): JsonResponse
    {
        return $this->latestResponse($this->recommendations->latest(RecommendationScope::Student, studentId: $student->id));
    }

    public function generateForStudent(Student $student): JsonResponse
    {
        return $this->created($this->recommendations->generateForStudent($student));
    }

    public function fallbackForStudent(Student $student): JsonResponse
    {
        return $this->created($this->recommendations->fallbackForStudent($student));
    }

    public function latestForClass(SchoolClass $class): JsonResponse
    {
        return $this->latestResponse($this->recommendations->latest(RecommendationScope::SchoolClass, classId: $class->id));
    }

    public function generateForClass(SchoolClass $class): JsonResponse
    {
        return $this->created($this->recommendations->generateForGroup($class));
    }

    public function fallbackForClass(SchoolClass $class): JsonResponse
    {
        return $this->created($this->recommendations->fallbackForGroup($class));
    }

    public function latestForInstitution(): JsonResponse
    {
        return $this->latestResponse($this->recommendations->latest(RecommendationScope::Institution));
    }

    public function generateForInstitution(): JsonResponse
    {
        return $this->created($this->recommendations->generateForGroup(null));
    }

    public function fallbackForInstitution(): JsonResponse
    {
        return $this->created($this->recommendations->fallbackForGroup(null));
    }

    private function latestResponse(?AiRecommendation $recommendation): JsonResponse
    {
        if ($recommendation === null) {
            return response()->json(['data' => null]);
        }

        return (new AiRecommendationResource($recommendation))
            ->additional(['meta' => ['is_stale' => $this->recommendations->isStale($recommendation)]])
            ->response();
    }

    private function created(AiRecommendation $recommendation): JsonResponse
    {
        return (new AiRecommendationResource($recommendation))
            ->additional(['meta' => ['is_stale' => false]])
            ->response()
            ->setStatusCode(201);
    }
}
