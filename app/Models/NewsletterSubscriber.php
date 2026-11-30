<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/** مشترك في القائمة البريدية بلغة واحدة. pending حتى يضغط رابط التأكيد في بريده. */
class NewsletterSubscriber extends Model
{
    protected $fillable = ['email', 'language', 'locale', 'status', 'source', 'ip', 'confirmed_at', 'synced_at', 'sync_error'];

    protected $casts = ['confirmed_at' => 'datetime', 'synced_at' => 'datetime'];

    /** رابط تأكيد موقّع، صالح 7 أيام */
    public function confirmUrl(): string
    {
        return URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $this->id]);
    }
}
