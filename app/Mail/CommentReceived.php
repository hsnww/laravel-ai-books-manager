<?php

namespace App\Mail;

use App\Models\Comment;
use App\Support\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** إشعار الإدارة بتعليق جديد (بانتظار المراجعة أو منشور) */
class CommentReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Comment $comment)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[' . Site::name() . '] ' . ($this->comment->status === 'pending'
            ? __('A new comment awaits review')
            : __('A new comment was published')));
    }

    public function content(): Content
    {
        $site = app(\App\Services\BookSiteService::class);

        return new Content(markdown: 'mail.comment-received', with: [
            'bookTitle' => $site->info($this->comment->book, $this->comment->language)?->title ?: $this->comment->book->book_identify,
            'bookUrl' => $site->url($this->comment->book, $this->comment->language, 'book') . '#comments',
            'adminUrl' => url('/admin/comments'),
        ]);
    }
}
