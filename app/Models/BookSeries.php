<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * كتاب من عدة أجزاء (مثل «درء تعارض العقل والنقل» في عشرة أجزاء): كل جزء كتاب مستقل بملفه،
 * وتربطها هذه السلسلة. في قوائم الكتب يظهر الجزء الأول وحده بأغلفة متراكبة، وفي صفحة كل جزء روابط بقية الأجزاء.
 */
class BookSeries extends Model
{
    protected $table = 'book_series';

    protected $fillable = ['title'];

    /** الأعداد الترتيبية العربية في عناوين الأجزاء (الأطول أولًا: «الحادي عشر» قبل «عشر») */
    private const ORDINALS = [
        'الحادي عشر' => 11, 'الثاني عشر' => 12, 'الثالث عشر' => 13, 'الرابع عشر' => 14, 'الخامس عشر' => 15,
        'السادس عشر' => 16, 'السابع عشر' => 17, 'الثامن عشر' => 18, 'التاسع عشر' => 19, 'العشرون' => 20,
        'الأول' => 1, 'الاول' => 1, 'الثاني' => 2, 'الثانى' => 2, 'الثالث' => 3, 'الرابع' => 4, 'الخامس' => 5,
        'السادس' => 6, 'السابع' => 7, 'الثامن' => 8, 'التاسع' => 9, 'العاشر' => 10,
    ];

    /**
     * مفتاح ترتيب عنوان جزء: الأعداد العربية الهندية والترتيبية تصير أرقامًا بأصفار بادئة
     * («الجزء الثاني» قبل «الجزء العاشر»، و«المجلد ١٠» بعد «المجلد ٩»).
     */
    public static function sortKey(string $title): string
    {
        $title = strtr($title, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)));
        $title = preg_replace_callback('/' . implode('|', array_map('preg_quote', array_keys(self::ORDINALS))) . '/u',
            fn ($m) => (string) self::ORDINALS[$m[0]], $title);

        return preg_replace_callback('/\d+/', fn ($m) => str_pad($m[0], 6, '0', STR_PAD_LEFT), $title);
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'series_id')->orderByRaw('volume_number IS NULL')->orderBy('volume_number')->orderBy('id');
    }
}
