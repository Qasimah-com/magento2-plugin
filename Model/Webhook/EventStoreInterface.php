<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

/**
 * Remembers delivered event ids so a redelivery is acknowledged without being applied twice.
 */
interface EventStoreInterface
{
    /**
     * Records the id; returns false when it was already recorded.
     *
     * @param string $eventId
     * @param string $eventType
     * @param string|null $orderReference
     * @return bool
     */
    public function record(string $eventId, string $eventType, ?string $orderReference): bool;
}
