<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookInfo extends Model
{
    use HasFactory;
    protected $table = 'books_info';

    protected $fillable = [
        'book_id',
        'title',
        'subtitle',
        'author',
        'book_summary',
        'language'
    ];

    /** العنوان مع العنوان الفرعي، لعنوان الصفحة في محركات البحث: "العنوان: الوصف" */
    public function fullTitle(): string
    {
        $title = trim((string) $this->title);
        $subtitle = trim((string) $this->subtitle);

        return $subtitle === '' ? $title : "{$title}: {$subtitle}";
    }

    /**
     * يقسم عنوانًا طويلًا عند أول نقطتين أو شرطة فاصلة: "العنوان: الوصف" ← [العنوان، الوصف].
     * يعيد [العنوان كما هو، ''] إن لم يجد فاصلًا مناسبًا.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitTitle(string $title): array
    {
        $title = trim($title);
        if (preg_match('/^(.{2,}?)\s*(?:[:：]|\s[-–—]\s)\s*(.{2,})$/u', $title, $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return [$title, ''];
    }

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * علاقة مع الكتاب
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
