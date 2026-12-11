<?php

namespace App\Services;

use App\Notifications\ExpensePaymentConfirmationCode;
use App\Notifications\ExpensePaymentMade;
use App\Notifications\LessonScheduled;
use App\Notifications\MaltisLessonApproved;
use App\Notifications\StudentAccountSetup;
use App\Notifications\StudentAddedToExamList;
use App\Notifications\StudentCarAssigned;
use App\Notifications\StudentClassAssignment;
use App\Notifications\StudentEnrollment;
use App\Notifications\StudentTemplateEmailNotification;
use App\Notifications\StudentTicketNotification;
use Illuminate\Notifications\Notification;

final class StudentNotificationTemplateCatalog
{
    public static function definitions(): array
    {
        $emailDefaults = [
            'email_subject' => '{SUBJECT}',
            'email_greeting' => '{GREETING}',
            'email_intro' => '{INTRO}',
            'email_outro' => '{OUTRO}',
            'email_action_text' => '{ACTION_TEXT}',
            'email_salutation' => '{SALUTATION}',
        ];
        $emailTags = ['SUBJECT', 'GREETING', 'INTRO', 'OUTRO', 'MESSAGE', 'ACTION_TEXT', 'ACTION_URL', 'SALUTATION'];

        return [
            'New-registration' => array_merge([
                'label' => 'Student registration',
                'channels' => ['sms', 'email'],
                'body_default' => 'Welcome {FIRST_NAME} {SIR_NAME}. Your student registration is complete.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME'],
            ], $emailDefaults, [
                'email_subject' => 'Student registration complete',
                'email_greeting' => '',
                'email_intro' => 'Welcome {FIRST_NAME} {SIR_NAME}. Your student registration is complete.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME']),
            ]),
            'Enrollment' => [
                'label' => 'Student enrollment SMS',
                'channels' => ['sms'],
                'body_default' => 'Congratulations {FIRST_NAME} {SIR_NAME}, you are enrolled in {COURSE_NAME}.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'COURSE_NAME'],
            ],
            'Balance' => array_merge([
                'label' => 'Balance reminder',
                'channels' => ['sms', 'email'],
                'body_default' => 'Dear {FIRST_NAME} {SIR_NAME}, your outstanding balance is K{BALANCE}. Due date: {DUE_DATE}.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'INVOICE_TOTAL', 'INVOICE_PAID', 'BALANCE', 'DUE_DATE', 'COURSE_NAME'],
            ], $emailDefaults, [
                'email_subject' => 'Outstanding balance reminder',
                'email_greeting' => '',
                'email_intro' => 'Dear {FIRST_NAME} {SIR_NAME}, your outstanding balance is K{BALANCE}. Due date: {DUE_DATE}.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'INVOICE_TOTAL', 'INVOICE_PAID', 'BALANCE', 'DUE_DATE', 'COURSE_NAME']),
            ]),
            'Attendance' => array_merge([
                'label' => 'Student attendance',
                'channels' => ['sms', 'email'],
                'body_default' => 'Dear {FIRST_NAME} {SIR_NAME}, you have attended {TOTAL_ATTENDANCE_ENTERED} of {TOTAL_REQUIRED_ATTENDANCE} lessons. Remaining: {ATTENDANCE_BALANCE}.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'TOTAL_ATTENDANCE_ENTERED', 'ATTENDANCE_BALANCE', 'TOTAL_REQUIRED_ATTENDANCE'],
            ], $emailDefaults, [
                'email_subject' => 'Attendance update for {FIRST_NAME}',
                'email_greeting' => '',
                'email_intro' => 'Dear {FIRST_NAME} {SIR_NAME}, you have attended {TOTAL_ATTENDANCE_ENTERED} of {TOTAL_REQUIRED_ATTENDANCE} lessons. Remaining: {ATTENDANCE_BALANCE}.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'TOTAL_ATTENDANCE_ENTERED', 'ATTENDANCE_BALANCE', 'TOTAL_REQUIRED_ATTENDANCE', 'ATTENDANCE_DATE']),
            ]),
            'Payment' => array_merge([
                'label' => 'Student payment',
                'channels' => ['sms', 'email'],
                'body_default' => 'Payment received. Total paid: K{INVOICE_PAID}. Outstanding balance: K{BALANCE}.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'INVOICE_TOTAL', 'INVOICE_PAID', 'BALANCE', 'DUE_DATE', 'COURSE_NAME'],
            ], $emailDefaults, [
                'email_subject' => 'Student payment received',
                'email_greeting' => '',
                'email_intro' => 'Dear {FIRST_NAME} {SIR_NAME}, payment received. Total paid: K{INVOICE_PAID}. Outstanding balance: K{BALANCE}.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'INVOICE_TOTAL', 'INVOICE_PAID', 'BALANCE', 'DUE_DATE', 'COURSE_NAME']),
            ]),
            'Carassignment' => [
                'label' => 'Student vehicle assignment SMS',
                'channels' => ['sms'],
                'body_default' => 'Vehicle assigned: {CAR_ASSIGNED}. Classroom: {CLASS_ROOM_ASSIGNED}. Instructor: {INSTRUCTOR}.',
                'tags' => ['FIRST_NAME', 'MIDDLE_NAME', 'SIR_NAME', 'CAR_ASSIGNED', 'CLASS_ROOM_ASSIGNED', 'INSTRUCTOR'],
            ],
            'student_otp' => array_merge([
                'label' => 'Student sign-in code',
                'channels' => ['sms', 'email'],
                'body_default' => 'Your OTP is: {OTP}',
                'tags' => ['OTP'],
            ], $emailDefaults, [
                'email_subject' => 'Your student sign-in code',
                'email_greeting' => '',
                'email_intro' => 'Your student sign-in code is {OTP}.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['OTP']),
            ]),
            'student_announcement' => [
                'label' => 'Student announcement SMS',
                'channels' => ['sms'],
                'body_default' => '{MESSAGE}',
                'tags' => ['MESSAGE', 'FIRST_NAME', 'SIR_NAME', 'BALANCE'],
            ],
            'student_account_setup' => array_merge([
                'label' => 'Student account setup',
                'channels' => ['sms', 'email'],
                'body_default' => 'Student portal login: {EMAIL}. Set your password (expires in {EXPIRES_IN_MINUTES} minutes): {URL}',
                'tags' => ['EMAIL', 'EXPIRES_IN_MINUTES', 'URL'],
            ], $emailDefaults, [
                'email_subject' => 'Set up your student portal account',
                'email_greeting' => '',
                'email_intro' => "Your student portal login is {EMAIL}.\nUse the link below to set your password. The link expires in {EXPIRES_IN_MINUTES} minutes.",
                'email_outro' => 'If the link expires, request another from the sign-in page.',
                'email_action_text' => 'Set password',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['EMAIL', 'EXPIRES_IN_MINUTES']),
            ]),
            'expense_payment_confirmation' => array_merge([
                'label' => 'Student expense payment confirmation',
                'channels' => ['sms', 'email'],
                'body_default' => 'Your expense payment confirmation code is {CODE}. It expires in {EXPIRES_IN_MINUTES} minutes.',
                'tags' => ['CODE', 'EXPIRES_IN_MINUTES'],
            ], $emailDefaults, [
                'email_subject' => 'Expense payment confirmation code',
                'email_greeting' => 'Expense payment confirmation',
                'email_intro' => "Your confirmation code is:\n{CODE}\nThis code expires in {EXPIRES_IN_MINUTES} minutes.",
                'email_outro' => 'If you did not expect this code, you can ignore this message.',
                'email_action_text' => '',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['CODE', 'EXPIRES_IN_MINUTES']),
            ]),
            'expense_payment_made' => array_merge([
                'label' => 'Student expense payment receipt',
                'channels' => ['sms', 'email'],
                'body_default' => "Payment receipt: {STUDENT_FIRST_NAME} {STUDENT_SIR_NAME} paid K{AMOUNT} for {EXPENSE_TYPE}.{RECEIPT_LINE}",
                'tags' => ['STUDENT_FIRST_NAME', 'STUDENT_SIR_NAME', 'AMOUNT', 'EXPENSE_TYPE', 'RECEIPT_URL', 'RECEIPT_LINE'],
            ], $emailDefaults, [
                'email_subject' => 'Payment receipt',
                'email_greeting' => 'Hello {STUDENT_FIRST_NAME} {STUDENT_SIR_NAME},',
                'email_intro' => 'Payment of K{AMOUNT} received for {EXPENSE_TYPE}.',
                'email_outro' => 'Thank you.',
                'email_action_text' => 'View receipt',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['STUDENT_FIRST_NAME', 'STUDENT_SIR_NAME', 'AMOUNT', 'EXPENSE_TYPE']),
            ]),
            'lesson_scheduled' => array_merge([
                'label' => 'Student lesson scheduled',
                'channels' => ['sms', 'email'],
                'body_default' => 'Lesson Scheduled: {LESSON} with instructor {INSTRUCTOR} on {DATE} at {TIME}. Location: {LOCATION}. Check: {SCHEDULE_URL}',
                'tags' => ['LESSON', 'INSTRUCTOR', 'DATE', 'TIME', 'LOCATION', 'SCHEDULE_URL'],
            ], $emailDefaults, [
                'email_subject' => 'Lesson Scheduled: {LESSON_NAME}',
                'email_greeting' => 'Hello {STUDENT_FIRST_NAME}!',
                'email_intro' => "Your lesson has been scheduled with {INSTRUCTOR_FIRST_NAME} {INSTRUCTOR_SIR_NAME}.\nLesson: {LESSON_NAME}\nLocation: {LOCATION}\nStatus: {STATUS}\nDate: {DATE}\nTime: {TIME}",
                'email_outro' => 'Thank you for using our platform!',
                'email_action_text' => 'View Schedule',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['LESSON_NAME', 'STUDENT_FIRST_NAME', 'INSTRUCTOR_FIRST_NAME', 'INSTRUCTOR_SIR_NAME', 'LOCATION', 'STATUS', 'DATE', 'TIME']),
            ]),
            'maltis_lesson_approved' => array_merge([
                'label' => 'Student MaLTIS lesson entered',
                'channels' => ['sms', 'email'],
                'body_default' => 'Your MaLTIS lessons for ({LESSON_TYPE}) have been entered.',
                'tags' => ['STUDENT_NAME', 'LESSON_TYPE'],
            ], $emailDefaults, [
                'email_subject' => 'MaLTIS lesson entered: {LESSON_TYPE}',
                'email_greeting' => 'Hello {STUDENT_NAME},',
                'email_intro' => 'Your MaLTIS lessons for ({LESSON_TYPE}) have been entered.',
                'email_outro' => '',
                'email_action_text' => '',
                'email_salutation' => 'Daron Driving School',
                'email_tags' => array_merge($emailTags, ['STUDENT_NAME', 'LESSON_TYPE']),
            ]),
            'student_class_assignment' => array_merge([
                'label' => 'Student classroom assignment',
                'channels' => ['sms', 'email'],
                'body_default' => "Dear {STUDENT_FIRST_NAME} {STUDENT_MIDDLE_NAME} {STUDENT_SIR_NAME},\n\nYou have been assigned to classroom ({CLASSROOM_NAME}).\nContact instructor: {INSTRUCTOR_FIRST_NAME} {INSTRUCTOR_SIR_NAME}\nPhone: {INSTRUCTOR_PHONE}\n\nCheck your assignments here:\n{DASHBOARD_URL}\n\nIf you encounter any challenges, contact the administrator on +265887226317.\n\nBest regards,\nDARON DRIVING SCHOOL",
                'tags' => ['STUDENT_FIRST_NAME', 'STUDENT_MIDDLE_NAME', 'STUDENT_SIR_NAME', 'CLASSROOM_NAME', 'INSTRUCTOR_FIRST_NAME', 'INSTRUCTOR_SIR_NAME', 'INSTRUCTOR_PHONE', 'DASHBOARD_URL'],
            ], $emailDefaults, [
                'email_subject' => 'Assigned to Classroom: {CLASSROOM_NAME}',
                'email_greeting' => '',
                'email_intro' => 'You have been assigned to classroom {CLASSROOM_NAME} with Instructor {INSTRUCTOR_FIRST_NAME} {INSTRUCTOR_SIR_NAME}.',
                'email_outro' => 'If you have any questions, feel free to reach out.',
                'email_action_text' => 'Download our App to view more',
                'email_salutation' => 'Warm regards, Daron Driving School',
                'email_tags' => array_merge($emailTags, ['CLASSROOM_NAME', 'INSTRUCTOR_FIRST_NAME', 'INSTRUCTOR_SIR_NAME']),
            ]),
            'student_exam_list' => array_merge([
                'label' => 'Student exam list notice',
                'channels' => ['sms', 'email'],
                'body_default' => "You have been added to an exam list {SCHEDULED_ON}\nName: {STUDENT_FIRST_NAME} {STUDENT_SIR_NAME}\nAmount: K{AMOUNT}\nExpense type: {EXPENSE_TYPE}\nPlease go to office and collect your cash before date expires.",
                'tags' => ['STUDENT_FIRST_NAME', 'STUDENT_SIR_NAME', 'DATE', 'SCHEDULED_ON', 'AMOUNT', 'EXPENSE_TYPE'],
            ], $emailDefaults, [
                'email_subject' => 'Added to {EXPENSE_TYPE} list',
                'email_greeting' => 'Hello {STUDENT_FIRST_NAME},',
                'email_intro' => "You have been added to an exam list {SCHEDULED_FOR}\nAmount: K{AMOUNT}\nExpense: {EXPENSE_TYPE}",
                'email_outro' => 'Please go to the office and collect your cash.',
                'email_action_text' => 'View Details',
                'email_salutation' => '',
                'email_tags' => array_merge($emailTags, ['STUDENT_FIRST_NAME', 'SCHEDULED_FOR', 'AMOUNT', 'EXPENSE_TYPE']),
            ]),
            'student_enrollment_email' => array_merge([
                'label' => 'Student enrollment email',
                'channels' => ['email'],
                'tags' => [],
            ], $emailDefaults, [
                'email_subject' => 'You have been enrolled',
                'email_greeting' => '',
                'email_intro' => 'You have been enrolled in {COURSE_NAME}.',
                'email_outro' => 'If you have any questions, feel free to reach out.',
                'email_action_text' => 'View',
                'email_salutation' => 'Warm regards',
                'email_tags' => array_merge($emailTags, ['COURSE_NAME']),
            ]),
            'student_vehicle_assignment_email' => array_merge([
                'label' => 'Student vehicle assignment email',
                'channels' => ['email'],
                'tags' => [],
            ], $emailDefaults, [
                'email_subject' => 'You have been assigned a vehicle',
                'email_greeting' => '',
                'email_intro' => 'You have been assigned vehicle {VEHICLE}.',
                'email_outro' => 'If you have any questions, feel free to reach out.',
                'email_action_text' => 'View',
                'email_salutation' => 'Warm regards',
                'email_tags' => array_merge($emailTags, ['VEHICLE']),
            ]),
            'student_ticket_email' => array_merge([
                'label' => 'Student support ticket email',
                'channels' => ['email'],
                'tags' => [],
            ], $emailDefaults, [
                'email_subject' => '{SUBJECT}',
                'email_greeting' => '',
                'email_intro' => '{MESSAGE}',
                'email_outro' => '',
                'email_action_text' => 'Open ticket',
                'email_salutation' => '',
                'email_tags' => $emailTags,
            ]),
        ];
    }

    public static function normalizeLegacySmsType(string $type): string
    {
        return match (strtolower($type)) {
            'registration', 'new-registration' => 'New-registration',
            'enrollment', 'enrollement' => 'Enrollment',
            'balance' => 'Balance',
            'attendance' => 'Attendance',
            'payment' => 'Payment',
            'carassignment', 'car-assignment' => 'Carassignment',
            default => $type,
        };
    }

    public static function smsKeyFor(Notification $notification): ?string
    {
        return match (true) {
            $notification instanceof ExpensePaymentMade => 'expense_payment_made',
            $notification instanceof LessonScheduled => 'lesson_scheduled',
            $notification instanceof MaltisLessonApproved => 'maltis_lesson_approved',
            $notification instanceof StudentClassAssignment => 'student_class_assignment',
            $notification instanceof StudentAddedToExamList => 'student_exam_list',
            default => null,
        };
    }

    public static function emailKeyFor(Notification $notification, mixed $notifiable): ?string
    {
        if ($notification instanceof StudentTemplateEmailNotification) {
            $type = $notification->templateType();
            $definition = self::definitions()[$type] ?? null;

            return $definition && in_array('email', $definition['channels'], true)
                ? $type
                : null;
        }

        if ($notification instanceof StudentTicketNotification) {
            return method_exists($notifiable, 'hasRole') && $notifiable->hasRole('student')
                ? 'student_ticket_email'
                : null;
        }

        return match (true) {
            $notification instanceof StudentAccountSetup => 'student_account_setup',
            $notification instanceof ExpensePaymentConfirmationCode => 'expense_payment_confirmation',
            $notification instanceof ExpensePaymentMade => 'expense_payment_made',
            $notification instanceof LessonScheduled => 'lesson_scheduled',
            $notification instanceof MaltisLessonApproved => 'maltis_lesson_approved',
            $notification instanceof StudentClassAssignment => 'student_class_assignment',
            $notification instanceof StudentAddedToExamList => 'student_exam_list',
            $notification instanceof StudentEnrollment => 'student_enrollment_email',
            $notification instanceof StudentCarAssigned => 'student_vehicle_assignment_email',
            default => null,
        };
    }
}
