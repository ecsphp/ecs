<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use Symplify\EasyCodingStandard\Blink\Exception\EcsRustBinaryNotFoundException;
use Symplify\EasyCodingStandard\DependencyInjection\SimpleParameterProvider;
use Symplify\EasyCodingStandard\Exception\ShouldNotHappenException;
use Symplify\EasyCodingStandard\FixerRunner\WhitespacesFixerConfigFactory;
use Symplify\EasyCodingStandard\ValueObject\Option;
/**
 * Decides whether blink can fully handle a resolved ECS config: every configured
 * rule must map to a blink fixer. A custom sniff/fixer, any not-yet-ported rule
 * or a non-default line ending (blink only knows "\n") makes it unsupported, so
 * the caller falls back to the PHP engine.
 *
 * @see \Symplify\EasyCodingStandard\Tests\Blink\BlinkSupportResolverTest
 */
final class BlinkSupportResolver
{
    public function __construct(
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Blink\EcsRustBinaryLocator $ecsRustBinaryLocator,
        /**
         * @readonly
         */
        private WhitespacesFixerConfigFactory $whitespacesFixerConfigFactory
    )
    {
    }
    /**
     * @param array{rules: array<array{class: string, config: object|array<string, mixed>}>} $configData
     */
    public function isFullySupported(array $configData): bool
    {
        $ruleClasses = array_column($configData['rules'], 'class');
        if ($ruleClasses === []) {
            return \false;
        }
        if (!$this->hasDefaultLineEnding()) {
            return \false;
        }
        $supportedCheckerClasses = $this->resolveSupportedCheckerClasses();
        if ($supportedCheckerClasses === []) {
            return \false;
        }
        return array_diff($ruleClasses, $supportedCheckerClasses) === [];
    }
    /**
     * Rules the binary set in ecs.php does not know, e.g. as it was built before they were added
     *
     * @param array{rules: array<array{class: string, config: object|array<string, mixed>}>} $configData
     * @return string[]
     */
    public function resolveRulesMissingInConfiguredBinary(array $configData): array
    {
        if (!SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
            return [];
        }
        $ruleClasses = array_column($configData['rules'], 'class');
        return array_values(array_diff($ruleClasses, $this->resolveSupportedCheckerClasses()));
    }
    private function hasDefaultLineEnding(): bool
    {
        return $this->whitespacesFixerConfigFactory->create()->getLineEnding() === "\n";
    }
    /**
     * @return string[]
     */
    private function resolveSupportedCheckerClasses(): array
    {
        try {
            $binary = $this->ecsRustBinaryLocator->locate();
        } catch (EcsRustBinaryNotFoundException $ecsRustBinaryNotFoundException) {
            // a binary set in ecs.php must not fall back to the PHP engine without a word
            if (SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
                throw $ecsRustBinaryNotFoundException;
            }
            return [];
        }
        $command = escapeshellarg($binary) . ' list-checkers';
        exec($command, $outputLines, $exitCode);
        if ($exitCode !== 0) {
            if (SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
                throw new ShouldNotHappenException(sprintf('The blink binary "%s" failed to list its rules, exit code %d. Check that it is executable and built for this platform, or run with "--no-blink" to use the PHP engine.', $binary, $exitCode));
            }
            return [];
        }
        return $this->parseCheckerClasses($outputLines);
    }
    /**
     * Lines of "list-checkers" look like "  - PhpCsFixer\Fixer\...\FooFixer".
     *
     * @param string[] $outputLines
     * @return string[]
     */
    private function parseCheckerClasses(array $outputLines): array
    {
        $checkerClasses = [];
        foreach ($outputLines as $outputLine) {
            if (preg_match('#^\s*-\s*(?<class>\S+)$#', $outputLine, $matches) !== 1) {
                continue;
            }
            $checkerClasses[] = $matches['class'];
        }
        return $checkerClasses;
    }
}
