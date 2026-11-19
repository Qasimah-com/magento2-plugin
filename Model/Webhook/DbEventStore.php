<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Qasimha\Payment\Model\ResourceModel\WebhookEvent;

/**
 * De-duplicates deliveries through the qasimha_webhook_event table.
 */
class DbEventStore implements EventStoreInterface
{
    /**
     * Wires the resource model.
     *
     * @param WebhookEvent $events
     */
    public function __construct(private readonly WebhookEvent $events)
    {
    }

    /**
     * @inheritdoc
     */
    public function record(string $eventId, string $eventType, ?string $orderReference): bool
    {
        return $this->events->recordOnce($eventId, $eventType, $orderReference);
    }
}
