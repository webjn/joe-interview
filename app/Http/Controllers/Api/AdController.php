<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdRequest;
use App\Http\Requests\UpdateAdRequest;
use App\Models\Ad;
use App\Services\AdCreationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdController extends Controller
{
    /**
     * Show ads that belong to the logged-in user. An admin can see every ad.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Ad::with('category', 'fieldValues.categoryField')->latest();

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return ApiResponse::success($query->paginate(15), 'Ads loaded successfully.');
    }

    /**
     * Create an ad for the logged-in user with fields from the selected category.
     */
    public function store(StoreAdRequest $request, AdCreationService $adCreationService): JsonResponse
    {
        $ad = $adCreationService->create($request->user(), $request->validated());

        return ApiResponse::created($ad, 'Ad created successfully.');
    }

    /**
     * Show one ad when the user owns it or is an admin.
     */
    public function show(Ad $ad): JsonResponse
    {
        Gate::authorize('view', $ad);

        return ApiResponse::success(
            $ad->load('category', 'fieldValues.categoryField'),
            'Ad loaded successfully.',
        );
    }

    /**
     * Update one ad and validate its category fields again.
     */
    public function update(UpdateAdRequest $request, Ad $ad, AdCreationService $adCreationService): JsonResponse
    {
        Gate::authorize('update', $ad);

        $ad = $adCreationService->update($ad, $request->validated());

        return ApiResponse::success($ad, 'Ad updated successfully.');
    }

    /**
     * Delete one ad when the user owns it or is an admin.
     */
    public function destroy(Ad $ad): JsonResponse
    {
        Gate::authorize('delete', $ad);

        $ad->delete();

        return ApiResponse::success(null, 'Ad deleted successfully.');
    }
}
