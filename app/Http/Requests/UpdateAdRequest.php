<?php

namespace App\Http\Requests;

use App\Models\Ad;
use App\Models\Category;
use Illuminate\Support\Arr;

class UpdateAdRequest extends StoreAdRequest
{
    /**
     * Fix (DRY-06): this used to override rules() wholesale and copy four of the
     * five base rules verbatim, purely to drop category_id — so every edit to a
     * shared rule had to be made in two places. It now derives from the parent,
     * which also means the dynamically built category-field rules are inherited
     * instead of being lost: the old override dropped them entirely, so an
     * update was validated far more loosely than a create.
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), ['category_id']);
    }

    /**
     * An ad's category cannot change on update, so it comes from the ad being
     * edited rather than from the request body.
     */
    public function category(): ?Category
    {
        if ($this->categoryResolved) {
            return $this->resolvedCategory;
        }

        $this->categoryResolved = true;

        $ad = $this->route('ad');

        if (! $ad instanceof Ad) {
            return $this->resolvedCategory = null;
        }

        return $this->resolvedCategory = $this->loadCategory($ad->category_id);
    }
}
