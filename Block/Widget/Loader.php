<?php

declare(strict_types=1);

namespace Qasimha\Payment\Block\Widget;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Qasimha\Payment\Model\Widget\WidgetSettings;

/**
 * Prints the widget configuration and loads the bundled script once per page.
 */
class Loader extends Template
{
    /**
     * Wires the template context, the settings and the CSP-aware renderer.
     *
     * @param Context $context
     * @param WidgetSettings $settings
     * @param SecureHtmlRenderer $secureRenderer
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly WidgetSettings $settings,
        private readonly SecureHtmlRenderer $secureRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Whether the loader should print anything.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->settings->isAvailable((int) $this->_storeManager->getStore()->getId());
    }

    /**
     * The config script followed by the deferred widget script, both CSP-compliant.
     *
     * @return string
     */
    public function getLoaderHtml(): string
    {
        $storeId = (int) $this->_storeManager->getStore()->getId();
        $config = 'window.qasimhaWidgetConfig = ' . $this->settings->configJson($storeId) . ';';

        return $this->secureRenderer->renderTag('script', ['type' => 'text/javascript'], $config, false)
            . $this->secureRenderer->renderTag(
                'script',
                [
                    'type' => 'text/javascript',
                    'src' => $this->getViewFileUrl('Qasimha_Payment::js/qasimha-widget.js'),
                    'defer' => 'defer',
                ],
                '',
                false
            );
    }
}
