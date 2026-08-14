<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    /**
     * Shape one category, including its children when they are loaded.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'parent_external_id' => $this->parent_external_id,
            'children' => CategoryResource::collection($this->whenLoaded('children')),
        ];
    }
}
