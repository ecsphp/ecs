<?php

declare (strict_types=1);
namespace Symplify\CodingStandard\Fixer\Commenting;

use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use Symplify\CodingStandard\Fixer\AbstractSymplifyFixer;
use Symplify\CodingStandard\Utils\Regex;
/**
 * @see \Symplify\CodingStandard\Tests\Fixer\Commenting\RemoveCodeCoverageIgnoreFixer\RemoveCodeCoverageIgnoreFixerTest
 */
final class RemoveCodeCoverageIgnoreFixer extends AbstractSymplifyFixer
{
    /**
     * @var string
     */
    private const ERROR_MESSAGE = 'Remove @codeCoverageIgnore, @codeCoverageIgnoreStart and @codeCoverageIgnoreEnd comments';
    /**
     * @see https://regex101.com/r/7iB4yH/1
     * @var string
     */
    private const COMMENT_REGEX = '#^(//|\#|/\*)\s*@codeCoverageIgnore(Start|End)?\b.*$#s';
    /**
     * @see https://regex101.com/r/d3Kzt0/1
     * @var string
     */
    private const DOC_TAG_LINE_REGEX = '#^[ \t]*\*[ \t]*@codeCoverageIgnore(Start|End)?\b[^\n]*\n#m';
    /**
     * @see https://regex101.com/r/Qj2MZt/1
     * @var string
     */
    private const EMPTY_DOC_REGEX = '#^/\*\*[\s*]*\*/$#';
    /**
     * @see https://regex101.com/r/LUcPAe/1
     * @var string
     */
    private const EMPTY_LAST_LINE_REGEX = '#\n[ \t]*\*[ \t]*(?=\n[ \t]*\*/$)#';
    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(self::ERROR_MESSAGE, []);
    }
    /**
     * @param Tokens<Token> $tokens
     */
    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([\T_DOC_COMMENT, \T_COMMENT]);
    }
    /**
     * @param Tokens<Token> $tokens
     */
    public function fix(SplFileInfo $fileInfo, Tokens $tokens): void
    {
        for ($index = $tokens->count() - 1; $index >= 0; --$index) {
            $token = $tokens[$index];
            if (strpos($token->getContent(), '@codeCoverageIgnore') === \false) {
                continue;
            }
            if ($token->isGivenKind(\T_COMMENT)) {
                if (Regex::match($token->getContent(), self::COMMENT_REGEX) !== null) {
                    $this->removeWithItsLine($tokens, $index);
                }
                continue;
            }
            if (!$token->isGivenKind(\T_DOC_COMMENT)) {
                continue;
            }
            $docContent = Regex::replace($token->getContent(), self::DOC_TAG_LINE_REGEX, '');
            if (Regex::match($docContent, self::EMPTY_DOC_REGEX) !== null) {
                $this->removeWithItsLine($tokens, $index);
                continue;
            }
            $docContent = Regex::replace($docContent, self::EMPTY_LAST_LINE_REGEX, '');
            if ($docContent !== $token->getContent()) {
                $tokens[$index] = new Token([\T_DOC_COMMENT, $docContent]);
            }
        }
    }
    /**
     * @param Tokens<Token> $tokens
     */
    private function removeWithItsLine(Tokens $tokens, int $index): void
    {
        $tokens->clearAt($index);
        $previousToken = $tokens[$index - 1] ?? null;
        if (!$previousToken instanceof Token || !$previousToken->isWhitespace()) {
            return;
        }
        $previousContent = $previousToken->getContent();
        $lastNewlinePosition = strrpos($previousContent, "\n");
        // comment after code on the same line, drop the space before it
        if ($lastNewlinePosition === \false) {
            $tokens->clearAt($index - 1);
            return;
        }
        $nextIndex = $this->findNextNonEmptyIndex($tokens, $index);
        if ($nextIndex === null || !$tokens[$nextIndex]->isWhitespace() || strpos($tokens[$nextIndex]->getContent(), "\n") === \false) {
            return;
        }
        // comment on its own line, drop the line, and the blank lines above a closing brace
        $afterNextIndex = $this->findNextNonEmptyIndex($tokens, $nextIndex);
        $isBeforeClosingBrace = $afterNextIndex !== null && $tokens[$afterNextIndex]->equals('}');
        $newPreviousContent = $isBeforeClosingBrace ? '' : (string) substr($previousContent, 0, $lastNewlinePosition);
        $tokens->ensureWhitespaceAtIndex($index - 1, 0, $newPreviousContent);
    }
    /**
     * @param Tokens<Token> $tokens
     */
    private function findNextNonEmptyIndex(Tokens $tokens, int $index): ?int
    {
        for ($nextIndex = $index + 1; $nextIndex < $tokens->count(); ++$nextIndex) {
            if ($tokens[$nextIndex]->getContent() !== '') {
                return $nextIndex;
            }
        }
        return null;
    }
}
