<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** رسالة من نموذج "تواصل معنا" */
class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'subject', 'message', 'locale', 'user_id', 'ip', 'user_agent', 'status', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];
}
