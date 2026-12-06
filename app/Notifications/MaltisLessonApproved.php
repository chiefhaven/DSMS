<?php

namespace App\Notifications;

use App\Models\MaltisLessonRecord;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MaltisLessonApproved extends Notification implements ShouldQueue
{
    use Queueable;

    private string $recordId;
    private string $studentId;
    private string $studentName;
    private string $lessonType;
    private string $enteredAt;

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
        $this->enteredAt = $record->entered_at->format('F j, Y');
    }

    public function via($notifiable): array
    {
        return ['database', SmsChannel::class, 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MaLTIS lesson entered')
            ->greeting('Hello '.$this->studentName.',')
            ->line("Your MaLTIS lessons for {$this->lessonType}, have been entered on {$this->enteredAt}.")
            ->salutation('Daron Driving School');
    }

    public function toSms($notifiable): string
    {
        return "Your MaLTIS lessons for {$this->lessonType}, have been entered on {$this->enteredAt}.";
    }

    public function toDatabase($notifiable): array
    {
        return [
            'type' => 'maltis_lesson_entered',
            'title' => 'MaLTIS lesson entered',
            'body' => "Your MaLTIS lessons for {$this->lessonType}, have been entered.",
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
