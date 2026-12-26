<?php

namespace App\Services;

class PaymentGateway
{
    public static function service(): TripayPayments
    {
        return PaymentSettings::gateway() === 'midtrans'
            ? app(MidtransPayments::class)
            : app(TripayPayments::class);
    }
}
