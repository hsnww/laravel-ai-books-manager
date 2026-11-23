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
        Schema::create('processing_history', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->integer('book_id')->comment('معرف الكتاب');
            $table->string('original_file')->comment('اسم الملف الأصلي');
            $table->enum('processing_type', [
                'enhance',
                'translate',
                'summarize',
                'improve_formatting',
                'improve_format',
                'extract_book_info',
                'enhance_translate',
                'enhance_summarize'
            ]);
            $table->string('target_language', 50)->comment('لغة المعالجة');
            $table->json('processing_options')->nullable()->comment('خيارات المعالجة المستخدمة');
            $table->enum('processing_status', ['success', 'failed', 'in_progress'])->default('success');
            $table->text('error_message')->nullable()->comment('رسالة الخطأ في حالة الفشل');
            $table->integer('processing_time_seconds')->nullable()->comment('وقت المعالجة بالثواني');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            
            // Indexes
            $table->index('book_id', 'idx_book_id');
            $table->index('original_file', 'idx_original_file');
            $table->index('processing_type', 'idx_processing_type');
            $table->index('target_language', 'idx_target_language');
            $table->index('processing_status', 'idx_processing_status');
            $table->index('created_at', 'idx_created_at');
            
            // Foreign key constraint
            $table->foreign('book_id')->references('id')->on('books')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('processing_history');
    }
};
