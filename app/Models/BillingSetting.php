<?php

namespace App\Models;

use App\Services\LoginScreen;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class BillingSetting extends Model
{
    protected $fillable = [
        'default_due_day',
        'missing_day_policy',
        'due_change_scope',
        'isolation_mode',
        'default_invoice_day',
        'tax_name', 'tax_rate_bps', 'tax_mode', 'default_tax_enabled',
        'due_grace_days', 'wa_template', 'receipt_template',
    ];

    protected function casts(): array
    {
        return [
            'default_due_day' => 'integer',
            'default_invoice_day' => 'integer',
            'tax_rate_bps' => 'integer',
            'default_tax_enabled' => 'boolean',
            'login_screen' => 'array',
            'midtrans_server_key' => 'encrypted',
            'midtrans_signature_key' => 'encrypted',
            'midtrans_fees' => 'array',
        ];
    }

    /**
     * Menyimpan login_screen dari form lama tidak boleh menghapus opsi tambahan.
     *
     * @return Attribute<mixed, mixed>
     */
    protected function loginScreen(): Attribute
    {
        return Attribute::make(
            set: function ($value, array $attributes) {
                if (! is_array($value)) {
                    return $value === null ? null : json_encode($value);
                }

                $old = json_decode((string) ($attributes['login_screen'] ?? ''), true);
                $extras = is_array($old) ? array_intersect_key($old, array_flip(LoginScreen::EXTRA_KEYS)) : [];

                return json_encode(array_merge($extras, $value), JSON_UNESCAPED_UNICODE);
            }
        );
    }

    public static function current(): self
    {
        return static::findOrFail(1);
    }
}
