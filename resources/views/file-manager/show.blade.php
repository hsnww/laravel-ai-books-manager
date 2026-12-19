<!DOCTYPE html>
<html lang="{{ session('locale', 'en') }}" dir="{{ session('locale', 'en') == 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Text File Management') }} - {{ $bookId }}</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <style>
        
        .file-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: transform 0.2s;
        }
        
        .file-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        
        .file-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            border-radius: 10px 10px 0 0;
        }
        
        .file-content {
            padding: 20px;
        }
        
        .word-count {
            background: #e3f2fd;
            color: #1976d2;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.9em;
        }
        
        .file-size {
            background: #f3e5f5;
            color: #7b1fa2;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.9em;
        }
        
        .btn-action {
            margin: 5px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .modal-content {
            border-radius: 15px;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .text-editor {
            min-height: 400px;
            font-family: 'Courier New', monospace;
            direction: {{ session('locale', 'en') == 'ar' ? 'rtl' : 'ltr' }};
            text-align: {{ session('locale', 'en') == 'ar' ? 'right' : 'left' }};
        }
        
        .drag-handle {
            cursor: move;
            color: #6c757d;
        }
        
        .reorder-item {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: move;
        }
        
        .reorder-item:hover {
            border-color: #667eea;
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
        }
        
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            color: #667eea;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 0.9em;
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <!-- Header -->
        <div class="mb-8">
            @include('partials.book-tools-nav', ['bookId' => $bookId, 'active' => 'files'])
            
            <h1 class="text-3xl font-bold text-gray-800 mb-2">
                <i class="fas fa-folder-open text-blue-600"></i>
                {{ __('Text File Management') }}
            </h1>
            <p class="text-gray-600">{{ __('Manage and organize text files extracted from the book') }}</p>
            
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

        {{-- كتاب نصي لم يُقسَّم بعد: ملفات الفصول تُنشأ من صفحة الاستيراد، أو ملفًا واحدًا هنا للتقسيم اليدوي --}}
        @if ($sourceText ?? null)
            <div class="bg-amber-50 border border-amber-200 rounded-lg p-6 mb-6">
                <h2 class="text-lg font-semibold text-amber-900 mb-2">
                    <i class="fas fa-info-circle"></i> {{ __('This book has not been split into chapters yet') }}
                </h2>
                <p class="text-sm text-amber-800 mb-4">
                    {{ __('The original text file exists (:file) but no chapter files were created from it. Split it on the import page, or copy it here as one file and split it manually with #####.', ['file' => basename($sourceText)]) }}
                </p>
                @if (session('error'))
                    <p class="text-sm text-red-700 mb-3">{{ session('error') }}</p>
                @endif
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('book-import.show', $bookId) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                        <i class="fas fa-file-alt"></i> {{ __('Split the text on the import page') }}
                    </a>
                    <form method="POST" action="{{ route('file-manager.import-whole', $bookId) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-white border border-amber-300 text-amber-900 hover:bg-amber-100">
                            <i class="fas fa-copy"></i> {{ __('Copy the whole text here as one file') }}
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <!-- Statistics -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-chart-bar text-green-600"></i>
                {{ __('File Statistics') }}
            </h2>
            
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="bg-gradient-to-r from-blue-500 to-blue-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-file-alt text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Total Files') }}</span>
                    </div>
                    <div class="text-2xl font-bold" id="totalFiles">0</div>
                </div>
                
                <div class="bg-gradient-to-r from-green-500 to-green-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-font text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Total Words') }}</span>
                    </div>
                    <div class="text-2xl font-bold" id="totalWords">0</div>
                </div>
                
                <div class="bg-gradient-to-r from-purple-500 to-purple-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-weight text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Total Size') }}</span>
                    </div>
                    <div class="text-2xl font-bold" id="totalSize">0 KB</div>
                </div>
                
                <div class="bg-gradient-to-r from-orange-500 to-orange-600 rounded-lg p-4 text-white">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-exclamation-triangle text-2xl"></i>
                        <span class="text-sm opacity-90">{{ __('Empty Files') }}</span>
                    </div>
                    <div class="text-2xl font-bold" id="emptyFiles">0</div>
                </div>
            </div>
        </div>

        <!-- Actions Bar -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4">
                <i class="fas fa-tools text-purple-600"></i>
                {{ __('Management Tools') }}
            </h2>
            
            <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
                <button class="bg-violet-600 hover:bg-violet-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200 flex items-center justify-center" onclick="showTitlesModal()">
                    <i class="fas fa-magic me-2"></i>
                    {{ __('Rename chapters') }}
                </button>

                <button class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200 flex items-center justify-center" onclick="showMergeModal()">
                    <i class="fas fa-object-group me-2"></i>
                    {{ __('Merge Files') }}
                </button>
                
                <button class="bg-yellow-600 hover:bg-yellow-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200 flex items-center justify-center" onclick="showReorderModal()">
                    <i class="fas fa-sort me-2"></i>
                    {{ __('Reorder') }}
                </button>
                
                <button class="bg-red-600 hover:bg-red-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200 flex items-center justify-center" onclick="showDeleteModal()">
                    <i class="fas fa-trash me-2"></i>
                    {{ __('Multiple Delete') }}
                </button>
                
                <button class="bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200 flex items-center justify-center" onclick="downloadAll()">
                    <i class="fas fa-download me-2"></i>
                    {{ __('Download All') }}
                </button>
            </div>
        </div>

        <!-- Files List -->
        <div id="filesContainer" class="space-y-4">
            <!-- Files will be loaded here -->
        </div>
    </div>

    <!-- Edit File Modal -->
    <div id="editModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-6xl shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-edit text-blue-600 me-2"></i>
                        {{ __('Edit File') }}: <span id="editFileName" class="font-semibold"></span>
                    </h3>
                    <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div class="flex justify-between items-center mb-4">
                    <div class="bg-blue-50 text-blue-700 px-3 py-2 rounded-lg text-sm">
                        <i class="fas fa-font me-1"></i>
                        {{ __('Word Count') }}: <span id="wordCount" class="font-semibold">0</span>
                    </div>
                    <button onclick="copyToClipboard()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg text-sm transition duration-200">
                        <i class="fas fa-copy me-1"></i>
                        {{ __('Copy Text') }}
                    </button>
                </div>
                
                <textarea id="editContent" class="w-full h-96 p-4 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent font-mono text-sm text-editor"></textarea>
                
                <div class="flex justify-end space-x-3 rtl:space-x-reverse mt-4">
                    <button onclick="closeEditModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg transition duration-200">
                        {{ __('Cancel') }}
                    </button>
                    <button onclick="saveFile()" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-save me-2"></i>
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Split File Modal -->
    <div id="splitModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-scissors text-yellow-600 me-2"></i>
                        {{ __('Split File') }}
                    </h3>
                    <button onclick="closeSplitModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Split Marker') }}:</label>
                    <input type="text" id="splitMarker" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" value="#####" placeholder="{{ __('Split Marker') }}">
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Split Preview') }}:</label>
                    <div id="splitPreview" class="border border-gray-300 rounded-lg p-3 max-h-60 overflow-y-auto bg-gray-50">
                        <!-- Preview will be shown here -->
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 rtl:space-x-reverse">
                    <button onclick="closeSplitModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition duration-200">
                        {{ __('Cancel') }}
                    </button>
                    <button onclick="previewSplit()" class="bg-yellow-600 hover:bg-yellow-700 text-white px-4 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-eye me-1"></i>
                        {{ __('Preview') }}
                    </button>
                    <button onclick="splitFileExecute()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-scissors me-1"></i>
                        {{ __('Split') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Merge Files Modal -->
    <div id="mergeModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-2xl shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-object-group text-blue-600 me-2"></i>
                        {{ __('Merge Files') }}
                    </h3>
                    <button onclick="closeMergeModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Choose files to merge') }}:</label>
                    <select id="filesToMerge" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" multiple size="8">
                        <!-- Files will be loaded here -->
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Merged file title') }}:</label>
                    <input type="text" id="mergedTitle" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" placeholder="{{ __('Enter merged file title') }}">
                </div>
                
                <div class="flex justify-end space-x-3 rtl:space-x-reverse">
                    <button onclick="closeMergeModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition duration-200">
                        {{ __('Cancel') }}
                    </button>
                    <button onclick="mergeFiles()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-object-group me-1"></i>
                        {{ __('Merge') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Reorder Modal -->
    <div id="reorderModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-4xl shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-sort text-yellow-600 me-2"></i>
                        {{ __('Reorder Chapters') }}
                    </h3>
                    <button onclick="closeReorderModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div id="reorderContainer" class="space-y-3 max-h-96 overflow-y-auto">
                    <!-- Reorder items will be loaded here -->
                </div>
                
                <div class="flex justify-end space-x-3 rtl:space-x-reverse mt-4">
                    <button onclick="closeReorderModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition duration-200">
                        {{ __('Cancel') }}
                    </button>
                    <button onclick="reorderChapters()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-sort me-1"></i>
                        {{ __('Reorder') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Rename Chapters Modal -->
    <div id="titlesModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-10 mx-auto p-5 border w-11/12 max-w-4xl shadow-lg rounded-md bg-white">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-lg font-medium text-gray-900">
                    <i class="fas fa-magic text-violet-600 me-2"></i>{{ __('Rename chapters') }}
                </h3>
                <button onclick="hideModal('titlesModal')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
            </div>

            <p class="text-sm text-gray-600 mb-3">{{ __('Edit the titles by hand, or let AI read the start of each file and suggest a descriptive title. The chapter number stays the same, and summaries, translations and other outputs stay linked to their chapters.') }}</p>

            <div class="flex flex-wrap items-center gap-2 mb-3">
                <button id="titlesSuggestBtn" onclick="suggestTitles()" class="bg-violet-600 hover:bg-violet-700 text-white px-4 py-2 rounded-lg text-sm disabled:opacity-50">
                    <i class="fas fa-magic me-1"></i><span>{{ __('Suggest titles with AI') }}</span>
                </button>
                <button id="titlesRestoreBtn" onclick="restoreTitles()" class="bg-white hover:bg-violet-50 text-violet-700 border border-violet-300 px-4 py-2 rounded-lg text-sm disabled:opacity-50" title="{{ __('For titles shown as separated letters (a diacritized title): recovers the real title from the first lines of the chapter. No AI.') }}">
                    <i class="fas fa-spell-check me-1"></i><span>{{ __('Fix separated-letter titles') }}</span>
                </button>
                <button onclick="resetTitles()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-3 py-2 rounded-lg text-sm">
                    <i class="fas fa-undo me-1"></i>{{ __('Restore the previous titles') }}
                </button>
                <span id="titlesNote" class="text-xs text-violet-800"></span>
            </div>

            <div id="titlesLinked" class="hidden text-xs text-blue-800 bg-blue-50 border border-blue-200 rounded-lg p-2 mb-3"></div>

            <div id="titlesContainer" class="space-y-2 max-h-[60vh] overflow-y-auto"></div>

            <div class="flex justify-end gap-3 mt-4">
                <button onclick="hideModal('titlesModal')" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">{{ __('Cancel') }}</button>
                <button id="titlesApplyBtn" onclick="applyTitles()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg disabled:opacity-50">
                    <i class="fas fa-check me-1"></i>{{ __('Rename files') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div id="deleteModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-red-600">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        {{ __('Multiple Delete') }}
                    </h3>
                    <button onclick="closeDeleteModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Choose files to delete') }}:</label>
                    <div id="deleteFilesContainer" class="space-y-2 max-h-60 overflow-y-auto">
                        <!-- Files will be loaded here -->
                    </div>
                </div>
                
                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-yellow-600 me-2"></i>
                        <span class="text-sm text-yellow-800 font-medium">{{ __('Warning') }}:</span>
                    </div>
                    <p class="text-sm text-yellow-700 mt-1">{{ __('A backup will be created before deletion') }}</p>
                </div>
                
                <div class="flex justify-end space-x-3 rtl:space-x-reverse">
                    <button onclick="closeDeleteModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition duration-200">
                        {{ __('Cancel') }}
                    </button>
                    <button onclick="deleteMultipleFiles()" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg transition duration-200">
                        <i class="fas fa-trash me-1"></i>
                        {{ __('Delete Selected') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    
    <script>
        let files = [];
        let currentFile = null;
        
        // Load files on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadFiles();
        });
        
        // Modal functions
        function showModal(modalId) {
            document.getElementById(modalId).classList.remove('hidden');
        }
        
        function hideModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }
        
        function closeEditModal() {
            hideModal('editModal');
        }
        
        function closeSplitModal() {
            hideModal('splitModal');
        }
        
        function closeMergeModal() {
            hideModal('mergeModal');
        }
        
        function closeReorderModal() {
            hideModal('reorderModal');
        }
        
        function closeDeleteModal() {
            hideModal('deleteModal');
        }
        
        // Load files from server
        function loadFiles() {
            fetch(`/file-manager/{{ $bookId }}/files`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        files = data.files;
                        renderFiles();
                        updateStats();
                    }
                })
                .catch(error => {
                    console.error('Error loading files:', error);
                    showAlert('{{ __("Error loading files") }}', 'danger');
                });
        }
        
        // Render files in the container
        function renderFiles() {
            const container = document.getElementById('filesContainer');
            container.innerHTML = '';
            
            // Create a grid wrapper
            const gridWrapper = document.createElement('div');
            gridWrapper.className = 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6';
            
            files.forEach(file => {
                const fileCard = createFileCard(file);
                gridWrapper.appendChild(fileCard);
            });
            
            container.appendChild(gridWrapper);
        }
        
        // Create file card
        function createFileCard(file) {
            const card = document.createElement('div');
            card.className = 'bg-white rounded-lg shadow-md p-6 hover:shadow-lg transition-shadow duration-200';
            
            // Truncate filename to 20 characters
            const displayName = file.filename.length > 20 ? file.filename.substring(0, 20) + '...' : file.filename;
            
            card.innerHTML = `
                <div class="flex justify-between items-center mb-4">
                    <h6 class="text-lg font-semibold text-gray-800" title="${file.filename}">
                        <i class="fas fa-file-alt text-blue-600 me-2"></i>
                        ${displayName}
                    </h6>
                    <div class="flex items-center">
                        <input class="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 rounded focus:ring-blue-500" 
                               type="checkbox" value="${file.filename}" id="check_${file.filename}">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div class="bg-blue-50 text-blue-700 px-3 py-2 rounded-lg text-sm">
                        <i class="fas fa-font me-1"></i>
                        ${file.word_count} {{ __('words') }}
                    </div>
                    <div class="bg-purple-50 text-purple-700 px-3 py-2 rounded-lg text-sm">
                        <i class="fas fa-weight-hanging me-1"></i>
                        ${formatFileSize(file.file_size)}
                    </div>
                </div>
                
                <div class="grid grid-cols-3 gap-2">
                    <button class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium py-2 px-3 rounded-lg transition duration-200 flex items-center justify-center" onclick="editFile('${file.filename}')">
                        <i class="fas fa-edit me-1"></i>
                        {{ __('Edit File') }}
                    </button>
                    <button class="bg-yellow-600 hover:bg-yellow-700 text-white text-sm font-medium py-2 px-3 rounded-lg transition duration-200 flex items-center justify-center" onclick="splitFile('${file.filename}')">
                        <i class="fas fa-scissors me-1"></i>
                        {{ __('Split File') }}
                    </button>
                    <button class="bg-red-600 hover:bg-red-700 text-white text-sm font-medium py-2 px-3 rounded-lg transition duration-200 flex items-center justify-center" onclick="deleteFile('${file.filename}')">
                        <i class="fas fa-trash me-1"></i>
                        {{ __('Delete') }}
                    </button>
                </div>
            `;
            return card;
        }
        
        // Update statistics
        function updateStats() {
            const totalFiles = files.length;
            const totalWords = files.reduce((sum, file) => sum + file.word_count, 0);
            const totalSize = files.reduce((sum, file) => sum + file.file_size, 0);
            const emptyFiles = files.filter(file => file.word_count === 0).length;
            
            document.getElementById('totalFiles').textContent = totalFiles;
            document.getElementById('totalWords').textContent = totalWords.toLocaleString();
            document.getElementById('totalSize').textContent = Math.round(totalSize / 1024);
            document.getElementById('emptyFiles').textContent = emptyFiles;
        }
        
        // Edit file
        function editFile(filename) {
            const file = files.find(f => f.filename === filename);
            if (file) {
                currentFile = file;
                document.getElementById('editFileName').textContent = filename;
                document.getElementById('editContent').value = file.content;
                document.getElementById('wordCount').textContent = file.word_count;
                
                showModal('editModal');
            }
        }
        
        // Save file
        function saveFile() {
            if (!currentFile) return;
            
            const content = document.getElementById('editContent').value;
            
            fetch('/file-manager/edit-file', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    book_id: '{{ $bookId }}',
                    filename: currentFile.filename,
                    content: content
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                    hideModal('editModal');
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error saving file:', error);
                showAlert('{{ __("Error saving file") }}', 'danger');
            });
        }
        
        // Split file
        function splitFile(filename) {
            console.log('splitFile called with filename:', filename);
            currentFile = files.find(f => f.filename === filename);
            console.log('currentFile found:', currentFile);
            if (currentFile) {
                showModal('splitModal');
            } else {
                console.error('File not found:', filename);
                showAlert('{{ __("File not found") }}', 'danger');
            }
        }
        
        // Preview split
        function previewSplit() {
            if (!currentFile) return;
            
            const marker = document.getElementById('splitMarker').value;
            const content = currentFile.content;
            const sections = content.split(marker);
            const validSections = sections.filter(section => section.trim().length > 0);
            
            const preview = document.getElementById('splitPreview');
            preview.innerHTML = `
                <h6 class="font-semibold mb-2">{{ __('File will be split into') }} ${validSections.length} {{ __('chapters') }}:</h6>
                <ul class="space-y-1">
                    ${validSections.map((section, index) => {
                        const lines = section.split('\n');
                        const title = lines[0].trim();
                        return `<li class="text-sm"><strong>${index + 1}.</strong> ${title} (${section.split(' ').length} {{ __('words') }})</li>`;
                    }).join('')}
                </ul>
            `;
        }
        
        // Execute split (reset: تأكيد حذف مخرجات كتاب معالَج وخيارات إعادة معالجته)
        function splitFileExecute(reset = null) {
            if (!currentFile) {
                console.error('No current file selected');
                showAlert('{{ __("File not found") }}', 'danger');
                return;
            }
            
            const marker = document.getElementById('splitMarker').value;
            const requestData = {
                book_id: '{{ $bookId }}',
                filename: currentFile.filename,
                marker: marker,
                ...(reset ? { reset } : {})
            };
            
            console.log('Sending split request:', requestData);
            
            fetch('/file-manager/split-file', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(requestData)
            })
            .then(response => {
                console.log('Response status:', response.status);
                return response.json();
            })
            .then(async data => {
                console.log('Response data:', data);
                if (data.needs_reset) {
                    // الكتاب معالَج: تحذير بما سيُحذف، ثم إعادة الطلب بالتأكيد
                    const confirmed = await outputsResetDialog(data.reset);
                    if (confirmed) splitFileExecute(confirmed);
                    return;
                }
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                    hideModal('splitModal');
                    if (data.run_url) setTimeout(() => { window.location.href = data.run_url; }, 2500);
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error splitting file:', error);
                showAlert('{{ __("Error splitting file") }}', 'danger');
            });
        }
        
        // Show merge modal
        function showMergeModal() {
            const select = document.getElementById('filesToMerge');
            select.innerHTML = '';
            
            files.forEach(file => {
                const option = document.createElement('option');
                option.value = file.filename;
                option.textContent = file.filename;
                select.appendChild(option);
            });
            
            showModal('mergeModal');
        }
        
        // Merge files
        function mergeFiles() {
            const selectedFiles = Array.from(document.getElementById('filesToMerge').selectedOptions).map(option => option.value);
            const newTitle = document.getElementById('mergedTitle').value;
            
            if (selectedFiles.length < 2) {
                showAlert('{{ __("Please select at least two files to merge") }}', 'warning');
                return;
            }
            
            if (!newTitle) {
                showAlert('{{ __("Please enter a title for the merged file") }}', 'warning');
                return;
            }
            
            fetch('/file-manager/merge-files', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    book_id: '{{ $bookId }}',
                    files_to_merge: selectedFiles,
                    new_title: newTitle
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                    hideModal('mergeModal');
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error merging files:', error);
                showAlert('{{ __("Error merging files") }}', 'danger');
            });
        }
        
        // Show reorder modal
        function showReorderModal() {
            const container = document.getElementById('reorderContainer');
            container.innerHTML = '';
            
            files.forEach((file, index) => {
                const order = extractOrder(file.filename);
                const displayName = file.filename.length > 40 ? file.filename.substring(0, 40) + '...' : file.filename;
                const item = document.createElement('div');
                item.className = 'bg-white border border-gray-300 rounded-lg p-4 flex justify-between items-center';
                item.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-grip-vertical text-gray-400 me-3 cursor-move"></i>
                        <strong class="text-gray-800" title="${file.filename}">${displayName}</strong>
                    </div>
                    <div>
                        <input type="number" class="w-20 px-2 py-1 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 focus:border-transparent" 
                               value="${order}" min="1" max="9999" 
                               onchange="updateOrder('${file.filename}', this.value)">
                    </div>
                `;
                container.appendChild(item);
            });
            
            // Initialize sortable
            new Sortable(container, {
                animation: 150,
                ghostClass: 'opacity-50'
            });
            
            showModal('reorderModal');
        }
        
        // Extract order from filename
        function extractOrder(filename) {
            const match = filename.match(/^(\d+)_/);
            return match ? parseInt(match[1]) : 9999;
        }
        
        // Update order
        function updateOrder(filename, newOrder) {
            // This will be handled in the reorder function
        }
        
        // Reorder chapters
        function reorderChapters() {
            const items = document.querySelectorAll('#reorderContainer > div');
            const reorderData = [];
            
            items.forEach((item, index) => {
                const filename = item.querySelector('strong').textContent;
                const newOrder = parseInt(item.querySelector('input').value);
                
                reorderData.push({
                    filename: filename,
                    new_order: newOrder
                });
            });
            
            fetch('/file-manager/reorder-chapters', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    book_id: '{{ $bookId }}',
                    reorder_data: reorderData
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                    hideModal('reorderModal');
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error reordering chapters:', error);
                showAlert('{{ __("Error reordering chapters") }}', 'danger');
            });
        }
        
        // ===== إعادة تسمية الفصول (يدويًا أو بعناوين ذكية) =====
        let titleRows = []; // [{file, number, title, original}]
        const titlesUrl = @js(route('file-manager.titles', $bookId));
        const csrf = () => document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        function showTitlesModal() {
            document.getElementById('titlesNote').textContent = '';
            document.getElementById('titlesContainer').innerHTML = '<p class="text-sm text-gray-500"><i class="fas fa-spinner fa-spin me-1"></i>{{ __('Loading...') }}</p>';
            showModal('titlesModal');
            fetch(titlesUrl, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    titleRows = data.files.map(f => ({ ...f, original: f.title }));
                    const linked = document.getElementById('titlesLinked');
                    linked.classList.toggle('hidden', !data.linked_outputs);
                    linked.textContent = @js(__('This book has :count processing outputs; they will follow their files after renaming.')).replace(':count', data.linked_outputs);
                    renderTitles();
                })
                .catch(() => showAlert(@js(__('Error loading files')), 'danger'));
        }

        function renderTitles() {
            const container = document.getElementById('titlesContainer');
            container.innerHTML = '';
            titleRows.forEach((row, i) => {
                const div = document.createElement('div');
                div.className = 'flex items-center gap-3 p-2 rounded-lg ' + (row.title !== row.original ? 'bg-violet-50 ring-1 ring-violet-200' : 'bg-gray-50');

                const num = document.createElement('span');
                num.className = 'shrink-0 w-12 text-center text-xs font-semibold text-gray-500 tabular-nums';
                num.textContent = row.number ?? '—';

                const body = document.createElement('div');
                body.className = 'min-w-0 flex-1';
                const input = document.createElement('input');
                input.type = 'text';
                input.maxLength = 200;
                input.dir = 'auto';
                input.value = row.title;
                input.disabled = row.number === null;
                input.className = 'w-full rounded-md border border-gray-300 px-2 py-1 text-sm focus:border-violet-500 focus:ring-violet-500';
                input.addEventListener('input', () => {
                    row.title = input.value;
                    div.className = 'flex items-center gap-3 p-2 rounded-lg ' + (row.title !== row.original ? 'bg-violet-50 ring-1 ring-violet-200' : 'bg-gray-50');
                });
                const old = document.createElement('p');
                old.className = 'mt-0.5 text-[11px] text-gray-400 truncate';
                old.dir = 'ltr';
                old.textContent = row.file;

                body.append(input, old);
                div.append(num, body);
                container.appendChild(div);
            });
        }

        function resetTitles() {
            titleRows.forEach(r => r.title = r.original);
            document.getElementById('titlesNote').textContent = '';
            renderTitles();
        }

        async function restoreTitles() {
            const btn = document.getElementById('titlesRestoreBtn');
            btn.disabled = true;
            btn.querySelector('i').className = 'fas fa-spinner fa-spin me-1';
            try {
                const res = await fetch(titlesUrl + '/restore', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || @js(__('Could not get titles.')));
                let changed = 0;
                titleRows.forEach(r => {
                    const t = data.titles?.[r.file];
                    if (t && r.number !== null && t !== r.title) { r.title = t; changed++; }
                });
                let note = @js(__(':count titles recovered from the chapter text — review them, then rename.')).replace(':count', changed);
                if (data.unresolved) {
                    note += ' ' + @js(__(':count still look separated: fix them by hand or with AI.')).replace(':count', data.unresolved);
                }
                document.getElementById('titlesNote').textContent = note;
                renderTitles();
            } catch (e) {
                showAlert(e.message, 'danger');
            } finally {
                btn.disabled = false;
                btn.querySelector('i').className = 'fas fa-spell-check me-1';
            }
        }

        async function suggestTitles() {
            const btn = document.getElementById('titlesSuggestBtn');
            btn.disabled = true;
            btn.querySelector('i').className = 'fas fa-spinner fa-spin me-1';
            try {
                const res = await fetch(titlesUrl + '/suggest', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || @js(__('Could not get titles.')));
                let changed = 0;
                titleRows.forEach(r => {
                    const t = data.titles?.[r.file];
                    if (t && r.number !== null && t !== r.title) { r.title = t; changed++; }
                });
                document.getElementById('titlesNote').textContent = @js(__(':count titles updated by')).replace(':count', changed) + ' ' + data.provider + ' — ' + @js(__('review them, then rename.'));
                renderTitles();
            } catch (e) {
                showAlert(e.message, 'danger');
            } finally {
                btn.disabled = false;
                btn.querySelector('i').className = 'fas fa-magic me-1';
            }
        }

        async function applyTitles() {
            const titles = {};
            titleRows.forEach(r => { if (r.number !== null && r.title.trim() && r.title !== r.original) titles[r.file] = r.title.trim(); });
            if (!Object.keys(titles).length) { hideModal('titlesModal'); return; }

            const btn = document.getElementById('titlesApplyBtn');
            btn.disabled = true;
            try {
                const res = await fetch(titlesUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ titles }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || @js(__('Renaming failed.')));
                showAlert(data.message, 'success');
                hideModal('titlesModal');
                loadFiles();
            } catch (e) {
                showAlert(e.message, 'danger');
            } finally {
                btn.disabled = false;
            }
        }

        // Show delete modal
        function showDeleteModal() {
            const container = document.getElementById('deleteFilesContainer');
            container.innerHTML = '';
            
            files.forEach(file => {
                const displayName = file.filename.length > 35 ? file.filename.substring(0, 35) + '...' : file.filename;
                const div = document.createElement('div');
                div.className = 'flex items-center space-x-3 rtl:space-x-reverse p-2 bg-gray-50 rounded-lg';
                div.innerHTML = `
                    <input class="w-4 h-4 text-red-600 bg-gray-100 border-gray-300 rounded focus:ring-red-500" 
                           type="checkbox" value="${file.filename}" id="delete_${file.filename}">
                    <label class="text-sm text-gray-700 cursor-pointer" for="delete_${file.filename}" title="${file.filename}">
                        ${displayName} (${file.word_count} {{ __('words') }})
                    </label>
                `;
                container.appendChild(div);
            });
            
            showModal('deleteModal');
        }
        
        // Delete multiple files
        function deleteMultipleFiles() {
            const selectedFiles = Array.from(document.querySelectorAll('#deleteFilesContainer input:checked')).map(input => input.value);
            
            if (selectedFiles.length === 0) {
                showAlert('{{ __("Please select at least one file to delete") }}', 'warning');
                return;
            }
            
            if (!confirm(`{{ __('Are you sure you want to delete') }} ${selectedFiles.length} {{ __('files') }}?`)) {
                return;
            }
            
            fetch('/file-manager/delete-multiple', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    book_id: '{{ $bookId }}',
                    filenames: selectedFiles
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                    hideModal('deleteModal');
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error deleting files:', error);
                showAlert('{{ __("Error deleting files") }}', 'danger');
            });
        }
        
        // Delete single file
        function deleteFile(filename) {
            if (!confirm(`{{ __('Are you sure you want to delete the file') }} ${filename}?`)) {
                return;
            }
            
            fetch('/file-manager/delete-multiple', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    book_id: '{{ $bookId }}',
                    filenames: [filename]
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    loadFiles(); // Reload files
                } else {
                    showAlert(data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error deleting file:', error);
                showAlert('{{ __("Error deleting file") }}', 'danger');
            });
        }
        
        // Download all files
        function downloadAll() {
            // Create a zip file with all text files
            // This would require additional backend implementation
            showAlert('{{ __("This feature will be added soon") }}', 'info');
        }
        
        // Copy to clipboard
        function copyToClipboard() {
            const textarea = document.getElementById('editContent');
            textarea.select();
            document.execCommand('copy');
            showAlert('{{ __("Text copied to clipboard") }}', 'success');
        }
        
        // Format file size
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        // Show alert
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            const bgColor = type === 'success' ? 'bg-green-500' : type === 'danger' ? 'bg-red-500' : type === 'warning' ? 'bg-yellow-500' : 'bg-blue-500';
            alertDiv.className = `${bgColor} text-white px-6 py-4 rounded-lg shadow-lg fixed top-5 right-5 z-50 min-w-80`;
            alertDiv.innerHTML = `
                <div class="flex items-center justify-between">
                    <span>${message}</span>
                    <button onclick="this.parentElement.parentElement.remove()" class="text-white hover:text-gray-200 ms-4">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            document.body.appendChild(alertDiv);
            
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }
    </script>
    @include('partials.outputs-reset-dialog')
</body>
</html> 