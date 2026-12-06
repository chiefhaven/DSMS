<?php

namespace App\Http\Controllers;

use App\Models\TrainingLevel;
use App\Http\Requests\StoreTrainingLevelRequest;
use App\Http\Requests\UpdateTrainingLevelRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class TrainingLevelController extends Controller
{
    public function index(): View
    {
        $trainingLevels = TrainingLevel::withCount('students')
            ->orderBy('name')
            ->get();
        $trainingLevels->each(function (TrainingLevel $trainingLevel): void {
            $trainingLevel->setAttribute('is_system', $trainingLevel->isSystemLevel());
        });

        return view('training-levels.index', compact('trainingLevels'));
    }

    public function store(StoreTrainingLevelRequest $request): JsonResponse
    {
        $trainingLevel = TrainingLevel::create($request->validated())
            ->loadCount('students');
        $trainingLevel->setAttribute('is_system', $trainingLevel->isSystemLevel());

        return response()->json([
            'message' => 'Training level created.',
            'training_level' => $trainingLevel,
        ], 201);
    }

    public function update(UpdateTrainingLevelRequest $request, TrainingLevel $trainingLevel): JsonResponse
    {
        $validated = $request->validated();
        if ($trainingLevel->isSystemLevel() && $validated['name'] !== $trainingLevel->name) {
            return response()->json([
                'message' => 'Required training levels cannot be renamed.',
            ], 422);
        }

        $trainingLevel->update($validated);
        $trainingLevel = $trainingLevel->fresh()->loadCount('students');
        $trainingLevel->setAttribute('is_system', $trainingLevel->isSystemLevel());

        return response()->json([
            'message' => 'Training level updated.',
            'training_level' => $trainingLevel,
        ]);
    }

    public function destroy(TrainingLevel $trainingLevel): JsonResponse
    {
        if ($trainingLevel->isSystemLevel()) {
            return response()->json([
                'message' => 'Required training levels cannot be deleted.',
            ], 422);
        }

        if ($trainingLevel->students()->withTrashed()->exists()) {
            return response()->json([
                'message' => 'This training level is assigned to students and cannot be deleted.',
            ], 422);
        }

        $trainingLevel->delete();

        return response()->json(['message' => 'Training level deleted.']);
    }
}
