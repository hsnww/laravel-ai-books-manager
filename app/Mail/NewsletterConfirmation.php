<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Support\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** تأكيد الاشتراك في النشرة (التأكيد المزدوج): لا يُضاف المشترك إلى Brevo قبل الضغط على الرابط */
class NewsletterConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public NewsletterSubscriber $subscriber, public string $languageName)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Confirm your subscription to :site', ['site' => Site::name()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.newsletter-confirm', with: [
            'url' => $this->subscriber->confirmUrl(),
        ]);
    }
}
