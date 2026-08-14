<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class CategoryController extends Controller
{
    /**
     * Return active categories as the same parent and children tree used by OLX.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return ApiResponse::success(
            $this->makeCategoryTree($categories),
            'Categories loaded successfully.',
        );
    }

    /**
     * Return active fields and their allowed choices for one category.
     */
    public function fields(Category $category): JsonResponse
    {
        $fields = $category->fields()
            ->where('metadata->state', 'active')
            ->with(['options' => fn ($query) => $query->orderBy('sort_order')->orderBy('label')])
            ->orderBy('section')
            ->orderBy('name')
            ->get();

        return ApiResponse::success($fields, 'Category fields loaded successfully.');
    }

    /**
     * Build nested children by matching each category parent external ID.
     */
    private function makeCategoryTree(Collection $categories, ?string $parentExternalId = null): array
    {
        return $categories
            ->where('parent_external_id', $parentExternalId)
            ->map(function (Category $category) use ($categories): array {
                return [
                    'id' => $category->id,
                    'external_id' => $category->external_id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'children' => $this->makeCategoryTree($categories, $category->external_id),
                ];
            })
            ->values()
            ->all();
    }
}
