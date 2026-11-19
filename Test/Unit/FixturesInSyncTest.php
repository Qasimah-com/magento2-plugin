<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Payment\Test\Support\Fixtures;

class FixturesInSyncTest extends TestCase
{
    private const CONTRACT_FIXTURES = __DIR__ . '/../../../../contract/fixtures';

    public function testLocalFixtureMatchesTheContractSnapshot(): void
    {
        if (!is_dir(self::CONTRACT_FIXTURES)) {
            self::markTestSkipped('Not running inside the integrations tree');
        }
        self::assertSame(
            file_get_contents(self::CONTRACT_FIXTURES . '/webhook-signature.json'),
            (new Fixtures())->raw('webhook-signature.json'),
            'webhook-signature.json differs from the contract fixture'
        );
    }
}
