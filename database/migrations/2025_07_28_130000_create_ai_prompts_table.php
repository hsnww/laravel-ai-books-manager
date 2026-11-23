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
        Schema::create('ai_prompts', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->string('name')->comment('اسم التوجيه');
            $table->text('description')->nullable()->comment('وصف التوجيه');
            $table->string('language', 10)->default('arabic')->comment('لغة التوجيه (arabic/english)');
            $table->string('prompt_type', 50)->comment('نوع التوجيه (enhance/translate/summarize/improve_language/improve_format/extract_info)');
            $table->longText('prompt_text')->comment('نص التوجيه');
            $table->boolean('is_active')->default(true)->comment('هل التوجيه نشط');
            $table->boolean('is_default')->default(false)->comment('هل هو التوجيه الافتراضي');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->integer('created_by')->nullable()->comment('معرف المستخدم الذي أنشأ التوجيه');
            $table->integer('updated_by')->nullable()->comment('معرف المستخدم الذي عدل التوجيه');
            
            // Indexes
            $table->index('language', 'idx_language');
            $table->index('prompt_type', 'idx_prompt_type');
            $table->index('is_active', 'idx_is_active');
            $table->index('is_default', 'idx_is_default');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_prompts');
    }
};
