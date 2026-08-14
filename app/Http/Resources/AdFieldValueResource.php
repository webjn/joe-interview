<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdFieldValueResource extends JsonResource
{
    /**
     * Shape one saved dynamic field value.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_field_id' => $this->category_field_id,
            'attribute' => $this->whenLoaded('categoryField', fn (): string => $this->categoryField->attribute),
            'name' => $this->whenLoaded('categoryField', fn (): string => $this->categoryField->name),
            'type' => $this->whenLoaded('categoryField', fn (): string => $this->categoryField->type),
            'value' => $this->value,
        ];
    }
}
