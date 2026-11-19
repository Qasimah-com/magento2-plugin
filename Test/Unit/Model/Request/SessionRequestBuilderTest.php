<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit\Model\Request;

use PHPUnit\Framework\TestCase;
use Qasimha\Exception\ValidationException;
use Qasimha\Payment\Model\Request\Address;
use Qasimha\Payment\Model\Request\OrderLine;
use Qasimha\Payment\Model\Request\OrderSnapshot;
use Qasimha\Payment\Model\Request\Party;
use Qasimha\Payment\Model\Request\PhoneNormalizer;
use Qasimha\Payment\Model\Request\SessionRequestBuilder;

class SessionRequestBuilderTest extends TestCase
{
    private const URLS = [
        'success' => 'https://shop.example/qasimha/checkout/return?order=000000123&token=t',
        'failure' => 'https://shop.example/qasimha/checkout/return?order=000000123&token=t',
        'cancel' => 'https://shop.example/qasimha/checkout/cancel?order=000000123&token=t',
    ];

    /**
     * @var SessionRequestBuilder
     */
    private SessionRequestBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new SessionRequestBuilder(new PhoneNormalizer());
    }

    public function testThreeLineOrderWithTaxShippingAndDiscountKeepsBothIdentities(): void
    {
        $body = $this->builder->toArray($this->order(), self::URLS);

        self::assertSame('000000123', $body['orderReferenceId']);
        self::assertSame(1407.10, $body['totalAmount']);
        self::assertSame(173.10, $body['taxAmount']);
        self::assertSame(25.0, $body['shippingAmount']);
        self::assertSame(5.0, $body['discountAmount']);
        self::assertSame('SAR', $body['currencyCode']);
        self::assertSame('SA', $body['countryCode']);
        self::assertSame(4, $body['instalments']);
        self::assertCount(3, $body['items']);

        $headphones = $body['items'][0];
        self::assertSame('SKU-HP', $headphones['sku']);
        self::assertSame('physical', $headphones['type']);
        self::assertSame(2, $headphones['quantity']);
        self::assertSame(100.0, $headphones['unitPrice']);
        self::assertSame(20.0, $headphones['discountAmount']);
        self::assertSame(180.0, $headphones['totalAmount']);
        self::assertSame('digital', $body['items'][2]['type']);

        $itemSum = 0;
        foreach ($body['items'] as $item) {
            self::assertEqualsWithDelta(
                $item['quantity'] * $item['unitPrice'] - $item['discountAmount'],
                $item['totalAmount'],
                0.001
            );
            $itemSum += $item['totalAmount'];
        }
        self::assertEqualsWithDelta(
            $itemSum + $body['taxAmount'] + $body['shippingAmount'] - $body['discountAmount'],
            $body['totalAmount'],
            0.001
        );
        self::assertSame(self::URLS, $body['merchantUrl']);
        self::assertFalse($body['riskAssessment']['orderIsDigital']);
    }

    public function testTheSdkAcceptsTheBuiltRequest(): void
    {
        $request = $this->builder->build($this->order(), self::URLS);
        $body = $request->toArray();

        self::assertSame(1407.10, $body['totalAmount']);
        self::assertSame('Noura', $body['consumer']['firstName']);
        self::assertSame('+966512345678', $body['consumer']['phoneNumber']);
        self::assertSame('noura@example.com', $body['consumer']['email']);
        self::assertSame('King Fahd Rd', $body['shippingAddress']['line1']);
        self::assertSame('Building 4, Floor 2', $body['shippingAddress']['line2']);
        self::assertSame('SA', $body['shippingAddress']['countryCode']);
        self::assertSame('+966512345678', $body['shippingAddress']['phoneNumber']);
        self::assertSame('pay_by_instalments', $body['paymentType']);
    }

    public function testFractionalQuantityIsSentAsOneUnitAtTheRowTotal(): void
    {
        $line = new OrderLine('7', 'FLOUR', 'Flour by weight', 1.5, 10.0, 15.0);
        $order = $this->order([$line], 15.0, 0.0, 0.0, 0.0);

        $item = $this->builder->toArray($order, self::URLS)['items'][0];

        self::assertSame(1, $item['quantity']);
        self::assertSame(15.0, $item['unitPrice']);
        self::assertSame(15.0, $item['totalAmount']);
    }

    public function testUnitPriceThatDoesNotMultiplyBackIsSentAsOneUnit(): void
    {
        $order = $this->order([new OrderLine('8', 'THIRD', 'A third', 3.0, 33.333, 100.0)], 100.0, 0.0, 0.0, 0.0);

        $item = $this->builder->toArray($order, self::URLS)['items'][0];

        self::assertSame(1, $item['quantity']);
        self::assertSame(100.0, $item['unitPrice']);
        self::assertSame(100.0, $item['totalAmount']);
    }

    public function testStoreCreditBelowTheLinesBecomesOrderDiscount(): void
    {
        $order = $this->order([new OrderLine('9', 'A', 'A', 1.0, 500.0, 500.0)], 450.0, 0.0, 0.0, 0.0);

        $body = $this->builder->toArray($order, self::URLS);

        self::assertSame(450.0, $body['totalAmount']);
        self::assertSame(50.0, $body['discountAmount']);
        $this->builder->build($order, self::URLS);
    }

    public function testSurchargeAboveTheLinesIsFoldedIntoShipping(): void
    {
        $order = $this->order([new OrderLine('9', 'A', 'A', 1.0, 500.0, 500.0)], 512.5, 0.0, 10.0, 0.0);

        $body = $this->builder->toArray($order, self::URLS);

        self::assertSame(512.5, $body['totalAmount']);
        self::assertSame(12.5, $body['shippingAmount']);
        $this->builder->build($order, self::URLS);
    }

    public function testVirtualOrderUsesBillingAddressAndFlagsDigital(): void
    {
        $lines = [new OrderLine('10', 'GIFT', 'Gift card', 1.0, 200.0, 200.0, 0.0, 0.0, true)];
        $order = new OrderSnapshot(
            '000000124',
            200.0,
            0.0,
            0.0,
            0.0,
            'SAR',
            $lines,
            new Party('Sara', 'Ali', '0559876543', null),
            null,
            new Address('Sara', 'Ali', ['Olaya St'], 'Riyadh', 'sa', null, null, '0559876543')
        );

        $body = $this->builder->toArray($order, self::URLS);

        self::assertTrue($body['riskAssessment']['orderIsDigital']);
        self::assertSame('Olaya St', $body['shippingAddress']['line1']);
        self::assertNull($body['shippingAddress']['line2']);
        self::assertSame('SA', $body['shippingAddress']['countryCode']);
        self::assertSame('+966559876543', $body['consumer']['phoneNumber']);
        self::assertNull($body['consumer']['email']);
        $this->builder->build($order, self::URLS);
    }

    public function testMissingAddressesAreRefusedBeforeSending(): void
    {
        $order = $this->order(null, null, null, null, null, false);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('ShippingAddress');
        $this->builder->build($order, self::URLS);
    }

    public function testNamesFallBackToEachOtherWhenOneIsBlank(): void
    {
        $order = new OrderSnapshot(
            '1',
            10.0,
            0.0,
            0.0,
            0.0,
            'SAR',
            [new OrderLine('1', 'A', 'A', 1.0, 10.0, 10.0)],
            new Party('Mono', '', '+966500000000'),
            new Address('', 'Only', ['x'], 'Jeddah', 'SA')
        );

        $body = $this->builder->toArray($order, self::URLS);

        self::assertSame(['Mono', 'Mono'], [$body['consumer']['firstName'], $body['consumer']['lastName']]);
        $shipping = $body['shippingAddress'];
        self::assertSame(['Only', 'Only'], [$shipping['firstName'], $shipping['lastName']]);
    }

    /**
     * @param OrderLine[]|null $lines
     * @param float|null $grandTotal
     * @param float|null $tax
     * @param float|null $shipping
     * @param float|null $discount
     * @param bool $withAddresses
     * @return OrderSnapshot
     */
    private function order(
        ?array $lines = null,
        ?float $grandTotal = null,
        ?float $tax = null,
        ?float $shipping = null,
        ?float $discount = null,
        bool $withAddresses = true
    ): OrderSnapshot {
        $lines ??= [
            new OrderLine('11', 'SKU-HP', 'Wireless Headphones', 2.0, 100.0, 200.0, 20.0, 27.0),
            new OrderLine('12', 'SKU-C', 'USB-C Cable', 3.0, 45.0, 135.0, 0.0, 20.25),
            new OrderLine('13', 'SKU-W', 'Extended Warranty', 1.0, 899.0, 899.0, 0.0, 134.85, true),
        ];
        $address = new Address(
            'Noura',
            'Al-Shammari',
            ['King Fahd Rd', 'Building 4', 'Floor 2'],
            'Riyadh',
            'SA',
            'Riyadh',
            '12345',
            '05 1234 5678'
        );

        return new OrderSnapshot(
            '000000123',
            $grandTotal ?? 1407.10,
            $tax ?? 173.10,
            $shipping ?? 25.0,
            $discount ?? -25.0,
            'SAR',
            $lines,
            new Party('Noura', 'Al-Shammari', '0512345678', 'noura@example.com'),
            $withAddresses ? $address : null,
            $withAddresses ? $address : null,
            'Order 000000123'
        );
    }
}
