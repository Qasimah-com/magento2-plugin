<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

/**
 * The store order as the processor needs to see it; the handle carries the platform object.
 */
class StoreOrder
{
    /**
     * Captures the store order's identity and state.
     *
     * @param string $reference
     * @param float $grandTotal
     * @param string|null $qasimhaOrderId
     * @param bool $isPaid
     * @param bool $canCancel
     * @param mixed $handle
     */
    public function __construct(
        public readonly string $reference,
        public readonly float $grandTotal,
        public readonly ?string $qasimhaOrderId,
        public readonly bool $isPaid,
        public readonly bool $canCancel,
        public readonly mixed $handle = null
    ) {
    }
}
