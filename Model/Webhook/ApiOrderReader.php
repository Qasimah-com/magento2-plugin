<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

use Qasimha\Exception\NotFoundException;
use Qasimha\Model\Order;
use Qasimha\Payment\Model\Client\ClientProvider;

/**
 * Reads orders through the SDK; the reference lookup goes through the merchant order search.
 */
class ApiOrderReader implements OrderReaderInterface
{
    /**
     * Wires the client provider.
     *
     * @param ClientProvider $clients
     */
    public function __construct(private readonly ClientProvider $clients)
    {
    }

    /**
     * @inheritdoc
     */
    public function byId(string $orderId): ?Order
    {
        try {
            return $this->clients->get()->orders()->get($orderId);
        } catch (NotFoundException $exception) {
            return null;
        }
    }

    /**
     * @inheritdoc
     */
    public function byReference(string $reference): ?Order
    {
        $page = $this->clients->get()->orders()->list(['search' => $reference, 'pageSize' => 10]);
        foreach ($page->items as $summary) {
            if ($summary->orderReferenceId === $reference) {
                return $this->byId($summary->id);
            }
        }

        return null;
    }
}
