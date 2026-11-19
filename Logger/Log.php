<?php

declare(strict_types=1);

namespace Qasimha\Payment\Logger;

use Qasimha\Config as SdkConfig;
use Qasimha\Payment\Model\Config;

/**
 * The module's only logging entry point: warnings and errors always, informational entries when
 * the debug switch is on. Callers pass identifiers and outcomes, never keys or shopper data.
 */
class Log
{
    /**
     * Wires the channel and the configuration.
     *
     * @param Logger $logger
     * @param Config $config
     */
    public function __construct(
        private readonly Logger $logger,
        private readonly Config $config
    ) {
    }

    /**
     * Records an informational entry when debug logging is on.
     *
     * @param string $message
     * @param array $context
     * @return void
     */
    public function info(string $message, array $context = []): void
    {
        if ($this->config->isDebug()) {
            $this->logger->info($message, $this->scalars($context));
        }
    }

    /**
     * Records a warning.
     *
     * @param string $message
     * @param array $context
     * @return void
     */
    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $this->scalars($context));
    }

    /**
     * Records an error.
     *
     * @param string $message
     * @param array $context
     * @return void
     */
    public function error(string $message, array $context = []): void
    {
        $this->logger->error($message, $this->scalars($context));
    }

    /**
     * Receives the SDK's logger callback (method, path, status, duration, request id, attempt).
     *
     * @param string $level
     * @param string $message
     * @param array $fields
     * @return void
     */
    public function fromSdk(string $level, string $message, array $fields): void
    {
        $context = $this->scalars($fields);
        match ($level) {
            'error' => $this->logger->error('[sdk] ' . $message, $context),
            'warn', 'warning' => $this->logger->warning('[sdk] ' . $message, $context),
            default => $this->info('[sdk] ' . $message, $context),
        };
    }

    /**
     * Masks a secret key the way the SDK does: prefix, an ellipsis, the last four characters.
     *
     * @param string $key
     * @return string
     */
    public function maskKey(string $key): string
    {
        return $key === '' ? '(none)' : SdkConfig::maskKey($key);
    }

    /**
     * Keeps only scalar context values so a model or a request body can never be logged by accident.
     *
     * @param array $context
     * @return array
     */
    private function scalars(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if ($value === null || is_scalar($value)) {
                $clean[(string) $key] = $value;
            } elseif (is_array($value)) {
                $clean[(string) $key] = count($value) . ' items';
            } else {
                $clean[(string) $key] = get_debug_type($value);
            }
        }

        return $clean;
    }
}
