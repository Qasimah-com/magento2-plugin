<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Order;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Qasimha\Model\Order as QasimhaOrder;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Payment\AdditionalInfo;

/**
 * The store-side effects of an API outcome: invoice on confirmation, cancel on a dead session,
 * comments for refunds and anomalies. Every comment quotes the Qasimha order id so Compliance
 * can follow it into the merchant portal.
 */
class OrderUpdater
{
    private const PAID_STATES = [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED];

    /**
     * Wires the repository, the email senders and the log.
     *
     * @param OrderRepositoryInterface $orders
     * @param OrderSender $orderSender
     * @param InvoiceSender $invoiceSender
     * @param Log $log
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderSender $orderSender,
        private readonly InvoiceSender $invoiceSender,
        private readonly Log $log
    ) {
    }

    /**
     * Whether the store already treats the order as paid.
     *
     * @param Order $order
     * @return bool
     */
    public function isPaid(Order $order): bool
    {
        return (float) $order->getTotalPaid() > 0
            || $order->hasInvoices()
            || in_array($order->getState(), self::PAID_STATES, true);
    }

    /**
     * Registers the confirmed payment: capture transaction, paid invoice, processing state, emails.
     *
     * @param Order $order
     * @param QasimhaOrder $qasimhaOrder
     * @return void
     */
    public function markPaid(Order $order, QasimhaOrder $qasimhaOrder): void
    {
        if ($this->isPaid($order)) {
            return;
        }
        $payment = $order->getPayment();
        $payment->setAdditionalInformation(AdditionalInfo::ORDER_ID, $qasimhaOrder->id);
        $payment->setAdditionalInformation(AdditionalInfo::STATUS, $qasimhaOrder->status);
        $payment->setTransactionId($qasimhaOrder->id);
        $payment->setIsTransactionClosed(true);
        $payment->registerCaptureNotification((float) $order->getGrandTotal(), true);
        $order->addCommentToStatusHistory(__(
            'Qasimha confirmed the payment of %1 (Qasimha order %2).',
            $order->formatPriceTxt((float) $order->getGrandTotal()),
            $qasimhaOrder->id
        ));
        $this->orders->save($order);
        $this->log->info('order marked paid', [
            'reference' => $order->getIncrementId(),
            'qasimhaOrderId' => $qasimhaOrder->id,
            'status' => $qasimhaOrder->status,
        ]);
        $this->sendEmails($order);
    }

    /**
     * Cancels the store order when Magento allows it and records why.
     *
     * @param Order $order
     * @param string $comment
     * @param string|null $qasimhaStatus
     * @return void
     */
    public function cancel(Order $order, string $comment, ?string $qasimhaStatus = null): void
    {
        if ($qasimhaStatus !== null) {
            $order->getPayment()->setAdditionalInformation(AdditionalInfo::STATUS, $qasimhaStatus);
        }
        if ($order->canCancel()) {
            $order->cancel();
        }
        $order->addCommentToStatusHistory($comment);
        $this->orders->save($order);
        $this->log->info('order cancelled', [
            'reference' => $order->getIncrementId(),
            'qasimhaStatus' => $qasimhaStatus,
            'state' => $order->getState(),
        ]);
    }

    /**
     * Records a refund made at Qasimha; the credit memo is left to the admin.
     *
     * @param Order $order
     * @param QasimhaOrder $qasimhaOrder
     * @param float|null $amount
     * @return void
     */
    public function recordRefund(Order $order, QasimhaOrder $qasimhaOrder, ?float $amount): void
    {
        $payment = $order->getPayment();
        $payment->setAdditionalInformation(AdditionalInfo::STATUS, $qasimhaOrder->status);
        $payment->setAdditionalInformation(AdditionalInfo::REFUNDED_AMOUNT, $qasimhaOrder->refundedAmount);
        $refunded = $amount ?? $qasimhaOrder->refundedAmount ?? 0.0;
        $this->comment($order, (string) __(
            'Qasimha refunded %1 on order %2 (refunded so far: %3). Create an offline credit memo to match.',
            $order->formatPriceTxt($refunded),
            $qasimhaOrder->id,
            $order->formatPriceTxt((float) ($qasimhaOrder->refundedAmount ?? 0.0))
        ));
    }

    /**
     * Adds an admin comment and saves.
     *
     * @param Order $order
     * @param string $comment
     * @return void
     */
    public function comment(Order $order, string $comment): void
    {
        $order->addCommentToStatusHistory($comment);
        $this->orders->save($order);
    }

    /**
     * Sends the order and invoice emails the placement step held back.
     *
     * @param Order $order
     * @return void
     */
    private function sendEmails(Order $order): void
    {
        try {
            if (!$order->getEmailSent()) {
                $this->orderSender->send($order);
            }
            $invoice = $order->getPayment()->getCreatedInvoice();
            if ($invoice !== null && !$invoice->getEmailSent()) {
                $this->invoiceSender->send($invoice);
            }
        } catch (\Exception $exception) {
            $this->log->warning('order emails could not be sent', [
                'reference' => $order->getIncrementId(),
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
