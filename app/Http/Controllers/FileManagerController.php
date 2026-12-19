<?php

namespace App\Http\Controllers;

use App\Services\FileManagerService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class FileManagerController extends Controller
{
    private $fileManagerService;
    
    public function __construct(FileManagerService $fileManagerService)
    {
        $this->fileManagerService = $fileManagerService;
    }
    
    /**
     * عرض صفحة إدارة الملفات
     */
    public function show($bookId)
    {
        $files = $this->fileManagerService->getBookFiles($bookId);
        
        // Get book information from books_info table
        $bookInfo = \App\Models\BookInfo::join('books', 'books_info.book_id', '=', 'books.id')
            ->where('books.book_identify', $bookId)
            ->select('books_info.title', 'books_info.author', 'books_info.language')
            ->first();
        
        // إذا لم يتم العثور على معلومات، جرب الحصول على معلومات باللغة الافتراضية
        if (!$bookInfo) {
            $book = \App\Models\Book::where('book_identify', $bookId)->first();
            if ($book) {
                $bookInfo = $book->getBookInfoByLanguage();
            }
        }
        
        // كتاب نصي لم يُقسَّم بعد: لا ملفات فصول، لكن الملف الأصلي موجود
        $sourceText = empty($files) ? \App\Models\Book::sourceTextPath($bookId) : null;

        return view('file-manager.show', compact('files', 'bookId', 'bookInfo', 'sourceText'));
    }

    /**
     * ينسخ النص الأصلي (txt/docx) كاملًا ملفًا واحدًا في مجلد الفصول،
     * ليقسّمه المدير يدويًا هنا (بعلامات #####) بدل صفحة الاستيراد.
     */
    public function importWhole(string $bookId, \App\Services\TextImportService $import)
    {
        $bookId = basename($bookId);
        $path = \App\Models\Book::sourceTextPath($bookId);
        abort_unless($path, 404);

        // لا نكتب فوق فصول موجودة (للتقسيم من جديد توجد صفحة الاستيراد)
        $dir = \Illuminate\Support\Facades\Storage::disk('books')->path("extracted_texts/{$bookId}");
        if (glob("{$dir}/*.txt")) {
            return redirect()->route('file-manager.show', $bookId);
        }

        $book = \App\Models\Book::where('book_identify', $bookId)->first();
        $site = app(\App\Services\BookSiteService::class);
        $title = ($book ? $site->info($book, $site->normalizeLanguage($book->book_language) ?? 'Arabic')?->title : null) ?: 'full_text';

        try {
            $import->write($bookId, \Illuminate\Support\Facades\Storage::disk('books')->path($path), [['start' => 0, 'title' => $title]]);
            $this->fileManagerService->syncBook($bookId);
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('file-manager.show', $bookId)->with('error', $e->getMessage());
        }

        return redirect()->route('file-manager.show', $bookId);
    }
    
    /**
     * تعديل ملف نصي
     */
    public function editFile(Request $request): JsonResponse
    {
        $request->validate([
            'book_id' => 'required|string',
            'filename' => 'required|string',
            'content' => 'required|string'
        ]);
        
        $result = $this->fileManagerService->editFile(
            $request->book_id,
            $request->filename,
            $request->content
        );
        
        return $this->respondAndSync($request, $result);
    }
    
    /**
     * تقسيم ملف نصي
     */
    public function splitFile(Request $request): JsonResponse
    {
        $request->validate([
            'book_id' => 'required|string',
            'filename' => 'required|string',
            'marker' => 'nullable|string'
        ]);
        
        // كتاب معالَج: مخرجاته بُنيت على الفصول القديمة، فتُحذف (بعد تحذير ونسخة احتياطية)
        // ثم يُعاد معالجة الفصول الجديدة
        $book = \App\Models\Book::where('book_identify', basename((string) $request->book_id))->first();
        $reset = app(\App\Services\OutputsResetService::class);
        $reprocess = null;
        if ($book) {
            try {
                $reset->assertIdle($book);
            } catch (\RuntimeException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
            }
            if ($confirm = $reset->guard($request, $book)) {
                return $confirm;
            }
            $reprocess = $reset->reprocessOptions($request, $book);
        }

        $result = $this->fileManagerService->splitFile(
            $request->book_id,
            $request->filename,
            $request->marker ?? '#####'
        );

        if ($book && ($result['success'] ?? false) && $request->boolean('reset.confirmed')) {
            $this->fileManagerService->syncBook((string) $request->book_id);
            $after = $reset->afterSplit($book, $result['backup'], $reprocess, auth()->id());
            $result['message'] = trim(__('The file was split into :count chapters.', ['count' => $result['count']]) . ' ' . $after['message']);
            $result['run_url'] = $after['run_url'];
        }
        unset($result['backup']); // مسار على الخادم: لا يُرسل للمتصفح

        return $this->respondAndSync($request, $result);
    }
    
    /**
     * دمج ملفات نصية
     */
    public function mergeFiles(Request $request): JsonResponse
    {
        $request->validate([
            'book_id' => 'required|string',
            'files_to_merge' => 'required|array',
            'new_title' => 'required|string'
        ]);
        
        $result = $this->fileManagerService->mergeFiles(
            $request->book_id,
            $request->files_to_merge,
            $request->new_title
        );
        
        return $this->respondAndSync($request, $result);
    }
    
    /**
     * إعادة ترتيب الفصول
     */
    public function reorderChapters(Request $request): JsonResponse
    {
        $request->validate([
            'book_id' => 'required|string',
            'reorder_data' => 'required|array'
        ]);
        
        $result = $this->fileManagerService->reorderChapters(
            $request->book_id,
            $request->reorder_data
        );
        
        return $this->respondAndSync($request, $result);
    }
    
    /**
     * حذف متعدد للملفات
     */
    public function deleteMultipleFiles(Request $request): JsonResponse
    {
        $request->validate([
            'book_id' => 'required|string',
            'filenames' => 'required|array'
        ]);
        
        $result = $this->fileManagerService->deleteMultipleFiles(
            $request->book_id,
            $request->filenames
        );
        
        return $this->respondAndSync($request, $result);
    }
    
    /**
     * الحصول على قائمة ملفات الكتاب
     */
    public function getBookFiles($bookId): JsonResponse
    {
        $files = $this->fileManagerService->getBookFiles($bookId);
        
        return response()->json([
            'success' => true,
            'files' => $files
        ]);
    }

    /** بعد أي عملية على الملفات: تحديث سجلاتها في قاعدة البيانات لتطابق القرص (صفحات لوحة الإدارة) */
    private function respondAndSync(Request $request, array $result): JsonResponse
    {
        try {
            $this->fileManagerService->syncBook((string) $request->book_id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('File records sync failed: ' . $e->getMessage(), ['book' => $request->book_id]);
        }

        return response()->json($result);
    }
}