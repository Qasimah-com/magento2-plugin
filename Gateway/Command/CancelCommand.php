<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Command;

use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Qasimha\Exception\ConflictException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * Void and cancel: closes the Qasimha order while the shopper never completed it. A Qasimha
 * order that already ended is left alone; a refusal never blocks the store cancellation.
 */
class CancelCommand implements CommandInterface
{
    private const ENDED = [
        OrderStatus::DECLINED,
        OrderStatus::EXPIRED,
        OrderStatus::CANCELLED,
        OrderStatus::VOIDED,
    ];

    /**
     * Wires the client provider and the log.
     *
     * @param ClientProvider $clients
     * @param Log $log
     */
    public function __construct(
        private readonly ClientProvider $clients,
        private readonly Log $log
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $payment = $paymentDO->getPayment();
        $orderAdapter = $paymentDO->getOrder();
        $qasimhaOrderId = (string) $payment->getAdditionalInformation(AdditionalInfo::ORDER_ID);
        if ($qasimhaOrderId === '') {
            return null;
        }
        $known = OrderStatus::normalize($payment->getAdditionalInformation(AdditionalInfo::STATUS));
        if (in_array($known, self::ENDED, true)) {
            return null;
        }

        $context = ['reference' => $orderAdapter->getOrderIncrementId(), 'qasimhaOrderId' => $qasimhaOrderId];
        try {
            $result = $this->clients->get((int) $orderAdapter->getStoreId())->orders()->cancel($qasimhaOrderId);
        } catch (ConflictException | ValidationException | NotFoundException $exception) {
            $this->log->warning('cancel not applied at Qasimha', $context + [
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);
            $payment->getOrder()->addCommentToStatusHistory(
                __('Qasimha did not cancel order %1: %2', $qasimhaOrderId, $exception->getMessage())
            );

            return null;
        } catch (QasimhaException $exception) {
            $this->log->error('cancel failed', $context + ['error' => $exception->getMessage()]);
            throw new CommandException(
                __('Qasimha could not be reached to cancel the order: %1', $exception->getMessage())
            );
        }

        if ($result->status !== null) {
            $payment->setAdditionalInformation(AdditionalInfo::STATUS, $result->status);
        }
        $this->log->info('order cancelled at Qasimha', $context + ['status' => $result->status]);

        return null;
    }
}
