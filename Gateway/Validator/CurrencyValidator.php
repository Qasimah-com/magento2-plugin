<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Validator;

use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterface;

/**
 * The API finances Saudi riyal orders only.
 */
class CurrencyValidator extends AbstractValidator
{
    public const CURRENCY = 'SAR';

    /**
     * @inheritdoc
     */
    public function validate(array $validationSubject): ResultInterface
    {
        $currency = strtoupper((string) ($validationSubject['currency'] ?? ''));

        return $this->createResult($currency === self::CURRENCY, [__('Qasimha is available for SAR orders only.')]);
    }
}
