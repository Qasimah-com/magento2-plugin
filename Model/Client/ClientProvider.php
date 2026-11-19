<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Client;

use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Exception\LocalizedException;
use Qasimha\Client;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Config;
use Qasimha\Payment\Model\Locale;

/**
 * Builds one SDK client per store from the configured environment and keys.
 */
class ClientProvider
{
    /**
     * @var array
     */
    private array $clients = [];

    /**
     * Wires configuration, locale, platform metadata and the log.
     *
     * @param Config $config
     * @param Locale $locale
     * @param ProductMetadataInterface $productMetadata
     * @param Log $log
     */
    public function __construct(
        private readonly Config $config,
        private readonly Locale $locale,
        private readonly ProductMetadataInterface $productMetadata,
        private readonly Log $log
    ) {
    }

    /**
     * Whether a secret key is configured for the store's environment.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isConfigured(?int $storeId = null): bool
    {
        return $this->config->getApiKey($storeId) !== '';
    }

    /**
     * Returns the client for the store, throwing a translated exception when it cannot be built.
     *
     * @param int|null $storeId
     * @return Client
     * @throws LocalizedException
     */
    public function get(?int $storeId = null): Client
    {
        $cacheKey = (string) ($storeId ?? 'default');
        if (isset($this->clients[$cacheKey])) {
            return $this->clients[$cacheKey];
        }

        $apiKey = $this->config->getApiKey($storeId);
        if ($apiKey === '') {
            throw new LocalizedException(
                __('Qasimha is not configured: add the API key for the selected environment.')
            );
        }
        $options = [
            'environment' => $this->config->getEnvironment($storeId),
            'language' => $this->locale->language(),
            'userAgentSuffix' => sprintf(
                'magento2/%s (magento/%s %s)',
                Config::MODULE_VERSION,
                strtolower((string) $this->productMetadata->getEdition()),
                (string) $this->productMetadata->getVersion()
            ),
            'logger' => [$this->log, 'fromSdk'],
        ];
        $webhookSecret = $this->config->getWebhookSecret($storeId);
        if ($webhookSecret !== '') {
            $options['webhookSecret'] = $webhookSecret;
        }

        try {
            $client = Client::create($apiKey, $options);
        } catch (ConfigurationException $exception) {
            $this->log->error('Qasimha client could not be created', [
                'key' => $this->log->maskKey($apiKey),
                'environment' => $options['environment'],
                'error' => $exception->getMessage(),
            ]);
            throw new LocalizedException(
                __('Qasimha is not configured correctly: the API key does not match the selected environment.')
            );
        }

        return $this->clients[$cacheKey] = $client;
    }
}
