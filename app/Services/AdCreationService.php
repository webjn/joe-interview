<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdCreationService
{
    /**
     * Create a new ad and its category field values.
     */
    public function create(User $user, array $data, Category $category): Ad
    {
        return DB::transaction(function () use ($user, $category, $data): Ad {
            $ad = Ad::create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'title' => $data['title'],
                'description' => $data['description'],
                'price' => $data['price'] ?? null,
            ]);

            $this->syncFieldValues($ad, $category, $data['fields'] ?? []);

            return $ad->loadDetails();
        });
    }

    /**
     * Update the normal ad details and its category field values.
     */
    public function update(Ad $ad, array $data, Category $category): Ad
    {
        return DB::transaction(function () use ($ad, $data, $category): Ad {
            $ad->update([
                'title' => $data['title'],
                'description' => $data['description'],
                'price' => $data['price'] ?? null,
            ]);

            $this->syncFieldValues($ad, $category, $data['fields'] ?? []);

            return $ad->fresh()->loadDetails();
        });
    }

    /**
     * Sync the ad's category field values with the given data.
     * Creates new values, updates existing ones, and deletes any that are no longer present.
     */
    private function syncFieldValues(Ad $ad, Category $category, array $fields): void
    {
        $keptFieldIds = [];

        foreach ($fields as $attribute => $value) {
            $field = $category->fields->firstWhere('attribute', $attribute);

            // Unknown attributes are rejected during validation, so this only
            // guards against a category being re-synced mid-request.
            if ($field === null) {
                continue;
            }

            $ad->fieldValues()->updateOrCreate(
                ['category_field_id' => $field->id],
                ['value' => $value],
            );

            $keptFieldIds[] = $field->id;
        }

        $ad->fieldValues()
            ->whereNotIn('category_field_id', $keptFieldIds)
            ->delete();
    }
}
