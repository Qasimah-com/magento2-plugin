<?php

declare(strict_types=1);

namespace Qasimha\Payment\Block\Widget;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Widget\WidgetSettings;

/**
 * The instalment badge under the cart totals.
 */
class CartSummary extends Template
{
    /**
     * Wires the template context, the checkout session, the settings and the configuration.
     *
     * @param Context $context
     * @param CheckoutSession $checkoutSession
     * @param WidgetSettings $settings
     * @param Config $config
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly CheckoutSession $checkoutSession,
        private readonly WidgetSettings $settings,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Whether the badge is on for this store and cart total.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        $storeId = (int) $this->_storeManager->getStore()->getId();

        return $this->config->showWidgetOnCart($storeId)
            && $this->settings->isAvailable($storeId)
            && $this->settings->isEligible($this->amount(), $storeId);
    }

    /**
     * The cart grand total as the widget expects it.
     *
     * @return string
     */
    public function getAmount(): string
    {
        return $this->settings->formatAmount($this->amount());
    }

    /**
     * The widget language.
     *
     * @return string
     */
    public function getLanguage(): string
    {
        return $this->settings->language();
    }

    /**
     * The quote grand total.
     *
     * @return float
     */
    private function amount(): float
    {
        return (float) $this->checkoutSession->getQuote()->getGrandTotal();
    }
}
