<?php

namespace App\Http\Requests;

use App\Services\Search\SearchService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * مدخلات صفحة البحث: كلها من قوائم مسموحة وبأطوال محدودة.
 * صلاحية كلمات البحث نفسها (3 أحرف على الأقل لكل كلمة...) في SearchText::rejection.
 */
class SearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'scope' => ['nullable', 'in:all,category,book'],
            'category' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\pN\-_]+$/u'],
            'book' => ['nullable', 'string', 'max:200'],
            'language' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z]+$/'],
            'kind' => ['nullable', 'in:' . implode(',', array_keys(SearchService::KIND_GROUPS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:' . SearchService::MAX_PAGES],
        ];
    }
}
