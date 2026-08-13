<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdRequest;
use App\Services\AdCreationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdController extends Controller
{
    /**
     * Create an ad for the logged-in user with fields from the selected category.
     */
    public function store(StoreAdRequest $request, AdCreationService $adCreationService): JsonResponse
    {
        $ad = $adCreationService->create($request->user(), $request->validated());

        return ApiResponse::created($ad, 'Ad created successfully.');
    }
}
