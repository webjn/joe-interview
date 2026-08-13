<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdCreationService
{
    /**
     * Use the field validator before an ad is saved.
     */
    public function __construct(private DynamicAdFieldValidator $fieldValidator) {}

    /**
     * Validate category fields, create the ad, and save its extra values.
     */
    public function create(User $user, array $data): Ad
    {
        $category = Category::with('fields')->findOrFail($data['category_id']);
        $fields = $this->fieldValidator->validate($category, $data['fields']);

        return DB::transaction(function () use ($user, $category, $data, $fields): Ad {
            $ad = Ad::create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'title' => $data['title'],
                'description' => $data['description'],
                'price' => $data['price'] ?? null,
            ]);

            foreach ($fields as $attribute => $value) {
                $field = $category->fields->firstWhere('attribute', $attribute);

                $ad->fieldValues()->create([
                    'category_field_id' => $field->id,
                    'value' => $value,
                ]);
            }

            return $ad->load('category', 'fieldValues.categoryField');
        });
    }

    /**
     * Update the normal ad details and replace its category field values.
     */
    public function update(Ad $ad, array $data): Ad
    {
        $category = $ad->category()->with('fields')->firstOrFail();
        $fields = $this->fieldValidator->validate($category, $data['fields']);

        return DB::transaction(function () use ($ad, $data, $category, $fields): Ad {
            $ad->update([
                'title' => $data['title'],
                'description' => $data['description'],
                'price' => $data['price'] ?? null,
            ]);

            $ad->fieldValues()->delete();

            foreach ($fields as $attribute => $value) {
                $field = $category->fields->firstWhere('attribute', $attribute);

                $ad->fieldValues()->create([
                    'category_field_id' => $field->id,
                    'value' => $value,
                ]);
            }

            return $ad->fresh()->load('category', 'fieldValues.categoryField');
        });
    }
}
