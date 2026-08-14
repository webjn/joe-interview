<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Services\DynamicAdFieldValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAdRequest extends FormRequest
{
    protected ?Category $resolvedCategory = null;

    protected bool $categoryResolved = false;

    /**
     * Only a logged-in user can create an ad.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $rules = [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'fields' => ['present', 'array'],
        ];

        $category = $this->category();

        if ($category !== null) {
            $rules += $this->fieldValidator()->rules($category);
        }

        return $rules;
    }

    /**
     * Use the OLX field names in validation messages.
     */
    public function attributes(): array
    {
        $category = $this->category();

        return $category === null ? [] : $this->fieldValidator()->attributes($category);
    }

    /**
     * Checks that plain rules cannot express: unknown fields and parent choices.
     */
    public function withValidator(Validator $validator): void
    {
        $category = $this->category();

        if ($category === null) {
            return;
        }

        $validator->after(function (Validator $validator) use ($category): void {
            $this->fieldValidator()->validateDependencies(
                $category,
                (array) $this->input('fields', []),
                $validator,
            );
        });
    }

    public function category(): ?Category
    {
        if ($this->categoryResolved) {
            return $this->resolvedCategory;
        }

        $this->categoryResolved = true;

        $categoryId = $this->input('category_id');

        if (! is_numeric($categoryId)) {
            return $this->resolvedCategory = null;
        }

        return $this->resolvedCategory = $this->loadCategory((int) $categoryId);
    }

    protected function loadCategory(int $categoryId): ?Category
    {
        return Category::query()
            ->active()
            ->with(['fields' => fn ($query) => $query->active()->with('options')])
            ->find($categoryId);
    }

    protected function fieldValidator(): DynamicAdFieldValidator
    {
        return app(DynamicAdFieldValidator::class);
    }
}
