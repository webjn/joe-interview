<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryFieldOptionResource extends JsonResource
{
    /**
     * Shape one allowed choice for a field.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'value' => $this->external_value,
            'label' => $this->label,
            'parent_value' => $this->parent_external_value,
            'sort_order' => $this->sort_order,
        ];
    }
}
