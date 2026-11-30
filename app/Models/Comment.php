<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تعليق قارئ مسجّل على كتاب بلغة صفحته */
class Comment extends Model
{
    protected $fillable = ['book_id', 'user_id', 'language', 'body', 'status', 'ip', 'approved_at'];

    protected $casts = ['approved_at' => 'datetime'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    /** هل تحتاج التعليقات الجديدة موافقة قبل النشر؟ (إعدادات الموقع، والافتراضي: نعم) */
    public static function requiresApproval(): bool
    {
        return SiteSetting::value('comments_require_approval') !== '0';
    }
}
