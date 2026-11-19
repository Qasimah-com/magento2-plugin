<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

use Qasimha\Money;
use Qasimha\Request\CreateSessionRequest;

/**
 * Maps a store order onto the checkout session request so both basket identities the API
 * enforces hold to the halala: item total = quantity x unit price - item discount, and grand
 * total = sum of item totals + tax + shipping - order discount.
 *
 * Lines whose quantity is fractional or whose unit price does not multiply back to the row total
 * are sent as one unit at the row total. Whatever the store charged beyond the lines, tax,
 * shipping and discount (store credit, surcharges, rounding) is folded into the order discount
 * when negative and into shipping when positive, so the amount financed is the amount charged.
 */
class SessionRequestBuilder
{
    public const DEFAULT_COUNTRY = 'SA';
    private const NAME_MAX = 500;
    private const ITEM_TYPE_PHYSICAL = 'physical';
    private const ITEM_TYPE_DIGITAL = 'digital';

    /**
     * Wires the phone normaliser.
     *
     * @param PhoneNormalizer $phones
     */
    public function __construct(private readonly PhoneNormalizer $phones)
    {
    }

    /**
     * Builds the validated SDK request; $merchantUrl carries success, failure and cancel.
     *
     * @param OrderSnapshot $order
     * @param array $merchantUrl
     * @param int $instalments
     * @return CreateSessionRequest
     */
    public function build(OrderSnapshot $order, array $merchantUrl, int $instalments = 4): CreateSessionRequest
    {
        return CreateSessionRequest::fromArray($this->toArray($order, $merchantUrl, $instalments));
    }

    /**
     * Builds the request body before SDK validation; $merchantUrl carries success, failure and cancel.
     *
     * @param OrderSnapshot $order
     * @param array $merchantUrl
     * @param int $instalments
     * @return array
     */
    public function toArray(OrderSnapshot $order, array $merchantUrl, int $instalments = 4): array
    {
        $items = [];
        $itemSum = 0;
        $itemDiscounts = 0;
        $allDigital = $order->lines !== [];
        foreach ($order->lines as $line) {
            [$item, $total, $discount] = $this->item($line);
            $items[] = $item;
            $itemSum += $total;
            $itemDiscounts += $discount;
            $allDigital = $allDigital && $line->isVirtual;
        }

        $tax = $this->halalas($order->taxAmount);
        $shipping = $this->halalas($order->shippingAmount);
        $orderDiscount = max(0, $this->halalas($order->discountAmount) - $itemDiscounts);
        $grandTotal = $this->halalas($order->grandTotal);
        $residual = $grandTotal - ($itemSum + $tax + $shipping - $orderDiscount);
        if ($residual < 0) {
            $orderDiscount -= $residual;
        } elseif ($residual > 0) {
            $shipping += $residual;
        }

        $shippingAddress = $order->shippingAddress ?? $order->billingAddress;
        $request = [
            'orderReferenceId' => $order->reference,
            'totalAmount' => Money::toAmount($grandTotal),
            'taxAmount' => Money::toAmount($tax),
            'shippingAmount' => Money::toAmount($shipping),
            'discountAmount' => Money::toAmount($orderDiscount),
            'currencyCode' => $order->currencyCode,
            'countryCode' => self::DEFAULT_COUNTRY,
            'description' => $order->description,
            'instalments' => $instalments,
            'items' => $items,
            'consumer' => $this->consumer($order->consumer),
            'shippingAddress' => $shippingAddress === null ? null : $this->address($shippingAddress),
            'riskAssessment' => ['orderIsDigital' => $allDigital],
            'merchantUrl' => $merchantUrl,
        ];
        if ($order->billingAddress !== null) {
            $request['billingAddress'] = $this->address($order->billingAddress);
        }

        return $request;
    }

    /**
     * Maps one line; returns the item body, its total and its discount in halalas.
     *
     * @param OrderLine $line
     * @return array
     */
    private function item(OrderLine $line): array
    {
        $rowTotal = $this->halalas($line->rowTotal);
        $unitPrice = $this->halalas($line->unitPrice);
        $quantity = (int) $line->qty;
        $wholeQuantity = $quantity >= 1 && (float) $quantity === $line->qty;
        if (!$wholeQuantity || $quantity * $unitPrice !== $rowTotal) {
            $quantity = 1;
            $unitPrice = $rowTotal;
        }
        $discount = min($this->halalas($line->discountAmount), $quantity * $unitPrice);
        $total = $quantity * $unitPrice - $discount;

        $name = trim($line->name) === '' ? $line->sku : trim($line->name);
        $item = [
            'referenceId' => $line->referenceId,
            'name' => mb_substr($name, 0, self::NAME_MAX),
            'type' => $line->isVirtual ? self::ITEM_TYPE_DIGITAL : self::ITEM_TYPE_PHYSICAL,
            'sku' => $line->sku,
            'quantity' => $quantity,
            'unitPrice' => Money::toAmount($unitPrice),
            'totalAmount' => Money::toAmount($total),
            'taxAmount' => Money::toAmount($this->halalas($line->taxAmount)),
            'discountAmount' => Money::toAmount($discount),
        ];
        if ($line->imageUrl !== null && $line->imageUrl !== '') {
            $item['imageUrl'] = $line->imageUrl;
        }

        return [$item, $total, $discount];
    }

    /**
     * Maps the shopper.
     *
     * @param Party $party
     * @return array
     */
    private function consumer(Party $party): array
    {
        [$firstName, $lastName] = $this->names($party->firstName, $party->lastName);
        $email = $party->email === null ? null : trim($party->email);

        return [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'phoneNumber' => $this->phones->normalize($party->phone),
            'email' => $email === '' ? null : $email,
        ];
    }

    /**
     * Maps an address.
     *
     * @param Address $address
     * @return array
     */
    private function address(Address $address): array
    {
        [$firstName, $lastName] = $this->names($address->firstName, $address->lastName);
        $street = array_values(array_filter(array_map('trim', $address->street), static fn ($l) => $l !== ''));
        $line2 = array_slice($street, 1);

        return [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'line1' => $street[0] ?? '',
            'line2' => $line2 === [] ? null : implode(', ', $line2),
            'city' => trim($address->city),
            'region' => $this->blankToNull($address->region),
            'postalCode' => $this->blankToNull($address->postcode),
            'countryCode' => strtoupper(trim($address->countryId)) ?: self::DEFAULT_COUNTRY,
            'phoneNumber' => $this->phones->normalize($address->telephone),
        ];
    }

    /**
     * Returns [first, last], each falling back to the other when blank.
     *
     * @param string $firstName
     * @param string $lastName
     * @return array
     */
    private function names(string $firstName, string $lastName): array
    {
        $first = trim($firstName);
        $last = trim($lastName);
        if ($first === '' && $last !== '') {
            $first = $last;
        }
        if ($last === '') {
            $last = $first;
        }

        return [mb_substr($first, 0, 100), mb_substr($last, 0, 100)];
    }

    /**
     * Trims and turns an empty string into null.
     *
     * @param string|null $value
     * @return string|null
     */
    private function blankToNull(?string $value): ?string
    {
        $trimmed = $value === null ? '' : trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Converts an amount to whole halalas, ignoring the sign.
     *
     * @param float $amount
     * @return int
     */
    private function halalas(float $amount): int
    {
        return (int) round(abs($amount) * 100);
    }
}
