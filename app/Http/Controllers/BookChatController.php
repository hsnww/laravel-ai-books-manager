<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\BookChatService;
use App\Services\BookSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/** المحادثة مع الكتاب (صفحات الكتاب العامة): سؤال وجواب، واسترجاع محادثة سابقة */
class BookChatController extends Controller
{
    public function __construct(private BookSiteService $site, private BookChatService $chat)
    {
    }

    public function ask(Request $request, string $bookIdentify, string $lang): JsonResponse
    {
        [$book, $language] = $this->resolve($request, $bookIdentify, $lang);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:' . BookChatService::MAX_QUESTION],
            'chat_id' => ['nullable', 'integer'],
            'provider' => ['nullable', 'string', 'in:gemini,claude'],
        ]);

        $result = $this->chat->ask($request->user(), $book, $language, $data['question'], $data['chat_id'] ?? null, $data['provider'] ?? null,
            $this->guestKey($request));

        return response()->json(collect($result)->except('status')->all(), $result['status']);
    }

    public function show(Request $request, string $bookIdentify, string $lang, int $chat): JsonResponse
    {
        [$book, $language] = $this->resolve($request, $bookIdentify, $lang);
        $chat = BookChatService::ownedChat($request->user(), $this->guestKey($request))
            ->where(['id' => $chat, 'book_id' => $book->id, 'language' => $language])->firstOrFail();

        return response()->json([
            'chat_id' => $chat->id,
            'messages' => $chat->messages()->get()
                // الجواب المحجوب لا يُعرض نصه للمستخدم (يبقى للمراجعة في لوحة الإدارة)
                ->reject(fn ($m) => $m->flag === 'leak' || $m->flag === 'error')
                ->map(fn ($m) => [
                    'role' => $m->role,
                    'html' => $m->role === 'assistant' ? $this->site->render($m->content) : e($m->content),
                    'general_html' => $m->role === 'assistant' && $m->general ? $this->site->render($m->general) : null,
                    'sources' => $m->sources ?? [],
                    'points' => $m->points,
                ])->values(),
        ]);
    }

    /** مفتاح الزائر غير المسجل: عشوائي في جلسته، فلا يرى غيرُه محادثاته */
    private function guestKey(Request $request): ?string
    {
        if ($request->user()) {
            return null;
        }
        if (! $request->session()->has('book_chat_guest')) {
            $request->session()->put('book_chat_guest', Str::random(40));
        }

        return $request->session()->get('book_chat_guest');
    }

    /** @return array{0: Book, 1: string} */
    private function resolve(Request $request, string $bookIdentify, string $lang): array
    {
        abort_unless(BookChatService::canUse($request->user()), 403);
        $book = $this->site->findBook($bookIdentify) ?? abort(404);
        $language = $this->site->resolveLanguage($book, $lang) ?? abort(404);
        App::setLocale($this->site->interfaceLocale($language));

        return [$book, $language];
    }
}
