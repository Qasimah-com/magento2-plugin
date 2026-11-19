<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Locale;

/**
 * window.checkoutConfig.payment.qasimha for the Knockout renderer.
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**
     * Wires configuration, locale, the store manager and the URL builder.
     *
     * @param Config $config
     * @param Locale $locale
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Config $config,
        private readonly Locale $locale,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getConfig(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isActive($storeId)) {
            return [];
        }
        $language = $this->locale->language();

        return [
            'payment' => [
                Config::METHOD_CODE => [
                    'title' => $this->config->getTitle($language, $storeId),
                    'description' => $this->config->getDescription($language, $storeId),
                    'publishableKey' => $this->config->getPublishableKey($storeId),
                    'lang' => $language,
                    'showCardSnippet' => $this->config->getPublishableKey($storeId) !== '',
                    'startUrl' => $this->url->getUrl('qasimha/checkout/start', ['_secure' => true]),
                ],
            ],
        ];
    }
}
