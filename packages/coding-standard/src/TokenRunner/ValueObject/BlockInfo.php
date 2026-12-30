<?php

declare (strict_types=1);
namespace Symplify\CodingStandard\TokenRunner\ValueObject;

final class BlockInfo
{
    /**
     * @readonly
     */
    private int $start;
    /**
     * @readonly
     */
    private int $end;
    public function __construct(int $start, int $end)
    {
        $this->start = $start;
        $this->end = $end;
    }
    public function getStart(): int
    {
        return $this->start;
    }
    public function getEnd(): int
    {
        return $this->end;
    }
}
