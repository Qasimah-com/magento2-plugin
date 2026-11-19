<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Payment;

/**
 * Keys the module stores in the order payment's additional information.
 */
class AdditionalInfo
{
    public const ORDER_ID = 'qasimha_order_id';
    public const PAYMENT_URL = 'qasimha_payment_url';
    public const RETURN_TOKEN = 'qasimha_return_token';
    public const STATUS = 'qasimha_status';
    public const FULFILLED = 'qasimha_fulfilled';
    public const FULFILLED_AT = 'qasimha_fulfilled_at';
    public const REFUNDED_AMOUNT = 'qasimha_refunded_amount';
}
