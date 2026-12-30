<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace ECSPrefix202612\Symfony\Component\Process;

use ECSPrefix202612\Symfony\Component\Process\Exception\RuntimeException;
/**
 * Provides a way to continuously write to the input of a Process until the InputStream is closed.
 *
 * @author Nicolas Grekas <p@tchwork.com>
 *
 * @implements \IteratorAggregate<int, string>
 */
class InputStream implements \IteratorAggregate
{
    /**
     * @var \Closure|null
     */
    private $onEmpty;
    /**
     * @var mixed[]
     */
    private $input = [];
    /**
     * @var bool
     */
    private $open = \true;
    /**
     * @var bool
     */
    private $read = \false;
    /**
     * Sets a callback that is called when the write buffer becomes empty.
     */
    public function onEmpty(?callable $onEmpty = null): void
    {
        $this->onEmpty = null !== $onEmpty ? \Closure::fromCallable($onEmpty) : null;
    }
    /**
     * Appends an input to the write buffer.
     *
     * @param mixed $input The input to append as scalar,
     *                                                                stream resource or \Traversable
     */
    public function write($input): void
    {
        if (null === $input) {
            return;
        }
        if ($this->isClosed()) {
            throw new RuntimeException(\sprintf('"%s" is closed.', static::class));
        }
        $this->input[] = ProcessUtils::validateInput(__METHOD__, $input);
    }
    /**
     * Closes the write buffer.
     */
    public function close(): void
    {
        $this->open = \false;
    }
    /**
     * Tells whether the write buffer is closed or not.
     */
    public function isClosed(): bool
    {
        return !$this->open;
    }
    public function getIterator(): \Traversable
    {
        // a stream that was already read is reopened, so that it can feed another process
        $this->open = $this->open || $this->read;
        $this->read = \true;
        while ($this->open || $this->input) {
            if (!$this->input) {
                yield '';
                continue;
            }
            $current = array_shift($this->input);
            if ($current instanceof \Iterator) {
                // Check for emptiness in a wrapping generator, because foreach would rewind generators and yield from doesn't
                $current = (static function () use ($current) {
                    return yield from $current;
                })();
                if ($current->valid()) {
                    yield from $current;
                } elseif ($this->open && !$this->input) {
                    // Give control back to the caller so that onEmpty isn't called again in a busy loop
                    yield '';
                }
            } else {
                yield $current;
            }
            if (!$this->input && $this->open && null !== $onEmpty = $this->onEmpty) {
                $this->write($onEmpty($this));
            }
        }
    }
}
