<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة في محفظة نقاط المستخدم: منحة البداية، أو خصم جواب، أو شحن، أو تعديل من المدير */
class PointTransaction extends Model
{
    public const TYPES = ['signup', 'charge', 'topup', 'adjust'];

    protected $fillable = ['user_id', 'amount', 'balance_after', 'type', 'book_chat_message_id', 'cost_usd', 'paid_usd', 'note', 'created_by'];

    protected $casts = ['cost_usd' => 'float', 'paid_usd' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
