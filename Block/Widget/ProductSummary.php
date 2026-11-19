<?php

declare(strict_types=1);

namespace Qasimha\Payment\Block\Widget;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Widget\WidgetSettings;

/**
 * The instalment badge under the product price.
 */
class ProductSummary extends AbstractProduct
{
    /**
     * Wires the product context, the settings and the configuration.
     *
     * @param Context $context
     * @param WidgetSettings $settings
     * @param Config $config
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly WidgetSettings $settings,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Whether the badge is on for this store and product.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        $storeId = (int) $this->_storeManager->getStore()->getId();
        $product = $this->getProduct();

        return $product !== null
            && $this->config->showWidgetOnProduct($storeId)
            && $this->settings->isAvailable($storeId)
            && $this->settings->isEligible($this->amount(), $storeId);
    }

    /**
     * The displayed final price as the widget expects it.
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
     * The final price including the adjustments the store displays.
     *
     * @return float
     */
    private function amount(): float
    {
        $product = $this->getProduct();
        if ($product === null) {
            return 0.0;
        }

        return (float) $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
    }
}
