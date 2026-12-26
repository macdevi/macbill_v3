<?php

namespace App\Models;

use App\Models\Scopes\CustomerOwnedScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripayPayment extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const EXPIRED = 'expired';

    public const FAILED = 'failed';

    public const REFUND_FLAGGED = 'refund_flagged';

    protected static function booted(): void
    {
        static::addGlobalScope(new CustomerOwnedScope);
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'fee_customer' => 'integer',
            'total_amount' => 'integer',
            'priority_ids' => 'array',
            'raw_create' => 'array',
            'raw_callback' => 'array',
            'expired_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<BillingReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(BillingReceipt::class, 'receipt_id');
    }
}
