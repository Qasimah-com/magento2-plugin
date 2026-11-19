<?php

declare(strict_types=1);

namespace Qasimha\Payment\Test\Support;

class Fixtures
{
    public const DIR = __DIR__ . '/../fixtures';

    /**
     * @param string $name
     * @return array<string, mixed>
     */
    public function json(string $name): array
    {
        $decoded = json_decode($this->raw($name), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param string $name
     * @return string
     */
    public function raw(string $name): string
    {
        return (string) file_get_contents(self::DIR . '/' . $name);
    }
}
