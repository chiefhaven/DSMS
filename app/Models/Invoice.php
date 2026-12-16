<?php

declare(strict_types=1);
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;


class Invoice extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $casts = [
        'invoice_payment_due_date' => 'datetime',
        'date_created' => 'datetime',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];
    protected $hidden = [
        'payment_proof_path',
        'reviewed_by_user_id',
        'approved_by_user_id',
        'rejected_by_user_id',
    ];

    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        if ($user->hasRole('instructor')) {
            $instructor = $user->instructor;

            return $instructor
                ? $query->whereIn('student_id', $instructor->assignedStudents()->select('students.id'))
                : $query->whereRaw('1 = 0');
        }

        if ($user->canAny(['view invoices', 'review invoices', 'approve invoices'])) {
            return $query;
        }

        $canViewOwnInvoices = $user->can('view own invoices');
        $canViewCreatedInvoices = $user->can('Enroll students');
        if (!$canViewOwnInvoices && !$canViewCreatedInvoices) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $invoices) use ($user) {
            $invoices->whereRaw('1 = 0');
            if ($user->can('Enroll students')) {
                $invoices->orWhere('user_id', $user->getKey());
            }
            if ($user->can('view own invoices') && $user->student_id) {
                $invoices->orWhere('student_id', $user->student_id);
            }
        });
    }

    public function Student()
    {
       return $this->belongsTo(Student::class);
    }

    public function User()
    {
       return $this->belongsTo(User::class);
    }

    public function Course()
    {
       return $this->belongsTo(Course::class);
    }

    public function payableBalance(): float
    {
        $pendingTotal = Payment::where('invoice_id', $this->getKey())
            ->whereIn('status', ['reviewing', 'reviewed'])
            ->sum('amount_paid');

        return max(0.0, (float) $this->invoice_balance - (float) $pendingTotal);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user_activity')
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn(string $eventName) =>
                "Invoice number {$this->invoice_number} " .
                "{$eventName}."
            );
    }


}
