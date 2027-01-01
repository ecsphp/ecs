<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use PhpToken;
use Symplify\EasyCodingStandard\Exception\Configuration\ConfigMigrationException;
final class TokenSplitter
{
    /**
     * @param list<PhpToken> $tokens
     */
    public function findClosingPosition(array $tokens, int $openingPosition): int
    {
        $depth = 0;
        $counter = count($tokens);
        for ($position = $openingPosition; $position < $counter; ++$position) {
            $depth += $this->resolveDepthChange($tokens[$position]);
            if ($depth === 0) {
                return $position;
            }
        }
        throw new ConfigMigrationException('The config has an unclosed bracket');
    }
    /**
     * Separators nested in brackets are kept. The last part is the rest behind the last separator.
     *
     * @param list<PhpToken> $tokens
     * @return non-empty-list<list<PhpToken>>
     */
    public function split(array $tokens, string $separator): array
    {
        $parts = [];
        $currentPart = [];
        $depth = 0;
        foreach ($tokens as $token) {
            $depth += $this->resolveDepthChange($token);
            if ($depth === 0 && $token->text === $separator) {
                $parts[] = $currentPart;
                $currentPart = [];
                continue;
            }
            $currentPart[] = $token;
        }
        $parts[] = $currentPart;
        return $parts;
    }
    /**
     * @param list<PhpToken> $tokens
     * @return list<PhpToken>
     */
    public function removeIgnorable(array $tokens): array
    {
        return array_values(array_filter($tokens, static fn(PhpToken $token): bool => !$token->isIgnorable()));
    }
    /**
     * @param list<PhpToken> $tokens
     */
    public function hasComment(array $tokens): bool
    {
        $found = \false;
        foreach ($tokens as $token) {
            if ($token->is([\T_COMMENT, \T_DOC_COMMENT])) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param list<PhpToken> $tokens
     */
    public function join(array $tokens): string
    {
        return trim(implode('', array_map(static fn(PhpToken $token): string => $token->text, $tokens)));
    }
    private function resolveDepthChange(PhpToken $token): int
    {
        if ($token->is(['(', '[', '{', \T_CURLY_OPEN, \T_DOLLAR_OPEN_CURLY_BRACES, \T_ATTRIBUTE])) {
            return 1;
        }
        return $token->is([')', ']', '}']) ? -1 : 0;
    }
}
