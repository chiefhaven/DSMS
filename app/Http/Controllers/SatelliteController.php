<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSatelliteRequest;
use App\Http\Requests\UpdateSatelliteRequest;
use App\Models\Satellite;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class SatelliteController extends Controller
{
    public function index(): View
    {
        $satellites = Satellite::withCount('classrooms')
            ->orderBy('name')
            ->get();
        $satellites->each(function (Satellite $satellite): void {
            $satellite->setAttribute('is_protected', $satellite->isDefaultSatellite());
        });

        return view('satellites.index', compact('satellites'));
    }

    public function store(StoreSatelliteRequest $request): JsonResponse
    {
        $satellite = Satellite::create($request->validated())->loadCount('classrooms');
        $satellite->setAttribute('is_protected', $satellite->isDefaultSatellite());

        return response()->json([
            'message' => 'Satellite created.',
            'satellite' => $satellite,
        ], 201);
    }

    public function update(UpdateSatelliteRequest $request, Satellite $satellite): JsonResponse
    {
        $validated = $request->validated();
        if ($satellite->isDefaultSatellite() && strcasecmp(trim((string) ($validated['name'] ?? '')), 'Daron') !== 0) {
            return response()->json([
                'message' => 'The default Daron satellite cannot be renamed.',
            ], 422);
        }

        $satellite->update($validated);
        $satellite = $satellite->fresh()->loadCount('classrooms');
        $satellite->setAttribute('is_protected', $satellite->isDefaultSatellite());

        return response()->json([
            'message' => 'Satellite updated.',
            'satellite' => $satellite,
        ]);
    }

    public function destroy(Satellite $satellite): JsonResponse
    {
        if ($satellite->isDefaultSatellite()) {
            return response()->json([
                'message' => 'The default Daron satellite cannot be deleted.',
            ], 422);
        }

        if ($satellite->classrooms()->exists()) {
            return response()->json([
                'message' => 'This satellite has classrooms and cannot be deleted.',
            ], 422);
        }

        $satellite->delete();

        return response()->json(['message' => 'Satellite deleted.']);
    }
}
