<?php

declare(strict_types=1);

namespace Qasimha\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Math\Random;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Order\OrderLocator;
use Qasimha\Payment\Model\Order\OrderUpdater;
use Qasimha\Payment\Model\Order\SnapshotBuilder;
use Qasimha\Payment\Model\Payment\AdditionalInfo;
use Qasimha\Payment\Model\Request\SessionRequestBuilder;
use Qasimha\Payment\Model\Url\ReturnUrlBuilder;

/**
 * Creates the checkout session for the order just placed and sends the shopper to the hosted page.
 */
class Start implements HttpGetActionInterface, HttpPostActionInterface
{
    private const TOKEN_LENGTH = 40;

    /**
     * Wires the checkout session, the API client, the builders and the store services.
     *
     * @param CheckoutSession $checkoutSession
     * @param RedirectFactory $redirects
     * @param ManagerInterface $messages
     * @param UrlInterface $url
     * @param Random $random
     * @param OrderRepositoryInterface $orders
     * @param OrderLocator $locator
     * @param OrderUpdater $updater
     * @param SnapshotBuilder $snapshots
     * @param SessionRequestBuilder $requests
     * @param ReturnUrlBuilder $returnUrls
     * @param ClientProvider $clients
     * @param Messages $texts
     * @param Log $log
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly UrlInterface $url,
        private readonly Random $random,
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderLocator $locator,
        private readonly OrderUpdater $updater,
        private readonly SnapshotBuilder $snapshots,
        private readonly SessionRequestBuilder $requests,
        private readonly ReturnUrlBuilder $returnUrls,
        private readonly ClientProvider $clients,
        private readonly Messages $texts,
        private readonly Log $log
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResultInterface
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order->getId() || !$this->locator->isQasimha($order)) {
            return $this->backToCart($this->texts->notCompleted());
        }
        $payment = $order->getPayment();
        $existingUrl = (string) $payment->getAdditionalInformation(AdditionalInfo::PAYMENT_URL);
        if ($existingUrl !== '' && $order->getState() === Order::STATE_PENDING_PAYMENT) {
            return $this->redirects->create()->setUrl($existingUrl);
        }

        $token = $this->random->getRandomString(self::TOKEN_LENGTH);
        $reference = (string) $order->getIncrementId();
        try {
            $request = $this->requests->build(
                $this->snapshots->fromOrder($order),
                $this->returnUrls->merchantUrls($this->url->getBaseUrl(['_secure' => true]), $reference, $token),
                Config::INSTALMENTS
            );
            $session = $this->clients->get((int) $order->getStoreId())->checkout()->createSession($request);
        } catch (DuplicateOrderReferenceException $exception) {
            if ($exception->existingPaymentUrl === null || $exception->existingOrderId === null) {
                return $this->failed($order, $exception);
            }
            $this->log->info('existing session reused', [
                'reference' => $reference,
                'qasimhaOrderId' => $exception->existingOrderId,
            ]);
            $this->remember($order, $exception->existingOrderId, $exception->existingPaymentUrl, $token, null);

            return $this->redirects->create()->setUrl($exception->existingPaymentUrl);
        } catch (OrderDeclinedException $exception) {
            $this->log->info('session declined', [
                'reference' => $reference,
                'qasimhaOrderId' => $exception->orderId,
                'requestId' => $exception->requestId,
            ]);
            $payment->setAdditionalInformation(AdditionalInfo::ORDER_ID, $exception->orderId);
            $this->updater->cancel(
                $order,
                (string) __('Qasimha declined the order (Qasimha order %1).', $exception->orderId ?? '-'),
                OrderStatus::DECLINED
            );
            $this->checkoutSession->restoreQuote();

            return $this->backToCart($this->texts->declined());
        } catch (QasimhaException | LocalizedException | \InvalidArgumentException $exception) {
            return $this->failed($order, $exception);
        }

        $this->remember($order, $session->orderId, (string) $session->paymentUrl, $token, $session->status);
        $this->log->info('session created', [
            'reference' => $reference,
            'qasimhaOrderId' => $session->orderId,
            'requestId' => $session->requestId,
        ]);

        return $this->redirects->create()->setUrl((string) $session->paymentUrl);
    }

    /**
     * Stores the session identifiers on the payment and comments the order.
     *
     * @param Order $order
     * @param string $qasimhaOrderId
     * @param string $paymentUrl
     * @param string $token
     * @param string|null $status
     * @return void
     */
    private function remember(
        Order $order,
        string $qasimhaOrderId,
        string $paymentUrl,
        string $token,
        ?string $status
    ): void {
        $payment = $order->getPayment();
        $payment->setAdditionalInformation(AdditionalInfo::ORDER_ID, $qasimhaOrderId);
        $payment->setAdditionalInformation(AdditionalInfo::PAYMENT_URL, $paymentUrl);
        $payment->setAdditionalInformation(AdditionalInfo::RETURN_TOKEN, $token);
        if ($status !== null) {
            $payment->setAdditionalInformation(AdditionalInfo::STATUS, $status);
        }
        $order->addCommentToStatusHistory(__('Qasimha checkout session created (Qasimha order %1).', $qasimhaOrderId));
        $this->orders->save($order);
    }

    /**
     * Records a technical failure, cancels the pending order and sends the shopper back to the cart.
     *
     * @param Order $order
     * @param \Exception $exception
     * @return Redirect
     */
    private function failed(Order $order, \Exception $exception): Redirect
    {
        $context = ['reference' => $order->getIncrementId(), 'error' => $exception->getMessage()];
        if ($exception instanceof QasimhaException) {
            $context += [
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
                'fields' => implode(',', array_map(static fn ($e) => $e->field, $exception->errors)),
            ];
        }
        $this->log->error('session could not be created', $context);
        $this->updater->cancel($order, (string) __('Qasimha checkout could not start: %1', $exception->getMessage()));
        $this->checkoutSession->restoreQuote();

        return $this->backToCart($this->texts->notCompleted());
    }

    /**
     * Redirects to the cart with one message.
     *
     * @param \Magento\Framework\Phrase $message
     * @return Redirect
     */
    private function backToCart(\Magento\Framework\Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);

        return $this->redirects->create()->setPath('checkout/cart');
    }
}
