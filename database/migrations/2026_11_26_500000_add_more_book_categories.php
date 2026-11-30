<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** تصنيفات إضافية: تراث، دين، بلدان، شخصيات، فلسفة، علم نفس، علم اجتماع، تطوير الذات (لا تُكرر إن وُجدت) */
return new class extends Migration
{
    public const CATEGORIES = [
        ['heritage', 'تراث', 'Heritage', 'fa-monument', 10],
        ['religion', 'دين', 'Religion', 'fa-mosque', 11],
        ['countries', 'بلدان', 'Countries', 'fa-globe', 12],
        ['biographies', 'شخصيات', 'Biographies', 'fa-user-tie', 13],
        ['philosophy', 'فلسفة', 'Philosophy', 'fa-brain', 14],
        ['psychology', 'علم نفس', 'Psychology', 'fa-head-side-virus', 15],
        ['sociology', 'علم اجتماع', 'Sociology', 'fa-users', 16],
        ['self-development', 'تطوير الذات', 'Self-development', 'fa-seedling', 17],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::CATEGORIES as [$slug, $ar, $en, $icon, $sort]) {
            DB::table('categories')->insertOrIgnore([
                'slug' => $slug, 'names' => json_encode(['ar' => $ar, 'en' => $en], JSON_UNESCAPED_UNICODE),
                'icon' => $icon, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('categories')->whereIn('slug', array_column(self::CATEGORIES, 0))->delete();
    }
};
