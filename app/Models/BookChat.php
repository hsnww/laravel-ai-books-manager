<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** محادثة مستخدم (أو زائر غير مسجل بمفتاح جلسته guest_key) مع كتاب بلغة واحدة */
class BookChat extends Model
{
    protected $fillable = ['user_id', 'guest_key', 'book_id', 'language', 'messages_count', 'cost'];

    protected $casts = ['cost' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(BookChatMessage::class)->orderBy('id');
    }
}
