<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Support;

use Qasimha\Model\Order;
use Qasimha\Payment\Model\Webhook\OrderReaderInterface;

class FakeOrderReader implements OrderReaderInterface
{
    /** @var array<string, Order> */
    private array $byId = [];

    /** @var array<string, Order> */
    private array $byReference = [];

    /** @var list<string> */
    public array $reads = [];

    /**
     * @param Order $order
     * @return $this
     */
    public function with(Order $order): self
    {
        $this->byId[$order->id] = $order;
        if ($order->orderReferenceId !== null) {
            $this->byReference[$order->orderReferenceId] = $order;
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function byId(string $orderId): ?Order
    {
        $this->reads[] = 'id:' . $orderId;

        return $this->byId[$orderId] ?? null;
    }

    /**
     * @inheritdoc
     */
    public function byReference(string $reference): ?Order
    {
        $this->reads[] = 'reference:' . $reference;

        return $this->byReference[$reference] ?? null;
    }
}
