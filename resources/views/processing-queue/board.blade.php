{{-- محتوى طابور المعالجة (يُعاد جلبه كل 10 ثوانٍ) --}}
@php
    $duration = fn (?int $s) => $s === null ? '—'
        : \Carbon\CarbonInterval::seconds(max(60, $s))->cascade()->locale(app()->getLocale())->forHumans(['parts' => 2]);
@endphp

{{-- ملخص كل طابور --}}
@if ($queues)
    <section class="grid gap-4 sm:grid-cols-2 mb-6">
        @foreach ($queues as $q)
            <div class="bg-white rounded-xl ring-1 ring-stone-200 p-4">
                <div class="flex items-center gap-2">
                    <i class="fas {{ $q->local ? 'fa-desktop text-emerald-600' : 'fa-cloud text-blue-600' }}"></i>
                    <h2 class="font-semibold text-stone-900">{{ $q->name }}</h2>
                    @if ($q->online === true)
                        <span class="ms-auto text-xs px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700"><i class="fas fa-circle text-[8px] me-1"></i>{{ __('Machine connected') }}</span>
                    @elseif ($q->online === false)
                        <span class="ms-auto text-xs px-2 py-0.5 rounded-full bg-red-50 text-red-700"><i class="fas fa-circle text-[8px] me-1"></i>{{ __('Machine offline: tasks are waiting') }}</span>
                    @endif
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-stone-50 p-2">
                        <dt class="text-xs text-stone-500">{{ __('Tasks left') }}</dt>
                        <dd class="text-xl font-bold tabular-nums text-stone-900">{{ number_format($q->remaining) }}</dd>
                    </div>
                    <div class="rounded-lg bg-stone-50 p-2">
                        <dt class="text-xs text-stone-500">{{ __('Average task') }}</dt>
                        <dd class="text-sm font-semibold text-stone-900 mt-1">{{ $q->avg ? $duration($q->avg) : '—' }}</dd>
                    </div>
                    <div class="rounded-lg bg-stone-50 p-2">
                        <dt class="text-xs text-stone-500">{{ __('Time left (estimate)') }}</dt>
                        <dd class="text-sm font-semibold text-stone-900 mt-1">{{ $q->eta ? '≈ ' . $duration($q->eta) : '—' }}</dd>
                    </div>
                </dl>
                <p class="mt-2 text-xs text-stone-500">
                    {{ trans_choice(':count run|:count runs', $q->runs) }} · {{ __('One task at a time; runs share the queue in turn.') }}
                </p>
            </div>
        @endforeach
    </section>
@endif

