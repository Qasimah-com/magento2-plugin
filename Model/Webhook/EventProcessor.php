<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\ValidationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;
use Qasimha\Model\WebhookEvent;
use Qasimha\Payment\Model\Outcome\OrderOutcomeRule;
use Qasimha\Payment\Model\Outcome\Outcome;
use Qasimha\Resource\Webhooks;

/**
 * Verifies a delivery, de-duplicates it, re-reads the order from the API and applies the same
 * outcome rule as the return route. The event body itself never changes a store order.
 */
class EventProcessor
{
    private const REVERSAL_TYPES = ['order.reversed', 'order.refunded', 'order.partially_refunded'];
    private const VOID_TYPES = ['order.voided', 'order.cancelled', 'order.expired', 'order.declined'];

    /**
     * Wires the SDK verifier, the event store, the API reader, the store handler and the rule.
     *
     * @param Webhooks $webhooks
     * @param EventStoreInterface $events
     * @param OrderReaderInterface $orders
     * @param StoreOrderHandlerInterface $store
     * @param OrderOutcomeRule $rule
     */
    public function __construct(
        private readonly Webhooks $webhooks,
        private readonly EventStoreInterface $events,
        private readonly OrderReaderInterface $orders,
        private readonly StoreOrderHandlerInterface $store,
        private readonly OrderOutcomeRule $rule
    ) {
    }

    /**
     * Handles one delivery: the raw body exactly as received, the request headers, and the clock.
     *
     * @param string $rawBody
     * @param array $headers
     * @param int|null $now
     * @return ProcessingResult
     */
    public function process(string $rawBody, array $headers, ?int $now = null): ProcessingResult
    {
        $options = $now === null ? [] : ['now' => $now];
        try {
            $event = $this->webhooks->constructEvent($rawBody, $headers, null, $options);
        } catch (WebhookSignatureException $exception) {
            return $this->rejected(ProcessingResult::INVALID_SIGNATURE, 400, $exception->reason);
        } catch (ValidationException $exception) {
            return $this->rejected(ProcessingResult::INVALID_BODY, 400, $exception->getMessage());
        } catch (ConfigurationException $exception) {
            return $this->rejected(ProcessingResult::NOT_CONFIGURED, 500, $exception->getMessage());
        }

        if ($event->id === null || $event->id === '') {
            return $this->rejected(ProcessingResult::INVALID_BODY, 400, 'missing event id');
        }
        $type = $event->type ?? '';
        if (!$this->events->record($event->id, $type, $event->orderReferenceId)) {
            return $this->result(ProcessingResult::DUPLICATE, $event);
        }
        if ($event->orderReferenceId === null || $event->orderReferenceId === '') {
            return $this->result(ProcessingResult::NO_REFERENCE, $event);
        }

        $storeOrder = $this->store->find($event->orderReferenceId);
        if ($storeOrder === null) {
            return $this->result(ProcessingResult::UNKNOWN_ORDER, $event);
        }
        $knownId = $storeOrder->qasimhaOrderId;
        if ($knownId !== null && $event->orderId !== null && $knownId !== $event->orderId) {
            return $this->result(ProcessingResult::ORDER_ID_MISMATCH, $event);
        }

        $order = $this->read($storeOrder, $event);
        if ($order === null) {
            return $this->result(ProcessingResult::ORDER_NOT_FOUND, $event);
        }

        return $this->apply($storeOrder, $order, $event, $type);
    }

    /**
     * Reads the API order by the id the store holds, else the event's id, else the reference.
     *
     * @param StoreOrder $storeOrder
     * @param WebhookEvent $event
     * @return Order|null
     */
    private function read(StoreOrder $storeOrder, WebhookEvent $event): ?Order
    {
        $id = $storeOrder->qasimhaOrderId ?? $event->orderId;
        if ($id !== null && $id !== '') {
            return $this->orders->byId($id);
        }

        return $this->orders->byReference($storeOrder->reference);
    }

    /**
     * Applies the outcome rule, then the event type for refunds and voids.
     *
     * @param StoreOrder $storeOrder
     * @param Order $order
     * @param WebhookEvent $event
     * @param string $type
     * @return ProcessingResult
     */
    private function apply(StoreOrder $storeOrder, Order $order, WebhookEvent $event, string $type): ProcessingResult
    {
        $outcome = $this->rule->evaluateOrder($order, $storeOrder->reference, $storeOrder->grandTotal);

        if ($outcome === Outcome::Paid) {
            if ($storeOrder->isPaid) {
                return $this->result(ProcessingResult::ALREADY_PAID, $event);
            }
            $this->store->markPaid($storeOrder, $order);

            return $this->result(ProcessingResult::PAID, $event);
        }
        if ($outcome === Outcome::Mismatch) {
            $this->store->note($storeOrder, sprintf(
                'Webhook %s: the order is confirmed at Qasimha but its reference or total differs from this order; '
                . 'not marked paid. Qasimha order %s.',
                $type,
                $order->id
            ));

            return $this->result(ProcessingResult::MISMATCH, $event);
        }
        if (in_array($type, self::REVERSAL_TYPES, true) || $this->isReversed($order->status)) {
            if ($storeOrder->isPaid) {
                $this->store->markReversed($storeOrder, $order, $event->amount);

                return $this->result(ProcessingResult::REVERSED, $event);
            }
            $this->store->note($storeOrder, sprintf('Webhook %s received for an order not paid in the store.', $type));

            return $this->result(ProcessingResult::NO_CHANGE, $event);
        }
        if ($outcome === Outcome::Failed || in_array($type, self::VOID_TYPES, true)) {
            if (!$storeOrder->isPaid && $storeOrder->canCancel) {
                $this->store->markVoided($storeOrder, $order);

                return $this->result(ProcessingResult::VOIDED, $event);
            }
            $this->store->note($storeOrder, sprintf(
                'Webhook %s: Qasimha order %s is %s; the store order was left as it is.',
                $type,
                $order->id,
                (string) $order->status
            ));

            return $this->result(ProcessingResult::NO_CHANGE, $event);
        }
        if ($outcome === Outcome::AfterPayment && !$storeOrder->isPaid) {
            $this->store->note($storeOrder, sprintf(
                'Webhook %s: Qasimha order %s is %s but this order was never marked paid; review it.',
                $type,
                $order->id,
                (string) $order->status
            ));
        }

        return $this->result(ProcessingResult::NO_CHANGE, $event);
    }

    /**
     * Whether the API status is one of the reversed states.
     *
     * @param string|null $status
     * @return bool
     */
    private function isReversed(?string $status): bool
    {
        return in_array($status, [OrderStatus::PARTIALLY_REVERSED, OrderStatus::FULLY_REVERSED], true);
    }

    /**
     * Builds a refused result carrying the reason.
     *
     * @param string $outcome
     * @param int $httpStatus
     * @param string $detail
     * @return ProcessingResult
     */
    private function rejected(string $outcome, int $httpStatus, string $detail): ProcessingResult
    {
        return new ProcessingResult($outcome, $httpStatus, null, null, null, $detail);
    }

    /**
     * Builds an acknowledged (200) result.
     *
     * @param string $outcome
     * @param WebhookEvent $event
     * @return ProcessingResult
     */
    private function result(string $outcome, WebhookEvent $event): ProcessingResult
    {
        return new ProcessingResult($outcome, 200, $event->id, $event->type, $event->orderReferenceId);
    }
}
