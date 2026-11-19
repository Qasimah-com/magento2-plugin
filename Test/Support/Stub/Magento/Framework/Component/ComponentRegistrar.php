<?php

declare(strict_types=1);

namespace Magento\Framework\Component;

/**
 * Lets registration.php load outside a Magento installation; never shipped (Test/ is export-ignored).
 */
class ComponentRegistrar
{
    public const MODULE = 'module';

    /** @var array<string, array<string, string>> */
    private static array $paths = [];

    /**
     * @param string $type
     * @param string $componentName
     * @param string $path
     * @return void
     */
    public static function register(string $type, string $componentName, string $path): void
    {
        self::$paths[$type][$componentName] = $path;
    }

    /**
     * @param string $type
     * @return array<string, string>
     */
    public static function getPaths(string $type): array
    {
        return self::$paths[$type] ?? [];
    }
}
