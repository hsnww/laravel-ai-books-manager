<?php

namespace App\Http\Controllers;

use App\Mail\CommentReceived;
use App\Models\Book;
use App\Models\Comment;
use App\Models\User;
use App\Services\BookSiteService;
use App\Support\SpamGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/** تعليقات القراء المسجلين على صفحة الكتاب بلغتها؛ بمراجعة أو بدونها حسب إعدادات الموقع */
class CommentController extends Controller
{
    public function store(Request $request, BookSiteService $site): RedirectResponse
    {
        $data = $request->validate([
            'book' => ['required', 'integer'],
            'language' => ['required', 'string', Rule::in(array_keys($site->knownLanguages()))],
            'body' => ['required', 'string', 'min:3', 'max:3000'],
            'g-recaptcha-response' => [new \App\Rules\Recaptcha('comment')],
        ]);

        $book = Book::published()->findOrFail($data['book']);
        $back = redirect()->to($site->url($book, $data['language'], 'book') . '#comments');

        if (SpamGuard::isBot($request, 'comment')) {
            return $back->with('comment_status', 'pending');
        }

        $needsApproval = Comment::requiresApproval();
        $comment = Comment::create([
            'book_id' => $book->id,
            'user_id' => $request->user()->id,
            'language' => $data['language'],
            'body' => trim($data['body']),
            'status' => $needsApproval ? 'pending' : 'approved',
            'approved_at' => $needsApproval ? null : now(),
            'ip' => $request->ip(),
        ]);

        // إشعار الإدارة (للمراجعة أو للعلم)
        $to = config('site.contact_email') ?: User::role('super_admin')->value('email');
        if ($to) {
            try {
                Mail::to($to)->locale('ar')->send(new CommentReceived($comment->load('book', 'user')));
            } catch (Throwable $e) {
                Log::warning('Comment notification failed: ' . $e->getMessage());
            }
        }

        return $back->with('comment_status', $needsApproval ? 'pending' : 'published');
    }
}
