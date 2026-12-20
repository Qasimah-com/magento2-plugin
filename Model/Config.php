<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed access to the payment/qasimha configuration group.
 */
class Config
{
    public const METHOD_CODE = 'qasimha';
    public const MODULE_VERSION = '0.1.0';
    public const ENVIRONMENT_SANDBOX = 'sandbox';
    public const ENVIRONMENT_PRODUCTION = 'production';
    public const LANGUAGE_ARABIC = 'ar';
    public const LANGUAGE_ENGLISH = 'en';
    public const INSTALMENTS = 4;

    private const XML_PATH = 'payment/qasimha/';

    /**
     * Wires the scope config and the encryptor used for the secret fields.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * Whether the method is enabled for the store.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->flag('active', $storeId);
    }

    /**
     * Returns sandbox or production.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getEnvironment(?int $storeId = null): string
    {
        $value = $this->value('environment', $storeId);

        return $value === self::ENVIRONMENT_PRODUCTION ? self::ENVIRONMENT_PRODUCTION : self::ENVIRONMENT_SANDBOX;
    }

    /**
     * Returns the decrypted secret key of the selected environment, or an empty string.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey(?int $storeId = null): string
    {
        $field = $this->getEnvironment($storeId) === self::ENVIRONMENT_PRODUCTION
            ? 'production_api_key'
            : 'sandbox_api_key';

        return $this->secret($field, $storeId);
    }

    /**
     * Returns the publishable key the widget loads with, or an empty string.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPublishableKey(?int $storeId = null): string
    {
        return trim($this->value('publishable_key', $storeId));
    }

    /**
     * Returns the decrypted webhook secret, or an empty string.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getWebhookSecret(?int $storeId = null): string
    {
        return $this->secret('webhook_secret', $storeId);
    }

    /**
     * Returns the method title in the given language, falling back to English.
     *
     * @param string $language
     * @param int|null $storeId
     * @return string
     */
    public function getTitle(string $language, ?int $storeId = null): string
    {
        return $this->localized('title', $language, $storeId);
    }

    /**
     * Returns the checkout description in the given language, falling back to English.
     *
     * @param string $language
     * @param int|null $storeId
     * @return string
     */
    public function getDescription(string $language, ?int $storeId = null): string
    {
        return $this->localized('description', $language, $storeId);
    }

    /**
     * Minimum order total the method is offered for, or null for no bound.
     *
     * @param int|null $storeId
     * @return float|null
     */
    public function getMinOrderTotal(?int $storeId = null): ?float
    {
        return $this->amount('min_order_total', $storeId);
    }

    /**
     * Maximum order total the method is offered for, or null for no bound.
     *
     * @param int|null $storeId
     * @return float|null
     */
    public function getMaxOrderTotal(?int $storeId = null): ?float
    {
        return $this->amount('max_order_total', $storeId);
    }

    /**
     * Whether the instalment badge is shown on the product page.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function showWidgetOnProduct(?int $storeId = null): bool
    {
        return $this->flag('show_widget_product', $storeId);
    }

    /**
     * Whether the instalment badge is shown on the cart page.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function showWidgetOnCart(?int $storeId = null): bool
    {
        return $this->flag('show_widget_cart', $storeId);
    }

    /**
     * Whether informational entries go to var/log/qasimha.log.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebug(?int $storeId = null): bool
    {
        return $this->flag('debug', $storeId);
    }

    /**
     * Reads a decrypted secret field.
     *
     * @param string $field
     * @param int|null $storeId
     * @return string
     */
    private function secret(string $field, ?int $storeId): string
    {
        $stored = $this->value($field, $storeId);
        if ($stored === '') {
            return '';
        }

        return trim($this->encryptor->decrypt($stored));
    }

    /**
     * Reads title_ar / title_en style pairs.
     *
     * @param string $field
     * @param string $language
     * @param int|null $storeId
     * @return string
     */
    private function localized(string $field, string $language, ?int $storeId): string
    {
        $suffix = $language === self::LANGUAGE_ARABIC ? self::LANGUAGE_ARABIC : self::LANGUAGE_ENGLISH;
        $value = trim($this->value($field . '_' . $suffix, $storeId));
        if ($value === '' && $suffix !== self::LANGUAGE_ENGLISH) {
            $value = trim($this->value($field . '_' . self::LANGUAGE_ENGLISH, $storeId));
        }

        return $value;
    }

    /**
     * Reads an optional amount field.
     *
     * @param string $field
     * @param int|null $storeId
     * @return float|null
     */
    private function amount(string $field, ?int $storeId): ?float
    {
        $value = trim($this->value($field, $storeId));

        return $value === '' || !is_numeric($value) ? null : (float) $value;
    }

    /**
     * Reads a yes/no field.
     *
     * @param string $field
     * @param int|null $storeId
     * @return bool
     */
    private function flag(string $field, ?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH . $field, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Reads a field as a string.
     *
     * @param string $field
     * @param int|null $storeId
     * @return string
     */
    private function value(string $field, ?int $storeId): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH . $field, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
