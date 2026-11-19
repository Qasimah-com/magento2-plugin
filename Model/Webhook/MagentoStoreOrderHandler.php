<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Magento\Sales\Model\Order as SalesOrder;
use Qasimha\Model\Order;
use Qasimha\Payment\Model\Order\OrderLocator;
use Qasimha\Payment\Model\Order\OrderUpdater;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * Applies webhook outcomes to sales orders.
 */
class MagentoStoreOrderHandler implements StoreOrderHandlerInterface
{
    /**
     * Wires the locator, the updater and the DTO factory.
     *
     * @param OrderLocator $locator
     * @param OrderUpdater $updater
     * @param StoreOrderFactory $storeOrders
     */
    public function __construct(
        private readonly OrderLocator $locator,
        private readonly OrderUpdater $updater,
        private readonly StoreOrderFactory $storeOrders
    ) {
    }

    /**
     * @inheritdoc
     */
    public function find(string $reference): ?StoreOrder
    {
        $order = $this->locator->byIncrementId($reference);
        if ($order === null) {
            return null;
        }
        $qasimhaOrderId = (string) $order->getPayment()->getAdditionalInformation(AdditionalInfo::ORDER_ID);

        return $this->storeOrders->create([
            'reference' => (string) $order->getIncrementId(),
            'grandTotal' => (float) $order->getGrandTotal(),
            'qasimhaOrderId' => $qasimhaOrderId === '' ? null : $qasimhaOrderId,
            'isPaid' => $this->updater->isPaid($order),
            'canCancel' => $order->canCancel(),
            'handle' => $order,
        ]);
    }

    /**
     * @inheritdoc
     */
    public function markPaid(StoreOrder $storeOrder, Order $order): void
    {
        $this->updater->markPaid($this->sales($storeOrder), $order);
    }

    /**
     * @inheritdoc
     */
    public function markReversed(StoreOrder $storeOrder, Order $order, ?float $amount): void
    {
        $this->updater->recordRefund($this->sales($storeOrder), $order, $amount);
    }

    /**
     * @inheritdoc
     */
    public function markVoided(StoreOrder $storeOrder, Order $order): void
    {
        $this->updater->cancel(
            $this->sales($storeOrder),
            (string) __('Qasimha order %1 ended as %2; the order was cancelled.', $order->id, (string) $order->status),
            $order->status
        );
    }

    /**
     * @inheritdoc
     */
    public function note(StoreOrder $storeOrder, string $note): void
    {
        $this->updater->comment($this->sales($storeOrder), $note);
    }

    /**
     * Unwraps the sales order carried by the DTO.
     *
     * @param StoreOrder $storeOrder
     * @return SalesOrder
     */
    private function sales(StoreOrder $storeOrder): SalesOrder
    {
        return $storeOrder->handle;
    }
}
