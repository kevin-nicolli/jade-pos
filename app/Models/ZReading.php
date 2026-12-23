<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Setting\Entities\Setting;

class ZReading extends Model
{
    protected $fillable = [
        'z_counter',
        'terminal_id',
        'reading_date',
        'beg_invoice_no',
        'end_invoice_no',
        'gross_sales',
        'discounts_total',
        'vat_amount',
        'prev_grand_total',
        'new_grand_total',
        'expected_cash',
        'actual_cash',
        'cash_variance',
        'ewallet_expected_total',
        'ewallet_actual_total',
        'ewallet_variance',
        'tender_breakdown_json',
        'closed_by',
    ];

    protected $casts = [
        'z_counter' => 'integer',
        'reading_date' => 'date',
        'gross_sales' => 'decimal:2',
        'discounts_total' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'prev_grand_total' => 'decimal:2',
        'new_grand_total' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'actual_cash' => 'decimal:2',
        'cash_variance' => 'decimal:2',
        'ewallet_expected_total' => 'decimal:2',
        'ewallet_actual_total' => 'decimal:2',
        'ewallet_variance' => 'decimal:2',
        'tender_breakdown_json' => 'array',
    ];

    public function terminal()
    {
        return $this->belongsTo(Setting::class, 'terminal_id', 'id');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by', 'id');
    }
}
