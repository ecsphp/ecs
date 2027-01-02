<?php

declare (strict_types=1);
namespace ECSPrefix202701;

use ECSPrefix202701\Rector\Config\RectorConfig;
use ECSPrefix202701\Rector\DowngradePhp80\Rector\Class_\DowngradeAttributeToAnnotationRector;
return RectorConfig::configure()->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])->withDowngradeSets(php74: \true)->withSkip([DowngradeAttributeToAnnotationRector::class])->withTypeCoverageLevel(0)->withDeadCodeLevel(0)->withCodeQualityLevel(0);
