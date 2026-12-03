<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** طلب للنموذج المحلي ينتظر جهاز المعالجة (انظر LocalAiRelay) */
class AiRelayRequest extends Model
{
    protected $fillable = ['payload', 'status', 'http_status', 'response', 'error', 'claimed_at', 'finished_at'];

    protected $casts = [
        'claimed_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
