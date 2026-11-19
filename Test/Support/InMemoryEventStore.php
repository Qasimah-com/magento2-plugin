<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Support;

use Qasimha\Payment\Model\Webhook\EventStoreInterface;

class InMemoryEventStore implements EventStoreInterface
{
    /** @var array<string, array{type: string, reference: string|null}> */
    public array $recorded = [];

    /**
     * @inheritdoc
     */
    public function record(string $eventId, string $eventType, ?string $orderReference): bool
    {
        if (isset($this->recorded[$eventId])) {
            return false;
        }
        $this->recorded[$eventId] = ['type' => $eventType, 'reference' => $orderReference];

        return true;
    }
}
