<?php

declare(strict_types=1);

namespace Qasimha\Payment\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Shows the webhook URL to register with Qasimha.
 */
class WebhookUrl extends Field
{
    /**
     * Wires the backend context and the store manager.
     *
     * @param Context $context
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $url = rtrim($this->storeManager->getDefaultStoreView()->getBaseUrl(), '/') . '/qasimha/webhook';

        return '<code>' . $this->escapeHtml($url) . '</code>';
    }
}
