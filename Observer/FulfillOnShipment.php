<?php

declare(strict_types=1);

namespace Qasimha\Payment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Shipment;
use Qasimha\Payment\Model\Order\Fulfiller;
use Qasimha\Payment\Model\Order\OrderUpdater;

/**
 * sales_order_shipment_save_after: the first shipment fulfils the Qasimha order.
 */
class FulfillOnShipment implements ObserverInterface
{
    /**
     * Wires the fulfiller and the updater.
     *
     * @param Fulfiller $fulfiller
     * @param OrderUpdater $updater
     */
    public function __construct(
        private readonly Fulfiller $fulfiller,
        private readonly OrderUpdater $updater
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $shipment = $observer->getEvent()->getData('shipment');
        if (!$shipment instanceof Shipment) {
            return;
        }
        $order = $shipment->getOrder();
        if ($this->updater->isPaid($order)) {
            $this->fulfiller->fulfill($order, $shipment);
        }
    }
}
