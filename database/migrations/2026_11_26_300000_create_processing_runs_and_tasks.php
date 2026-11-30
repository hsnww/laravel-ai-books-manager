<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المعالجة الدفعية: تشغيلة (كتاب + أنواع + لغات) تتكون من مهام صغيرة تعمل في طابور الخلفية.
 * اللغة الأساسية تُعالج من نص الكتاب، وبقية اللغات تُترجم مخرجاتها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processing_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('book_id')->index();
            $table->string('provider', 20);
            $table->json('types');
            $table->string('primary_language', 30);
            $table->json('languages');          // اللغات الإضافية
            $table->json('files')->nullable();  // الفصول المختارة (null = كلها)
            $table->boolean('skip_existing')->default(true);
            $table->string('status', 20)->default('queued')->index(); // queued, running, done, cancelled
            $table->unsignedInteger('tasks_total')->default(0);
            $table->unsignedInteger('tasks_done')->default(0);
            $table->unsignedInteger('tasks_failed')->default(0);
            $table->unsignedInteger('tasks_skipped')->default(0);
            $table->decimal('estimated_cost', 10, 4)->default(0);
            $table->decimal('actual_cost', 10, 4)->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('processing_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('processing_runs')->cascadeOnDelete();
            $table->string('type', 30);         // summarize, extract_info, book_article...
            $table->string('language', 30);
            $table->string('input_kind', 20);   // chapter, opening, summaries, translate_of
            $table->string('original_file', 255);
            $table->json('input_files')->nullable(); // ملفات المدخل (للبداية والملخصات)
            $table->unsignedBigInteger('depends_on')->nullable()->index();
            $table->string('status', 20)->default('pending')->index(); // pending, queued, processing, done, failed, skipped, cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 10, 5)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['run_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_tasks');
        Schema::dropIfExists('processing_runs');
    }
};
