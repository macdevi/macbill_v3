<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerRequest extends Model
{
    protected $fillable = [
        'customer_id', 'type', 'status',
        'current_package_id', 'requested_package_id',
        'effective_from', 'message', 'admin_note',
        'handled_by', 'handled_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'handled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function currentPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'current_package_id');
    }

    public function requestedPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'requested_package_id');
    }
}
