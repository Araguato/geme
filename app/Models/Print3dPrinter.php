<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Print3dPrinter extends Model
{
    use HasFactory;

    protected $table = 'print3d_printers';

    protected $fillable = [
        'name',
        'technology',
        'purchase_price',
        'amortization_months',
        'daily_usage_hours',
        'power_watts',
        'monthly_maintenance',
        'default_failure_percent',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'purchase_price' => 'float',
        'amortization_months' => 'integer',
        'daily_usage_hours' => 'float',
        'power_watts' => 'integer',
        'monthly_maintenance' => 'float',
        'default_failure_percent' => 'float',
        'is_active' => 'boolean',
    ];

    public function monthlyHours(): float
    {
        return max(1.0, (float) $this->daily_usage_hours * 30.0);
    }

    public function totalLifeHours(): float
    {
        return max(1.0, (float) max(1, (int) $this->amortization_months) * $this->monthlyHours());
    }

    public function depreciationPerHour(): float
    {
        if ((float) $this->purchase_price <= 0) {
            return 0.0;
        }

        return round((float) $this->purchase_price / $this->totalLifeHours(), 4);
    }

    public function maintenancePerHour(): float
    {
        if ((float) $this->monthly_maintenance <= 0) {
            return 0.0;
        }

        return round((float) $this->monthly_maintenance / $this->monthlyHours(), 4);
    }

    public function machineCostPerHour(): float
    {
        return round($this->depreciationPerHour() + $this->maintenancePerHour(), 4);
    }

    public function toCalculatorArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'technology' => $this->technology,
            'purchase_price' => (float) $this->purchase_price,
            'amortization_months' => (int) $this->amortization_months,
            'daily_usage_hours' => (float) $this->daily_usage_hours,
            'power_watts' => (int) $this->power_watts,
            'monthly_maintenance' => (float) $this->monthly_maintenance,
            'default_failure_percent' => (float) $this->default_failure_percent,
            'depreciation_per_hour' => $this->depreciationPerHour(),
            'maintenance_per_hour' => $this->maintenancePerHour(),
            'machine_cost_per_hour' => $this->machineCostPerHour(),
        ];
    }
}
