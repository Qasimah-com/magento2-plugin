<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Order;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Qasimha\Payment\Model\Config;

/**
 * Finds the sales order behind an order reference, only when it was placed with this method.
 */
class OrderLocator
{
    /**
     * Wires the repository and the criteria builder.
     *
     * @param OrderRepositoryInterface $orders
     * @param SearchCriteriaBuilder $criteria
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly SearchCriteriaBuilder $criteria
    ) {
    }

    /**
     * Loads the Qasimha order with this increment id, or null.
     *
     * @param string $incrementId
     * @return Order|null
     */
    public function byIncrementId(string $incrementId): ?Order
    {
        if (trim($incrementId) === '') {
            return null;
        }
        $criteria = $this->criteria->addFilter('increment_id', trim($incrementId))->setPageSize(1)->create();
        foreach ($this->orders->getList($criteria)->getItems() as $order) {
            if ($order instanceof Order && $this->isQasimha($order)) {
                return $order;
            }
        }

        return null;
    }

    /**
     * Whether the order was placed with the Qasimha method.
     *
     * @param Order $order
     * @return bool
     */
    public function isQasimha(Order $order): bool
    {
        $payment = $order->getPayment();

        return $payment !== null && $payment->getMethod() === Config::METHOD_CODE;
    }
}
