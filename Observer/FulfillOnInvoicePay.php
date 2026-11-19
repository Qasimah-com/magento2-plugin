<?php

declare(strict_types=1);

namespace Qasimha\Payment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Invoice;
use Qasimha\Payment\Model\Order\Fulfiller;

/**
 * sales_order_invoice_pay: an order with nothing to ship is fulfilled when it is paid.
 * The surrounding invoice transaction saves the order, so nothing is saved here.
 */
class FulfillOnInvoicePay implements ObserverInterface
{
    /**
     * Wires the fulfiller.
     *
     * @param Fulfiller $fulfiller
     */
    public function __construct(private readonly Fulfiller $fulfiller)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $invoice = $observer->getEvent()->getData('invoice');
        if (!$invoice instanceof Invoice) {
            return;
        }
        $order = $invoice->getOrder();
        if ($order->getIsVirtual()) {
            $this->fulfiller->fulfill($order, null, false);
        }
    }
}
