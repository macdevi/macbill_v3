<?php

namespace App\Models;

use App\Models\Scopes\WilayahScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Olt extends Model
{
    public const VENDORS = [
        'hsgq' => 'HSGQ',
        'cdata' => 'C-Data',
        'jolink' => 'Jo-Link',
    ];

    protected $fillable = [
        'name', 'vendor', 'host', 'snmp_port', 'snmp_version',
        'snmp_community', 'pon_ports', 'wilayah_id',
    ];

    protected $hidden = ['snmp_community'];

    protected static function booted(): void
    {
        static::addGlobalScope(new WilayahScope);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snmp_community' => 'encrypted',
            'snmp_port' => 'integer',
            'pon_ports' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Wilayah, $this>
     */
    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class);
    }
}
