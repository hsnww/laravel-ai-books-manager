<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تقييم بالنجوم: للكتاب كله (kind=book) أو لنص/ملخص/نقاط فصل بلغة */
class Rating extends Model
{
    public const KINDS = ['book', 'text', 'summary', 'key_points'];

    protected $fillable = ['book_id', 'kind', 'language', 'chapter', 'stars', 'device', 'user_id', 'ip_hash'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
