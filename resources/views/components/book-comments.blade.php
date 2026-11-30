{{--
    تعليقات القراء على الكتاب بلغة الصفحة: <x-book-comments :book="$book" :language="$language" />
    المنشورة للجميع، وتعليقات القارئ نفسه التي تنتظر المراجعة تظهر له وحده، والنموذج للمسجلين المؤكَّدين.
--}}
@props(['book', 'language'])
@php
    $user = auth()->user();
    $comments = \App\Models\Comment::with('user:id,name')
        ->where('book_id', $book->id)->where('language', $language)
        ->where(fn ($q) => $q->where('status', 'approved')
            ->when($user, fn ($q) => $q->orWhere(fn ($q) => $q->where('user_id', $user->id)->where('status', 'pending'))))
        ->latest()->take(50)->get();
    $approvedCount = $comments->where('status', 'approved')->count();
    $status = session('comment_status');
    $input = 'mt-1 block w-full rounded-lg border-stone-300 bg-white px-3 py-2.5 text-stone-900 shadow-sm focus:border-amber-500 focus:ring-amber-500';
@endphp
<section id="comments" {{ $attributes->class('scroll-mt-20') }}>
    <h2 class="text-xl font-bold text-stone-900">
        <i class="fas fa-comments me-2 text-stone-400"></i>{{ __('Readers\' comments') }}
        @if ($approvedCount)
            <span class="text-base font-normal text-stone-500">({{ $approvedCount }})</span>
        @endif
    </h2>

    @if ($status === 'pending')
        <p class="mt-4 rounded-lg bg-amber-50 ring-1 ring-amber-200 p-3 text-sm text-amber-900" role="status">{{ __('Thank you. Your comment will appear after review.') }}</p>
    @elseif ($status === 'published')
        <p class="mt-4 rounded-lg bg-green-50 ring-1 ring-green-200 p-3 text-sm text-green-900" role="status">{{ __('Thank you. Your comment was published.') }}</p>
    @endif

    {{-- النموذج --}}
    <div class="mt-5">
        @auth
            @if ($user->hasVerifiedEmail())
                <form method="POST" action="{{ route('comments.store') }}" class="bg-white rounded-2xl ring-1 ring-stone-200 p-5 space-y-3">
                    @csrf
                    {!! \App\Support\SpamGuard::fields() !!}
                    <x-recaptcha action="comment" :show-error="true" />
                    <input type="hidden" name="book" value="{{ $book->id }}">
                    <input type="hidden" name="language" value="{{ $language }}">
                    <label class="block">
                        <span class="text-sm font-medium text-stone-700">{{ __('Your comment') }}</span>
                        <textarea name="body" required minlength="3" maxlength="3000" rows="4" dir="auto"
                                  placeholder="{{ __('What did you think of this book?') }}" class="{{ $input }}">{{ old('body') }}</textarea>
                    </label>
                    @error('body')
                        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs text-stone-500">{{ __('Commenting as :name', ['name' => $user->name]) }}</p>
                        <button type="submit" class="rounded-lg bg-amber-600 px-5 py-2 font-semibold text-white hover:bg-amber-700">{{ __('Post comment') }}</button>
                    </div>
                </form>
            @else
                <p class="rounded-lg bg-stone-100 p-4 text-sm text-stone-700">
                    {{ __('Confirm your email to comment.') }}
                    <a href="{{ route('verification.notice') }}" class="text-blue-700 underline">{{ __('Resend the confirmation email') }}</a>
                </p>
            @endif
        @else
            <p class="rounded-lg bg-stone-100 p-4 text-sm text-stone-700">
                <a href="{{ route('login') }}" class="text-blue-700 underline">{{ __('Log in') }}</a>
                {{ __('or') }}
                <a href="{{ route('register') }}" class="text-blue-700 underline">{{ __('create a free account') }}</a>
                {{ __('to share your opinion of this book.') }}
            </p>
        @endauth
    </div>

    {{-- التعليقات --}}
    @if ($comments->isEmpty())
        <p class="mt-6 text-sm text-stone-500">{{ __('No comments yet. Share your opinion first.') }}</p>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($comments as $comment)
                <li class="bg-white rounded-2xl ring-1 {{ $comment->status === 'pending' ? 'ring-amber-200 bg-amber-50/40' : 'ring-stone-200' }} p-5">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="flex items-center gap-2 font-semibold text-stone-800">
                            <span class="w-8 h-8 grid place-items-center rounded-full bg-amber-100 text-amber-800 text-xs">{{ mb_substr($comment->user->name ?? '؟', 0, 1) }}</span>
                            {{ $comment->user->name ?? __('Reader') }}
                        </span>
                        <span class="text-xs text-stone-400" title="{{ $comment->created_at->format('Y-m-d H:i') }}">
                            @if ($comment->status === 'pending')
                                <span class="me-2 rounded bg-amber-100 px-1.5 py-0.5 text-amber-800">{{ __('Awaiting review') }}</span>
                            @endif
                            {{ $comment->created_at->diffForHumans() }}
                        </span>
                    </div>
                    <p class="mt-3 text-stone-700 leading-relaxed whitespace-pre-line" dir="auto">{{ $comment->body }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</section>
