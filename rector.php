<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
    ])
    // uncomment to reach your current PHP version
    // ->withPhpSets()
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withTypeCoverageLevel(7)
    ->withDeadCodeLevel(0)
    ->withCodeQualityLevel(0);
