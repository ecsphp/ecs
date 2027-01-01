<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use ParseError;
use PhpToken;
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\EasyCodingStandard\Exception\Configuration\ConfigMigrationException;
/**
 * Rewrites "return function (ContainerConfigurator|ECSConfig $config) {}" to "return ECSConfig::configure()".
 * Code it does not understand is reported, never dropped.
 *
 * @see \Symplify\EasyCodingStandard\Tests\Configuration\Migration\ConfigMigratorTest
 */
final class ConfigMigrator
{
    /**
     * Names of classes only the old format needs
     * @var string
     */
    private const OLD_IMPORTS_REGEX = '#^use (?:Symfony\\\\[\w\\\\]+\\\\(?<container>ContainerConfigurator)|Symplify\\\\EasyCodingStandard\\\\(?:Config\\\\(?<config>ECSConfig)|(?:Configuration|ValueObject)\\\\(?<option>Option)|ValueObject\\\\Set\\\\(?<set>SetList)));\n#m';
    public function __construct(
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Configuration\Migration\TokenSplitter $tokenSplitter,
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Configuration\Migration\StatementMigrator $statementMigrator
    )
    {
    }
    public function isFluent(string $contents): bool
    {
        $tokens = $this->tokenSplitter->removeIgnorable($this->tokenize($contents));
        return str_contains($this->tokenSplitter->join($tokens), 'ECSConfig::configure()');
    }
    public function migrate(string $contents): \Symplify\EasyCodingStandard\Configuration\Migration\MigratedConfig
    {
        $tokens = $this->tokenize(str_replace("\r\n", "\n", $contents));
        $returnPosition = $this->findReturnPosition($tokens);
        [$variableName, $bodyStart, $bodyEnd] = $this->resolveClosure($tokens, $returnPosition);
        $fluentConfig = new \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig();
        $trailingComments = $this->statementMigrator->migrate(array_slice($tokens, $bodyStart + 1, $bodyEnd - $bodyStart - 1), $variableName, $fluentConfig);
        $fluentCode = $fluentConfig->print($trailingComments);
        $header = $this->tokenSplitter->join(array_slice($tokens, 0, $returnPosition));
        // the ";" is a part of the printed code
        $footer = $this->tokenSplitter->join(array_slice($tokens, $bodyEnd + 2));
        $newContents = $this->updateImports($header, $fluentCode . $footer) . "\n\n" . $fluentCode . "\n";
        if ($footer !== '') {
            $newContents .= "\n" . $footer . "\n";
        }
        // never write a broken file
        $this->tokenize($newContents);
        if (str_contains($contents, "\r\n")) {
            $newContents = str_replace("\n", "\r\n", $newContents);
        }
        return new \Symplify\EasyCodingStandard\Configuration\Migration\MigratedConfig($newContents, $fluentConfig->getRemovedSets());
    }
    /**
     * @return list<PhpToken>
     */
    private function tokenize(string $contents): array
    {
        try {
            return array_values(PhpToken::tokenize($contents, \TOKEN_PARSE));
        } catch (ParseError $parseError) {
            throw new ConfigMigrationException(sprintf('The config is not a valid PHP: %s', $parseError->getMessage()), $parseError->getCode(), $parseError);
        }
    }
    /**
     * @param list<PhpToken> $tokens
     */
    private function findReturnPosition(array $tokens): int
    {
        foreach ($tokens as $position => $token) {
            if ($token->is(\T_RETURN)) {
                return $position;
            }
            // a "return" behind could belong to a nested function
            if ($token->is([\T_FUNCTION, \T_FN, \T_CLASS]) && !$this->isFunctionImport($tokens, $position)) {
                break;
            }
        }
        throw new ConfigMigrationException('The config must start with "return function (...) {}"');
    }
    /**
     * @param list<PhpToken> $tokens
     */
    private function isFunctionImport(array $tokens, int $position): bool
    {
        return ($tokens[$position - 2] ?? null)?->is(\T_USE) ?? \false;
    }
    /**
     * @param list<PhpToken> $tokens
     * @return array{string, int, int} config variable name, position of "{" and of "}"
     */
    private function resolveClosure(array $tokens, int $returnPosition): array
    {
        $openingPosition = null;
        $signature = [];
        $counter = count($tokens);
        for ($position = $returnPosition + 1; $position < $counter; ++$position) {
            if ($tokens[$position]->is('{')) {
                $openingPosition = $position;
                break;
            }
            $signature[] = $tokens[$position];
        }
        $signatureCode = $this->tokenSplitter->join($this->tokenSplitter->removeIgnorable($signature));
        $signatureRegex = '#^(?:static)?function\((?:[\w\\\\]*\\\\)?(?:ContainerConfigurator|ECSConfig)(?<variable>\$\w+)\)(?::void)?$#';
        $matches = [];
        if ($openingPosition === null || preg_match($signatureRegex, $signatureCode, $matches) !== 1) {
            throw new ConfigMigrationException('Only "return function (ContainerConfigurator $containerConfigurator) {}" and "return function (ECSConfig $ecsConfig) {}" configs can be migrated');
        }
        $closingPosition = $this->tokenSplitter->findClosingPosition($tokens, $openingPosition);
        if (!($tokens[$closingPosition + 1] ?? null)?->is(';')) {
            throw new ConfigMigrationException('The config closure must end with "};"');
        }
        return [$matches['variable'], $openingPosition, $closingPosition];
    }
    private function updateImports(string $header, string $code): string
    {
        $newImport = 'use ' . ECSConfig::class . ';' . "\n";
        if (preg_match('#^use [^;]*\{#m', $header) === 1) {
            throw new ConfigMigrationException('Split the grouped "use" imports to single ones first');
        }
        $isConfigImported = \false;
        $header = (string) preg_replace_callback(self::OLD_IMPORTS_REGEX, static function (array $matches) use ($code, $newImport, &$isConfigImported): string {
            $isUsed = match (\true) {
                ($matches['option'] ?? '') !== '' => preg_match('#\bOption::#', $code) === 1,
                ($matches['set'] ?? '') !== '' => preg_match('#\bSetList::#', $code) === 1,
                default => \false,
            };
            $import = $isUsed ? str_replace('ECSPrefix202701\Configuration\Option', 'ECSPrefix202701\ValueObject\Option', $matches[0]) : '';
            if (!$isConfigImported && ($matches['option'] ?? '') === '' && ($matches['set'] ?? '') === '') {
                $isConfigImported = \true;
                return $newImport;
            }
            return $import;
        }, $header . "\n");
        $header = rtrim($header);
        return $isConfigImported ? $header : $header . "\n\n" . rtrim($newImport);
    }
}
