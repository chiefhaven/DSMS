<?php

use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\FleetUpdateSubmissionController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LicenceClassController;
use App\Http\Controllers\MaltisLessonRecordController;
use App\Http\Controllers\SatelliteController;
use App\Http\Controllers\TrainingLevelController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::middleware('role:superAdmin|admin')->group(function () {
        Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('training-levels', [TrainingLevelController::class, 'index'])->name('training-levels.index');
        Route::post('training-levels', [TrainingLevelController::class, 'store'])->name('training-levels.store');
        Route::put('training-levels/{trainingLevel}', [TrainingLevelController::class, 'update'])->name('training-levels.update');
        Route::delete('training-levels/{trainingLevel}', [TrainingLevelController::class, 'destroy'])->name('training-levels.destroy');

        Route::get('driving-license-classes', [LicenceClassController::class, 'index'])->name('licence-classes.index');
        Route::post('driving-license-classes', [LicenceClassController::class, 'store'])->name('licence-classes.store');
        Route::put('driving-license-classes/{licenceClass}', [LicenceClassController::class, 'update'])->name('licence-classes.update');
        Route::delete('driving-license-classes/{licenceClass}', [LicenceClassController::class, 'destroy'])->name('licence-classes.destroy');

        Route::get('satellites', [SatelliteController::class, 'index'])->name('satellites.index');
        Route::post('satellites', [SatelliteController::class, 'store'])->name('satellites.store');
        Route::put('satellites/{satellite}', [SatelliteController::class, 'update'])->name('satellites.update');
        Route::delete('satellites/{satellite}', [SatelliteController::class, 'destroy'])->name('satellites.destroy');
        Route::get('satelites', fn () => redirect()->route('satellites.index', [], 301));

    });

    Route::middleware([
        'permission:create maltis lesson records|edit maltis lesson records|delete maltis lesson records|review maltis lesson records|approve maltis lesson records',
    ])->group(function () {
        Route::get('maltis-lessons', [MaltisLessonRecordController::class, 'index'])->name('maltis-lessons.index');
        Route::get('maltis-lessons/data', [MaltisLessonRecordController::class, 'data'])->name('maltis-lessons.data');
        Route::get('maltis-lessons/student-search', [MaltisLessonRecordController::class, 'studentSearch'])
            ->middleware('permission:create maltis lesson records|edit maltis lesson records')
            ->name('maltis-lessons.student-search');
        Route::get('maltis-lessons/{record}', [MaltisLessonRecordController::class, 'show'])->name('maltis-lessons.show');
        Route::get('maltis-lessons/{record}/review', [MaltisLessonRecordController::class, 'review'])
            ->middleware('permission:review maltis lesson records|approve maltis lesson records')
            ->name('maltis-lessons.review');
        Route::post('maltis-lessons/{record}/review', [MaltisLessonRecordController::class, 'markReviewed'])
            ->middleware('permission:review maltis lesson records')
            ->name('maltis-lessons.mark-reviewed');
        Route::post('maltis-lessons', [MaltisLessonRecordController::class, 'store'])
            ->middleware('permission:create maltis lesson records')
            ->name('maltis-lessons.store');
        Route::put('maltis-lessons/{record}', [MaltisLessonRecordController::class, 'update'])
            ->middleware('permission:edit maltis lesson records')
            ->name('maltis-lessons.update');
        Route::post('maltis-lessons/{record}/approve', [MaltisLessonRecordController::class, 'approve'])
            ->middleware('permission:approve maltis lesson records')
            ->name('maltis-lessons.approve');
        Route::post('maltis-lessons/{record}/reject', [MaltisLessonRecordController::class, 'reject'])
            ->middleware('permission:review maltis lesson records|approve maltis lesson records')
            ->name('maltis-lessons.reject');
        Route::get('maltis-lessons/{record}/proof', [MaltisLessonRecordController::class, 'proof'])
            ->name('maltis-lessons.proof');
        Route::delete('maltis-lessons/{record}', [MaltisLessonRecordController::class, 'destroy'])
            ->middleware('permission:delete maltis lesson records')
            ->name('maltis-lessons.destroy');
    });

    Route::get('my-vehicle', [FleetUpdateSubmissionController::class, 'index'])
        ->name('my-vehicle');
    Route::get('my-vehicle/{fleet}/locations', [FleetUpdateSubmissionController::class, 'locations'])
        ->name('my-vehicle.locations');
    Route::post('my-vehicle/{fleet}', [FleetUpdateSubmissionController::class, 'store'])
        ->name('my-vehicle.store');
    Route::get('my-fleet-updates', fn () => redirect()->route('my-vehicle', [], 301));
    Route::post('my-fleet-updates/{fleet}', [FleetUpdateSubmissionController::class, 'store']);
    Route::get('fleet-update-approvals', [FleetUpdateSubmissionController::class, 'approvals'])
        ->name('fleet-update-approvals.index');
    Route::get('fleet-update-approvals/{submission}/evidence/{field}', [FleetUpdateSubmissionController::class, 'evidence'])
        ->name('fleet-update-approvals.evidence');
    Route::post('fleet-update-approvals/{submission}/approve', [FleetUpdateSubmissionController::class, 'approve'])
        ->name('fleet-update-approvals.approve');
    Route::post('fleet-update-approvals/{submission}/reject', [FleetUpdateSubmissionController::class, 'reject'])
        ->name('fleet-update-approvals.reject');

    // CourseController::show remains the legacy JSON details endpoint.
    Route::get('courses/{course}', [CourseController::class, 'showPage'])
        ->where('course', '(?!create$|edit$)[^/]+')
        ->name('courses.show');
    Route::resource('courses', CourseController::class)
        ->except('show')
        ->parameters(['courses' => 'course']);
    // Lesson show and classroom form actions are stubs; working classroom forms use modals.
    Route::resource('lessons', LessonController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->parameters(['lessons' => 'lesson']);
    Route::resource('classrooms', ClassroomController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['classrooms' => 'classroom'])
        ->where(['classroom' => '(?!create$|edit$)[^/]+']);
    Route::resource('fleet', FleetController::class)
        ->parameters(['fleet' => 'fleet'])
        ->where(['fleet' => '(?!create$|edit$)[^/]+']);
});
