<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Rating;
use App\Services\BookSiteService;
use App\Services\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تقييم الكتاب بالنجوم، أو نص/ملخص/نقاط فصل بإعجاب أو عدم إعجاب (للجميع، تقييم واحد لكل جهاز) */
class RatingController extends Controller
{
    public function store(Request $request, RatingService $ratings, BookSiteService $site): JsonResponse
    {
        $data = $request->validate([
            'book' => ['required', 'integer'],
            'kind' => ['required', Rule::in(Rating::KINDS)],
            'language' => ['nullable', 'string', Rule::in(array_keys($site->knownLanguages()))],
            'chapter' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'stars' => ['required', 'integer', 'between:1,5'],
        ]);

        $book = Book::published()->findOrFail($data['book']);
        if ($data['kind'] !== 'book' && (empty($data['language']) || empty($data['chapter']))) {
            return response()->json(['message' => __('Invalid rating target.')], 422);
        }
        // الفصل: إعجاب أو عدم إعجاب فقط
        if ($data['kind'] !== 'book' && ! in_array((int) $data['stars'], [RatingService::THUMB_UP, RatingService::THUMB_DOWN], true)) {
            return response()->json(['message' => __('Invalid rating target.')], 422);
        }

        $rating = $ratings->rate($request, $book->id, $data['kind'], $data['language'] ?? null, $data['chapter'] ?? null, (int) $data['stars']);
        if (! $rating) {
            return response()->json(['message' => __('Too many ratings from your network today. Try again tomorrow.')], 429);
        }

        return response()->json($ratings->summary($book->id, $data['kind'], $data['language'] ?? null, $data['chapter'] ?? null, $rating->device)
            + ['message' => __('Thank you for your rating.')]);
    }
}
