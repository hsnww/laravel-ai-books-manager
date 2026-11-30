<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** تثبيت كتاب لدى المستخدم الحالي أو إلغاء تثبيته (وصول سريع أعلى المكتبة والرئيسية) */
class BookPinController extends Controller
{
    public function toggle(Request $request, string $bookIdentify): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        abort_unless($book->visibleToViewer(), 404);

        $query = DB::table('book_pins')->where('user_id', $request->user()->id)->where('book_id', $book->id);
        if ($query->exists()) {
            $query->delete();
            $pinned = false;
        } else {
            DB::table('book_pins')->insert(['user_id' => $request->user()->id, 'book_id' => $book->id, 'created_at' => now()]);
            $pinned = true;
        }

        return response()->json([
            'pinned' => $pinned,
            'message' => $pinned ? __('Book pinned.') : __('Book unpinned.'),
        ]);
    }
}
