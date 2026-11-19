<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Validator;

use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterface;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;
use Magento\Quote\Model\Quote\Payment;
use Qasimha\Payment\Model\Client\ClientProvider;

/**
 * Hides the method until a secret key exists for the store's environment.
 */
class AvailabilityValidator extends AbstractValidator
{
    /**
     * Wires the result factory and the client provider.
     *
     * @param ResultInterfaceFactory $resultFactory
     * @param ClientProvider $clients
     */
    public function __construct(
        ResultInterfaceFactory $resultFactory,
        private readonly ClientProvider $clients
    ) {
        parent::__construct($resultFactory);
    }

    /**
     * @inheritdoc
     */
    public function validate(array $validationSubject): ResultInterface
    {
        $payment = $validationSubject['payment'] ?? null;
        $storeId = null;
        if ($payment instanceof Payment && $payment->getQuote()) {
            $storeId = (int) $payment->getQuote()->getStoreId();
        }

        return $this->createResult($this->clients->isConfigured($storeId), [__('Qasimha is not configured.')]);
    }
}
