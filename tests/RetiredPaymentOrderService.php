<?php

namespace Tests;

use App\Services\OrderService;

/**
 * Checkout is WhatsApp-only, but COD/Razorpay/UPI orders already in the database are still
 * settled through live routes (webhook, UPI verification). This lets tests create such orders.
 */
class RetiredPaymentOrderService extends OrderService
{
    protected function assertPaymentMethodAllowed(string $method): void
    {
        // every configured method is allowed in tests that exercise legacy payment flows
    }
}
