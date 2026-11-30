<?php

namespace App\Mail;

use App\Models\ContactMessage;
use App\Support\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** إشعار للإدارة برسالة جديدة من "تواصل معنا"؛ الرد على البريد يذهب إلى المرسل مباشرة */
class ContactMessageReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contact)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contact->email, $this->contact->name)],
            subject: '[' . Site::name() . '] ' . ($this->contact->subject ?: __('New message from the contact form')),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-received', with: [
            'adminUrl' => url('/admin/contact-messages'),
        ]);
    }
}
