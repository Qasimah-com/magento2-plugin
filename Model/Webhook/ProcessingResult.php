<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Webhook;

/**
 * What happened to a delivery and the HTTP status to answer with.
 */
class ProcessingResult
{
    public const PAID = 'paid';
    public const ALREADY_PAID = 'already_paid';
    public const REVERSED = 'reversed';
    public const VOIDED = 'voided';
    public const MISMATCH = 'mismatch';
    public const NO_CHANGE = 'no_change';
    public const DUPLICATE = 'duplicate';
    public const UNKNOWN_ORDER = 'unknown_order';
    public const ORDER_NOT_FOUND = 'order_not_found';
    public const ORDER_ID_MISMATCH = 'order_id_mismatch';
    public const NO_REFERENCE = 'no_reference';
    public const INVALID_SIGNATURE = 'invalid_signature';
    public const INVALID_BODY = 'invalid_body';
    public const NOT_CONFIGURED = 'not_configured';

    /**
     * Captures the outcome.
     *
     * @param string $outcome
     * @param int $httpStatus
     * @param string|null $eventId
     * @param string|null $eventType
     * @param string|null $reference
     * @param string|null $detail
     */
    public function __construct(
        public readonly string $outcome,
        public readonly int $httpStatus,
        public readonly ?string $eventId = null,
        public readonly ?string $eventType = null,
        public readonly ?string $reference = null,
        public readonly ?string $detail = null
    ) {
    }

    /**
     * Whether the delivery was acknowledged.
     *
     * @return bool
     */
    public function accepted(): bool
    {
        return $this->httpStatus >= 200 && $this->httpStatus < 300;
    }
}
