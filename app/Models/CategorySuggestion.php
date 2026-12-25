<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تصنيفات اقترحها الذكاء الاصطناعي لكتاب، تنتظر اعتماد المدير */
class CategorySuggestion extends Model
{
    protected $table = 'book_category_suggestions';

    protected $primaryKey = 'book_id';

    public $incrementing = false;

    protected $fillable = ['book_id', 'category_ids', 'provider'];

    protected $casts = ['category_ids' => 'array'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** أسماء التصنيفات المقترحة بترتيبها في الموقع */
    public function names(): array
    {
        // التصنيفات قليلة: تُحمَّل مرة واحدة للطلب كله (لا استعلام لكل صف في الجدول)
        static $all = null;
        $all ??= Category::ordered()->get();
        $ids = array_map('intval', (array) $this->category_ids);

        return $all->whereIn('id', $ids)->map->name()->values()->all();
    }
}
