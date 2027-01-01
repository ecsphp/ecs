<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

final class MigratedConfig
{
    /**
     * @param string[] $removedSets
     */
    public function __construct(
        /**
         * @readonly
         */
        private string $contents,
        /**
         * @readonly
         */
        private array $removedSets
    )
    {
    }
    public function getContents(): string
    {
        return $this->contents;
    }
    /**
     * @return string[]
     */
    public function getRemovedSets(): array
    {
        return $this->removedSets;
    }
}