{{-- التشغيلات النشطة --}}
@forelse ($runs as $r)
    @php
        $left = $r->waiting + $r->blocked + $r->processing;
        $pct = $r->total ? round(100 * $r->done / $r->total) : 0;
        $failPct = $r->total ? round(100 * $r->failed / $r->total) : 0;
    @endphp
    <article class="bg-white rounded-xl ring-1 ring-stone-200 p-5 mb-4">
        <header class="flex flex-wrap items-start gap-3">
            <div class="flex-1 min-w-0">
                <h2 class="text-lg font-bold text-stone-900 truncate" dir="auto">
                    <a href="{{ route('book-batch.run', [$r->run->book?->book_identify, $r->run->id]) }}" class="hover:text-blue-700">{{ $r->title }}</a>
                    @if ($r->run->isPaused())
                        <span class="ms-1 align-middle px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-medium"><i class="fas fa-pause me-1"></i>{{ __('Paused') }}</span>
                    @endif
                </h2>
                <p class="text-xs text-stone-500 mt-0.5">
                    {{ __('Run') }} #{{ $r->run->id }} · {{ $r->provider }} · {{ __('started :time', ['time' => $r->run->created_at->diffForHumans()]) }}
                </p>
            </div>
            <div class="text-end">
                <p class="text-2xl font-bold tabular-nums text-stone-900">{{ number_format($left) }}</p>
                <p class="text-xs text-stone-500">{{ __('tasks left') }}</p>
            </div>
        </header>

        {{-- شريط التقدم --}}
        <div class="mt-3 h-2 rounded-full bg-stone-100 overflow-hidden flex" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
            <div class="bg-emerald-500" style="width: {{ $pct }}%"></div>
            <div class="bg-red-400" style="width: {{ $failPct }}%"></div>
        </div>
        <p class="mt-1 text-xs text-stone-500 tabular-nums">
            {{ __('Done') }} {{ $r->done }} / {{ $r->total }} ({{ $pct }}%)
            @if ($r->failed) · <span class="text-red-700">{{ __('Failed') }} {{ $r->failed }}</span> @endif
        </p>

        {{-- الآن --}}
        @foreach ($r->now as $t)
            <p class="mt-3 text-sm rounded-lg bg-blue-50 text-blue-900 px-3 py-2">
                <i class="fas fa-spinner fa-spin me-1"></i>
                <strong>{{ __('Now') }}:</strong> {{ $t->type }} · {{ $t->language }}
                @if ($t->file) · <span class="text-blue-800/80" dir="auto">{{ \Illuminate\Support\Str::limit($t->file, 60) }}</span> @endif
                @if ($t->since) <span class="text-xs text-blue-700/70">({{ __('for :time', ['time' => $t->since->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE)]) }})</span> @endif
            </p>
        @endforeach

        {{-- حسب النوع --}}
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-stone-500 border-b border-stone-100">
                        <th class="text-start font-medium py-1.5 pe-2">{{ __('Output') }}</th>
                        <th class="font-medium px-2" title="{{ __('Ready, waiting for their turn') }}">{{ __('In queue') }}</th>
                        <th class="font-medium px-2" title="{{ __('Translations waiting for their source output') }}">{{ __('Waiting for source') }}</th>
                        <th class="font-medium px-2">{{ __('Done') }}</th>
                        <th class="font-medium px-2">{{ __('Failed') }}</th>
                        <th class="text-start font-medium ps-2">{{ __('Languages left') }}</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    @foreach ($r->types as $type)
                        @php $open = $type['waiting'] + $type['blocked'] + $type['processing']; @endphp
                        <tr class="border-b border-stone-50 {{ $open ? '' : 'text-stone-400' }}">
                            <td class="py-1.5 pe-2 font-medium {{ $open ? 'text-stone-900' : '' }}">
                                {{ $type['label'] }}
                                @if ($type['processing']) <i class="fas fa-spinner fa-spin text-blue-500 text-xs ms-1"></i> @endif
                            </td>
                            <td class="text-center px-2">{{ $type['waiting'] ?: '·' }}</td>
                            <td class="text-center px-2">{{ $type['blocked'] ?: '·' }}</td>
                            <td class="text-center px-2 {{ $type['done'] && $open ? 'text-emerald-700' : '' }}">{{ $type['done'] ?: '·' }}</td>
                            <td class="text-center px-2 {{ $type['failed'] ? 'text-red-700' : '' }}">{{ $type['failed'] ?: '·' }}</td>
                            <td class="ps-2 text-xs text-stone-600">
                                @foreach ($type['languages'] as $language => $n)
                                    <span class="inline-block me-1 mb-0.5 px-1.5 py-0.5 rounded bg-stone-100">{{ $language }} {{ $n }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </article>
@empty
    <div class="bg-white rounded-xl ring-1 ring-stone-200 p-10 text-center text-stone-500">
        <i class="fas fa-check-circle text-3xl text-emerald-500"></i>
        <p class="mt-2 font-medium text-stone-700">{{ __('Nothing in the queue') }}</p>
        <p class="text-sm">{{ __('No batch run is waiting or being processed.') }}</p>
    </div>
@endforelse

{{-- انتهت مؤخرًا --}}
@if ($recent->isNotEmpty())
    <section class="mt-6">
        <h2 class="text-sm font-semibold text-stone-700 mb-2">{{ __('Finished in the last 24 hours') }}</h2>
        <ul class="bg-white rounded-xl ring-1 ring-stone-200 divide-y divide-stone-100 text-sm">
            @foreach ($recent as $f)
                <li>
                    <a href="{{ route('book-batch.run', [$f->run->book?->book_identify, $f->run->id]) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 hover:bg-stone-50">
                        <span class="font-medium text-stone-900 truncate" dir="auto">{{ $f->title }}</span>
                        <span class="text-xs text-stone-500">#{{ $f->run->id }} · {{ $f->provider }} · {{ $f->run->updated_at->diffForHumans() }}</span>
                        <span class="ms-auto text-xs px-2 py-0.5 rounded-full tabular-nums {{ $f->run->status === 'cancelled' ? 'bg-stone-100 text-stone-600' : ($f->run->tasks_failed ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700') }}">
                            {{ $f->run->status === 'cancelled' ? __('Cancelled') : '' }}
                            {{ $f->run->tasks_done }}/{{ $f->run->tasks_total - $f->run->tasks_skipped }}
                            @if ($f->run->tasks_failed) · {{ __('Failed') }} {{ $f->run->tasks_failed }} @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif

<p class="mt-4 text-xs text-stone-400">{{ __('Updated') }} {{ $checkedAt->format('H:i:s') }}</p>
