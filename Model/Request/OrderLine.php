<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

/**
 * One visible line of the store order, amounts excluding tax as the store computed them.
 */
class OrderLine
{
    /**
     * Captures one order line.
     *
     * @param string $referenceId
     * @param string $sku
     * @param string $name
     * @param float $qty
     * @param float $unitPrice
     * @param float $rowTotal
     * @param float $discountAmount
     * @param float $taxAmount
     * @param bool $isVirtual
     * @param string|null $imageUrl
     */
    public function __construct(
        public readonly string $referenceId,
        public readonly string $sku,
        public readonly string $name,
        public readonly float $qty,
        public readonly float $unitPrice,
        public readonly float $rowTotal,
        public readonly float $discountAmount = 0.0,
        public readonly float $taxAmount = 0.0,
        public readonly bool $isVirtual = false,
        public readonly ?string $imageUrl = null
    ) {
    }
}
