<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Checkout;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Order\OrderUpdater;
use Qasimha\Payment\Model\Outcome\OrderOutcomeRule;
use Qasimha\Payment\Model\Outcome\Outcome;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * What the return and cancel routes share: read the order from the API, apply the outcome rule,
 * update the store order, and say which page the shopper should see.
 */
class Reconciler
{
    public const SUCCESS = 'success';
    public const DECLINED = 'declined';
    public const NOT_COMPLETED = 'not_completed';
    public const CANCELLED = 'cancelled';

    /**
     * Wires the client provider, the rule, the updater and the log.
     *
     * @param ClientProvider $clients
     * @param OrderOutcomeRule $rule
     * @param OrderUpdater $updater
     * @param Log $log
     */
    public function __construct(
        private readonly ClientProvider $clients,
        private readonly OrderOutcomeRule $rule,
        private readonly OrderUpdater $updater,
        private readonly Log $log
    ) {
    }

    /**
     * Reconciles the store order with the API and returns one of the page constants.
     *
     * @param Order $order
     * @param bool $shopperCancelled
     * @return string
     */
    public function reconcile(Order $order, bool $shopperCancelled): string
    {
        if ($this->updater->isPaid($order)) {
            return self::SUCCESS;
        }
        $payment = $order->getPayment();
        $qasimhaOrderId = (string) $payment->getAdditionalInformation(AdditionalInfo::ORDER_ID);
        $reference = (string) $order->getIncrementId();
        if ($qasimhaOrderId === '') {
            return self::NOT_COMPLETED;
        }

        try {
            $client = $this->clients->get((int) $order->getStoreId());
            $qasimhaOrder = $client->orders()->get($qasimhaOrderId);
        } catch (QasimhaException | LocalizedException $exception) {
            $this->log->error('order could not be read after return', [
                'reference' => $reference,
                'qasimhaOrderId' => $qasimhaOrderId,
                'error' => $exception->getMessage(),
            ]);

            return self::NOT_COMPLETED;
        }

        $outcome = $this->rule->evaluateOrder($qasimhaOrder, $reference, (float) $order->getGrandTotal());
        $this->log->info('return reconciled', [
            'reference' => $reference,
            'qasimhaOrderId' => $qasimhaOrderId,
            'status' => $qasimhaOrder->status,
            'outcome' => $outcome->value,
            'shopperCancelled' => $shopperCancelled,
        ]);

        switch ($outcome) {
            case Outcome::Paid:
                $this->updater->markPaid($order, $qasimhaOrder);

                return self::SUCCESS;
            case Outcome::Failed:
                $this->updater->cancel(
                    $order,
                    (string) __('Qasimha order %1 ended as %2.', $qasimhaOrderId, (string) $qasimhaOrder->status),
                    $qasimhaOrder->status
                );

                return $qasimhaOrder->status === OrderStatus::DECLINED ? self::DECLINED : self::NOT_COMPLETED;
            case Outcome::Pending:
                if ($shopperCancelled) {
                    $this->cancelAtQasimha($order, $qasimhaOrderId);

                    return self::CANCELLED;
                }

                return self::NOT_COMPLETED;
            case Outcome::Mismatch:
                $this->updater->comment($order, (string) __(
                    'Qasimha reports order %1 as confirmed with a different reference or total; '
                    . 'the order was not marked paid. Review it in the merchant portal.',
                    $qasimhaOrderId
                ));

                return self::NOT_COMPLETED;
            default:
                $this->updater->comment($order, (string) __(
                    'Qasimha order %1 is %2 but this order was never marked paid; review it.',
                    $qasimhaOrderId,
                    (string) $qasimhaOrder->status
                ));

                return self::NOT_COMPLETED;
        }
    }

    /**
     * Closes the open Qasimha order after the shopper backed out, then cancels the store order.
     *
     * @param Order $order
     * @param string $qasimhaOrderId
     * @return void
     */
    private function cancelAtQasimha(Order $order, string $qasimhaOrderId): void
    {
        $status = OrderStatus::CANCELLED;
        try {
            $result = $this->clients->get((int) $order->getStoreId())->orders()->cancel($qasimhaOrderId);
            $status = $result->status ?? $status;
        } catch (QasimhaException | LocalizedException $exception) {
            $this->log->warning('cancel after shopper return failed', [
                'reference' => $order->getIncrementId(),
                'qasimhaOrderId' => $qasimhaOrderId,
                'error' => $exception->getMessage(),
            ]);
            $status = null;
        }
        $this->updater->cancel(
            $order,
            (string) __('The shopper cancelled the Qasimha checkout (Qasimha order %1).', $qasimhaOrderId),
            $status
        );
    }
}
