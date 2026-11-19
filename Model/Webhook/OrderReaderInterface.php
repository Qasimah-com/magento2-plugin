<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Qasimha\Model\Order;

/**
 * Reads the order back from the API, the only source the store trusts.
 */
interface OrderReaderInterface
{
    /**
     * Reads by Qasimha order id.
     *
     * @param string $orderId
     * @return Order|null
     */
    public function byId(string $orderId): ?Order;

    /**
     * Reads by the store's reference.
     *
     * @param string $reference
     * @return Order|null
     */
    public function byReference(string $reference): ?Order;
}
