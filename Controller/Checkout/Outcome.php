<?php

declare(strict_types=1);

namespace Qasimha\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Model\Order;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Checkout\Reconciler;
use Qasimha\Payment\Model\Checkout\ReturnGuard;

/**
 * What the return and cancel actions share: resolve the order, reconcile it, pick the page.
 */
class Outcome
{
    /**
     * Wires the guard, the reconciler, the checkout session and the response helpers.
     *
     * @param ReturnGuard $guard
     * @param Reconciler $reconciler
     * @param CheckoutSession $checkoutSession
     * @param RedirectFactory $redirects
     * @param ManagerInterface $messages
     * @param Messages $texts
     * @param Log $log
     */
    public function __construct(
        private readonly ReturnGuard $guard,
        private readonly Reconciler $reconciler,
        private readonly CheckoutSession $checkoutSession,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly Messages $texts,
        private readonly Log $log
    ) {
    }

    /**
     * Handles one shopper return.
     *
     * @param RequestInterface $request
     * @param bool $shopperCancelled
     * @return Redirect
     */
    public function handle(RequestInterface $request, bool $shopperCancelled): Redirect
    {
        $order = $this->guard->resolve($request);
        if ($order === null) {
            $this->log->warning('return with unknown order or token', [
                'route' => $shopperCancelled ? 'cancel' : 'return',
            ]);

            return $this->toCart($this->texts->notCompleted());
        }

        $result = $this->reconciler->reconcile($order, $shopperCancelled);
        if ($result === Reconciler::SUCCESS) {
            return $this->toSuccess($order);
        }
        $this->checkoutSession->restoreQuote();

        return $this->toCart(match ($result) {
            Reconciler::DECLINED => $this->texts->declined(),
            Reconciler::CANCELLED => $this->texts->cancelled(),
            default => $this->texts->notCompleted(),
        });
    }

    /**
     * Points the checkout session at the paid order and opens the success page.
     *
     * @param Order $order
     * @return Redirect
     */
    private function toSuccess(Order $order): Redirect
    {
        $this->checkoutSession
            ->setLastQuoteId((int) $order->getQuoteId())
            ->setLastSuccessQuoteId((int) $order->getQuoteId())
            ->setLastOrderId((int) $order->getId())
            ->setLastRealOrderId((string) $order->getIncrementId())
            ->setLastOrderStatus((string) $order->getStatus());

        return $this->redirects->create()->setPath('checkout/onepage/success');
    }

    /**
     * Redirects to the cart with one message.
     *
     * @param \Magento\Framework\Phrase $message
     * @return Redirect
     */
    private function toCart(\Magento\Framework\Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);

        return $this->redirects->create()->setPath('checkout/cart');
    }
}
