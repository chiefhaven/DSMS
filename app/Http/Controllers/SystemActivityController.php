<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

class SystemActivityController extends Controller
{
    public function index(): View
    {
        return view('system-activities.index');
    }

    public function data(): JsonResponse
    {
        $activities = Activity::query()
            ->with(['causer.Administrator', 'causer.Instructor'])
            ->latest('created_at');

        return DataTables::eloquent($activities)
            ->addColumn('performed_by', function (Activity $activity): string {
                $causer = $activity->causer;
                $firstName = $causer?->administrator?->fname
                    ?? $causer?->instructor?->fname
                    ?? null;
                $surname = $causer?->administrator?->sname
                    ?? $causer?->instructor?->sname
                    ?? null;

                return trim(($firstName ?? '') . ' ' . ($surname ?? '')) ?: 'System';
            })
            ->editColumn(
                'created_at',
                fn (Activity $activity): string => $activity->created_at?->format('j M, Y - H:i:s') ?? '—'
            )
            ->toJson();
    }
}
