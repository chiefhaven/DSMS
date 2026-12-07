<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExpenseTypeOption extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'amount_per_student',
        'expense_type_id',
        'fees_percent_threshhold',
        'period_threshold',
        'attendance_threshold',
        'requires_maltis',
        'is_active',
    ];

    protected $casts = [
        'requires_maltis' => 'boolean',
    ];

    public function expenseType()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function expense()
    {
        return $this->hasMany(Expense::class, 'expense_type_id');
    }
}
