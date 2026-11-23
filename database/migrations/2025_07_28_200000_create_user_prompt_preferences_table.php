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
        Schema::create('user_prompt_preferences', function (Blueprint $table) {
            $table->integer('id')->primary()->autoIncrement();
            $table->integer('user_id')->comment('معرف المستخدم');
            $table->string('preferred_language', 10)->default('arabic')->comment('اللغة المفضلة للتوجيهات');
            $table->integer('default_prompt_id')->nullable()->comment('معرف التوجيه الافتراضي');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            
            // Unique constraint
            $table->unique('user_id', 'unique_user_preference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_prompt_preferences');
    }
};
