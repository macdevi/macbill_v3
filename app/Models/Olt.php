<?php

namespace App\Models;

use App\Models\Scopes\OltAccessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Olt extends Model
{
    public const VENDORS = [
        'hsgq' => 'HSGQ',
        'cdata' => 'C-Data',
        'jolink' => 'Jo-Link',
    ];

    /** Vendor yang sudah punya pembaca ONU, sehingga bisa dicocokkan ke pelanggan. */
    public const ONU_VENDORS = ['hsgq', 'cdata'];

    protected $fillable = [
        'name', 'vendor', 'host', 'snmp_port', 'snmp_version',
        'snmp_community', 'pon_ports', 'wilayah_id',
    ];

    protected $hidden = ['snmp_community'];

    protected static function booted(): void
    {
        static::addGlobalScope(new OltAccessScope);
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

    /**
     * Admin yang diberi akses ke OLT ini.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'olt_user');
    }
}
