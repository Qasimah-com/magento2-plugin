<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

/**
 * The shopper as the store knows them.
 */
class Party
{
    /**
     * Captures the shopper's contact details.
     *
     * @param string $firstName
     * @param string $lastName
     * @param string|null $phone
     * @param string|null $email
     */
    public function __construct(
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly ?string $phone,
        public readonly ?string $email = null
    ) {
    }
}
