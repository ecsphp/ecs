<?php

/**
 * Ensures USE blocks are declared correctly.
 *
 * @author    Greg Sherwood <gsherwood@squiz.net>
 * @copyright 2006-2023 Squiz Pty Ltd (ABN 77 084 670 600)
 * @copyright 2023 PHPCSStandards and contributors
 * @license   https://github.com/PHPCSStandards/PHP_CodeSniffer/blob/HEAD/licence.txt BSD Licence
 */
namespace PHP_CodeSniffer\Standards\PSR2\Sniffs\Namespaces;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;
class UseDeclarationSniff implements Sniff
{
    /**
     * Tokens which can be part of an import use statement, except T_SEMICOLON and T_CLOSE_TAG,
     * which end the statement, and T_CLOSE_USE_GROUP, after which only the end of the statement can follow.
     *
     * @var array<int|string, int|string>
     */
    private const VALID_TOKENS = Tokens::EMPTY_TOKENS + [\T_STRING => \T_STRING, \T_NAME_QUALIFIED => \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED => \T_NAME_FULLY_QUALIFIED, \T_NS_SEPARATOR => \T_NS_SEPARATOR, \T_AS => \T_AS, \T_COMMA => \T_COMMA, \T_OPEN_USE_GROUP => \T_OPEN_USE_GROUP];
    /**
     * Returns an array of tokens this test wants to listen for.
     *
     * @return array<int|string>
     */
    public function register()
    {
        return [\T_USE];
    }
    /**
     * Processes this test, when one of its tokens is encountered.
     *
     * @param \PHP_CodeSniffer\Files\File $phpcsFile The file being scanned.
     * @param int                         $stackPtr  The position of the current token in
     *                                               the stack passed in $tokens.
     *
     * @return void
     */
    public function process(File $phpcsFile, int $stackPtr)
    {
        if ($this->shouldIgnoreUse($phpcsFile, $stackPtr) === \true) {
            return;
        }
        $tokens = $phpcsFile->getTokens();
        $endOfStatement = $phpcsFile->findNext(self::VALID_TOKENS, $stackPtr + 1, null, \true);
        if ($endOfStatement === \false || $tokens[$endOfStatement]['code'] !== \T_SEMICOLON && $tokens[$endOfStatement]['code'] !== \T_CLOSE_TAG && $tokens[$endOfStatement]['code'] !== \T_CLOSE_USE_GROUP) {
            // Bow out on parse errors and during live coding. A group use statement missing the semicolon
            // after the closing curly brace is still accepted.
            // Note: it is not feasible to detect all parse errors, so some can still slip through.
            return;
        }
        // One space after the use keyword.
        $tokenAfterUse = $stackPtr + 1;
        if ($tokens[$tokenAfterUse]['content'] !== ' ') {
            $error = 'There must be a single space after the USE keyword';
            $fix = $phpcsFile->addFixableError($error, $stackPtr, 'SpaceAfterUse');
            if ($fix === \true) {
                if ($tokens[$tokenAfterUse]['code'] === \T_WHITESPACE) {
                    $nextNonWhitespace = $phpcsFile->findNext(\T_WHITESPACE, $tokenAfterUse, null, \true);
                    $phpcsFile->fixer->beginChangeset();
                    $phpcsFile->fixer->replaceToken($tokenAfterUse, ' ');
                    for ($i = $tokenAfterUse + 1; $i < $nextNonWhitespace; $i++) {
                        $phpcsFile->fixer->replaceToken($i, '');
                    }
                    $phpcsFile->fixer->endChangeset();
                } else {
                    $phpcsFile->fixer->addContentBefore($tokenAfterUse, ' ');
                }
            }
        }
        // Only one USE declaration allowed per statement.
        $next = $phpcsFile->findNext([\T_COMMA, \T_SEMICOLON, \T_OPEN_USE_GROUP, \T_CLOSE_TAG], $stackPtr + 1);
        if ($next !== \false && $tokens[$next]['code'] !== \T_SEMICOLON && $tokens[$next]['code'] !== \T_CLOSE_TAG) {
            $error = 'There must be one USE keyword per declaration';
            if ($tokens[$next]['code'] === \T_COMMA) {
                $fix = $phpcsFile->addFixableError($error, $stackPtr, 'MultipleDeclarations');
                if ($fix === \true) {
                    $nextNonEmpty = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $stackPtr + 1, null, \true);
                    $nextContentLc = strtolower($tokens[$nextNonEmpty]['content']);
                    $baseUse = $tokens[$stackPtr]['content'];
                    if ($nextContentLc === 'const' || $nextContentLc === 'function') {
                        $baseUse .= ' ' . $tokens[$nextNonEmpty]['content'];
                    }
                    if ($tokens[$next + 1]['code'] !== \T_WHITESPACE) {
                        $baseUse .= ' ';
                    }
                    $phpcsFile->fixer->replaceToken($next, ';' . $phpcsFile->eolChar . $baseUse);
                }
            } else {
                $closingCurly = $phpcsFile->findNext(\T_CLOSE_USE_GROUP, $next + 1);
                if ($closingCurly === \false) {
                    // Parse error or live coding. Not auto-fixable.
                    $phpcsFile->addError($error, $stackPtr, 'MultipleDeclarations');
                } else {
                    $fix = $phpcsFile->addFixableError($error, $stackPtr, 'MultipleDeclarations');
                    if ($fix === \true) {
                        $baseUse = rtrim($phpcsFile->getTokensAsString($stackPtr, $next - $stackPtr));
                        $lastNonWhitespace = $phpcsFile->findPrevious(\T_WHITESPACE, $closingCurly - 1, null, \true);
                        $phpcsFile->fixer->beginChangeset();
                        // Remove base use statement.
                        for ($i = $stackPtr; $i <= $next; $i++) {
                            $phpcsFile->fixer->replaceToken($i, '');
                        }
                        if (preg_match('`^[\r\n]+$`', $tokens[$next + 1]['content']) === 1) {
                            $phpcsFile->fixer->replaceToken($next + 1, '');
                        }
                        // Convert grouped use statements into full use statements.
                        do {
                            $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $next + 1, $closingCurly, \true);
                            if ($next === \false) {
                                // Group use statement with trailing comma after last item.
                                break;
                            }
                            $nonWhitespace = $phpcsFile->findPrevious(\T_WHITESPACE, $next - 1, null, \true);
                            for ($i = $nonWhitespace + 1; $i < $next; $i++) {
                                if (preg_match('`^[\r\n]+$`', $tokens[$i]['content']) === 1) {
                                    // Preserve new lines.
                                    continue;
                                }
                                $phpcsFile->fixer->replaceToken($i, '');
                            }
                            $content = strtolower($tokens[$next]['content']);
                            if ($content === 'const' || $content === 'function') {
                                $phpcsFile->fixer->addContentBefore($next, 'use ');
                                $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $next + 1, $closingCurly, \true);
                                $phpcsFile->fixer->addContentBefore($next, str_replace('use ', '', $baseUse));
                            } else {
                                $phpcsFile->fixer->addContentBefore($next, $baseUse);
                            }
                            $next = $phpcsFile->findNext(\T_COMMA, $next + 1, $closingCurly);
                            if ($next !== \false) {
                                $nextNonEmpty = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $next + 1, $closingCurly, \true);
                                if ($nextNonEmpty !== \false && $tokens[$nextNonEmpty]['line'] === $tokens[$next]['line']) {
                                    $prevNonWhitespace = $phpcsFile->findPrevious(\T_WHITESPACE, $nextNonEmpty - 1, $next, \true);
                                    if ($prevNonWhitespace === $next) {
                                        $phpcsFile->fixer->replaceToken($next, ';' . $phpcsFile->eolChar);
                                    } else {
                                        $phpcsFile->fixer->replaceToken($next, ';');
                                        $phpcsFile->fixer->addNewline($prevNonWhitespace);
                                    }
                                } else {
                                    // Last item with trailing comma or next item already on new line.
                                    $phpcsFile->fixer->replaceToken($next, ';');
                                }
                            } else {
                                // Last item without trailing comma.
                                $phpcsFile->fixer->addContent($lastNonWhitespace, ';');
                            }
                        } while ($next !== \false);
                        // Remove closing curly, semicolon and any whitespace between last child and closing curly.
                        $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $closingCurly + 1, null, \true);
                        if ($next === \false || $tokens[$next]['code'] !== \T_SEMICOLON) {
                            // Parse error, forgotten semicolon.
                            $next = $closingCurly;
                        }
                        for ($i = $lastNonWhitespace + 1; $i <= $next; $i++) {
                            $phpcsFile->fixer->replaceToken($i, '');
                        }
                        $phpcsFile->fixer->endChangeset();
                    }
                }
            }
        }
        // Make sure this USE comes after the first namespace declaration.
        $prev = $phpcsFile->findPrevious(\T_NAMESPACE, $stackPtr - 1);
        if ($prev === \false) {
            $next = $phpcsFile->findNext(\T_NAMESPACE, $stackPtr + 1);
            if ($next !== \false) {
                $error = 'USE declarations must go after the namespace declaration';
                $phpcsFile->addError($error, $stackPtr, 'UseBeforeNamespace');
            }
        }
        // Only interested in the last USE statement from here onwards.
        $nextUse = $phpcsFile->findNext(\T_USE, $stackPtr + 1);
        while ($this->shouldIgnoreUse($phpcsFile, $nextUse) === \true) {
            $nextUse = $phpcsFile->findNext(\T_USE, $nextUse + 1);
            if ($nextUse === \false) {
                break;
            }
        }
        if ($nextUse !== \false) {
            return;
        }
        $end = $phpcsFile->findNext([\T_SEMICOLON, \T_CLOSE_USE_GROUP, \T_CLOSE_TAG], $stackPtr + 1);
        if ($end === \false) {
            return;
        }
        if ($tokens[$end]['code'] === \T_CLOSE_USE_GROUP) {
            $nextNonEmpty = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $end + 1, null, \true);
            if ($tokens[$nextNonEmpty]['code'] === \T_SEMICOLON) {
                $end = $nextNonEmpty;
            }
        }
        // Find either the start of the next line or the beginning of the next statement,
        // whichever comes first.
        for ($end = ++$end; $end < $phpcsFile->numTokens; $end++) {
            if (isset(Tokens::EMPTY_TOKENS[$tokens[$end]['code']]) === \false) {
                break;
            }
            if ($tokens[$end]['column'] === 1) {
                // Reached the next line.
                break;
            }
        }
        --$end;
        if (($tokens[$end]['code'] === \T_COMMENT || isset(Tokens::PHPCS_ANNOTATION_TOKENS[$tokens[$end]['code']]) === \true) && substr($tokens[$end]['content'], 0, 2) === '/*' && substr($tokens[$end]['content'], -2) !== '*/') {
            // Multi-line block comments are not allowed as trailing comment after a use statement.
            --$end;
        }
        $next = $phpcsFile->findNext(\T_WHITESPACE, $end + 1, null, \true);
        if ($next === \false || $tokens[$next]['code'] === \T_CLOSE_TAG) {
            return;
        }
        $diff = $tokens[$next]['line'] - $tokens[$end]['line'] - 1;
        if ($diff !== 1) {
            if ($diff < 0) {
                $diff = 0;
            }
            $error = 'There must be one blank line after the last USE statement; %s found;';
            $data = [$diff];
            $fix = $phpcsFile->addFixableError($error, $stackPtr, 'SpaceAfterLastUse', $data);
            if ($fix === \true) {
                if ($diff === 0) {
                    $phpcsFile->fixer->addNewline($end);
                } else {
                    $phpcsFile->fixer->beginChangeset();
                    for ($i = $end + 1; $i < $next; $i++) {
                        if ($tokens[$i]['line'] === $tokens[$next]['line']) {
                            break;
                        }
                        $phpcsFile->fixer->replaceToken($i, '');
                    }
                    $phpcsFile->fixer->addNewline($end);
                    $phpcsFile->fixer->endChangeset();
                }
            }
        }
    }
    /**
     * Check if this use statement is part of the namespace block.
     *
     * @param \PHP_CodeSniffer\Files\File $phpcsFile The file being scanned.
     * @param int                         $stackPtr  The position of the current token in
     *                                               the stack passed in $tokens.
     *
     * @return bool
     */
    private function shouldIgnoreUse(File $phpcsFile, int $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();
        // Ignore USE keywords for closures.
        if (isset($tokens[$stackPtr]['parenthesis_owner']) === \true) {
            return \true;
        }
        // Ignore USE keywords during live coding.
        $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $stackPtr + 1, null, \true);
        if ($next === \false) {
            return \true;
        }
        // Ignore USE keywords for traits.
        if ($phpcsFile->hasCondition($stackPtr, [\T_CLASS, \T_TRAIT, \T_ENUM]) === \true) {
            return \true;
        }
        return \false;
    }
}
