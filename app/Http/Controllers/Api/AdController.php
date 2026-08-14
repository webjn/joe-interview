<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdRequest;
use App\Http\Requests\UpdateAdRequest;
use App\Http\Resources\AdResource;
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
        $query = Ad::query()->withDetails()->latest();

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return ApiResponse::paginated(
            AdResource::collection($query->paginate($this->perPage($request))),
            'Ads loaded successfully.',
        );
    }

    public function myAds(Request $request): JsonResponse
    {
        $ads = Ad::query()
            ->withDetails()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            AdResource::collection($ads),
            'Your ads loaded successfully.',
        );
    }

    /**
     * Create an ad for the logged-in user with fields from the selected category.
     */
    public function store(StoreAdRequest $request, AdCreationService $adCreationService): JsonResponse
    {
        $ad = $adCreationService->create(
            $request->user(),
            $request->validated(),
            $request->category(),
        );

        return ApiResponse::created(AdResource::make($ad), 'Ad created successfully.');
    }

    /**
     * Show one ad when the user owns it or is an admin.
     */
    public function show(Ad $ad): JsonResponse
    {
        Gate::authorize('view', $ad);

        return ApiResponse::success(
            AdResource::make($ad->loadDetails()),
            'Ad loaded successfully.',
        );
    }

    /**
     * Update one ad and validate its category fields again.
     */
    public function update(UpdateAdRequest $request, Ad $ad, AdCreationService $adCreationService): JsonResponse
    {
        Gate::authorize('update', $ad);

        $ad = $adCreationService->update($ad, $request->validated(), $request->category());

        return ApiResponse::success(AdResource::make($ad), 'Ad updated successfully.');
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

    private function perPage(Request $request): int
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return (int) ($validated['per_page'] ?? 15);
    }
}
