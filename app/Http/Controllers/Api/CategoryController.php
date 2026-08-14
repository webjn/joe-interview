<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryFieldResource;
use App\Http\Resources\CategoryResource;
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
        // Fix (DRY-02): the is_active filter now comes from a scope on the model.
        $categories = Category::query()->active()->orderBy('name')->get();

        return ApiResponse::success(
            CategoryResource::collection($this->attachChildren($categories)),
            'Categories loaded successfully.',
        );
    }

    /**
     * Return active fields and their allowed choices for one category.
     */
    public function fields(Category $category): JsonResponse
    {
        $fields = $category->fields()
            ->active()
            ->with(['options' => fn ($query) => $query->orderBy('sort_order')->orderBy('label')])
            ->orderBy('section')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(
            CategoryFieldResource::collection($fields),
            'Category fields loaded successfully.',
        );
    }

    /**
     * Recursively attach children to their parent.
     */
    private function attachChildren(Collection $categories, ?string $parentExternalId = null): Collection
    {
        return $categories
            ->where('parent_external_id', $parentExternalId)
            ->each(fn (Category $category) => $category->setRelation(
                'children',
                $this->attachChildren($categories, $category->external_id),
            ))
            ->values();
    }
}
