<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Database\Eloquent\SoftDeletes;

class TrainingLevel extends Model
{
    use HasUuids, HasFactory, LogsActivity, SoftDeletes;

    private const SYSTEM_LEVEL_NAMES = ['finished', 'practical', 'registered', 'theory'];

    protected $fillable = ['name'];

    public function getActivitylogOptions(): \Spatie\Activitylog\LogOptions
    {
        return \Spatie\Activitylog\LogOptions::defaults();
    }

    protected $keyType = 'string';
    public $incrementing = false;

    public function students()
    {
        return $this->hasMany(Student::class, 'trainingLevel_id');
    }

    public function isSystemLevel(): bool
    {
        return in_array(strtolower(trim($this->name)), self::SYSTEM_LEVEL_NAMES, true);
    }
}
