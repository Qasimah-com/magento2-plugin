<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit\Model\Url;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Qasimha\Payment\Model\Url\ReturnUrlBuilder;

class ReturnUrlBuilderTest extends TestCase
{
    /**
     * @var ReturnUrlBuilder
     */
    private ReturnUrlBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new ReturnUrlBuilder();
    }

    public function testMerchantUrlsPointAtTheModuleRoutesWithOrderAndToken(): void
    {
        $urls = $this->builder->merchantUrls('https://shop.example/', '000000123', 'abc123');

        self::assertSame(
            'https://shop.example/qasimha/checkout/return?order=000000123&token=abc123',
            $urls['success']
        );
        self::assertSame($urls['success'], $urls['failure']);
        self::assertSame(
            'https://shop.example/qasimha/checkout/cancel?order=000000123&token=abc123',
            $urls['cancel']
        );
    }

    public function testKeepsAStoreCodePathAndEncodesParameters(): void
    {
        $url = $this->builder->build('https://shop.example/ar', 'qasimha/checkout/return', [
            'order' => 'A B&C',
            'token' => 'x/y',
        ]);

        self::assertSame('https://shop.example/ar/qasimha/checkout/return?order=A%20B%26C&token=x%2Fy', $url);
    }

    public function testHttpBaseIsAcceptedForLocalDevelopment(): void
    {
        $params = ['order' => '1', 'token' => 't'];

        self::assertSame(
            'http://localhost:8080/qasimha/checkout/cancel?order=1&token=t',
            $this->builder->build('http://localhost:8080', ReturnUrlBuilder::CANCEL_PATH, $params)
        );
    }

    public function testRefusesARelativeBase(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->build('/shop', ReturnUrlBuilder::RETURN_PATH, []);
    }

    public function testRefusesABaseWithAQueryString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->build('https://shop.example/?x=1', ReturnUrlBuilder::RETURN_PATH, []);
    }
}
