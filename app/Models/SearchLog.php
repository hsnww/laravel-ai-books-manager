<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * سجل البحث: للرقابة على الإساءة (تكرار، ضغط من مصدر واحد) ومعرفة ما يبحث عنه القراء.
 * لا يُخزن الـ IP بل HMAC له، ويُحذف السجل بعد 30 يومًا.
 */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    public const KEEP_DAYS = 30;

    protected $fillable = ['query', 'scope', 'scope_key', 'user_id', 'ip_hash', 'results', 'ms', 'cached', 'rejected'];

    protected $casts = [
        'cached' => 'boolean',
        'created_at' => 'datetime',
    ];

    public static function hashIp(?string $ip): string
    {
        return hash_hmac('sha256', (string) $ip, (string) config('app.key'));
    }

    public static function prune(): void
    {
        static::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
