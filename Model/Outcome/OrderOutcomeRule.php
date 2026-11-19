<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Outcome;

use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;

/**
 * The one rule every route applies before touching the store order: only a Confirmed order whose
 * reference and total match what the store expected counts as paid. The return URL and the
 * webhook body are navigation and notification; the API read is the proof.
 */
class OrderOutcomeRule
{
    private const PENDING = [
        OrderStatus::DRAFT,
        OrderStatus::NEW,
        OrderStatus::APPROVED,
        OrderStatus::UPDATED,
        OrderStatus::AWAITING_CHECKOUT,
    ];
    private const FAILED = [
        OrderStatus::DECLINED,
        OrderStatus::EXPIRED,
        OrderStatus::CANCELLED,
        OrderStatus::VOIDED,
    ];
    private const AFTER_PAYMENT = [
        OrderStatus::PARTIALLY_FULFILLED,
        OrderStatus::FULLY_FULFILLED,
        OrderStatus::PARTIALLY_REVERSED,
        OrderStatus::FULLY_REVERSED,
        OrderStatus::SETTLED,
        OrderStatus::WRITTEN_OFF,
    ];

    /**
     * Evaluates an SDK order against the store's reference and grand total.
     *
     * @param Order $order
     * @param string $expectedReference
     * @param float $expectedTotal
     * @return Outcome
     */
    public function evaluateOrder(Order $order, string $expectedReference, float $expectedTotal): Outcome
    {
        return $this->evaluate(
            $order->status,
            $order->orderReferenceId,
            $order->totalAmount,
            $expectedReference,
            $expectedTotal
        );
    }

    /**
     * Evaluates the raw status, reference and total; the status may be the name or the integer form.
     *
     * @param string|null $status
     * @param string|null $reference
     * @param float|null $total
     * @param string $expectedReference
     * @param float $expectedTotal
     * @return Outcome
     */
    public function evaluate(
        ?string $status,
        ?string $reference,
        ?float $total,
        string $expectedReference,
        float $expectedTotal
    ): Outcome {
        $status = OrderStatus::normalize($status);
        if ($status === OrderStatus::CONFIRMED) {
            return $this->matches($reference, $total, $expectedReference, $expectedTotal)
                ? Outcome::Paid
                : Outcome::Mismatch;
        }
        if (in_array($status, self::PENDING, true)) {
            return Outcome::Pending;
        }
        if (in_array($status, self::FAILED, true)) {
            return Outcome::Failed;
        }
        if (in_array($status, self::AFTER_PAYMENT, true)) {
            return Outcome::AfterPayment;
        }

        return Outcome::Unknown;
    }

    /**
     * Whether the reference is identical and the total equal to the halala.
     *
     * @param string|null $reference
     * @param float|null $total
     * @param string $expectedReference
     * @param float $expectedTotal
     * @return bool
     */
    public function matches(?string $reference, ?float $total, string $expectedReference, float $expectedTotal): bool
    {
        if ($reference === null || $total === null) {
            return false;
        }

        return trim($reference) === trim($expectedReference)
            && (int) round($total * 100) === (int) round($expectedTotal * 100);
    }
}
