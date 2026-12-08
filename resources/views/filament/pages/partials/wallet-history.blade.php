<div class="space-y-3">
    <p class="text-sm">{{ __('Balance') }}: <strong>{{ number_format($balance) }}</strong></p>
    @if ($transactions->isEmpty())
        <p class="text-sm text-gray-500">{{ __('No transactions yet.') }}</p>
    @else
        <table class="w-full text-sm">
            <thead class="text-gray-500">
                <tr class="text-start">
                    <th class="py-1 text-start">{{ __('Date') }}</th>
                    <th class="py-1 text-start">{{ __('Type') }}</th>
                    <th class="py-1 text-start">{{ __('Points') }}</th>
                    <th class="py-1 text-start">{{ __('Balance') }}</th>
                    <th class="py-1 text-start">{{ __('Details') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($transactions as $t)
                    <tr>
                        <td class="py-1 whitespace-nowrap">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                        <td class="py-1">{{ match ($t->type) { 'signup' => __('Welcome points'), 'charge' => __('Answer'), 'topup' => __('Top up'), default => __('Adjust') } }}</td>
                        <td class="py-1 {{ $t->amount < 0 ? 'text-danger-600' : 'text-success-600' }}" dir="ltr">{{ $t->amount > 0 ? '+' : '' }}{{ $t->amount }}</td>
                        <td class="py-1">{{ $t->balance_after }}</td>
                        <td class="py-1 text-gray-500">
                            @if ($t->cost_usd !== null) ${{ number_format($t->cost_usd, 5) }} @endif
                            @if ($t->paid_usd !== null) {{ __('Paid') }} ${{ number_format($t->paid_usd, 2) }} @endif
                            {{ $t->note }}
                            @if ($t->admin) · {{ $t->admin->name }} @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
