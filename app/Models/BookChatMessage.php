<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رسالة في محادثة الكتاب: سؤال المستخدم أو جواب المساعد بمصادره وتوكناته وتكلفته */
class BookChatMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['book_chat_id', 'role', 'content', 'general', 'sources', 'provider', 'input_tokens', 'output_tokens', 'cost', 'flag', 'points'];

    protected $casts = ['sources' => 'array', 'cost' => 'float', 'created_at' => 'datetime'];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(BookChat::class, 'book_chat_id');
    }
}
