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
        Schema::create('ai_recommendations', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 20);
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->nullable()->constrained('classes')->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('provider', 30)->nullable();
            $table->string('model', 100)->nullable();
            $table->json('content');
            $table->json('input_payload');
            $table->char('input_hash', 64);
            $table->json('validation_notes')->nullable();
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['scope', 'student_id'], 'ai_rec_scope_student_index');
            $table->index(['scope', 'school_class_id'], 'ai_rec_scope_class_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_recommendations');
    }
};
