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
        Schema::create('student_risk_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('overall_average', 5, 2);
            $table->decimal('attendance_percentage', 5, 2)->nullable();
            $table->decimal('assignment_completion_percentage', 5, 2)->nullable();
            $table->decimal('academic_risk', 5, 2)->nullable();
            $table->decimal('attendance_risk', 5, 2)->nullable();
            $table->decimal('assignment_risk', 5, 2)->nullable();
            $table->decimal('risk_score', 5, 2)->index();
            $table->string('risk_category', 20)->index();
            $table->boolean('is_incomplete')->default(false);
            $table->json('factors');
            $table->string('academic_status', 40);
            $table->string('trend', 30);
            $table->decimal('trend_change', 6, 2)->nullable();
            $table->boolean('requires_attention')->default(false)->index();
            $table->json('attention_reasons')->nullable();
            $table->unsignedInteger('results_count')->default(0);
            $table->unsignedInteger('assessments_count')->default(0);
            $table->unsignedInteger('high_gap_count')->default(0);
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_risk_scores');
    }
};
