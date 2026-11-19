<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

/**
 * A store address, street lines as stored.
 */
class Address
{
    /**
     * Captures one address; $street is the list of street lines.
     *
     * @param string $firstName
     * @param string $lastName
     * @param array $street
     * @param string $city
     * @param string $countryId
     * @param string|null $region
     * @param string|null $postcode
     * @param string|null $telephone
     */
    public function __construct(
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly array $street,
        public readonly string $city,
        public readonly string $countryId,
        public readonly ?string $region = null,
        public readonly ?string $postcode = null,
        public readonly ?string $telephone = null
    ) {
    }
}
