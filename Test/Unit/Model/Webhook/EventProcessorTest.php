<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Unit\Model\Webhook;

use PHPUnit\Framework\TestCase;
use Qasimha\Model\Order;
use Qasimha\Payment\Model\Outcome\OrderOutcomeRule;
use Qasimha\Payment\Model\Webhook\EventProcessor;
use Qasimha\Payment\Model\Webhook\ProcessingResult;
use Qasimha\Payment\Model\Webhook\StoreOrder;
use Qasimha\Payment\Test\Support\FakeOrderReader;
use Qasimha\Payment\Test\Support\Fixtures;
use Qasimha\Payment\Test\Support\InMemoryEventStore;
use Qasimha\Payment\Test\Support\RecordingStoreOrderHandler;
use Qasimha\Resource\Webhooks;

class EventProcessorTest extends TestCase
{
    private const ORDER_ID = '9a2e6c4b-1111-4c2d-8a1f-000000000001';

    /**
     * @var array
     */
    private array $vector;

    /**
     * @var InMemoryEventStore
     */
    private InMemoryEventStore $events;

    /**
     * @var FakeOrderReader
     */
    private FakeOrderReader $reader;

    /**
     * @var RecordingStoreOrderHandler
     */
    private RecordingStoreOrderHandler $store;

    protected function setUp(): void
    {
        $this->vector = (new Fixtures())->json('webhook-signature.json');
        $this->events = new InMemoryEventStore();
        $this->reader = new FakeOrderReader();
        $this->store = new RecordingStoreOrderHandler();
    }

