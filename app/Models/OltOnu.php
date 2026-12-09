<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OltOnu extends Model
{
    public const STATUS_ONLINE = 1;

    public const STATUS_OFFLINE = 2;

    protected $fillable = [
        'olt_id', 'snmp_index', 'pon_port', 'onu_number', 'name', 'mac',
        'vendor', 'model', 'status_code', 'rx_power', 'distance_m', 'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snmp_index' => 'integer',
            'pon_port' => 'integer',
            'onu_number' => 'integer',
            'status_code' => 'integer',
            'rx_power' => 'decimal:2',
            'distance_m' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Olt, $this>
     */
    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function rxLevel(): string
    {
        if ($this->rx_power === null) {
            return 'none';
        }

        $rx = (float) $this->rx_power;

        return match (true) {
            $rx <= -27.0 => 'bad',
            $rx <= -25.0 => 'warn',
            default => 'ok',
        };
    }
}
