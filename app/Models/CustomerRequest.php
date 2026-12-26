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

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<InternetPackage, $this> */
    public function currentPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'current_package_id');
    }

    /** @return BelongsTo<InternetPackage, $this> */
    public function requestedPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'requested_package_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'done' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => (string) $this->status,
        };
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'package_change' => 'Perubahan paket',
            'complaint' => 'Keluhan',
            'billing' => 'Masalah tagihan',
            default => (string) $this->type,
        };
    }
}
