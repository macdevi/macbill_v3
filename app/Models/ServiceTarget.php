<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceTarget extends Model
{
    protected $fillable = ['category', 'name', 'url', 'enabled', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<ServiceCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(ServiceCheck::class);
    }
}
