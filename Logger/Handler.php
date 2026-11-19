<?php

declare(strict_types=1);

namespace Qasimha\Payment\Logger;

use Magento\Framework\Logger\Handler\Base;

/**
 * Writes the qasimha channel to var/log/qasimha.log.
 */
class Handler extends Base
{
    /**
     * @var string
     */
    protected $fileName = '/var/log/qasimha.log';
}
