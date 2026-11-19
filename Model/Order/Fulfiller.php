<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Order;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Qasimha\Exception\QasimhaException;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * Tells Qasimha the order was fulfilled, once, with the tracking the store has.
 */
class Fulfiller
{
    /**
     * Wires the client provider, the repository and the log.
     *
     * @param ClientProvider $clients
     * @param OrderRepositoryInterface $orders
     * @param Log $log
     */
    public function __construct(
        private readonly ClientProvider $clients,
        private readonly OrderRepositoryInterface $orders,
        private readonly Log $log
    ) {
    }

    /**
     * Fulfils the whole order amount; a failure is recorded on the order and never blocks the store.
     *
     * @param Order $order
     * @param Shipment|null $shipment
     * @param bool $save
     * @return void
     */
    public function fulfill(Order $order, ?Shipment $shipment, bool $save = true): void
    {
        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== Config::METHOD_CODE) {
            return;
        }
        $qasimhaOrderId = (string) $payment->getAdditionalInformation(AdditionalInfo::ORDER_ID);
        if ($qasimhaOrderId === '' || $payment->getAdditionalInformation(AdditionalInfo::FULFILLED)) {
            return;
        }

        $request = ['shippedAmount' => (float) $order->getGrandTotal()];
        if ($shipment !== null) {
            foreach ($shipment->getTracks() as $track) {
                $request['shippingCompany'] = (string) $track->getTitle();
                $request['trackingNumber'] = (string) $track->getTrackNumber();
                break;
            }
        }

        try {
            $result = $this->clients->get((int) $order->getStoreId())->orders()->fulfill($qasimhaOrderId, $request);
        } catch (QasimhaException $exception) {
            $this->log->warning('fulfilment failed', [
                'reference' => $order->getIncrementId(),
                'qasimhaOrderId' => $qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);
            $order->addCommentToStatusHistory(__('Qasimha fulfilment failed: %1', $exception->getMessage()));
            if ($save) {
                $this->orders->save($order);
            }

            return;
        }

        $payment->setAdditionalInformation(AdditionalInfo::FULFILLED, true);
        if ($result->fulfilledAt !== null) {
            $payment->setAdditionalInformation(AdditionalInfo::FULFILLED_AT, $result->fulfilledAt);
        }
        if ($result->status !== null) {
            $payment->setAdditionalInformation(AdditionalInfo::STATUS, $result->status);
        }
        $order->addCommentToStatusHistory(__(
            'Qasimha fulfilment recorded for %1 (Qasimha order %2).',
            $order->formatPriceTxt((float) $order->getGrandTotal()),
            $qasimhaOrderId
        ));
        if ($save) {
            $this->orders->save($order);
        }
        $this->log->info('order fulfilled', [
            'reference' => $order->getIncrementId(),
            'qasimhaOrderId' => $qasimhaOrderId,
            'status' => $result->status,
        ]);
    }
}
