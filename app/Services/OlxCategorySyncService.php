<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class OlxCategorySyncService
{
    public function __construct(private OlxApiClient $olx) {}

    /**
     * CALL OLX categories and fields, then save new records or update old ones.
     */
    public function sync(?callable $progress = null, bool $refreshCache = false): array
    {
        $summary = [
            'categories' => ['created' => 0, 'updated' => 0],
            'fields' => ['created' => 0, 'updated' => 0],
            'options' => ['created' => 0, 'updated' => 0],
        ];

        if ($refreshCache) {
            $this->olx->forgetCategories();
        }

        $categories = $this->flattenCategories($this->olx->categories());

        foreach ($categories as $categoryData) {
            $category = $this->saveCategory($categoryData, $summary);
            if ($progress !== null) {
                $progress("Syncing fields for {$category->name} ({$category->external_id})");
            }

            DB::transaction(function () use ($category, &$summary, $refreshCache): void {
                if ($refreshCache) {
                    $this->olx->forgetCategoryFields($category->external_id);
                }

                $fieldResponse = $this->olx->categoryFields($category->external_id);
                $fields = data_get($fieldResponse, "{$category->external_id}.flatFields", []);

                foreach ($fields as $fieldData) {
                    $field = $this->saveField($category, $fieldData, $summary);
                    $this->saveChoices($field, $fieldData['choices'] ?? [], null, $summary);
                }
            });
        }

        return $summary;
    }

    /**
     * Get nested category tree into a simple list with  parent externaL ID.
     */
    private function flattenCategories(array $categories, ?string $parentExternalId = null): array
    {
        $flatCategories = [];

        foreach ($categories as $category) {
            $category['parent_external_id'] = $parentExternalId;
            $flatCategories[] = $category;

            $flatCategories = [
                ...$flatCategories,
                // If any category has children, flatten them too and keep the parent external ID.
                ...$this->flattenCategories($category['children'] ?? [], $category['external_id']),
            ];
        }

        return $flatCategories;
    }

    /**
     * Create or update one category and return the model. Update the summary of created/updated records.
     */
    private function saveCategory(array $data, array &$summary): Category
    {
        $category = Category::firstOrNew(['external_id' => (string) $data['external_id']]);
        $wasExisting = $category->exists;

        $category->fill([
            'name' => $data['name'],
            'slug' => $data['slug'] ?? null,
            'parent_external_id' => $data['parent_external_id'],
            'is_active' => true,
            'metadata' => Arr::except($data, ['children', 'external_id', 'parent_external_id', 'name', 'slug']),
        ])->save();

        $summary['categories'][$wasExisting ? 'updated' : 'created']++;

        return $category;
    }

    /**
     * Save one field that belongs to a category.
     */
    private function saveField(Category $category, array $data, array &$summary): CategoryField
    {
        $field = CategoryField::firstOrNew([
            'category_id' => $category->id,
            'external_id' => (string) $data['id'],
        ]);
        $wasExisting = $field->exists;

        $field->fill([
            'attribute' => $data['attribute'],
            'name' => $data['name'],
            'type' => $data['valueType'],
            'is_required' => $data['isMandatory'] ?? false,
            'section' => isset($data['groupIndex']) ? (string) $data['groupIndex'] : null,
            'metadata' => Arr::except($data, ['choices', 'id', 'attribute', 'name', 'valueType', 'isMandatory', 'groupIndex']),
        ])->save();

        $summary['fields'][$wasExisting ? 'updated' : 'created']++;

        return $field;
    }

    /**
     * Save choices and their children. Child choices keep their parent value.
     */
    private function saveChoices(CategoryField $field, array $choices, ?string $parentValue, array &$summary): void
    {
        foreach ($choices as $choiceData) {
            $choice = CategoryFieldOption::firstOrNew([
                'category_field_id' => $field->id,
                'external_value' => (string) $choiceData['value'],
            ]);
            $wasExisting = $choice->exists;

            $choice->fill([
                'parent_external_value' => $parentValue,
                'label' => $choiceData['label'],
                'sort_order' => $choiceData['displayPriority'] ?? 0,
                'metadata' => Arr::except($choiceData, ['children', 'value', 'label', 'displayPriority']),
            ])->save();

            $summary['options'][$wasExisting ? 'updated' : 'created']++;

            $this->saveChoices($field, $choiceData['children'] ?? [], (string) $choiceData['value'], $summary);
        }
    }
}
