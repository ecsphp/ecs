<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use Closure;
use ReflectionFunction;
use ReflectionNamedType;
use Symplify\EasyCodingStandard\Exception\Configuration\UnsupportedConfigFormatException;
final class ConfigFormatGuard
{
    /**
     * The Symfony class is not installed next to ECS, so the closure would crash with a TypeError
     */
    public static function ensureIsSupported(mixed $config, string $configFile): void
    {
        if (!$config instanceof Closure) {
            return;
        }
        $firstParameter = (new ReflectionFunction($config))->getParameters()[0] ?? null;
        $parameterType = $firstParameter?->getType();
        if (!$parameterType instanceof ReflectionNamedType) {
            return;
        }
        if (!str_ends_with($parameterType->getName(), '\ContainerConfigurator')) {
            return;
        }
        throw new UnsupportedConfigFormatException(sprintf('The "%s" config uses the Symfony "ContainerConfigurator" format, which ECS does not support anymore. No file was checked. Convert the config to "return ECSConfig::configure()" by running: %s', $configFile, self::createMigrateCommand($configFile)));
    }
    public static function createMigrateCommand(string $configFile): string
    {
        $command = 'vendor/bin/ecs check --migrate';
        if ($configFile === getcwd() . \DIRECTORY_SEPARATOR . 'ecs.php') {
            return $command;
        }
        return $command . ' --config=' . escapeshellarg($configFile);
    }
}
