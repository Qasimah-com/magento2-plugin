<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit\Model\Request;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qasimha\Payment\Model\Request\PhoneNormalizer;

class PhoneNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function phones(): array
    {
        return [
            'local mobile' => ['0512345678', '+966512345678'],
            'local without zero' => ['512345678', '+966512345678'],
            'spaces and dashes' => ['05 12-34 5678', '+966512345678'],
            'country code without plus' => ['966512345678', '+966512345678'],
            'international' => ['+966 51 234 5678', '+966512345678'],
            'double zero prefix' => ['00966512345678', '+966512345678'],
            'foreign number kept' => ['+971501234567', '+971501234567'],
            'too short' => ['1234', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('phones')]
    public function testNormalizes(?string $input, ?string $expected): void
    {
        self::assertSame($expected, (new PhoneNormalizer())->normalize($input));
    }
}
