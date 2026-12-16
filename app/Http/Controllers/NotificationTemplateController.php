<?php

namespace App\Http\Controllers;

use App\Models\notification_template;
use App\Services\StudentNotificationTemplateCatalog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NotificationTemplateController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view notification templates')->only('create');
        $this->middleware('permission:edit notification templates')->only('update');
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $definitions = StudentNotificationTemplateCatalog::definitions();
        $records = notification_template::whereIn('type', array_keys($definitions))
            ->get()
            ->keyBy('type');

        $templates = collect($definitions)->map(function (array $definition, string $type) use ($records) {
            $record = $records->get($type);
            $storedBody = $record?->body;
            $emailField = function (string $field) use ($record, $definition): string {
                $value = $record ? $record->{$field} : null;

                return is_string($value) && trim($value) !== ''
                    ? $value
                    : ($definition[$field] ?? '');
            };
            $emailBody = $record?->email_body;
            if (!is_string($emailBody) || trim($emailBody) === '') {
                $emailBody = implode("\n\n", array_filter([
                    $emailField('email_greeting'),
                    $emailField('email_intro'),
                    $emailField('email_outro'),
                    $emailField('email_salutation'),
                ], static fn (string $part): bool => trim($part) !== ''));
            }

            return [
                'id' => $record?->id,
                'type' => $type,
                'label' => $definition['label'],
                'channels' => $definition['channels'],
                'body' => is_string($storedBody) && trim($storedBody) !== '' && trim($storedBody) !== '{MESSAGE}'
                    ? $storedBody
                    : ($definition['body_default'] ?? ''),
                'email_subject' => $emailField('email_subject'),
                'email_body' => $emailBody,
                'tags' => $definition['tags'] ?? [],
                'email_tags' => $definition['email_tags'] ?? [],
            ];
        })->values();

        $categories = $templates
            ->groupBy(fn (array $template) => preg_replace('/\s+(?:sms|email)$/i', '', $template['label']))
            ->map(function ($group, string $label) {
                return [
                    'label' => $label,
                    'sms' => $group->first(fn (array $template) => in_array('sms', $template['channels'], true)),
                    'email' => $group->first(fn (array $template) => in_array('email', $template['channels'], true)),
                ];
            })->values();

        return view('sms_templates', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorenotificationtemplateRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(notification_template $notification_template)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(notification_template $notification_template)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $template): Response
    {
        $record = ctype_digit($template)
            ? notification_template::findOrFail((int) $template)
            : notification_template::where('type', $template)->first();
        $type = $record?->type ?? $template;
        $definition = StudentNotificationTemplateCatalog::definitions()[$type] ?? abort(404);

        $rules = [];
        if (in_array('sms', $definition['channels'], true)) {
            $rules['body'] = ['nullable', 'string', 'max:5000'];
        }
        if (in_array('email', $definition['channels'], true)) {
            $rules += [
                'email_subject' => ['nullable', 'string', 'max:255'],
                'email_body' => ['nullable', 'string', 'max:20000'],
            ];
        }

        $validated = $request->validate($rules);
        if (!$record) {
            $record = new notification_template();
            $record->type = $type;
            $record->body = '';
        }

        foreach ($validated as $field => $value) {
            $record->{$field} = $value ?? '';
        }

        if (in_array('email', $definition['channels'], true)) {
            $record->email_greeting = '';
            $record->email_intro = '';
            $record->email_outro = '';
            $record->email_salutation = '';
        }

        $record->save();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Notification template saved.']);
        }

        return back()->with('success', 'Notification template saved.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(notification_template $notification_template)
    {
        //
    }
}
