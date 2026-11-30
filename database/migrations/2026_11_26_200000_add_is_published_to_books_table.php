<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إظهار الكتاب للزوار أو إخفاؤه (كتاب مكرر، أو قيد المراجعة، أو بلا ترخيص بعد).
 * المخفي لا يظهر في المكتبة ولا الرئيسية ولا خريطة الموقع، وصفحاته 404 للزوار، ويراه المدير.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->boolean('is_published')->default(true)->after('rights_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('is_published');
        });
    }
};
