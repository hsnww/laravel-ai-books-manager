<!DOCTYPE html>
<html lang="{{ session('locale', 'en') }}" dir="{{ session('locale', 'en') == 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('AI Processor') }} - {{ $bookId }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .loading { display: none; }
        .result-item { margin-bottom: 1rem; padding: 1rem; border-radius: 0.5rem; }
        .success { background-color: #d1fae5; border: 1px solid #10b981; }
        .error { background-color: #fee2e2; border: 1px solid #ef4444; }
        .processing { background-color: #fef3c7; border: 1px solid #f59e0b; }
        
        /* تحسين عرض أسماء الملفات */
        .file-name {
            word-wrap: break-word;
            overflow-wrap: break-word;
            hyphens: auto;
            line-height: 1.4;
        }
        
        /* ملف سبقت معالجته بالنوع واللغة المختارين */
        .file-card.is-done { background: #f0fdf4; border-color: #86efac; }
        .file-card.is-partial { background: #fffbeb; border-color: #fcd34d; }
        .file-card {
            min-height: 80px;
            display: flex;
            flex-direction: column;
        }
        
        /* تحسين مظهر radio buttons */
        .form-radio:checked {
            background-color: #9333ea;
            border-color: #9333ea;
        }
        
        .form-radio:focus {
            ring-color: #9333ea;
        }
        
        /* تحسين مظهر checkboxes */
        .form-checkbox:checked {
            background-color: #9333ea;
            border-color: #9333ea;
        }
        
        .form-checkbox:focus {
            ring-color: #9333ea;
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
                 <!-- Header -->
         <div class="mb-8">
             @include('partials.book-tools-nav', ['bookId' => $bookId, 'active' => 'process'])
             
             <h1 class="text-3xl font-bold text-gray-800 mb-2">
                 <i class="fas fa-brain text-blue-600"></i>
                 {{ __('AI Processor') }}
             </h1>
             <p class="text-gray-600">{{ __('Process extracted texts with AI (Claude or Gemini)') }}</p>
             
             <!-- Book Information -->
             @if($bookInfo)
                 <div class="mt-4 p-4 bg-blue-50 rounded-lg border border-blue-200">
                     <div class="flex items-center space-x-4 rtl:space-x-reverse">
                         <i class="fas fa-book text-blue-600 text-xl"></i>
                         <div>
                             <h3 class="text-lg font-semibold text-blue-800">{{ $bookInfo->title }}</h3>
                             @if($bookInfo->author)
                                 <p class="text-sm text-blue-600">{{ __('Author') }}: {{ $bookInfo->author }}</p>
                             @endif
                             @if($bookInfo->language)
                                 <p class="text-sm text-blue-600">{{ __('Language') }}: {{ $bookInfo->language }}</p>
                             @endif
                         </div>
                     </div>
                 </div>
             @endif
             
             <div class="mt-4">
                 <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm">
                     <i class="fas fa-folder"></i>
                     {{ $bookId }}
                 </span>
             </div>
         </div>

                 <!-- File Selection -->
         <div class="bg-white rounded-lg shadow-md p-6 mb-6">
             <h2 class="text-xl font-semibold mb-4">
                 <i class="fas fa-file-alt text-green-600"></i>
                 {{ __('File Selection') }}
             </h2>
             
             @php
                 $site = app(\App\Services\BookSiteService::class);
                 // اسم مختصر لكل نوع معالجة في شارات الملفات
                 $typeLabels = [
                     'enhance' => __('Enhanced'), 'translate' => __('Translation'), 'summarize' => __('Summary'),
                     'improve_format' => __('Key points'), 'blog_article' => __('Article'), 'extract_info' => __('Book info'),
                     'x_thread' => 'X', 'reading_guide' => __('Reading guide'), 'audience' => __('Audience'), 'glossary' => __('Glossary'),
                 ];
                 $codes = fn (array $languages) => collect($languages)->map(fn ($l) => strtoupper($site->code($l)))->implode('·');
             @endphp

             {{-- ما عولج للكتاب كله (معالجة مدمجة: مقال، معلومات، دليل...) --}}
             @if (! empty($processed['book']))
                 <div class="mb-4 rounded-lg bg-stone-50 border border-stone-200 px-3 py-2 text-sm text-stone-700 flex flex-wrap items-center gap-2">
                     <span class="text-stone-500"><i class="fas fa-book me-1"></i>{{ __('Done for the book (merged):') }}</span>
                     @foreach ($processed['book'] as $type => $languages)
                         <span class="px-2 py-0.5 rounded-full bg-white border border-stone-200 text-xs">
                             <i class="fas fa-check text-green-600 me-0.5"></i>{{ $typeLabels[$type] ?? $type }} <span dir="ltr" class="text-stone-400">{{ $codes($languages) }}</span>
                         </span>
                     @endforeach
                 </div>
             @endif

             <!-- Select All / Deselect All Buttons -->
             <div class="mb-4 flex flex-wrap items-center gap-2">
                 <button type="button" id="selectRemainingBtn" disabled
                         class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg transition duration-200 disabled:opacity-40 disabled:cursor-not-allowed"
                         title="{{ __('Choose a processing type and an output language first') }}">
                     <i class="fas fa-filter me-2"></i>{{ __('Select unprocessed only') }}
                 </button>
                 <span id="processedCounter" class="text-sm text-gray-600 ms-auto"></span>
                 <button type="button" id="selectAllBtn" 
                         class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition duration-200">
                     <i class="fas fa-check-square me-2"></i>
                     {{ __('Select All') }}
                 </button>
                 <button type="button" id="deselectAllBtn" 
                         class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg transition duration-200">
                     <i class="fas fa-square me-2"></i>
                     {{ __('Deselect All') }}
                 </button>
             </div>
             
             <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
                @foreach($files as $file)
                @php
                    // "0004_مدينة_العريش.txt" ← رقم الجزء 4 + العنوان "مدينة العريش"
                    $base = pathinfo($file['filename'], PATHINFO_FILENAME);
                    $number = preg_match('/^(\d+)_(.+)$/u', $base, $m) ? (int) $m[1] : null;
                    $title = str_replace('_', ' ', $number !== null ? $m[2] : $base);
                @endphp
                <div class="border rounded-lg p-3 hover:bg-gray-50 file-card" data-file="{{ $file['filename'] }}">
                    {{-- gap بدل space-x: يعمل في الاتجاهين (space-x لا يعمل مع RTL) --}}
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="selected_files[]" value="{{ $file['filename'] }}"
                               class="form-checkbox mt-1 h-4 w-4 shrink-0 text-blue-600 rounded">
                        <div class="min-w-0 flex-1">
                            {{-- العنوان كاملًا (يلتف على سطرين) بدل قص البايتات الذي كان يقطع الحرف العربي --}}
                            <div class="font-medium text-gray-900 file-name text-base leading-relaxed line-clamp-2" dir="auto" title="{{ $file['filename'] }}">
                                @if ($number !== null)
                                    <span class="text-gray-400 tabular-nums">{{ $number }}.</span>
                                @endif
                                {{ $title }}
                            </div>
                            <div class="text-xs text-gray-500 mt-1">
                                <span dir="ltr">{{ number_format($file['file_size'] / 1024, 1) }} KB</span>
                            </div>
                            {{-- ما سبقت معالجته لهذا الملف: النوع ولغاته --}}
                            @if (! empty($processed['files'][$file['filename']]))
                                <div class="mt-2 flex flex-wrap gap-1">
                                    @foreach ($processed['files'][$file['filename']] as $type => $languages)
                                        <span class="px-1.5 py-0.5 rounded bg-green-50 text-green-800 text-[11px] leading-tight" title="{{ implode(', ', $languages) }}">
                                            {{ $typeLabels[$type] ?? $type }} <span dir="ltr" class="opacity-70">{{ $codes($languages) }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                            <div class="file-status text-xs font-medium mt-1"></div>
                        </div>
                    </label>
                </div>
                @endforeach
            </div>
            
            <div class="text-sm text-gray-600">
                <i class="fas fa-info-circle"></i>
                {{ __('Found') }} {{ count($files) }} {{ __('text files') }}
            </div>
        </div>

        <!-- Processing Statistics -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-chart-bar text-green-600"></i>
                {{ __('Previous Processing Statistics') }}
            </h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Summarized Texts -->
                <div class="bg-gradient-to-r from-purple-500 to-purple-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-compress-alt text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Summary') }}</span>
                    </div>
                    <div class="space-y-1">
                        @if(isset($processingStats['summarized']) && $processingStats['summarized']->count() > 0)
                            @foreach($processingStats['summarized'] as $stat)
                                <div class="text-sm">
                                    {{ $stat->count }} {{ $stat->target_language }}
                                </div>
                            @endforeach
                        @else
                            <div class="text-sm opacity-75">{{ __('No processing found') }}</div>
                        @endif
                    </div>
                </div>

                <!-- Formatting Texts -->
                <div class="bg-gradient-to-r from-orange-500 to-orange-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-list-ul text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Bullet Points') }}</span>
                    </div>
                    <div class="space-y-1">
                        @if(isset($processingStats['formatting']) && $processingStats['formatting']->count() > 0)
                            @foreach($processingStats['formatting'] as $stat)
                                <div class="text-sm">
                                    {{ $stat->count }} {{ $stat->target_language }}
                                </div>
                            @endforeach
                        @else
                            <div class="text-sm opacity-75">{{ __('No processing found') }}</div>
                        @endif
                    </div>
                </div>

                <!-- Translated Texts -->
                <div class="bg-gradient-to-r from-green-500 to-green-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-language text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Translation') }}</span>
                    </div>
                    <div class="space-y-1">
                        @if(isset($processingStats['translated']) && $processingStats['translated']->count() > 0)
                            @foreach($processingStats['translated'] as $stat)
                                <div class="text-sm">
                                    {{ $stat->count }} {{ $stat->target_language }}
                                </div>
                            @endforeach
                        @else
                            <div class="text-sm opacity-75">{{ __('No processing found') }}</div>
                        @endif
                    </div>
                </div>

                <!-- Enhanced Texts -->
                <div class="bg-gradient-to-r from-blue-500 to-blue-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-magic text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Enhancement') }}</span>
                    </div>
                    <div class="space-y-1">
                        @if(isset($processingStats['enhanced']) && $processingStats['enhanced']->count() > 0)
                            @foreach($processingStats['enhanced'] as $stat)
                                <div class="text-sm">
                                    {{ $stat->count }} {{ $stat->target_language }}
                                </div>
                            @endforeach
                        @else
                            <div class="text-sm opacity-75">{{ __('No processing found') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- مزوّد الذكاء الاصطناعي: اختيار صريح لكل معالجة -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-1">
                <i class="fas fa-robot text-blue-600"></i>
                {{ __('AI provider') }}
            </h2>
            <p class="text-sm text-gray-600 mb-4">{{ __('Choose which AI service will process the selected files.') }}</p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($providers as $key => $p)
                    <label class="flex items-start gap-3 rounded-lg border-2 p-4 transition {{ $p['available'] ? 'cursor-pointer hover:bg-gray-50' : 'opacity-50 cursor-not-allowed' }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50">
                        <input type="radio" name="ai_provider" value="{{ $key }}" class="form-radio mt-1 h-4 w-4 shrink-0 text-blue-600"
                               data-label="{{ $p['label'] }}" data-model="{{ $p['model'] }}"
                               @checked($key === $defaultProvider) @disabled(! $p['available'])>
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-900">
                                <i class="fas {{ match ($key) { 'claude' => 'fa-star text-amber-500', 'local' => 'fa-desktop text-emerald-600', default => 'fa-gem text-sky-500' } }}"></i>
                                {{ $p['label'] }}
                                <span class="text-xs font-normal text-gray-500" dir="ltr">{{ $p['model'] }}</span>
                            </div>
                            <div class="text-sm text-gray-600 mt-1">
                                @if (! $p['available'])
                                    {{ __('Not available: API key is not set') }}
                                @elseif ($key === 'claude')
                                    {{ __('Highest quality · higher cost') }}
                                @elseif ($key === 'local')
                                    {{ __('Free · runs on your own machine (slower)') }}
                                @else
                                    {{ __('Good quality · lower cost (about 5× cheaper)') }}
                                @endif
                            </div>
                        </div>
                    </label>
                @endforeach
            </div>
        </div>

        <!-- Processing Options -->
         <div class="bg-white rounded-lg shadow-md p-6 mb-6">
             <h2 class="text-xl font-semibold mb-4">
                 <i class="fas fa-cogs text-purple-600"></i>
                 {{ __('Processing Options') }}
             </h2>
             
             <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                @foreach($processingOptions as $key => $label)
                <div class="border rounded-lg p-3 hover:bg-gray-50 transition duration-200">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="processing_options[]" value="{{ $key }}" 
                               class="form-checkbox h-4 w-4 text-purple-600 focus:ring-purple-500">
                        <div class="font-medium text-gray-900">{{ $label }}</div>
                    </label>
                </div>
                @endforeach
            </div>
            
            <div class="text-sm text-gray-600 mt-2">
                <i class="fas fa-info-circle"></i>
                {{ __('Choose one or more processing types. Book Info and Blog Article will merge all files into one, while Summaries and other types will process each file separately.') }}
            </div>
        </div>

        <!-- Output Method -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-file-export text-indigo-600"></i>
                {{ __('Output Method') }}
            </h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-lg p-3 hover:bg-gray-50 transition duration-200">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="radio" name="output_method" value="single"
                               class="form-radio h-4 w-4 text-indigo-600 focus:ring-indigo-500">
                        <div>
                            <div class="font-medium text-gray-900">{{ __('Single File Output') }}</div>
                            <div class="text-sm text-gray-600">{{ __('Merge all selected files into one output file') }}</div>
                        </div>
                    </label>
                </div>
                
                <div class="border rounded-lg p-3 hover:bg-gray-50 transition duration-200">
                    <label class="flex items-center gap-3 cursor-pointer">
                        {{-- الافتراضي: كل فصل وحده (طلبات صغيرة، ونتائج تظهر فصلًا فصلًا في موقع الكتاب) --}}
                        <input type="radio" name="output_method" value="multiple"
                               class="form-radio h-4 w-4 text-indigo-600 focus:ring-indigo-500" checked>
                        <div>
                            <div class="font-medium text-gray-900">{{ __('Multiple Files Output') }}</div>
                            <div class="text-sm text-gray-600">{{ __('Process each file separately and create individual output files') }}</div>
                        </div>
                    </label>
                </div>
            </div>
            
            <div class="text-sm text-gray-600 mt-2">
                <i class="fas fa-info-circle"></i>
                {{ __('Choose single file for merged processing, multiple files for individual file processing. Multiple processing types always use single file method.') }}
            </div>
        </div>

        <!-- Target Language -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-language text-orange-600"></i>
                {{ __('Select Output Language') }}
            </h2>
            
            <select name="target_language" id="target_language" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <option value="">{{ __('Select Output Language') }}</option>
                @foreach($availableLanguages as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <!-- Process Button -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <div id="providerNotice" class="mb-4 rounded-lg bg-blue-50 border border-blue-200 px-4 py-3 text-blue-900">
                <i class="fas fa-robot me-1"></i>
                {{ __('Processing will use:') }}
                <strong id="providerNoticeName"></strong>
                <span class="text-sm text-blue-700" dir="ltr" id="providerNoticeModel"></span>
            </div>
            <label class="mb-4 flex items-start gap-3 rounded-lg bg-green-50 border border-green-200 px-4 py-3 cursor-pointer">
                <input type="checkbox" id="skipProcessed" checked class="mt-1 h-4 w-4 text-green-600 rounded">
                <span>
                    <span class="font-medium text-green-900">{{ __('Skip previously processed files') }}</span>
                    <span class="block text-sm text-green-800">{{ __('A file that already has this output in this language is skipped: no duplicates and no cost. Untick to process it again and replace its output.') }}</span>
                </span>
            </label>
            <button id="processBtn" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200">
                <i class="fas fa-play me-2"></i>
                {{ __('Start Processing') }}
            </button>
            
            <div id="loading" class="loading mt-4 text-center">
                <div class="inline-flex items-center">
                    <div class="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600 me-3"></div>
                    <span class="text-gray-600">{{ __('Processing...') }}</span>
                </div>
            </div>
        </div>

        <!-- Results -->
        <div id="results" class="bg-white rounded-lg shadow-md p-6" style="display: none;">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-chart-bar text-green-600"></i>
                {{ __('Processing Results') }}
            </h2>
            
            <div id="resultsContent"></div>
        </div>

        <!-- Processing History -->
        <div class="bg-white rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-history text-gray-600"></i>
                تاريخ المعالجات
                <span id="historyCount" class="text-sm text-gray-500 ms-2"></span>
            </h2>
            
            <div id="historyContent" class="space-y-2">
                <div class="text-center text-gray-500">
                    <i class="fas fa-spinner fa-spin"></i>
                    جاري تحميل التاريخ...
                </div>
            </div>
            
            <div id="loadMoreContainer" class="mt-4 text-center" style="display: none;">
                <button id="loadMoreBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                    <i class="fas fa-plus me-2"></i>
                    عرض المزيد
                </button>
            </div>
        </div>
    </div>

         <script>
         // ---- ما سبقت معالجته: تمييز البطاقات، والعداد، و"غير المعالجة فقط" ----
         const processedMap = @json((object) $processed['files']);
         const perFileTypes = @json($perFileTypes);
         const fileCards = Array.from(document.querySelectorAll('.file-card[data-file]'));
         const chosenTypes = () => Array.from(document.querySelectorAll('input[name="processing_options[]"]:checked'))
             .map(cb => cb.value).filter(t => perFileTypes.includes(t));
         const chosenLanguage = () => document.getElementById('target_language').value;
         const doneTypes = (file, types, lang) => types.filter(t => ((processedMap[file] || {})[t] || []).includes(lang));

         function refreshProcessedState() {
             const types = chosenTypes();
             const lang = chosenLanguage();
             const ready = types.length > 0 && lang !== '';
             let done = 0;
             fileCards.forEach(card => {
                 const status = card.querySelector('.file-status');
                 const count = ready ? doneTypes(card.dataset.file, types, lang).length : 0;
                 const full = ready && count === types.length;
                 card.classList.toggle('is-done', full);
                 card.classList.toggle('is-partial', ready && count > 0 && !full);
                 status.className = 'file-status text-xs font-medium mt-1 ' + (full ? 'text-green-700' : 'text-amber-700');
                 status.textContent = full ? @js('✓ ' . __('Already processed')) : (ready && count > 0 ? @js(__('Partly processed')) : '');
                 if (full) done++;
             });
             const counter = document.getElementById('processedCounter');
             counter.textContent = ready
                 ? @js(__(':done of :total files already processed for this type and language')).replace(':done', done).replace(':total', fileCards.length)
                 : '';
             document.getElementById('selectRemainingBtn').disabled = !ready;
         }

         document.getElementById('selectRemainingBtn').addEventListener('click', function () {
             const types = chosenTypes();
             const lang = chosenLanguage();
             fileCards.forEach(card => {
                 card.querySelector('input[name="selected_files[]"]').checked = doneTypes(card.dataset.file, types, lang).length < types.length;
             });
         });
         document.querySelectorAll('input[name="processing_options[]"]').forEach(cb => cb.addEventListener('change', refreshProcessedState));
         document.getElementById('target_language').addEventListener('change', refreshProcessedState);
         refreshProcessedState();

         // نوع ولغة التشغيلة الحالية: لتحديث البطاقات بعد نجاح كل ملف دون إعادة تحميل الصفحة
         let currentRun = { types: [], lang: '' };

         // Select All / Deselect All functionality for files
         document.getElementById('selectAllBtn').addEventListener('click', function() {
             document.querySelectorAll('input[name="selected_files[]"]').forEach(checkbox => {
                 checkbox.checked = true;
             });
         });
         
         document.getElementById('deselectAllBtn').addEventListener('click', function() {
             document.querySelectorAll('input[name="selected_files[]"]').forEach(checkbox => {
                 checkbox.checked = false;
             });
         });
         

         
         // المزوّد المختار: يظهر بوضوح فوق زر البدء ويُرسل مع الطلب
         const selectedProvider = () => document.querySelector('input[name="ai_provider"]:checked');
         const showProvider = () => {
             const p = selectedProvider();
             document.getElementById('providerNoticeName').textContent = p ? p.dataset.label : '—';
             document.getElementById('providerNoticeModel').textContent = p ? `(${p.dataset.model})` : '';
         };
         document.querySelectorAll('input[name="ai_provider"]').forEach(r => r.addEventListener('change', showProvider));
         showProvider();

         // Process files
         document.getElementById('processBtn').addEventListener('click', function() {
            const provider = selectedProvider();
            if (!provider) {
                alert(@js(__('Choose an AI provider first')));
                return;
            }
            const selectedFiles = Array.from(document.querySelectorAll('input[name="selected_files[]"]:checked'))
                .map(cb => cb.value);
            
            const processingOptions = Array.from(document.querySelectorAll('input[name="processing_options[]"]:checked'))
                .map(cb => cb.value);
            
            const outputMethod = document.querySelector('input[name="output_method"]:checked').value;
            
            const targetLanguage = document.getElementById('target_language').value;
            
            if (selectedFiles.length === 0) {
                alert('يرجى اختيار ملف واحد على الأقل');
                return;
            }
            
            if (processingOptions.length === 0) {
                alert('يرجى اختيار نوع معالجة واحد على الأقل');
                return;
            }
            
            // إظهار رسالة تأكيد عند اختيار أنواع متعددة
            if (processingOptions.length > 1) {
                const confirmMessage = `تم اختيار ${processingOptions.length} أنواع معالجة. سيتم معالجتها بالتتالي:\n\n` +
                    processingOptions.map(option => `• ${option}`).join('\n') + 
                    '\n\nملاحظة مهمة:\n• استخراج معلومات الكتاب ومقال المدونة: سيتم دمج جميع الملفات في ملف واحد\n• الملخص والترجمة والتحسين: كل ملف سيتم معالجته منفصلاً\n\nهل تريد المتابعة؟';
                
                if (!confirm(confirmMessage)) {
                    return;
                }
            }

            if (!outputMethod) {
                alert('يرجى اختيار طريقة الإخراج');
                return;
            }
            
            if (!targetLanguage) {
                alert('يرجى اختيار لغة المخرجات');
                return;
            }
            
            currentRun = { types: processingOptions.filter(t => perFileTypes.includes(t)), lang: targetLanguage };

            // Show loading
            document.getElementById('loading').style.display = 'block';
            document.getElementById('processBtn').disabled = true;
            
            // تشغيلة جديدة لكل ضغطة: الخادم يمنع التكرار داخلها فقط
            const runId = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
            let resultsCount = 0;

            // Send request
            const sendBatch = (offset = 0) => {
                fetch('{{ route("ai-processor.process") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        book_id: '{{ $bookId }}',
                        selected_files: selectedFiles,
                        processing_options: processingOptions,
                        output_method: outputMethod,
                        target_language: targetLanguage,
                        ai_provider: provider.value,
                        skip_processed: document.getElementById('skipProcessed').checked,
                        run_id: runId,
                        offset: offset,
                        max_duration_seconds: 60
                    })
                })
                .then(async response => {
                    const raw = await response.text();
                    let data;
                    try {
                        data = raw ? JSON.parse(raw) : {};
                    } catch (e) {
                        throw new Error('Invalid JSON response: ' + raw.slice(0, 200));
                    }

                    if (!response.ok || data.success === false) {
                        const message = (data && (data.error || data.message)) || ('HTTP ' + response.status);
                        throw new Error(message);
                    }

                    return data;
                })
                .then(data => {
                    // Append results
                    if (Array.isArray(data.results) && data.results.length) {
                        resultsCount += data.results.length;
                        const existing = document.getElementById('resultsContent').innerHTML;
                        // Temporarily render new results using the same presenter
                        showResults(data.results);
                        document.getElementById('results').style.display = 'block';
                    }

                    if (data.has_more) {
                        // Continue next batch
                        sendBatch(data.next_offset);
                    } else {
                        // Done
                        document.getElementById('loading').style.display = 'none';
                        document.getElementById('processBtn').disabled = false;
                        loadHistory();
                        // انتهت التشغيلة دون نتائج: نعرض سبب الخادم بدل الاختفاء الصامت
                        if (resultsCount === 0) {
                            alert(data.message || @js(__('Nothing was processed.')));
                        }
                    }
                })
                .catch(error => {
                    document.getElementById('loading').style.display = 'none';
                    document.getElementById('processBtn').disabled = false;
                    console.error('Process request failed:', error);
                    // السبب الفعلي (مثل: رصيد المزوّد، أو خطأ التحقق) بدل رسالة عامة
                    alert(@js(__('Processing failed:')) + '\n' + error.message);
                });
            };

            // Start first batch
            sendBatch(0);
        });
        
        // Show results
        function showResults(results) {
            const resultsDiv = document.getElementById('results');
            const contentDiv = document.getElementById('resultsContent');
            
            let html = '';
            
            results.forEach(result => {
                // ملف نجحت معالجته الآن: يُضاف لما سبقت معالجته فتتحدث بطاقته
                if (result.success && !result.skipped && processedMap !== undefined && currentRun.lang) {
                    processedMap[result.filename] = processedMap[result.filename] || {};
                    currentRun.types.forEach(t => {
                        processedMap[result.filename][t] = processedMap[result.filename][t] || [];
                        if (!processedMap[result.filename][t].includes(currentRun.lang)) processedMap[result.filename][t].push(currentRun.lang);
                    });
                }

                const statusClass = result.success ? 'success' : 'error';
                const statusIcon = result.skipped ? 'fas fa-forward text-gray-500'
                    : (result.success ? 'fas fa-check-circle text-green-600' : 'fas fa-exclamation-circle text-red-600');
                
                html += `
                    <div class="result-item ${statusClass}">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <i class="${statusIcon} me-2"></i>
                                <span class="font-medium">${result.filename}</span>
                            </div>
                            ${result.processing_time ? `<span class="text-sm text-gray-600">${result.processing_time}ms</span>` : ''}
                        </div>
                        
                        ${result.skipped
                            ? `<div class="text-sm text-gray-500">${result.message}</div>`
                            : (result.success
                                ? `<div class="text-sm text-gray-700">تمت المعالجة بنجاح</div>`
                                : `<div class="text-sm text-red-700">${result.error}</div>`)
                        }
                    </div>
                `;
            });
            
            contentDiv.innerHTML = html;
            resultsDiv.style.display = 'block';
            refreshProcessedState();
        }
        
        // Global variables for history pagination
        let historyOffset = 0;
        let historyLimit = 10;
        let allHistory = [];
        
        // Load processing history
        function loadHistory(reset = true) {
            if (reset) {
                historyOffset = 0;
                allHistory = [];
            }
            
            const url = '{{ route("ai-processor.history", $bookId) }}?limit=' + historyLimit + '&offset=' + historyOffset;
            
            fetch(url)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (reset) {
                        allHistory = data.history;
                    } else {
                        allHistory = allHistory.concat(data.history);
                    }
                    
                    showHistory(allHistory, data.total_count, data.has_more);
                    historyOffset += historyLimit;
                }
            })
            .catch(error => {
                console.error('Error loading history:', error);
            });
        }
        
        // Show history
        function showHistory(history, totalCount, hasMore) {
            const contentDiv = document.getElementById('historyContent');
            const countSpan = document.getElementById('historyCount');
            const loadMoreContainer = document.getElementById('loadMoreContainer');
            
            // Update count display
            if (totalCount > 0) {
                countSpan.textContent = `(${history.length} من ${totalCount})`;
            } else {
                countSpan.textContent = '';
            }
            
            if (history.length === 0) {
                                    contentDiv.innerHTML = '<div class="text-center text-gray-500">{{ __("No previous processing") }}</div>';
                loadMoreContainer.style.display = 'none';
                return;
            }
            
            let html = '';
            
            history.forEach(item => {
                const statusClass = item.processing_status === 'success' ? 'text-green-600' : 
                                  item.processing_status === 'failed' ? 'text-red-600' : 'text-yellow-600';
                const statusIcon = item.processing_status === 'success' ? 'fas fa-check-circle' : 
                                 item.processing_status === 'failed' ? 'fas fa-times-circle' : 'fas fa-clock';
                
                html += `
                    <div class="border rounded-lg p-3">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <i class="${statusIcon} ${statusClass} me-2"></i>
                                <span class="font-medium">${item.original_file}</span>
                            </div>
                            <span class="text-sm text-gray-500">${new Date(item.created_at).toLocaleString('ar-SA')}</span>
                        </div>
                        
                        <div class="text-sm text-gray-600">
                            <div>النوع: ${item.processing_type}</div>
                            <div>اللغة: ${item.target_language}</div>
                            ${item.processing_time_seconds ? `<div>الوقت: ${item.processing_time_seconds}s</div>` : ''}
                            ${item.error_message ? `<div class="text-red-600">الخطأ: ${item.error_message}</div>` : ''}
                        </div>
                    </div>
                `;
            });
            
            contentDiv.innerHTML = html;
            
            // Show/hide load more button
            if (hasMore) {
                loadMoreContainer.style.display = 'block';
            } else {
                loadMoreContainer.style.display = 'none';
            }
        }
        
        // Load more history
        document.getElementById('loadMoreBtn').addEventListener('click', function() {
            loadHistory(false); // Don't reset, append to existing
        });
        
        // Load history on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadHistory();
        });
    </script>
</body>
</html> 