<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Command;

use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Qasimha\Exception\QasimhaException;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Outcome\OrderOutcomeRule;
use Qasimha\Payment\Model\Outcome\Outcome;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * An online capture from the admin re-reads the order and succeeds only if Qasimha confirmed it;
 * the hosted checkout already took the first instalment, so nothing is sent.
 */
class CaptureCommand implements CommandInterface
{
    /**
     * Wires the client provider, the rule and the log.
     *
     * @param ClientProvider $clients
     * @param OrderOutcomeRule $rule
     * @param Log $log
     */
    public function __construct(
        private readonly ClientProvider $clients,
        private readonly OrderOutcomeRule $rule,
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
            throw new CommandException(__('This order has no Qasimha checkout session; it cannot be captured.'));
        }

        try {
            $order = $this->clients->get((int) $orderAdapter->getStoreId())->orders()->get($qasimhaOrderId);
        } catch (QasimhaException $exception) {
            $this->log->warning('capture check failed', [
                'reference' => $orderAdapter->getOrderIncrementId(),
                'qasimhaOrderId' => $qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);
            throw new CommandException(
                __('Qasimha could not be reached to confirm this order: %1', $exception->getMessage())
            );
        }

        $outcome = $this->rule->evaluateOrder(
            $order,
            (string) $orderAdapter->getOrderIncrementId(),
            (float) $orderAdapter->getGrandTotalAmount()
        );
        if ($outcome !== Outcome::Paid && $outcome !== Outcome::AfterPayment) {
            throw new CommandException(__(
                'Qasimha has not confirmed this order (status %1); it cannot be invoiced yet.',
                (string) $order->status
            ));
        }

        $payment->setTransactionId($qasimhaOrderId);
        $payment->setIsTransactionClosed(true);
        $payment->setAdditionalInformation(AdditionalInfo::STATUS, $order->status);

        return null;
    }
}
