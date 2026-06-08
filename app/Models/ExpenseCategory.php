<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseCategory extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    public const DEFAULTS = [
        'Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais',
        'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros',
    ];

    protected $fillable = ['name'];

    protected $casts = [];

    public function monthlyExpenses(): BelongsToMany
    {
        return $this->belongsToMany(MonthlyExpense::class, 'expense_category_monthly_expense')
            ->withTimestamps();
    }

    public static function seedDefaultsForCurrentTenant(): void
    {
        foreach (self::DEFAULTS as $name) {
            self::firstOrCreate(['name' => $name]);
        }
    }
}
