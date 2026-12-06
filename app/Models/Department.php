<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Department extends Model
{
    use HasUuids, HasFactory, LogsActivity, SoftDeletes;
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = ['name', 'code', 'description'];

    public function isProtectedFromDeletion(): bool
    {
        return in_array(strtolower(trim($this->name)), ['practical', 'theory'], true);
    }

    public function instructors(): HasMany
    {
        return $this->hasMany(Instructor::class, 'department_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'department_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user_activity')
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn(string $eventName) =>
                "Department {$this->name} " .
                "{$eventName}."
            );
    }

}
