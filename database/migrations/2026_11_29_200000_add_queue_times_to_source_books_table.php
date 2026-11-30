<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أوقات الجلب لعرضها في الجدول: موعد البدء المجدول (مع فترة الاسترخاء) ووقت البدء الفعلي */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_books', function (Blueprint $table) {
            $table->timestamp('scheduled_at')->nullable()->after('error');
            $table->timestamp('started_at')->nullable()->after('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('source_books', function (Blueprint $table) {
            $table->dropColumn(['scheduled_at', 'started_at']);
        });
    }
};
