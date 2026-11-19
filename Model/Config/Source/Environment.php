<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Qasimha\Payment\Model\Config;

/**
 * Sandbox / production selector for the settings page.
 */
class Environment implements OptionSourceInterface
{
    /**
     * Returns the two environments.
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::ENVIRONMENT_SANDBOX, 'label' => __('Sandbox')],
            ['value' => Config::ENVIRONMENT_PRODUCTION, 'label' => __('Production')],
        ];
    }
}
