<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gigs\UploadGigMediaRequest;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Services\GigMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class GigMediaController extends Controller
{
    public function store(UploadGigMediaRequest $request, Gig $gig, GigMediaService $mediaService): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $gig);

        $media = $mediaService->store(
            gig: $gig,
            file: $request->file('file'),
            type: GigMediaType::from($request->validated('type')),
            clientDuration: $request->validated('client_duration') !== null ? (int) $request->validated('client_duration') : null,
        );

        if ($request->wantsJson()) {
            return response()->json([
                'media' => [
                    'id' => $media->id,
                    'type' => $media->type->value,
                    'url' => $media->url,
                    'thumbnail_url' => $media->thumbnail_url,
                    'original_name' => $media->original_name,
                    'size_bytes' => $media->size_bytes,
                    'width' => $media->width,
                    'height' => $media->height,
                    'duration_seconds' => $media->duration_seconds,
                    'sort_order' => $media->sort_order,
                ],
            ], 201);
        }

        return back()->with('success', __('Media uploaded.'));
    }

    public function destroy(Gig $gig, GigMedia $media, GigMediaService $mediaService): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $gig);
        abort_unless($media->gig_id === $gig->id, 404);

        $mediaService->delete($media);

        if (request()->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', __('Media removed.'));
    }
}
