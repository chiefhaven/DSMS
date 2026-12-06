<?php

namespace App\Http\Controllers;

use App\Models\licenceClass;
use App\Http\Requests\StorelicenceClassRequest;
use App\Http\Requests\UpdatelicenceClassRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class LicenceClassController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(): View
    {
        $licenceClasses = licenceClass::withCount(['courses', 'fleets'])
            ->orderBy('class')
            ->get();
        $licenceClasses->each(function (licenceClass $licenceClass): void {
            $licenceClass->setAttribute('is_protected', $licenceClass->isExistingSystemClass());
        });

        return view('licenceClasses.licenceClasses', compact('licenceClasses'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StorelicenceClassRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StorelicenceClassRequest $request): JsonResponse
    {
        $licenceClass = licenceClass::create($request->validated())->loadCount(['courses', 'fleets']);
        $licenceClass->setAttribute('is_protected', false);

        return response()->json([
            'message' => 'Driving licence class created.',
            'licence_class' => $licenceClass,
        ], 201);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\licenceClass  $licenceClass
     * @return \Illuminate\Http\Response
     */
    public function show(licenceClass $licenceClass)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\licenceClass  $licenceClass
     * @return \Illuminate\Http\Response
     */
    public function edit(licenceClass $licenceClass)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdatelicenceClassRequest  $request
     * @param  \App\Models\licenceClass  $licenceClass
     * @return \Illuminate\Http\Response
     */
    public function update(UpdatelicenceClassRequest $request, licenceClass $licenceClass): JsonResponse
    {
        $licenceClass->update($request->validated());
        $licenceClass = $licenceClass->fresh()->loadCount(['courses', 'fleets']);
        $licenceClass->setAttribute('is_protected', $licenceClass->isExistingSystemClass());

        return response()->json([
            'message' => 'Driving licence class updated.',
            'licence_class' => $licenceClass,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\licenceClass  $licenceClass
     * @return \Illuminate\Http\Response
     */
    public function destroy(licenceClass $licenceClass): JsonResponse
    {
        if ($licenceClass->isExistingSystemClass()) {
            return response()->json([
                'message' => 'Existing licence classes B and C1 cannot be deleted.',
            ], 422);
        }

        if ($licenceClass->courses()->exists() || $licenceClass->fleets()->exists()) {
            return response()->json([
                'message' => 'This licence class is assigned to courses or vehicles and cannot be deleted.',
            ], 422);
        }

        if (Schema::hasTable('expense_type_licence_class') &&
            DB::table('expense_type_licence_class')->where('licence_class_id', $licenceClass->id)->exists()) {
            return response()->json([
                'message' => 'This licence class is assigned to expense types and cannot be deleted.',
            ], 422);
        }

        $licenceClass->delete();

        return response()->json(['message' => 'Driving licence class deleted.']);
    }
}
