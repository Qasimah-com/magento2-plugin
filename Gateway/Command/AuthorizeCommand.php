<?php

declare(strict_types=1);

namespace Qasimha\Payment\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;

/**
 * Authorisation happens on the hosted checkout; the store has nothing to send.
 */
class AuthorizeCommand implements CommandInterface
{
    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        return null;
    }
}
