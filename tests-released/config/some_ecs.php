<?php

declare(strict_types=1);

use Symplify\EasyCodingStandard\Config\ECSConfig;

return (ECSConfig::configure())
    ->withSets([
        // PHP 8.0+ compatible config, to enable PHP 8.0 tests
        \Symplify\EasyCodingStandard\ValueObject\Set\SetList::PSR_12
    ]);
