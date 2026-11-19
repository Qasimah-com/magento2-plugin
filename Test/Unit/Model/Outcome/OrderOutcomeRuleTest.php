<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit\Model\Outcome;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qasimha\Model\Order;
use Qasimha\Payment\Model\Outcome\OrderOutcomeRule;
use Qasimha\Payment\Model\Outcome\Outcome;

class OrderOutcomeRuleTest extends TestCase
{
    /**
     * @var OrderOutcomeRule
     */
    private OrderOutcomeRule $rule;

    protected function setUp(): void
    {
        $this->rule = new OrderOutcomeRule();
    }

    public function testConfirmedWithMatchingReferenceAndTotalIsPaid(): void
    {
        self::assertSame(Outcome::Paid, $this->rule->evaluate('Confirmed', '000000123', 1407.10, '000000123', 1407.10));
    }

    public function testConfirmedIsRecognisedFromTheIntegerForm(): void
    {
        self::assertSame(Outcome::Paid, $this->rule->evaluate('5', 'A', 10.0, 'A', 10.0));
    }

    public function testTotalIsComparedToTheHalala(): void
    {
        self::assertSame(Outcome::Paid, $this->rule->evaluate('Confirmed', 'A', 1302.1, 'A', 1302.10));
        self::assertSame(Outcome::Mismatch, $this->rule->evaluate('Confirmed', 'A', 1302.11, 'A', 1302.10));
    }

    public function testReferenceMustMatch(): void
    {
        self::assertSame(Outcome::Mismatch, $this->rule->evaluate('Confirmed', 'B', 10.0, 'A', 10.0));
        self::assertSame(Outcome::Mismatch, $this->rule->evaluate('Confirmed', null, 10.0, 'A', 10.0));
        self::assertSame(Outcome::Mismatch, $this->rule->evaluate('Confirmed', 'A', null, 'A', 10.0));
    }

    /**
     * @return array<string, array{0: string, 1: Outcome}>
     */
    public static function statuses(): array
    {
        return [
            'AwaitingCheckout' => ['AwaitingCheckout', Outcome::Pending],
            'New' => ['New', Outcome::Pending],
            'Approved' => ['Approved', Outcome::Pending],
            'Declined' => ['Declined', Outcome::Failed],
            'Expired' => ['Expired', Outcome::Failed],
            'Cancelled' => ['Cancelled', Outcome::Failed],
            'Voided' => ['Voided', Outcome::Failed],
            'FullyFulfilled' => ['FullyFulfilled', Outcome::AfterPayment],
            'PartiallyReversed' => ['PartiallyReversed', Outcome::AfterPayment],
            'Settled' => ['Settled', Outcome::AfterPayment],
            'integer voided' => ['10', Outcome::Failed],
            'unknown' => ['SomethingNew', Outcome::Unknown],
        ];
    }

    #[DataProvider('statuses')]
    public function testOtherStatusesNeverCountAsPaidEvenWhenTheTotalsMatch(string $status, Outcome $expected): void
    {
        self::assertSame($expected, $this->rule->evaluate($status, 'A', 10.0, 'A', 10.0));
    }

    public function testEvaluatesAnSdkOrder(): void
    {
        $order = Order::fromArray(['id' => 'x', 'orderReferenceId' => 'A', 'status' => 5, 'totalAmount' => 10]);

        self::assertSame(Outcome::Paid, $this->rule->evaluateOrder($order, 'A', 10.0));
        self::assertSame(Outcome::Mismatch, $this->rule->evaluateOrder($order, 'A', 10.5));
    }
}
