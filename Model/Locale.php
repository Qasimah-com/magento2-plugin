<?php

declare(strict_types=1);

namespace Qasimha\Payment\Model;

use Magento\Framework\Locale\ResolverInterface;

/**
 * Reduces the store locale to the two languages the API and the widget speak.
 */
class Locale
{
    /**
     * Wires the locale resolver.
     *
     * @param ResolverInterface $resolver
     */
    public function __construct(private readonly ResolverInterface $resolver)
    {
    }

    /**
     * Returns "ar" for Arabic store views and "en" otherwise.
     *
     * @return string
     */
    public function language(): string
    {
        return str_starts_with(strtolower((string) $this->resolver->getLocale()), Config::LANGUAGE_ARABIC)
            ? Config::LANGUAGE_ARABIC
            : Config::LANGUAGE_ENGLISH;
    }
}
