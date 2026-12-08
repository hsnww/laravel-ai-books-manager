<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** خيارات أنواع بعينها في التشغيلة، مثل نمط سلسلة X وعدد تغريداتها: {"x_thread": {"mode": "chapter", "tweets": 5}} */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('processing_runs', 'options')) {
            Schema::table('processing_runs', function (Blueprint $table) {
                $table->json('options')->nullable()->after('files');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('processing_runs', 'options')) {
            Schema::table('processing_runs', function (Blueprint $table) {
                $table->dropColumn('options');
            });
        }
    }
};
