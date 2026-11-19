<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Qasimha\Model\Order;

/**
 * The store-side actions a verified event may trigger.
 */
interface StoreOrderHandlerInterface
{
    /**
     * Finds the store order by its reference.
     *
     * @param string $reference
     * @return StoreOrder|null
     */
    public function find(string $reference): ?StoreOrder;

    /**
     * Marks the store order paid from a confirmed API order.
     *
     * @param StoreOrder $storeOrder
     * @param Order $order
     * @return void
     */
    public function markPaid(StoreOrder $storeOrder, Order $order): void;

    /**
     * Records a refund made at Qasimha.
     *
     * @param StoreOrder $storeOrder
     * @param Order $order
     * @param float|null $amount
     * @return void
     */
    public function markReversed(StoreOrder $storeOrder, Order $order, ?float $amount): void;

    /**
     * Cancels an unpaid store order whose Qasimha order ended.
     *
     * @param StoreOrder $storeOrder
     * @param Order $order
     * @return void
     */
    public function markVoided(StoreOrder $storeOrder, Order $order): void;

    /**
     * Adds an admin-facing comment.
     *
     * @param StoreOrder $storeOrder
     * @param string $note
     * @return void
     */
    public function note(StoreOrder $storeOrder, string $note): void;
}
