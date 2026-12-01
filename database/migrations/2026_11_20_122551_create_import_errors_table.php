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
        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('source_row_number')->nullable();
            $table->string('severity', 10);
            $table->string('type', 40);
            $table->string('column_name', 60)->nullable();
            $table->string('raw_value')->nullable();
            $table->text('message');
            $table->timestamps();

            $table->index(['import_batch_id', 'severity'], 'import_errors_batch_severity_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_errors');
    }
};
