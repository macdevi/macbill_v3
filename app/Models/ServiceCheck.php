<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['service_target_id', 'status', 'latency_ms', 'http_code', 'checked_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latency_ms' => 'integer',
            'http_code' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceTarget, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(ServiceTarget::class, 'service_target_id');
    }
}
