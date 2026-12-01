<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('student_assessment_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->decimal('attendance_percentage', 5, 2)->nullable();
            $table->decimal('assignment_completion_percentage', 5, 2)->nullable();
            $table->boolean('attendance_conflict')->default(false);
            $table->boolean('assignment_conflict')->default(false);
            $table->timestamps();

            $table->unique(['import_batch_id', 'student_id', 'assessment_id'], 'sam_batch_student_assessment_unique');
            $table->index(['student_id', 'assessment_id'], 'sam_student_assessment_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_assessment_metrics');
    }
};
