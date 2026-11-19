<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Outcome;

/**
 * What the store may do with an order after reading it back from the API.
 */
enum Outcome: string
{
    case Paid = 'paid';
    case Mismatch = 'mismatch';
    case Pending = 'pending';
    case Failed = 'failed';
    case AfterPayment = 'after_payment';
    case Unknown = 'unknown';
}
