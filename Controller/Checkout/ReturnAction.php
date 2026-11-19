<?php

declare(strict_types=1);

namespace Qasimha\Payment\Controller\Checkout;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\ResultInterface;

/**
 * qasimha/checkout/return: the success and failure URL of the hosted checkout.
 */
class ReturnAction implements HttpGetActionInterface
{
    /**
     * Wires the request and the shared outcome handler.
     *
     * @param RequestInterface $request
     * @param Outcome $outcome
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Outcome $outcome
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResultInterface
    {
        return $this->outcome->handle($this->request, false);
    }
}
