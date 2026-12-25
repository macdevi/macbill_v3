<?php

namespace App\Services;

class PaymentGateway
{
    public static function service(): TripayPayments
    {
        return config('payments.gateway') === 'midtrans'
            ? app(MidtransPayments::class)
            : app(TripayPayments::class);
    }
}
