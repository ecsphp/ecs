<?php

declare (strict_types=1);
namespace ECSPrefix202701\Entropy\Reflection;

use ECSPrefix202701\Entropy\Attribute\RelatedTest;
use ECSPrefix202701\Entropy\Tests\Reflection\OptionNameResolver\OptionNameResolverTest;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
/**
 * Single place that turns a run() parameter into its "--option" name, shared by parsing, mapping and help
 */
#[RelatedTest(OptionNameResolverTest::class)]
final class OptionNameResolver
{
    public static function resolve(ReflectionParameter $reflectionParameter): string
    {
        // dryRun => dry-run, phpURL => php-url
        $optionName = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', $reflectionParameter->getName()));
        // $skipFiles => repeatable --skip-file
        if (self::isArray($reflectionParameter) && str_ends_with($optionName, 's') && !self::isArgument($reflectionParameter)) {
            // cast for PHP 7.4, where substr() is typed string|false
            return (string) substr($optionName, 0, -1);
        }
        return $optionName;
    }
    /**
     * One parameter that receives many values, unlike a variadic one
     */
    public static function isArray(ReflectionParameter $reflectionParameter): bool
    {
        $type = $reflectionParameter->getType();
        return $type instanceof ReflectionNamedType && $type->getName() === 'array' && !$reflectionParameter->isVariadic();
    }
    /**
     * The first parameter is an argument, unless marked with "@option"
     */
    private static function isArgument(ReflectionParameter $reflectionParameter): bool
    {
        if ($reflectionParameter->getPosition() !== 0) {
            return \false;
        }
        $reflectionFunctionAbstract = $reflectionParameter->getDeclaringFunction();
        if (!$reflectionFunctionAbstract instanceof ReflectionMethod) {
            return \true;
        }
        $optionMarkers = ParameterOptionMarkerResolver::resolve($reflectionFunctionAbstract);
        return !isset($optionMarkers[$reflectionParameter->getName()]);
    }
}
