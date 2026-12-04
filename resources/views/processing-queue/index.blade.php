@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Processing queue') }} · {{ \App\Support\Site::name() }}</title>
    @include('partials.fonts')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header active="dashboard" />

<main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 py-8"
      x-data="{
          refreshing: false,
          async refresh() {
              if (document.hidden) return;
              this.refreshing = true;
              try {
                  const r = await fetch(@js(route('processing-queue', ['partial' => 1])), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                  if (r.ok) this.$refs.board.innerHTML = await r.text();
              } catch (e) {} finally { this.refreshing = false; }
          },
      }"
      x-init="setInterval(() => refresh(), 10000)">

    <header class="mb-6 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-0">
            <p class="text-sm text-stone-500"><a href="{{ route('dashboard') }}" class="hover:underline">{{ __('Dashboard') }}</a></p>
            <h1 class="mt-1 text-2xl sm:text-3xl font-bold text-stone-900"><i class="fas fa-list-ol me-2 text-blue-600"></i>{{ __('Processing queue') }}</h1>
            <p class="mt-1 text-stone-600 text-sm">{{ __('Batch runs for all books: what is waiting, what is being processed now, and roughly how long is left. The page refreshes itself.') }}</p>
        </div>
        <button type="button" @click="refresh()" class="px-3 py-2 rounded-lg bg-white ring-1 ring-stone-300 text-sm hover:bg-stone-50">
            <i class="fas fa-sync" :class="refreshing && 'fa-spin'"></i> {{ __('Refresh') }}
        </button>
    </header>

    <div x-ref="board">
        @include('processing-queue.board')
    </div>
</main>

<x-site-footer />
</body>
</html>
