<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Command;

use Magento\Framework\Phrase;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Qasimha\Exception\QasimhaException;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Payment\AdditionalInfo;
use Qasimha\Util\Uuid;

/**
 * Refunds through the API before the credit memo is saved; an API refusal, such as
 * AMOUNT_EXCEEDED, is shown to the admin as Qasimha worded it and no credit memo is created.
 */
class RefundCommand implements CommandInterface
{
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
        $amount = (float) SubjectReader::readAmount($commandSubject);
        $payment = $paymentDO->getPayment();
        $orderAdapter = $paymentDO->getOrder();
        $qasimhaOrderId = (string) $payment->getAdditionalInformation(AdditionalInfo::ORDER_ID);
        if ($qasimhaOrderId === '') {
            throw new CommandException(__('This order has no Qasimha order to refund.'));
        }

        try {
            $result = $this->clients->get((int) $orderAdapter->getStoreId())->orders()->refund($qasimhaOrderId, [
                'amount' => $amount,
                'reason' => 'Credit memo on order ' . $orderAdapter->getOrderIncrementId(),
            ]);
        } catch (QasimhaException $exception) {
            $this->log->warning('refund refused', [
                'reference' => $orderAdapter->getOrderIncrementId(),
                'qasimhaOrderId' => $qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);
            throw new CommandException(new Phrase($exception->getMessage()));
        }

        $payment->setTransactionId($qasimhaOrderId . '-refund-' . Uuid::v4());
        $payment->setIsTransactionClosed(true);
        $payment->setAdditionalInformation(AdditionalInfo::REFUNDED_AMOUNT, $result->refundedAmount);
        if ($result->status !== null) {
            $payment->setAdditionalInformation(AdditionalInfo::STATUS, $result->status);
        }
        $this->log->info('refund accepted', [
            'reference' => $orderAdapter->getOrderIncrementId(),
            'qasimhaOrderId' => $qasimhaOrderId,
            'status' => $result->status,
            'requestId' => $result->requestId,
        ]);

        return null;
    }
}
