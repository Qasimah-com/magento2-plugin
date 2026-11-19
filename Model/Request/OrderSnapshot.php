<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

/**
 * Everything the session request needs from a store order, detached from the framework.
 *
 * Order-level amounts follow the store's own totals: tax and shipping excluding tax, and the
 * discount as an absolute value covering item and shipping discounts together.
 */
class OrderSnapshot
{
    /**
     * Captures the order; $lines is a list of OrderLine.
     *
     * @param string $reference
     * @param float $grandTotal
     * @param float $taxAmount
     * @param float $shippingAmount
     * @param float $discountAmount
     * @param string $currencyCode
     * @param array $lines
     * @param Party $consumer
     * @param Address|null $shippingAddress
     * @param Address|null $billingAddress
     * @param string|null $description
     */
    public function __construct(
        public readonly string $reference,
        public readonly float $grandTotal,
        public readonly float $taxAmount,
        public readonly float $shippingAmount,
        public readonly float $discountAmount,
        public readonly string $currencyCode,
        public readonly array $lines,
        public readonly Party $consumer,
        public readonly ?Address $shippingAddress,
        public readonly ?Address $billingAddress = null,
        public readonly ?string $description = null
    ) {
    }
}
