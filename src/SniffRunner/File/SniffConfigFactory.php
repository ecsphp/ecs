<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\SniffRunner\File;

use PHP_CodeSniffer\Config;
use ReflectionClass;
/**
 * @see \Symplify\EasyCodingStandard\Tests\SniffRunner\File\SniffConfigFactoryTest
 */
final class SniffConfigFactory
{
    /**
     * The constructor is skipped on purpose. It parses CLI arguments of ECS as its own and waits 200 ms
     * for content on STDIN, that is an open pipe in parallel workers.
     */
    public static function create(): Config
    {
        $config = (new ReflectionClass(Config::class))->newInstanceWithoutConstructor();
        $config->restoreDefaults();
        $config->tabWidth = 4;
        $config->annotations = \false;
        $config->encoding = 'UTF-8';
        return $config;
    }
}
