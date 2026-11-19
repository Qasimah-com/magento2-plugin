<?php

declare(strict_types=1);

namespace Qasimha\Payment\Controller\Checkout;

use Magento\Framework\Phrase;

/**
 * The three sentences a shopper can see from this module. The decline line is the same for every
 * refusal and never names a reason.
 */
class Messages
{
    /**
     * The uniform decline line.
     *
     * @return Phrase
     */
    public function declined(): Phrase
    {
        return __(
            'Due to financial ineligibility, the payment could not be completed with Qasimha. '
            . 'Please choose another payment method.'
        );
    }

    /**
     * Anything short of a confirmed payment that was not a refusal.
     *
     * @return Phrase
     */
    public function notCompleted(): Phrase
    {
        return __('The Qasimha payment was not completed. Your cart has been restored.');
    }

    /**
     * The shopper backed out of the hosted checkout.
     *
     * @return Phrase
     */
    public function cancelled(): Phrase
    {
        return __('You cancelled the Qasimha payment. Your cart has been restored.');
    }
}
