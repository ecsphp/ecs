<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use ECSPrefix202701\Nette\Utils\FileSystem;
use ECSPrefix202701\Nette\Utils\Json;
use Symplify\EasyCodingStandard\Blink\Exception\EcsRustBinaryNotFoundException;
use Symplify\EasyCodingStandard\DependencyInjection\SimpleParameterProvider;
use Symplify\EasyCodingStandard\Exception\ShouldNotHappenException;
use Symplify\EasyCodingStandard\FixerRunner\WhitespacesFixerConfigFactory;
use Symplify\EasyCodingStandard\ValueObject\Option;
/**
 * Decides whether blink can fully handle a resolved ECS config: every configured
 * rule must map to a blink fixer. A custom sniff/fixer, any not-yet-ported rule,
 * an option it does not have, a skipped code of a sniff that fixes or a non-default line ending (blink only knows "\n") makes it unsupported, so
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
     * @param array{rules: array<array{class: string, config: object|array<string, mixed>}>, skips?: array<array{path?: string, class?: string, paths?: string[]}>} $configData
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
        if (array_diff($ruleClasses, $supportedCheckerClasses) !== []) {
            return \false;
        }
        return $this->resolveIgnoredOptions($configData) === [];
    }
    /**
     * Rules and options the binary set in ecs.php does not know, e.g. as it was built before they were added
     *
     * @param array{rules: array<array{class: string, config: object|array<string, mixed>}>, skips?: array<array{path?: string, class?: string, paths?: string[]}>} $configData
     * @return string[]
     */
    public function resolveRulesMissingInConfiguredBinary(array $configData): array
    {
        if (!SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
            return [];
        }
        $ruleClasses = array_column($configData['rules'], 'class');
        $missingRules = array_diff($ruleClasses, $this->resolveSupportedCheckerClasses());
        return array_merge(array_values($missingRules), $this->resolveIgnoredOptions($configData));
    }
    /**
     * Without these options, blink would give another result than the PHP engine
     *
     * @param array{rules: array<array{class: string, config: object|array<string, mixed>}>, skips?: array<array{path?: string, class?: string, paths?: string[]}>} $configData
     * @return string[]
     */
    public function resolveIgnoredOptions(array $configData): array
    {
        $skips = $configData['skips'] ?? [];
        // "SomeSniff.SomeCode" => "SomeSniff"
        $classesWithSkippedCode = [];
        foreach (array_column($skips, 'class') as $skippedClass) {
            if (str_contains($skippedClass, '.')) {
                $classesWithSkippedCode[] = explode('.', $skippedClass)[0];
            }
        }
        $configuredRules = array_filter($configData['rules'], static fn(array $rule): bool => (array) $rule['config'] !== [] || in_array($rule['class'], $classesWithSkippedCode, \true));
        if ($configuredRules === []) {
            return [];
        }
        $configPath = (string) tempnam(sys_get_temp_dir(), 'ecs-blink-');
        FileSystem::write($configPath, Json::encode(['rules' => array_values($configuredRules), 'skips' => $skips]));
        try {
            $outputLines = $this->listCheckers('--ignored-options ' . escapeshellarg($configPath));
        } finally {
            FileSystem::delete($configPath);
        }
        // a binary built before "--ignored-options" was added lists its rules instead
        return array_values(array_filter($outputLines, static fn(string $outputLine): bool => preg_match('#^\S+: \S+$#', $outputLine) === 1));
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
        return $this->parseCheckerClasses($this->listCheckers());
    }
    /**
     * @return string[]
     */
    private function listCheckers(string $arguments = ''): array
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
        $command = rtrim(escapeshellarg($binary) . ' list-checkers ' . $arguments);
        exec($command, $outputLines, $exitCode);
        if ($exitCode !== 0) {
            if (SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
                throw new ShouldNotHappenException(sprintf('The blink binary "%s" failed to list its rules, exit code %d. Check that it is executable and built for this platform, or run with "--no-blink" to use the PHP engine.', $binary, $exitCode));
            }
            return [];
        }
        return $outputLines;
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
