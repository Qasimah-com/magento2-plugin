<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model\Request;

/**
 * Brings a store telephone into E.164, defaulting to the Saudi country code for local forms.
 */
class PhoneNormalizer
{
    private const SAUDI_CODE = '966';
    private const MIN_DIGITS = 8;

    /**
     * Returns the number as +<digits>, or null when it cannot be a phone number.
     *
     * @param string|null $phone
     * @return string|null
     */
    public function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        $international = str_starts_with(trim($phone), '+') || str_starts_with($digits, self::SAUDI_CODE);
        if (!$international && strlen($digits) === 10 && str_starts_with($digits, '05')) {
            $digits = self::SAUDI_CODE . substr($digits, 1);
        } elseif (!$international && strlen($digits) === 9 && str_starts_with($digits, '5')) {
            $digits = self::SAUDI_CODE . $digits;
        }
        if (strlen($digits) < self::MIN_DIGITS) {
            return null;
        }

        return '+' . $digits;
    }
}
