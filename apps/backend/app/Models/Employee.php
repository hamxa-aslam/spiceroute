<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'employee_no', 'name', 'role', 'phone', 'address', 'joined_at', 'salary_type', 'base_salary', 'daily_rate', 'is_active'])]
class Employee extends Model
{
    protected function casts(): array
    {
        return [
            'joined_at' => 'date',
            'base_salary' => 'decimal:2',
            'daily_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }
}
