<?php

namespace App\Http\Middleware;

use App\Models\Book;
use App\Models\FileManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * أدوات تعرض نص الكتاب الكامل (الملفات، الاستيراد، تقسيم PDF، عارض PDF، تنزيل الملفات، المعالج):
 * لكتاب محمي الحقوق تُتاح لرافعه والمدير العام فقط، لا لكل من يملك صلاحية إدارة الكتب.
 * الكتاب يُعرف من مسار الطلب: {bookIdentify} أو {bookId} أو {path} أو {id} (ملف مرفوع) أو حقل book_id.
 */
class EnsureCanViewBookText
{
    public function handle(Request $request, Closure $next): Response
    {
        $identify = $this->identify($request);
        if ($identify && ($book = Book::where('book_identify', $identify)->first()) && ! $book->textVisibleTo($request->user())) {
            abort(403, __('Only the uploader of this protected book and the super admin can open its full text.'));
        }

        return $next($request);
    }

    private function identify(Request $request): ?string
    {
        $route = $request->route();
        foreach (['bookIdentify', 'bookId'] as $param) {
            if ($value = $route?->parameter($param)) {
                return basename((string) $value);
            }
        }
        // book-files/{path}: extracted_texts/{book}/ملف، uploads/{book}.pdf ...
        if ($path = $route?->parameter('path')) {
            $segments = explode('/', str_replace('\\', '/', (string) $path));

            return isset($segments[1]) ? pathinfo($segments[1], PATHINFO_FILENAME) : null;
        }
        // pdf-viewer/{id}: سجل الملف المرفوع
        if (($id = $route?->parameter('id')) && ctype_digit((string) $id) && ($file = FileManager::find($id))) {
            return pathinfo((string) $file->path, PATHINFO_FILENAME);
        }

        return $request->input('book_id') ? basename((string) $request->input('book_id')) : null;
    }
}
