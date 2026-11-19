<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\ResourceModel;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The qasimha_webhook_event table: one row per delivered event id.
 */
class WebhookEvent extends AbstractDb
{
    public const TABLE = 'qasimha_webhook_event';

    /**
     * Binds the table and its primary key.
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(self::TABLE, 'event_id');
    }

    /**
     * Inserts the event id; the primary key makes a redelivery return false.
     *
     * @param string $eventId
     * @param string $eventType
     * @param string|null $orderReference
     * @return bool
     */
    public function recordOnce(string $eventId, string $eventType, ?string $orderReference): bool
    {
        try {
            $this->getConnection()->insert($this->getMainTable(), [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'order_reference' => $orderReference,
            ]);
        } catch (DuplicateException $exception) {
            return false;
        }

        return true;
    }
}
