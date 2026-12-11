<?php

namespace App\Notifications;

use App\Notifications\Channels\SmsChannel;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Notifications\Messages\MailMessage;

class LessonScheduled extends QueuedNotification
{

    protected $student;
    protected $instructor;
    protected $schedule;
    protected $scheduleDate;
    protected $pivotData;

    public function __construct($schedule, $pivotData = [])
    {
        $this->student      = $schedule->student ?? null;
        $this->instructor   = $schedule->instructor ?? null;
        $this->schedule     = $schedule;
        $this->scheduleDate = Carbon::parse($schedule->start_time);
        $this->pivotData    = $pivotData;
    }

    public function via($notifiable)
    {
        return ['database', SmsChannel::class, 'mail'];
    }

    public function toMail($notifiable)
    {
        try {
            return (new MailMessage)
                ->subject('Lesson Scheduled: ' . ($this->pivotData['lesson_name'] ?? 'A Lesson'))
                ->greeting('Hello ' . ($this->student->fname ?? 'Student') . '!')
                ->line('Your lesson has been scheduled with ' . ($this->instructor->fname ?? '') . ' ' . ($this->instructor->sname ?? ''))
                ->line('Lesson: ' . ($this->pivotData['lesson_name'] ?? 'N/A'))
                ->line('Location: ' . ($this->pivotData['location'] ?? 'N/A'))
                ->line('Status: ' . ($this->pivotData['status'] ?? 'scheduled'))
                ->line('Date: ' . $this->scheduleDate->format('l, F j, Y'))
                ->line('Time: ' . $this->scheduleDate->format('g:i A'))
                ->action('View Schedule', url('/student/schedule'))
                ->line('Thank you for using our platform!');
        } catch (\Exception $e) {
            Log::error('Failed to generate lesson scheduled email: ' . $e->getMessage());
            return (new MailMessage)
                ->subject('Lesson Scheduled')
                ->line('A new lesson has been scheduled for you.');
        }
    }

    public function toSms($notifiable)
    {
        return sprintf(
            "Lesson Scheduled: %s with instructor %s on %s at %s. Location: %s. Check: %s",
            $this->pivotData['lesson'] ?? 'N/A',
            $this->instructor->fname ?? 'Instructor',
            $this->scheduleDate->format('F j, Y'),
            $this->scheduleDate->format('g:i A'),
            $this->pivotData['location'] ?? 'N/A',
            url('/student/schedule')
        );
    }

    public function smsTemplateData(): array
    {
        return [
            'LESSON' => $this->pivotData['lesson'] ?? 'N/A',
            'INSTRUCTOR' => $this->instructor->fname ?? 'Instructor',
            'DATE' => $this->scheduleDate->format('F j, Y'),
            'TIME' => $this->scheduleDate->format('g:i A'),
            'LOCATION' => $this->pivotData['location'] ?? 'N/A',
            'SCHEDULE_URL' => url('/student/schedule'),
        ];
    }

    public function emailTemplateData($notifiable = null): array
    {
        return [
            'LESSON_NAME' => $this->pivotData['lesson_name'] ?? 'A Lesson',
            'STUDENT_FIRST_NAME' => $this->student->fname ?? 'Student',
            'INSTRUCTOR_FIRST_NAME' => $this->instructor->fname ?? '',
            'INSTRUCTOR_SIR_NAME' => $this->instructor->sname ?? '',
            'LOCATION' => $this->pivotData['location'] ?? 'N/A',
            'STATUS' => $this->pivotData['status'] ?? 'scheduled',
            'DATE' => $this->scheduleDate->format('l, F j, Y'),
            'TIME' => $this->scheduleDate->format('g:i A'),
        ];
    }

    public function toDatabase($notifiable)
    {
        try {
            return [
                'title'       => 'New Lesson Scheduled',
                'body'        => sprintf(
                    "Lesson: %s with %s on %s at %s",
                    $this->pivotData['lesson'] ?? 'N/A',
                    $this->instructor->fname ?? 'Instructor',
                    $this->scheduleDate->format('F j, Y'),
                    $this->scheduleDate->format('g:i A')
                ),
                'student_id'  => $this->student->id ?? null,
                'schedule_id' => $this->schedule->id ?? null,
                'lesson_id'   => $this->pivotData['lesson_id'] ?? null,
                'location'    => $this->pivotData['location'] ?? null,
                'status'      => $this->pivotData['status'] ?? 'scheduled',
                'url'         => url('/student/schedule'),
                'created_at'  => now()->toDateTimeString(),
            ];
        } catch (\Exception $e) {
            Log::error('Failed to create database notification: ' . $e->getMessage());
            return [];
        }
    }

    public function toArray($notifiable)
    {
        return $this->toDatabase($notifiable);
    }
}
