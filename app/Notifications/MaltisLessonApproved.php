<?php

namespace App\Notifications;

use App\Models\MaltisLessonRecord;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\Messages\MailMessage;

class MaltisLessonApproved extends QueuedNotification
{

    private string $recordId;
    private string $studentId;
    private string $studentName;
    private string $lessonType;

    public function __construct(MaltisLessonRecord $record)
    {
        $student = $record->student;
        $this->recordId = (string) $record->getKey();
        $this->studentId = (string) $record->student_id;
        $this->studentName = trim(implode(' ', array_filter(
            [$student?->fname, $student?->mname, $student?->sname],
            fn ($part) => $part !== null && trim($part) !== ''
        )));
        $this->lessonType = $record->lesson_type;
    }

    public function via($notifiable): array
    {
        $channels = ['database', SmsChannel::class];

        if (is_string($notifiable->email) && trim($notifiable->email) !== '') {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MaLTIS lesson entered: ' . $this->lessonType)
            ->greeting('Hello '.$this->studentName.',')
            ->line("Your MaLTIS lessons for ({$this->lessonType}) have been entered.")
            ->salutation('Daron Driving School');
    }

    public function toSms($notifiable): string
    {
        return "Your MaLTIS lessons for ({$this->lessonType}) have been entered.";
    }

    public function smsTemplateData(): array
    {
        return [
            'STUDENT_NAME' => $this->studentName,
            'LESSON_TYPE' => $this->lessonType,
        ];
    }

    public function emailTemplateData($notifiable = null): array
    {
        return $this->smsTemplateData();
    }

    public function toDatabase($notifiable): array
    {
        return [
            'type' => 'maltis_lesson_entered',
            'title' => 'MaLTIS lesson entered',
            'body' => "Your MaLTIS lessons for ({$this->lessonType}) have been entered.",
            'maltis_lesson_record_id' => $this->recordId,
            'student_id' => $this->studentId,
            'url' => url('/dashboard'),
            'created_at' => now(),
        ];
    }

    public function toArray($notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}