    public function testLegacyVectorMarksAConfirmedOrderPaid(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder());

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::PAID, $result->outcome);
        self::assertSame(200, $result->httpStatus);
        self::assertSame('evt_0123456789abcdef0123456789abcdef', $result->eventId);
        self::assertSame('order.completed', $result->eventType);
        self::assertSame('ORDER-1', $result->reference);
        self::assertSame([['markPaid', 'ORDER-1', self::ORDER_ID]], $this->store->calls);
        self::assertSame(['id:' . self::ORDER_ID], $this->reader->reads);
    }

    public function testTimestampedVectorMarksAConfirmedOrderPaid(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder());

        $result = $this->deliver('v1');

        self::assertSame(ProcessingResult::PAID, $result->outcome);
        self::assertSame('evt_1', $result->eventId);
        self::assertSame(['markPaid'], $this->store->methods());
    }

    public function testRotatedSecretHeaderIsAccepted(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder());
        $headers = $this->headers('v1');
        $headers['X-Qasimha-Signature'] = (string) $this->vector['v1']['rotated'];

        $result = $this->processor()->process($this->body('v1'), $headers, $this->now());

        self::assertSame(ProcessingResult::PAID, $result->outcome);
    }

    public function testStoreOrderWithoutAnIdIsReadByReference(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder(qasimhaOrderId: null));

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::PAID, $result->outcome);
        self::assertSame(['reference:ORDER-1'], $this->reader->reads);
    }

    public function testTamperedSignatureIsRejectedWith400BeforeAnythingIsRead(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder());
        $headers = $this->headers('v0');
        $headers['X-Qasimha-Signature'] = 'sha256=' . str_repeat('0', 64);

        $result = $this->processor()->process($this->body('v0'), $headers, $this->now());

        self::assertSame(ProcessingResult::INVALID_SIGNATURE, $result->outcome);
        self::assertSame(400, $result->httpStatus);
        self::assertSame('signature_mismatch', $result->detail);
        self::assertSame([], $this->store->calls);
        self::assertSame([], $this->reader->reads);
        self::assertSame([], $this->events->recorded);
    }

    public function testMissingSignatureHeaderIsRejected(): void
    {
        $headers = $this->headers('v0');
        unset($headers['X-Qasimha-Signature']);

        $result = $this->processor()->process($this->body('v0'), $headers, $this->now());

        self::assertSame(ProcessingResult::INVALID_SIGNATURE, $result->outcome);
        self::assertSame('missing_header', $result->detail);
    }

    public function testDeliveryOutsideTheToleranceIsRejected(): void
    {
        $outside = (int) $this->vector['nowOutsideTolerance'];

        $v0 = $this->processor()->process($this->body('v0'), $this->headers('v0'), $outside);
        $v1 = $this->processor()->process($this->body('v1'), $this->headers('v1'), $outside);

        self::assertSame('timestamp_outside_tolerance', $v0->detail);
        self::assertSame('timestamp_outside_tolerance', $v1->detail);
        self::assertSame(400, $v1->httpStatus);
    }

    public function testRedeliveryOfTheSameEventIsAcknowledgedButNotAppliedTwice(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder());

        $first = $this->deliver('v0');
        $second = $this->deliver('v0');

        self::assertSame(ProcessingResult::PAID, $first->outcome);
        self::assertSame(ProcessingResult::DUPLICATE, $second->outcome);
        self::assertSame(200, $second->httpStatus);
        self::assertSame(['markPaid'], $this->store->methods());
        self::assertSame(
            ['type' => 'order.completed', 'reference' => 'ORDER-1'],
            $this->events->recorded[$first->eventId]
        );
    }

    public function testUnknownStoreOrderIsAcknowledgedWithoutAnApiRead(): void
    {
        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::UNKNOWN_ORDER, $result->outcome);
        self::assertSame(200, $result->httpStatus);
        self::assertSame([], $this->reader->reads);
    }

    public function testOrderMissingAtTheApiIsAcknowledgedWithoutChange(): void
    {
        $this->store->with($this->storeOrder());

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::ORDER_NOT_FOUND, $result->outcome);
        self::assertSame([], $this->store->calls);
    }

    public function testEventNamingAnotherQasimhaOrderIsIgnored(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder(qasimhaOrderId: 'some-other-order'));

        $result = $this->deliver('v1');

        self::assertSame(ProcessingResult::ORDER_ID_MISMATCH, $result->outcome);
        self::assertSame([], $this->reader->reads);
        self::assertSame([], $this->store->calls);
    }

    public function testTotalMismatchIsNotedAndNeverMarkedPaid(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder(grandTotal: 1250.0));

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::MISMATCH, $result->outcome);
        self::assertSame(['note'], $this->store->methods());
        self::assertStringContainsString('not marked paid', (string) $this->store->calls[0][2]);
    }

    public function testAlreadyPaidStoreOrderIsLeftAlone(): void
    {
        $this->reader->with($this->order('Confirmed'));
        $this->store->with($this->storeOrder(isPaid: true));

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::ALREADY_PAID, $result->outcome);
        self::assertSame([], $this->store->calls);
    }

    public function testAPendingOrderAtTheApiChangesNothing(): void
    {
        $this->reader->with($this->order('AwaitingCheckout'));
        $this->store->with($this->storeOrder());

        $result = $this->deliver('v0');

        self::assertSame(ProcessingResult::NO_CHANGE, $result->outcome);
        self::assertSame([], $this->store->calls);
    }

    public function testReversedEventRecordsTheRefundOnAPaidOrder(): void
    {
        $this->reader->with($this->order('PartiallyReversed', refunded: 300.0));
        $this->store->with($this->storeOrder(isPaid: true));

        $result = $this->deliverSigned('order.reversed', 'evt_rev_1', 300.0);

        self::assertSame(ProcessingResult::REVERSED, $result->outcome);
        self::assertSame([['markReversed', 'ORDER-1', 300.0]], $this->store->calls);
    }

    public function testReversedEventOnAnUnpaidStoreOrderOnlyLeavesANote(): void
    {
        $this->reader->with($this->order('PartiallyReversed', refunded: 300.0));
        $this->store->with($this->storeOrder());

        $result = $this->deliverSigned('order.reversed', 'evt_rev_2', 300.0);

        self::assertSame(ProcessingResult::NO_CHANGE, $result->outcome);
        self::assertSame(['note'], $this->store->methods());
    }

    public function testVoidedEventCancelsAnUnpaidStoreOrder(): void
    {
        $this->reader->with($this->order('Voided'));
        $this->store->with($this->storeOrder());

        $result = $this->deliverSigned('order.voided', 'evt_void_1', null);

        self::assertSame(ProcessingResult::VOIDED, $result->outcome);
        self::assertSame([['markVoided', 'ORDER-1', self::ORDER_ID]], $this->store->calls);
    }

    public function testVoidedEventOnAPaidStoreOrderOnlyLeavesANote(): void
    {
        $this->reader->with($this->order('Voided'));
        $this->store->with($this->storeOrder(isPaid: true));

        $result = $this->deliverSigned('order.voided', 'evt_void_2', null);

        self::assertSame(ProcessingResult::NO_CHANGE, $result->outcome);
        self::assertSame(['note'], $this->store->methods());
    }

    public function testDeclinedOrderIsCancelledWhenTheStoreOrderCanBe(): void
    {
        $this->reader->with($this->order('Declined'));
        $this->store->with($this->storeOrder());

        $result = $this->deliverSigned('order.declined', 'evt_dec_1', null);

        self::assertSame(ProcessingResult::VOIDED, $result->outcome);
    }

    public function testBodyThatIsNotAJsonObjectIsRejected(): void
    {
        $body = '[1,2,3]';
        $headers = [
            'X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, (string) $this->vector['secret']),
            'X-Qasimha-Event-Id' => 'evt_x',
        ];

        $result = $this->processor()->process($body, $headers, $this->now());

        self::assertSame(ProcessingResult::INVALID_BODY, $result->outcome);
        self::assertSame(400, $result->httpStatus);
    }

    public function testMissingSecretIsAServerSideProblem(): void
    {
        $processor = new EventProcessor(
            new Webhooks(null),
            $this->events,
            $this->reader,
            $this->store,
            new OrderOutcomeRule()
        );

        $result = $processor->process($this->body('v0'), $this->headers('v0'), $this->now());

        self::assertSame(ProcessingResult::NOT_CONFIGURED, $result->outcome);
        self::assertSame(500, $result->httpStatus);
    }

    private function processor(): EventProcessor
    {
        return new EventProcessor(
            new Webhooks((string) $this->vector['secret']),
            $this->events,
            $this->reader,
            $this->store,
            new OrderOutcomeRule()
        );
    }

    private function deliver(string $format): ProcessingResult
    {
        return $this->processor()->process($this->body($format), $this->headers($format), $this->now());
    }

    private function deliverSigned(string $type, string $eventId, ?float $amount): ProcessingResult
    {
        $timestamp = (int) $this->vector['timestamp'];
        $payload = [
            'id' => $eventId,
            'type' => $type,
            'createdAt' => '2026-09-25T09:00:00Z',
            'orderId' => self::ORDER_ID,
            'orderReferenceId' => 'ORDER-1',
            'amount' => $amount,
            'currency' => 'SAR',
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $headers = [
            'X-Qasimha-Signature' => 't=' . $timestamp . ',v1='
                . hash_hmac('sha256', $timestamp . '.' . $body, (string) $this->vector['secret']),
            'X-Qasimha-Timestamp' => (string) $timestamp,
            'X-Qasimha-Event-Id' => $eventId,
            'X-Qasimha-Event' => $type,
        ];

        return $this->processor()->process($body, $headers, $this->now());
    }

    private function body(string $format): string
    {
        return (string) $this->vector[$format]['body'];
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $format): array
    {
        return $this->vector[$format]['headers'];
    }

    private function now(): int
    {
        return (int) $this->vector['nowWithinTolerance'];
    }

    private function order(string $status, float $total = 1200.0, float $refunded = 0.0): Order
    {
        return Order::fromArray([
            'id' => self::ORDER_ID,
            'orderReferenceId' => 'ORDER-1',
            'status' => $status,
            'totalAmount' => $total,
            'currencyCode' => 'SAR',
            'refundedAmount' => $refunded,
        ]);
    }

    private function storeOrder(
        float $grandTotal = 1200.0,
        ?string $qasimhaOrderId = self::ORDER_ID,
        bool $isPaid = false,
        bool $canCancel = true
    ): StoreOrder {
        return new StoreOrder('ORDER-1', $grandTotal, $qasimhaOrderId, $isPaid, $canCancel);
    }
}
