<?php

namespace App\Services;

use App\Models\notification_template;
use Illuminate\Notifications\Messages\MailMessage;

class StudentNotificationTemplateService
{
    public function renderSms(string $type, string $fallback, array $variables = []): string
    {
        $template = notification_template::where('type', $type)->first()?->body;
        if (!is_string($template) || trim($template) === '') {
            $template = StudentNotificationTemplateCatalog::definitions()[$type]['body_default'] ?? $fallback;
        }

        return $this->render($template, ['MESSAGE' => $fallback] + $variables);
    }

    public function applyEmailTemplate(string $type, MailMessage $message, array $templateData = []): void
    {
        $template = notification_template::where('type', $type)->first();
        $definition = StudentNotificationTemplateCatalog::definitions()[$type] ?? null;
        if (!$template && !$definition) {
            return;
        }

        $templateField = static function (string $field) use ($template, $definition): string {
            $value = $template?->{$field};
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }

            $default = $definition[$field] ?? '';

            return is_string($default) ? $default : '';
        };
        $variables = array_merge([
            'SUBJECT' => (string) ($message->subject ?? ''),
            'GREETING' => (string) ($message->greeting ?? ''),
            'INTRO' => implode("\n", array_map('strval', $message->introLines)),
            'OUTRO' => implode("\n", array_map('strval', $message->outroLines)),
            'MESSAGE' => implode("\n", array_map('strval', array_merge($message->introLines, $message->outroLines))),
            'ACTION_TEXT' => (string) ($message->actionText ?? ''),
            'ACTION_URL' => (string) ($message->actionUrl ?? ''),
            'SALUTATION' => (string) ($message->salutation ?? ''),
        ], $templateData);

        $emailBody = $template?->email_body;
        if (is_string($emailBody) && trim($emailBody) !== '') {
            $subject = $templateField('email_subject');
            if ($subject !== '') {
                $message->subject($this->render($subject, $variables));
            }

            $renderedBody = $this->render($emailBody, $variables);
            $message->greeting = null;
            $message->salutation = null;
            $message->introLines = preg_split('/\r\n|\r|\n/', $renderedBody);
            $message->outroLines = [];

            $actionText = $templateField('email_action_text');
            if ($actionText !== '' && $message->actionUrl) {
                $message->actionText = $this->render($actionText, $variables);
            }

            return;
        }

        foreach ([
            'email_subject' => 'subject',
            'email_greeting' => 'greeting',
            'email_salutation' => 'salutation',
        ] as $field => $property) {
            $value = $templateField($field);
            if ($value !== '') {
                $message->{$property}($this->render($value, $variables));
            }
        }

        foreach ([
            'email_intro' => 'introLines',
            'email_outro' => 'outroLines',
        ] as $field => $property) {
            $value = $templateField($field);
            if ($value !== '') {
                $rendered = $this->render($value, $variables);
                $message->{$property} = $rendered === ''
                    ? []
                    : preg_split('/\r\n|\r|\n/', $rendered);
            }
        }

        $actionText = $templateField('email_action_text');
        if ($actionText !== '' && $message->actionUrl) {
            $message->actionText = $this->render($actionText, $variables);
        }
    }

    public function render(string $template, array $variables): string
    {
        $replacements = [];
        foreach ($variables as $key => $value) {
            $replacements['{'.strtoupper((string) $key).'}'] = (string) $value;
        }

        return strtr($template, $replacements);
    }
}
