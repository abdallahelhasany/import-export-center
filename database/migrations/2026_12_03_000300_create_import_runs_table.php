<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('file_hash', 64)->index();
            $table->string('format', 8);
            $table->string('delimiter', 1)->default(',');
            $table->json('headers');
            $table->json('mapping')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->unsignedInteger('batch_size')->default(100);
            // Last file row (header is row 1) whose batch was committed.
            $table->unsignedInteger('cursor')->default(1);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('resume_count')->default(0);
            $table->text('failure_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('import_row_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_run_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('column', 191);
            $table->text('value')->nullable();
            $table->string('message', 500);
            $table->timestamps();

            // A batch that is replayed can never record the same problem twice.
            $table->unique(['import_run_id', 'row_number', 'column']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_row_errors');
        Schema::dropIfExists('import_runs');
    }
};
