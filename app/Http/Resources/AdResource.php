<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdResource extends JsonResource
{
    /**
     * Shape one ad for the API.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'category_id' => $this->category_id,
            'title' => $this->title,
            'description' => $this->description,
            // Fix (CRIT-01): cast the decimal to a float so the API returns a
            // number instead of the "12000.00" string Eloquent produces.
            'price' => $this->price === null ? null : (float) $this->price,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'fields' => AdFieldValueResource::collection($this->whenLoaded('fieldValues')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
