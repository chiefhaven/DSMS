<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        $departments = Department::withCount(['instructors', 'lessons'])
            ->orderBy('name')
            ->get();
        $departments->each(function (Department $department): void {
            $department->setAttribute('is_protected', $department->isProtectedFromDeletion());
        });

        return view('departments.index', compact('departments'));
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = Department::create($request->validated());

        return response()->json([
            'message' => 'Academic department created.',
            'department' => $department->loadCount(['instructors', 'lessons'])
                ->setAttribute('is_protected', $department->isProtectedFromDeletion()),
        ], 201);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $department->update($request->validated());
        $department = $department->fresh()->loadCount(['instructors', 'lessons']);
        $department->setAttribute('is_protected', $department->isProtectedFromDeletion());

        return response()->json([
            'message' => 'Academic department updated.',
            'department' => $department,
        ]);
    }

    public function destroy(Department $department): JsonResponse
    {
        if ($department->isProtectedFromDeletion()) {
            return response()->json([
                'message' => 'Practical and theory departments cannot be deleted.',
            ], 422);
        }

        if ($department->instructors()->exists() || $department->lessons()->exists()) {
            return response()->json([
                'message' => 'This department is assigned to instructors or lessons and cannot be deleted.',
            ], 422);
        }

        $department->delete();

        return response()->json(['message' => 'Academic department deleted.']);
    }
}
