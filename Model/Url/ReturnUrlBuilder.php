<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Url;

use InvalidArgumentException;

/**
 * Builds the merchant URLs the hosted checkout sends the shopper back to. The store order is
 * identified by its own parameters, never by what the hosted page appends.
 */
class ReturnUrlBuilder
{
    public const RETURN_PATH = 'qasimha/checkout/return';
    public const CANCEL_PATH = 'qasimha/checkout/cancel';
    public const PARAM_ORDER = 'order';
    public const PARAM_TOKEN = 'token';

    private const ABSOLUTE_BASE = '#^https?://[^/?\#\s]+(?:/[^?\#\s]*)?$#i';

    /**
     * Returns the success, failure and cancel URLs for one store order.
     *
     * @param string $baseUrl
     * @param string $reference
     * @param string $token
     * @return array
     */
    public function merchantUrls(string $baseUrl, string $reference, string $token): array
    {
        $params = [self::PARAM_ORDER => $reference, self::PARAM_TOKEN => $token];
        $return = $this->build($baseUrl, self::RETURN_PATH, $params);

        return [
            'success' => $return,
            'failure' => $return,
            'cancel' => $this->build($baseUrl, self::CANCEL_PATH, $params),
        ];
    }

    /**
     * Appends a module route and RFC 3986 encoded parameters to the store base URL.
     *
     * @param string $baseUrl
     * @param string $path
     * @param array $params
     * @return string
     */
    public function build(string $baseUrl, string $path, array $params): string
    {
        if (preg_match(self::ABSOLUTE_BASE, $baseUrl) !== 1) {
            throw new InvalidArgumentException('The store base URL must be absolute, without query string or fragment');
        }
        $url = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? $url : $url . '?' . $query;
    }
}
