@if ($result)
    <div class="space-y-4">
        @foreach ($result['outputs'] as $output)
            <details class="rounded-xl bg-white p-4 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" @if ($loop->count === 1) open @endif>
                <summary class="cursor-pointer text-sm font-semibold">
                    @if ($loop->count > 1)
                        {{ ctype_digit($output['label']) ? __('Volume :n', ['n' => $output['label']]) : $output['label'] }} ·
                    @endif
                    {{ __('Chapters') }}: {{ number_format($output['sections']) }}
                    · {{ __('Pages') }}: {{ number_format($output['pages']) }}
                    · {{ __('Words') }}: {{ number_format($output['words']) }}
                </summary>

                @if ($output['sections'] > $maxReview)
                    <p class="mt-3 text-sm text-warning-600 dark:text-warning-400">
                        {{ __('This text has more than :max chapters, too many to edit on the splitting page. Consider a separate book for each volume.', ['max' => number_format($maxReview)]) }}
                    </p>
                @elseif ($output['sections'] < 2)
                    <p class="mt-3 text-sm text-warning-600 dark:text-warning-400">
                        {{ __('No headings were found: the book will be saved as one chapter, and you can split it on the next page.') }}
                    </p>
                @endif

                <ol class="mt-3 list-inside list-decimal space-y-1 overflow-y-auto text-sm text-gray-600 dark:text-gray-400" style="max-height: 18rem" dir="auto">
                    @foreach ($output['titles'] as $title)
                        <li>{{ $title }}</li>
                    @endforeach
                </ol>
                @if ($output['sections'] > count($output['titles']))
                    <p class="mt-2 text-sm text-gray-500">… {{ __('and :count more', ['count' => number_format($output['sections'] - count($output['titles']))]) }}</p>
                @endif
            </details>
        @endforeach
    </div>
@endif
