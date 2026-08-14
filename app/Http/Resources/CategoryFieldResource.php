<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryFieldResource extends JsonResource
{
    /**
     * Shape one dynamic field for the API.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'attribute' => $this->attribute,
            'name' => $this->name,
            'type' => $this->type,
            'is_required' => $this->is_required,
            'section' => $this->section,
            'is_multiple_choice' => ($this->metadata['filterType'] ?? null) === 'multiple_choice',
            'min_value' => $this->metadata['minValue'] ?? null,
            'max_value' => $this->metadata['maxValue'] ?? null,
            'min_length' => $this->metadata['minLength'] ?? null,
            'max_length' => $this->metadata['maxLength'] ?? null,
            'options' => CategoryFieldOptionResource::collection($this->whenLoaded('options')),
        ];
    }
}
