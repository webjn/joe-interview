<?php

namespace App\Http\Requests;

class UpdateAdRequest extends StoreAdRequest
{
    /**
     * Use the same simple rules as creating an ad, but the category cannot change here.
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'fields' => ['present', 'array'],
        ];
    }
}
