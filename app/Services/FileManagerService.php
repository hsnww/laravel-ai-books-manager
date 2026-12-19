<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FileManagerService
{
    /**
     * تعديل محتوى ملف نصي
     */
    public function editFile($bookId, $filename, $content)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            $filePath = $bookDir . '/' . $filename;
            
            if (!file_exists($filePath)) {
                return ['success' => false, 'message' => 'الملف غير موجود'];
            }
            
            // حفظ المحتوى الجديد مباشرة (بدون نسخة احتياطية)
            if (file_put_contents($filePath, $content)) {
                return ['success' => true, 'message' => "تم حفظ التعديلات في $filename بنجاح"];
            } else {
                return ['success' => false, 'message' => "فشل في حفظ التعديلات في $filename"];
            }
        } catch (\Exception $e) {
            Log::error('Error editing file: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطأ في تعديل الملف: ' . $e->getMessage()];
        }
    }
    
    /**
     * تقسيم ملف نصي إلى عدة فصول
     */
    public function splitFile($bookId, $filename, $marker = '#####')
    {
        // التقسيم في مكان الملف من الكتاب: الأجزاء تأخذ رقمه وما يليه، والفصول اللاحقة تُزاح
        // مع روابط مخرجاتها (كان الترقيم يبدأ من 0001 فيتداخل مع الملفات الموجودة)
        try {
            $book = $this->bookOrFolder($bookId);
            $result = app(ChapterFilesService::class)->split($book, basename($filename), $marker);

            $message = __('The file was split into :count chapters.', ['count' => count($result['parts'])]);
            if ($result['shifted']) {
                $message .= ' ' . __(':count later chapters were renumbered; their outputs stay linked.', ['count' => $result['shifted']]);
            }
            if ($result['stale']) {
                $message .= ' ' . __(':count outputs of the split file covered the whole text before splitting; reprocess its parts.', ['count' => $result['stale']]);
            }

            return ['success' => true, 'message' => $message, 'chapters' => $result['parts'], 'backup' => $result['backup'],
                'count' => count($result['parts'])];
        } catch (\RuntimeException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            Log::error('Error splitting file: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطأ في تقسيم الملف: ' . $e->getMessage()];
        }
    }
    
    /**
     * دمج عدة ملفات في ملف واحد
     */
    public function mergeFiles($bookId, $filesToMerge, $newTitle)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            $mergedContent = '';
            $filesWithOrder = [];
            
            // تجميع الملفات مع ترتيبها
            foreach ($filesToMerge as $filename) {
                $filePath = $bookDir . '/' . $filename;
                if (file_exists($filePath)) {
                    $order = 9999;
                    if (preg_match('/^(\d+)_/', $filename, $matches)) {
                        $order = (int)$matches[1];
                    }
                    
                    $filesWithOrder[] = [
                        'filename' => $filename,
                        'path' => $filePath,
                        'order' => $order
                    ];
                }
            }
            
            // ترتيب الملفات
            usort($filesWithOrder, function($a, $b) {
                return $a['order'] - $b['order'];
            });
            
            // دمج المحتوى
            foreach ($filesWithOrder as $fileInfo) {
                $content = file_get_contents($fileInfo['path']);
                
                // إزالة الهيدر إذا وجد
                if (strpos($content, str_repeat('=', 50)) !== false) {
                    $parts = explode(str_repeat('=', 50), $content, 2);
                    if (count($parts) > 1) {
                        $content = trim($parts[1]);
                    }
                }
                
                if (!empty($mergedContent)) {
                    $mergedContent .= "\n\n" . str_repeat('-', 50) . "\n";
                    $mergedContent .= "المصدر: " . $fileInfo['filename'] . "\n";
                    $mergedContent .= str_repeat('-', 50) . "\n\n";
                }
                
                $mergedContent .= $content;
            }
            
            // إنشاء اسم الملف المدموج
            $sanitizedTitle = $this->sanitizeFilename($newTitle);
            $minOrder = min(array_column($filesWithOrder, 'order'));
            $mergedFilename = sprintf("%04d_%s.txt", $minOrder, $sanitizedTitle);
            $mergedPath = $bookDir . '/' . $mergedFilename;
            
            // حفظ الملف المدموج
            if (file_put_contents($mergedPath, $mergedContent)) {
                // حذف الملفات الأصلية
                foreach ($filesToMerge as $filename) {
                    if ($filename !== '0000_index.txt' && file_exists($bookDir . '/' . $filename)) {
                        unlink($bookDir . '/' . $filename);
                    }
                }
                
                return ['success' => true, 'message' => 'تم دمج الملفات بنجاح'];
            }
            
        } catch (\Exception $e) {
            Log::error('Error merging files: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطأ في دمج الملفات: ' . $e->getMessage()];
        }
    }
    
    /**
     * إعادة ترتيب الفصول
     */
    public function reorderChapters($bookId, $reorderData)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            
            // إنشاء نسخة احتياطية
            $backupDir = $bookDir . '/backup_reorder_' . date('Y-m-d_H-i-s');
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            
            $files = glob($bookDir . '/*.txt');
            foreach ($files as $file) {
                $filename = basename($file);
                copy($file, $backupDir . '/' . $filename);
            }
            
            // إعادة الترقيم عبر خدمة الفصول: تبديل الأرقام آمن، وروابط المخرجات والفصول المخفية تتبع الملفات
            $book = $this->bookOrFolder($bookId);
            $order = [];
            foreach ($reorderData as $item) {
                $order[basename($item['filename'])] = (int) $item['new_order'];
            }
            try {
                $done = app(ChapterFilesService::class)->renumber($book, $order);
            } catch (\RuntimeException $e) {
                return ['success' => false, 'message' => $e->getMessage()];
            }

            $renamedFiles = [];
            foreach ($done as $old => $new) {
                $renamedFiles[] = ['old' => $old, 'new' => $new, 'order' => (int) $new];
            }
            $errors = [];

            return [
                'success' => true,
                'message' => 'تم إعادة ترتيب ' . count($renamedFiles) . ' فصل بنجاح',
                'renamed_files' => $renamedFiles,
                'errors' => $errors
            ];
            
        } catch (\Exception $e) {
            Log::error('Error reordering chapters: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطأ في إعادة الترتيب: ' . $e->getMessage()];
        }
    }
    
    /**
     * حذف متعدد للملفات
     */
    public function deleteMultipleFiles($bookId, $filenames)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            $deletedFiles = [];
            $errors = [];
            
            foreach ($filenames as $filename) {
                $filePath = $bookDir . '/' . $filename;
                
                if (file_exists($filePath)) {
                    if (unlink($filePath)) {
                        $deletedFiles[] = $filename;
                    } else {
                        $errors[] = "فشل في حذف $filename";
                    }
                } else {
                    $errors[] = "الملف $filename غير موجود";
                }
            }
            
            return [
                'success' => true,
                'message' => 'تم حذف ' . count($deletedFiles) . ' ملف بنجاح',
                'deleted_files' => $deletedFiles,
                'errors' => $errors
            ];
            
        } catch (\Exception $e) {
            Log::error('Error deleting multiple files: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطأ في حذف الملفات: ' . $e->getMessage()];
        }
    }
    
    /**
     * الحصول على قائمة ملفات الكتاب
     */
    public function getBookFiles($bookId)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            $files = [];
            
            if (is_dir($bookDir)) {
                $txtFiles = glob($bookDir . '/*.txt');
                
                foreach ($txtFiles as $file) {
                    $filename = basename($file);
                    $content = file_get_contents($file);
                    $wordCount = str_word_count($content);
                    $fileSize = filesize($file);
                    
                    $files[] = [
                        'filename' => $filename,
                        'content' => $content,
                        'word_count' => $wordCount,
                        'file_size' => $fileSize,
                        'modified_at' => filemtime($file)
                    ];
                }
                
                // ترتيب الملفات حسب الرقم
                usort($files, function($a, $b) {
                    $orderA = 9999;
                    $orderB = 9999;
                    
                    if (preg_match('/^(\d+)_/', $a['filename'], $matches)) {
                        $orderA = (int)$matches[1];
                    }
                    if (preg_match('/^(\d+)_/', $b['filename'], $matches)) {
                        $orderB = (int)$matches[1];
                    }
                    
                    return $orderA - $orderB;
                });
            }
            
            return $files;
            
        } catch (\Exception $e) {
            Log::error('Error getting book files: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * سجل الكتاب، أو كائن غير محفوظ يمثل المجلد وحده: بعض المجلدات القديمة (2025) لها ملفات
     * دون سجل في جدول الكتب، فيعمل التقسيم وإعادة الترتيب على الملفات فقط بلا روابط مخرجات.
     */
    private function bookOrFolder(string $bookId): \App\Models\Book
    {
        $book = \App\Models\Book::where('book_identify', basename($bookId))->first();
        if ($book) {
            return $book;
        }
        if (! is_dir($this->getBookDirectory(basename($bookId)))) {
            throw new \RuntimeException(__('The book folder was not found.'));
        }

        $folder = new \App\Models\Book();
        $folder->book_identify = basename($bookId);

        return $folder;
    }

    /**
     * إنشاء نسخة احتياطية
     */
    private function createBackup($bookId, $filename)
    {
        try {
            $bookDir = $this->getBookDirectory($bookId);
            $backupDir = $bookDir . '/backup_' . date('Y-m-d_H-i-s');
            
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            
            $filePath = $bookDir . '/' . $filename;
            if (file_exists($filePath)) {
                copy($filePath, $backupDir . '/' . $filename);
            }
        } catch (\Exception $e) {
            Log::error('Error creating backup: ' . $e->getMessage());
        }
    }
    
    /**
     * الحصول على مجلد الكتاب
     */
    private function getBookDirectory($bookId)
    {
        return storage_path('app/private/books/extracted_texts/' . $bookId);
    }
    
    /**
     * تنظيف اسم الملف
     */
    private function sanitizeFilename($title)
    {
        // إزالة الأحرف الخاصة والمسافات
        // كل الحروف والأرقام بأي لغة (كان يقتصر على اللاتينية والعربية فتضيع أسماء الفصول الروسية)
        $clean = preg_replace('/[^\p{L}\p{N}_\-]/u', '_', $title);
        $clean = mb_substr($clean, 0, 80);
        $clean = preg_replace('/_+/', '_', $clean);
        $clean = trim($clean, '_');
        
        return $clean ?: 'untitled';
    }
    
    /**
     * تحويل المسار إلى forward slash
     */
    private function normalizePath($path)
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * يطابق سجلات file_managers لملفات فصول كتاب مع ما على القرص فعلًا: يضيف الجديد، ويحدّث الحجم
     * والتاريخ، ويحذف سجلات الملفات التي لم تعد موجودة. يُستدعى بعد كل عملية على الملفات
     * (تقسيم، دمج، حذف، ترتيب، إعادة تسمية، استيراد) لتطابق صفحات لوحة الإدارة القرص.
     *
     * @return array{added: int, updated: int, removed: int}
     */
    public function syncBook(string $bookId): array
    {
        $bookId = basename($bookId);
        $dir = $this->getBookDirectory($bookId);
        $onDisk = [];
        foreach (glob($dir . '/*.txt') ?: [] as $file) {
            $onDisk["{$bookId}/" . basename($file)] = $file;
        }

        $rows = \App\Models\FileManager::where('folder', 'extracted_texts')
            ->where(fn ($q) => $q->where('book_folder', $bookId)->orWhere('path', 'like', addcslashes($bookId, '%_\\') . '/%'))
            ->get();

        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0];
        foreach ($rows as $row) {
            if (! isset($onDisk[$row->path])) {
                $row->delete(); // ملف حُذف أو قُسّم أو أُعيدت تسميته
                $stats['removed']++;
            }
        }

        $existing = $rows->keyBy('path');
        foreach ($onDisk as $path => $file) {
            $values = [
                'name' => basename($file),
                'size' => filesize($file),
                'type' => 'txt',
                'url' => route('book-files.show', "extracted_texts/{$path}"),
                'folder' => 'extracted_texts',
                'book_folder' => $bookId,
                'modified_at' => date('Y-m-d H:i:s', filemtime($file)),
            ];
            if ($row = $existing->get($path)) {
                $row->fill($values);
                if ($row->isDirty()) {
                    $row->save();
                    $stats['updated']++;
                }
            } else {
                \App\Models\FileManager::create(['path' => $path] + $values);
                $stats['added']++;
            }
        }

        // تغيّرت ملفات الفصول: فهرس البحث يُعاد بناؤه (مرة واحدة بعد دقيقة)
        $id = \App\Models\Book::where('book_identify', $bookId)->value('id');
        \App\Jobs\ReindexBookJob::schedule($id);
        // وصفحاته المخزنة (عناوين الفصول وترتيبها من أسماء الملفات)
        \App\Support\PageCache::bumpBook($id);

        return $stats;
    }

    /**
     * مزامنة ملفات المجلدات مع قاعدة البيانات
     */
    public function syncFiles()
    {
        // ملفات الفصول (ما تعرضه صفحة إدارة الملفات): مطابقة كاملة مع القرص لكل كتاب.
        // مجلدا processed_texts وuploads لهما صيغ مسارات مختلفة في السجلات القديمة، فلا تُلمس
        // تجنبًا لتكرار السجلات أو حذف سجلات الرفع.
        $totals = ['added' => 0, 'updated' => 0, 'removed' => 0];
        $books = array_map('basename', glob(storage_path('app/private/books/extracted_texts/*'), GLOB_ONLYDIR) ?: []);
        // ومجلدات لها سجلات ولم تعد على القرص
        $books = array_unique(array_merge($books, \App\Models\FileManager::where('folder', 'extracted_texts')->whereNotNull('book_folder')->distinct()->pluck('book_folder')->all()));

        foreach ($books as $bookId) {
            foreach ($this->syncBook($bookId) as $key => $n) {
                $totals[$key] += $n;
            }
        }

        return [
            'success' => true,
            'message' => __('Chapter files synced for :books books: :added added, :updated updated, :removed removed.', [
                'books' => count($books), 'added' => $totals['added'], 'updated' => $totals['updated'], 'removed' => $totals['removed'],
            ]),
        ];
    }

    /** @deprecated المزامنة القديمة لكل المجلدات (المسار العام القديم) — غير مستخدمة */
    public function syncFilesLegacy()
    {
        try {
            $this->info("بدء مزامنة ملفات المجلدات...");
            
            $syncResults = [
                'extracted_texts' => $this->syncFolder('extracted_texts'),
                'processed_texts' => $this->syncFolder('processed_texts'),
                'uploads' => $this->syncFolder('uploads')
            ];
            
            $totalFiles = 0;
            $totalErrors = 0;
            
            foreach ($syncResults as $folder => $result) {
                $totalFiles += $result['files_count'];
                $totalErrors += $result['errors_count'];
            }
            
            return [
                'success' => true,
                'message' => "تم مزامنة $totalFiles ملف بنجاح. الأخطاء: $totalErrors",
                'details' => $syncResults
            ];
            
        } catch (\Exception $e) {
            Log::error('Error syncing files: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'خطأ في مزامنة الملفات: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * مزامنة مجلد معين
     */
    private function syncFolder($folderName)
    {
        $filesCount = 0;
        $errorsCount = 0;
        $errors = [];
        
        try {
            $storagePath = storage_path("app/public/$folderName");
            
            if (!is_dir($storagePath)) {
                return [
                    'files_count' => 0,
                    'errors_count' => 1,
                    'errors' => ["المجلد $folderName غير موجود"]
                ];
            }
            
            // البحث عن جميع الملفات في المجلد
            $files = $this->scanDirectory($storagePath);
            
            foreach ($files as $filePath) {
                try {
                    $relativePath = str_replace($storagePath . '/', '', $filePath);
                    $fileName = basename($filePath);
                    $fileSize = filesize($filePath);
                    $fileType = pathinfo($fileName, PATHINFO_EXTENSION);
                    $modifiedAt = filemtime($filePath);
                    
                    // إنشاء URL للملف
                    $url = route('book-files.show', "$folderName/$relativePath");
                    
                    // استخراج اسم مجلد الكتاب من المسار
                    $bookFolder = null;
                    if (strpos($relativePath, '\\') !== false) {
                        $pathParts = explode('\\', $relativePath);
                        $bookFolder = $pathParts[0];
                    } elseif (strpos($relativePath, '/') !== false) {
                        $pathParts = explode('/', $relativePath);
                        $bookFolder = $pathParts[0];
                    }
                    
                    // البحث عن الملف في قاعدة البيانات
                    $existingFile = \App\Models\FileManager::where('path', $relativePath)
                        ->where('folder', $folderName)
                        ->first();
                    
                    if ($existingFile) {
                        // تحديث الملف الموجود
                        $existingFile->update([
                            'name' => $fileName,
                            'size' => $fileSize,
                            'type' => $fileType,
                            'url' => $url,
                            'book_folder' => $bookFolder,
                            'modified_at' => date('Y-m-d H:i:s', $modifiedAt)
                        ]);
                    } else {
                        // إنشاء ملف جديد
                        \App\Models\FileManager::create([
                            'name' => $fileName,
                            'path' => $relativePath,
                            'size' => $fileSize,
                            'type' => $fileType,
                            'url' => $url,
                            'folder' => $folderName,
                            'book_folder' => $bookFolder,
                            'modified_at' => date('Y-m-d H:i:s', $modifiedAt)
                        ]);
                    }
                    
                    $filesCount++;
                    
                } catch (\Exception $e) {
                    $errorsCount++;
                    $errors[] = "خطأ في معالجة الملف $filePath: " . $e->getMessage();
                }
            }
            
        } catch (\Exception $e) {
            $errorsCount++;
            $errors[] = "خطأ في مزامنة مجلد $folderName: " . $e->getMessage();
        }
        
        return [
            'files_count' => $filesCount,
            'errors_count' => $errorsCount,
            'errors' => $errors
        ];
    }
    
    /**
     * مسح المجلد بشكل متكرر
     */
    private function scanDirectory($path)
    {
        $files = [];
        
        if (!is_dir($path)) {
            return $files;
        }
        
        $items = scandir($path);
        
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            
            $fullPath = $path . '/' . $item;
            
            if (is_dir($fullPath)) {
                // تجاهل مجلدات backup
                if (strpos($item, 'backup') !== false) {
                    continue;
                }
                
                // مسح المجلد الفرعي
                $subFiles = $this->scanDirectory($fullPath);
                $files = array_merge($files, $subFiles);
            } else {
                // إضافة الملف
                $files[] = $fullPath;
            }
        }
        
        return $files;
    }
    
    /**
     * طباعة رسالة معلومات
     */
    private function info($message)
    {
        if (app()->runningInConsole()) {
            echo $message . "\n";
        }
    }
} 