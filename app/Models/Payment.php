<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Payment extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['amount_paid'];

    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        if ($user->canAny(['view all fee payments', 'review fee payments', 'approve fee payments'])) {
            return $query;
        }

        return $query->where(function (Builder $payments) use ($user) {
            $payments->where('recorded_by_user_id', $user->getKey());
            if ($user->can('view own fee payments') && $user->student_id) {
                $payments->orWhere('student_id', $user->student_id);
            }
        });
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->transaction_id !== null && $model->transaction_id !== '') {
                return;
            }

            $datePrefix = now()->format('Ymd');
            $prefix = 'DARON' . $datePrefix;

            // Locking the query to avoid race conditions
            $lastPayment = Payment::where('transaction_id', 'like', $prefix . '%')
                ->lockForUpdate()
                ->orderBy('transaction_id', 'desc')
                ->first();

            $lastNumber = $lastPayment
                ? (int)substr($lastPayment->transaction_id, -4)
                : 0;

            $sequentialNumber = $lastNumber + 1;

            $model->transaction_id = sprintf('%s%04d', $prefix, $sequentialNumber);
        });
    }

    public function Student()
    {
       return $this->belongsTo(Student::class);
    }

    public function PaymentMethod()
    {
       return $this->belongsTo(PaymentMethod::class);
    }

    public function Invoice()
    {
       return $this->belongsTo(Invoice::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user_activity')
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn(string $eventName) =>
                "Payement with transaction id  {$this->transaction_id} " .
                "{$eventName}."
            );
    }
}
