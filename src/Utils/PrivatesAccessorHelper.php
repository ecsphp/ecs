<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Utils;

use ReflectionProperty;
final class PrivatesAccessorHelper
{
    /**
     * @api used in tests to assert on private checker state
     */
    public static function getPropertyValue(object $object, string $propertyName): mixed
    {
        $reflectionProperty = new ReflectionProperty($object, $propertyName);
        if (\PHP_VERSION_ID < 80100) {
            $reflectionProperty->setAccessible(\true);
        }
        return $reflectionProperty->getValue($object);
    }
    public static function setPropertyValue(object $object, string $propertyName, mixed $value): void
    {
        $reflectionProperty = new ReflectionProperty($object, $propertyName);
        if (\PHP_VERSION_ID < 80100) {
            $reflectionProperty->setAccessible(\true);
        }
        $reflectionProperty->setValue($object, $value);
    }
}
