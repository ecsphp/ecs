<?php

declare (strict_types=1);
namespace Symplify\CodingStandard\Fixer\ArrayNotation;

use Override;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use PhpCsFixer\WhitespacesFixerConfig;
use SplFileInfo;
use Symplify\CodingStandard\Enum\BlockBorderType;
use Symplify\CodingStandard\Fixer\AbstractSymplifyFixer;
use Symplify\CodingStandard\TokenRunner\Analyzer\FixerAnalyzer\ArrayAnalyzer;
use Symplify\CodingStandard\TokenRunner\Traverser\ArrayBlockInfoFinder;
use Symplify\CodingStandard\TokenRunner\ValueObject\BlockInfo;
use Symplify\CodingStandard\TokenRunner\ValueObject\TokenKinds;
use Symplify\CodingStandard\ValueObject\BlockInfoMetadata;
/**
 * @see \Symplify\CodingStandard\Tests\Fixer\ArrayNotation\ArrayOpenerAndCloserNewlineFixer\ArrayOpenerAndCloserNewlineFixerTest
 */
final class ArrayOpenerAndCloserNewlineFixer extends AbstractSymplifyFixer
{
    /**
     * @readonly
     * @var \Symplify\CodingStandard\TokenRunner\Traverser\ArrayBlockInfoFinder
     */
    private $arrayBlockInfoFinder;
    /**
     * @readonly
     * @var \PhpCsFixer\WhitespacesFixerConfig
     */
    private $whitespacesFixerConfig;
    /**
     * @readonly
     * @var \Symplify\CodingStandard\TokenRunner\Analyzer\FixerAnalyzer\ArrayAnalyzer
     */
    private $arrayAnalyzer;
    /**
     * @var string
     */
    private const ERROR_MESSAGE = 'Indexed PHP array opener [ and closer ] must be on own line';
    public function __construct(ArrayBlockInfoFinder $arrayBlockInfoFinder, WhitespacesFixerConfig $whitespacesFixerConfig, ArrayAnalyzer $arrayAnalyzer)
    {
        $this->arrayBlockInfoFinder = $arrayBlockInfoFinder;
        $this->whitespacesFixerConfig = $whitespacesFixerConfig;
        $this->arrayAnalyzer = $arrayAnalyzer;
    }
    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(self::ERROR_MESSAGE, []);
    }
    /**
     * Must run before
     *
     * @see \PhpCsFixer\Fixer\Whitespace\ArrayIndentationFixer::getPriority()
     */
    #[Override]
    public function getPriority(): int
    {
        return 34;
    }
    /**
     * @param Tokens<Token> $tokens
     */
    public function isCandidate(Tokens $tokens): bool
    {
        if (!$tokens->isAnyTokenKindsFound(TokenKinds::ARRAY_OPEN_TOKENS)) {
            return \false;
        }
        return $tokens->isTokenKindFound(\T_DOUBLE_ARROW);
    }
    /**
     * @param Tokens<Token> $tokens
     */
    public function fix(SplFileInfo $fileInfo, Tokens $tokens): void
    {
        $blockInfos = $this->arrayBlockInfoFinder->findArrayOpenerBlockInfos($tokens);
        $blockInfoMetadatas = [];
        foreach ($blockInfos as $blockInfo) {
            $blockInfoMetadatas[$blockInfo->getStart()] = new BlockInfoMetadata(BlockBorderType::OPENER, $blockInfo);
            $blockInfoMetadatas[$blockInfo->getEnd()] = new BlockInfoMetadata(BlockBorderType::CLOSER, $blockInfo);
        }
        // sort from the highest position to the lowest, so we respect the changed tokens from bottom to the top convention
        krsort($blockInfoMetadatas);
        // inserted at once in the end, as every single insert moves all the tokens behind it
        $newlinePositions = [];
        foreach ($blockInfoMetadatas as $blockInfoMetadata) {
            $newlinePosition = $this->fixPositionAndType($blockInfoMetadata, $tokens, $newlinePositions);
            if ($newlinePosition !== null) {
                $newlinePositions[] = $newlinePosition;
            }
        }
        $newlineToken = new Token([\T_WHITESPACE, $this->whitespacesFixerConfig->getLineEnding()]);
        $tokens->insertSlices(array_fill_keys($newlinePositions, $newlineToken));
    }
    /**
     * @param Tokens<Token> $tokens
     * @param int[] $newlinePositions from the highest to the lowest
     * @return int|null position to insert a newline at
     */
    private function fixPositionAndType(BlockInfoMetadata $blockInfoMetadata, Tokens $tokens, array $newlinePositions): ?int
    {
        $blockInfo = $blockInfoMetadata->getBlockInfo();
        if ($this->isNextTokenAlsoArrayOpener($tokens, $blockInfo->getStart())) {
            return null;
        }
        // no items
        $itemCount = $this->arrayAnalyzer->getItemCount($tokens, $blockInfo);
        if ($itemCount === 0) {
            return null;
        }
        if ($blockInfoMetadata->getBlockType() === BlockBorderType::CLOSER) {
            if (!$this->arrayAnalyzer->isIndexedList($tokens, $blockInfo)) {
                return null;
            }
            return $this->ensureNewline($tokens, $blockInfo->getEnd() - 1, $blockInfo->getEnd());
        }
        if (!$this->arrayAnalyzer->isIndexedList($tokens, $this->shortenByNewlines($blockInfo, $newlinePositions))) {
            return null;
        }
        return $this->ensureNewline($tokens, $blockInfo->getStart() + 1, $blockInfo->getStart() + 1);
    }
    /**
     * The newlines inside the array push its last tokens behind the original end, where they are not checked.
     * The Go and Rust ports do the same.
     *
     * @param int[] $newlinePositions from the highest to the lowest
     */
    private function shortenByNewlines(BlockInfo $blockInfo, array $newlinePositions): BlockInfo
    {
        $newlineCount = 0;
        for ($i = count($newlinePositions) - 1; $i >= 0; --$i) {
            if ($blockInfo->getEnd() <= $newlinePositions[$i] + $newlineCount) {
                break;
            }
            ++$newlineCount;
        }
        return new BlockInfo($blockInfo->getStart(), $blockInfo->getEnd() - $newlineCount);
    }
    /**
     * @param Tokens<Token> $tokens
     */
    private function isNextTokenAlsoArrayOpener(Tokens $tokens, int $index): bool
    {
        $nextToken = $this->getNextMeaningfulToken($tokens, $index);
        if (!$nextToken instanceof Token) {
            return \false;
        }
        return $nextToken->isGivenKind(TokenKinds::ARRAY_OPEN_TOKENS);
    }
    /**
     * @param Tokens<Token> $tokens
     * @return int|null the insert position, if there is no whitespace to change
     */
    private function ensureNewline(Tokens $tokens, int $borderPosition, int $insertPosition): ?int
    {
        $borderToken = $tokens[$borderPosition] ?? null;
        if (!$borderToken instanceof Token) {
            return null;
        }
        // already has newline
        if (strpos($borderToken->getContent(), "\n") !== \false) {
            return null;
        }
        if (!$borderToken->isWhitespace()) {
            return $insertPosition;
        }
        $tokens[$borderPosition] = new Token([\T_WHITESPACE, $this->whitespacesFixerConfig->getLineEnding()]);
        return null;
    }
    /**
     * @param Tokens<Token> $tokens
     */
    private function getNextMeaningfulToken(Tokens $tokens, int $index): ?Token
    {
        $nextMeaningfulTokenPosition = $tokens->getNextMeaningfulToken($index);
        if ($nextMeaningfulTokenPosition === null) {
            return null;
        }
        return $tokens[$nextMeaningfulTokenPosition];
    }
}
