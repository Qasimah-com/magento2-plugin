<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Widget;

use Magento\Framework\Serialize\Serializer\Json;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Locale;

/**
 * What every page that embeds the widget needs: whether to, the language, and the config object.
 */
class WidgetSettings
{
    public const COUNTRY = 'SA';

    /**
     * Wires configuration, locale and the JSON serializer.
     *
     * @param Config $config
     * @param Locale $locale
     * @param Json $json
     */
    public function __construct(
        private readonly Config $config,
        private readonly Locale $locale,
        private readonly Json $json
    ) {
    }

    /**
     * Whether the method is on and a publishable key exists.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAvailable(?int $storeId = null): bool
    {
        return $this->config->isActive($storeId) && $this->config->getPublishableKey($storeId) !== '';
    }

    /**
     * Whether the amount falls inside the configured bounds.
     *
     * @param float $amount
     * @param int|null $storeId
     * @return bool
     */
    public function isEligible(float $amount, ?int $storeId = null): bool
    {
        if ($amount <= 0) {
            return false;
        }
        $min = $this->config->getMinOrderTotal($storeId);
        $max = $this->config->getMaxOrderTotal($storeId);

        return ($min === null || $amount >= $min) && ($max === null || $amount <= $max);
    }

    /**
     * The strict decimal the widget's amount attribute accepts.
     *
     * @param float $amount
     * @return string
     */
    public function formatAmount(float $amount): string
    {
        return number_format(round($amount, 2), 2, '.', '');
    }

    /**
     * The widget language for the current store view.
     *
     * @return string
     */
    public function language(): string
    {
        return $this->locale->language();
    }

    /**
     * The window.qasimhaWidgetConfig object as JSON.
     *
     * @param int|null $storeId
     * @return string
     */
    public function configJson(?int $storeId = null): string
    {
        return $this->json->serialize([
            'publicKey' => $this->config->getPublishableKey($storeId),
            'lang' => $this->language(),
            'country' => self::COUNTRY,
        ]);
    }
}
