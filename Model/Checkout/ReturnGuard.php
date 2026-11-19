<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Checkout;

use Magento\Framework\App\RequestInterface;
use Magento\Sales\Model\Order;
use Qasimha\Payment\Model\Order\OrderLocator;
use Qasimha\Payment\Model\Payment\AdditionalInfo;
use Qasimha\Payment\Model\Url\ReturnUrlBuilder;

/**
 * Resolves the store order named by the module's own return parameters and checks the token
 * that was issued when the session was created. Parameters the hosted page appends are ignored.
 */
class ReturnGuard
{
    /**
     * Wires the locator.
     *
     * @param OrderLocator $locator
     */
    public function __construct(private readonly OrderLocator $locator)
    {
    }

    /**
     * Returns the order when the reference exists and the token matches, else null.
     *
     * @param RequestInterface $request
     * @return Order|null
     */
    public function resolve(RequestInterface $request): ?Order
    {
        $reference = (string) $request->getParam(ReturnUrlBuilder::PARAM_ORDER, '');
        $token = (string) $request->getParam(ReturnUrlBuilder::PARAM_TOKEN, '');
        if ($reference === '' || $token === '') {
            return null;
        }
        $order = $this->locator->byIncrementId($reference);
        if ($order === null) {
            return null;
        }
        $expected = (string) $order->getPayment()->getAdditionalInformation(AdditionalInfo::RETURN_TOKEN);
        if ($expected === '' || !hash_equals($expected, $token)) {
            return null;
        }

        return $order;
    }
}
