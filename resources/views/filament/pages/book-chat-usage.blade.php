<x-filament-panels::page>
    @php($s = $this->stats())
    <div class="flex items-center gap-3">
        <label class="text-sm text-gray-600 dark:text-gray-300" for="chat-usage-period">{{ __('Period') }}</label>
        <x-filament::input.wrapper class="w-48">
            <x-filament::input.select id="chat-usage-period" wire:model.live="period">
                <option value="today">{{ __('Today') }}</option>
                <option value="7">{{ __('Last 7 days') }}</option>
                <option value="30">{{ __('Last 30 days') }}</option>
                <option value="all">{{ __('All time') }}</option>
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            [__('Spent today'), '$' . number_format($s['today'], 4), __('of the daily budget $:b', ['b' => number_format($s['budget'], 2)])],
            [__('Actual cost in the period'), '$' . number_format($s['cost'], 4), __(':q questions by :u members', ['q' => $s['questions'], 'u' => $s['users']])],
            [__('Average cost of an answer'), '$' . number_format($s['average'], 4), __('≈ :p points with the current markup', ['p' => \App\Services\PointWallet::pointsFor($s['average'])])],
            [__('Visitors (not signed in)'), '$' . number_format($s['guest_cost'], 4), __(':q trial questions', ['q' => $s['guest_questions']])],
            [__('Points charged'), number_format($s['points']), '= $' . number_format($s['points'] / \App\Services\PointWallet::POINTS_PER_DOLLAR, 2)],
            [__('Paid top-ups'), '$' . number_format($s['paid'], 2), __('Recorded with manual top-ups')],
        ] as [$label, $value, $hint])
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold" dir="ltr">{{ $value }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
