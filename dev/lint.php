<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file): bool {
            return !in_array($file->getFilename(), ['vendor', '.phpunit.cache', '.git'], true);
        }
    )
);
$failures = 0;
$count = 0;
foreach ($iterator as $file) {
    if (!in_array($file->getExtension(), ['php', 'phtml'], true)) {
        continue;
    }
    $count++;
    $output = [];
    $status = 0;
    exec(sprintf('%s -l %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($file->getPathname())), $output, $status);
    if ($status !== 0) {
        $failures++;
        echo implode(PHP_EOL, $output), PHP_EOL;
    }
}
printf("php -l: %d files checked, %d with errors%s", $count, $failures, PHP_EOL);
exit($failures === 0 ? 0 : 1);
