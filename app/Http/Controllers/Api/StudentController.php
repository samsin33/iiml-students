<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentIndexRequest;
use App\Http\Resources\StudentListResource;
use App\Models\Student;
use App\Services\Analytics\StudentProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentController extends Controller
{
    /**
     * Searchable, filterable, sortable student list.
     */
    public function index(StudentIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $sort = $validated['sort'] ?? 'name';
        $direction = $validated['direction'] ?? (in_array($sort, ['name', 'student_code'], true) ? 'asc' : 'desc');

        $students = Student::query()
            ->select('students.*')
            ->with(['schoolClass:id,name', 'riskScore'])
            ->leftJoin('student_risk_scores as rs', 'rs.student_id', '=', 'students.id')
            ->when($validated['search'] ?? null, function ($query, string $search): void {
                $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $query->where(fn ($query) => $query
                    ->whereRaw("students.name LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("students.student_code LIKE ? ESCAPE '!'", [$term]));
            })
            ->when($validated['class_id'] ?? null, fn ($query, int $classId) => $query->where('students.school_class_id', $classId))
            ->when($validated['risk_category'] ?? null, fn ($query, string $category) => $query->where('rs.risk_category', $category))
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('rs.academic_status', $status))
            ->when($validated['trend'] ?? null, fn ($query, string $trend) => $query->where('rs.trend', $trend))
            ->when(isset($validated['requires_attention']), fn ($query) => $query->where('rs.requires_attention', $request->boolean('requires_attention')))
            ->orderBy(match ($sort) {
                'name', 'student_code' => 'students.'.$sort,
                default => 'rs.'.$sort,
            }, $direction)
            ->orderBy('students.id')
            ->paginate($validated['per_page'] ?? 15)
            ->withQueryString();

        return StudentListResource::collection($students);
    }

    /**
     * Profile summary: identity, analytics snapshot, risk explanation and class comparison.
     */
    public function show(Student $student, StudentProfileService $profiles): JsonResponse
    {
        return response()->json(['data' => $profiles->summary($student)]);
    }

    /**
     * Detailed performance: subjects, topics, history, trends, metrics, gaps and anomalies.
     */
    public function performance(Student $student, StudentProfileService $profiles): JsonResponse
    {
        return response()->json(['data' => $profiles->performance($student)]);
    }
}
