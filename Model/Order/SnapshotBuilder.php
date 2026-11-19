<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Order;

use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Model\Order;
use Qasimha\Payment\Model\Request\Address;
use Qasimha\Payment\Model\Request\OrderLine;
use Qasimha\Payment\Model\Request\OrderSnapshot;
use Qasimha\Payment\Model\Request\Party;

/**
 * Detaches the sales order into the framework-free snapshot the request builder maps.
 */
class SnapshotBuilder
{
    /**
     * Builds the snapshot from the visible order lines, totals, customer and addresses.
     *
     * @param Order $order
     * @return OrderSnapshot
     */
    public function fromOrder(Order $order): OrderSnapshot
    {
        $lines = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $lines[] = new OrderLine(
                (string) ($item->getItemId() ?: $item->getSku()),
                (string) $item->getSku(),
                (string) $item->getName(),
                (float) $item->getQtyOrdered(),
                (float) $item->getPrice(),
                (float) $item->getRowTotal(),
                (float) $item->getDiscountAmount(),
                (float) $item->getTaxAmount(),
                (bool) $item->getIsVirtual()
            );
        }

        $billing = $order->getBillingAddress();
        $shipping = $order->getIsVirtual() ? null : $order->getShippingAddress();
        $contact = $billing ?? $shipping;
        $consumer = new Party(
            (string) ($order->getCustomerFirstname() ?: $contact?->getFirstname()),
            (string) ($order->getCustomerLastname() ?: $contact?->getLastname()),
            $billing?->getTelephone() ?: $shipping?->getTelephone(),
            $order->getCustomerEmail()
        );

        return new OrderSnapshot(
            (string) $order->getIncrementId(),
            (float) $order->getGrandTotal(),
            (float) $order->getTaxAmount(),
            (float) $order->getShippingAmount(),
            (float) $order->getDiscountAmount(),
            (string) $order->getOrderCurrencyCode(),
            $lines,
            $consumer,
            $shipping === null ? null : $this->address($shipping),
            $billing === null ? null : $this->address($billing),
            'Order ' . $order->getIncrementId()
        );
    }

    /**
     * Maps an order address.
     *
     * @param OrderAddressInterface $address
     * @return Address
     */
    private function address(OrderAddressInterface $address): Address
    {
        $street = $address->getStreet();

        return new Address(
            (string) $address->getFirstname(),
            (string) $address->getLastname(),
            is_array($street) ? $street : [(string) $street],
            (string) $address->getCity(),
            (string) $address->getCountryId(),
            $address->getRegion(),
            $address->getPostcode(),
            $address->getTelephone()
        );
    }
}
