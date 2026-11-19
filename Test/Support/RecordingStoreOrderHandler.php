<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Support;

use Qasimha\Model\Order;
use Qasimha\Payment\Model\Webhook\StoreOrder;
use Qasimha\Payment\Model\Webhook\StoreOrderHandlerInterface;

class RecordingStoreOrderHandler implements StoreOrderHandlerInterface
{
    /** @var array<string, StoreOrder> */
    private array $orders = [];

    /** @var list<array{0: string, 1: string, 2: mixed}> */
    public array $calls = [];

    /**
     * @param StoreOrder $order
     * @return $this
     */
    public function with(StoreOrder $order): self
    {
        $this->orders[$order->reference] = $order;

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function find(string $reference): ?StoreOrder
    {
        return $this->orders[$reference] ?? null;
    }

    /**
     * @inheritdoc
     */
    public function markPaid(StoreOrder $storeOrder, Order $order): void
    {
        $this->calls[] = ['markPaid', $storeOrder->reference, $order->id];
    }

    /**
     * @inheritdoc
     */
    public function markReversed(StoreOrder $storeOrder, Order $order, ?float $amount): void
    {
        $this->calls[] = ['markReversed', $storeOrder->reference, $amount];
    }

    /**
     * @inheritdoc
     */
    public function markVoided(StoreOrder $storeOrder, Order $order): void
    {
        $this->calls[] = ['markVoided', $storeOrder->reference, $order->id];
    }

    /**
     * @inheritdoc
     */
    public function note(StoreOrder $storeOrder, string $note): void
    {
        $this->calls[] = ['note', $storeOrder->reference, $note];
    }

    /**
     * @return list<string>
     */
    public function methods(): array
    {
        return array_map(static fn (array $call): string => $call[0], $this->calls);
    }
}
