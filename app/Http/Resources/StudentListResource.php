<?php

namespace App\Http\Resources;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Student
 */
class StudentListResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $snapshot = $this->riskScore;

        return [
            'id' => $this->id,
            'student_code' => $this->student_code,
            'name' => $this->name,
            'class' => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name],
            'overall_average' => $snapshot?->overall_average,
            'attendance_percentage' => $snapshot?->attendance_percentage,
            'assignment_completion_percentage' => $snapshot?->assignment_completion_percentage,
            'risk_score' => $snapshot?->risk_score,
            'risk_category' => $snapshot?->risk_category->value,
            'risk_category_label' => $snapshot?->risk_category->label(),
            'risk_incomplete' => $snapshot?->is_incomplete,
            'academic_status' => $snapshot?->academic_status->value,
            'academic_status_label' => $snapshot?->academic_status->label(),
            'trend' => $snapshot?->trend->value,
            'trend_label' => $snapshot?->trend->label(),
            'requires_attention' => $snapshot?->requires_attention,
        ];
    }
}
