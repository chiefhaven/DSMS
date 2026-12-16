<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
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
                'description',
                fn (Activity $activity): string => $this->descriptionWithChanges($activity)
            )
            ->editColumn(
                'created_at',
                fn (Activity $activity): string => $activity->created_at?->format('j M, Y - H:i:s') ?? '—'
            )
            ->toJson();
    }

    private function descriptionWithChanges(Activity $activity): string
    {
        $attributes = data_get($activity->properties, 'attributes', []);
        $oldAttributes = data_get($activity->properties, 'old', []);
        if ($attributes instanceof \Illuminate\Support\Collection) {
            $attributes = $attributes->all();
        }
        if ($oldAttributes instanceof \Illuminate\Support\Collection) {
            $oldAttributes = $oldAttributes->all();
        }
        if (!is_array($attributes) || !is_array($oldAttributes)) {
            return $activity->description;
        }

        $changes = [];
        foreach ($attributes as $field => $newValue) {
            if (
                preg_match('/password|token|secret|credential|otp|verification_code/i', (string) $field)
                || in_array($field, ['id', 'created_at', 'updated_at', 'deleted_at'], true)
            ) {
                continue;
            }

            $label = Str::headline((string) $field);
            if ($activity->event === 'updated' && array_key_exists($field, $oldAttributes)) {
                $changes[] = $label . ' changed from ' . $this->formatActivityValue($oldAttributes[$field])
                    . ' to ' . $this->formatActivityValue($newValue);
            } elseif ($activity->event === 'created') {
                $changes[] = $label . ' set to ' . $this->formatActivityValue($newValue);
            }
        }

        return $changes
            ? $activity->description . ' Fields changed: ' . implode('; ', $changes) . '.'
            : $activity->description;
    }

    private function formatActivityValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'empty';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $encoded === false ? get_debug_type($value) : $encoded;
    }
}
