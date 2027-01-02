<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use PHP_CodeSniffer\Sniffs\Sniff;
use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use ReflectionProperty;
use stdClass;
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\EasyCodingStandard\DependencyInjection\SimpleParameterProvider;
use Symplify\EasyCodingStandard\FixerRunner\Application\FixerFileProcessor;
use Symplify\EasyCodingStandard\FixerRunner\WhitespacesFixerConfigFactory;
use Symplify\EasyCodingStandard\Skipper\SkipCriteriaResolver\SkippedCriteriaResolver;
use Symplify\EasyCodingStandard\SniffRunner\Application\SniffFileProcessor;
use Symplify\EasyCodingStandard\ValueObject\Option;
/**
 * Turns the resolved ecs.php configuration into the JSON shape the ecs-rust blink
 * runner consumes: paths, extensions, indent, rules (each a class and its config) and skips. See
 * docs/blink.md for the schema.
 */
final class BlinkConfigDumper
{
    public function __construct(
        /**
         * @readonly
         */
        private SniffFileProcessor $sniffFileProcessor,
        /**
         * @readonly
         */
        private FixerFileProcessor $fixerFileProcessor,
        /**
         * @readonly
         */
        private SkippedCriteriaResolver $skippedCriteriaResolver,
        /**
         * @readonly
         */
        private ECSConfig $ecsConfig,
        /**
         * @readonly
         */
        private WhitespacesFixerConfigFactory $whitespacesFixerConfigFactory
    )
    {
    }
    /**
     * @param string[] $paths
     * @return array{paths: string[], extensions: string[], indent: string, rules: array<array{class: string, config: object|array<string, mixed>}>, skips: array<array{path?: string, class?: string, paths?: string[]}>}
     */
    public function dump(array $paths): array
    {
        return ['paths' => array_values($paths), 'extensions' => SimpleParameterProvider::getArrayParameter(Option::FILE_EXTENSIONS), 'indent' => $this->whitespacesFixerConfigFactory->create()->getIndent(), 'rules' => $this->dumpRules(), 'skips' => $this->dumpSkips()];
    }
    /**
     * @return array<array{class: string, config: object|array<string, mixed>}>
     */
    private function dumpRules(): array
    {
        $rules = [];
        foreach ($this->fixerFileProcessor->getCheckers() as $fixer) {
            $rules[] = ['class' => $fixer::class, 'config' => $this->extractFixerConfiguration($fixer)];
        }
        foreach ($this->sniffFileProcessor->getCheckers() as $sniff) {
            $rules[] = ['class' => $sniff::class, 'config' => $this->extractSniffConfiguration($sniff)];
        }
        return $rules;
    }
    /**
     * @return array<array{path?: string, class?: string, paths?: string[]}>
     */
    private function dumpSkips(): array
    {
        $skips = [];
        foreach ($this->skippedCriteriaResolver->resolvePaths() as $path) {
            $skips[] = ['path' => $path];
        }
        $configuredCheckerClasses = $this->resolveConfiguredCheckerClasses();
        foreach ($this->skippedCriteriaResolver->resolveClasses() as $skippedClass => $paths) {
            // SkipSkipper matches with is_a(), so also name each configured
            // checker a skipped interface or parent class covers
            $checkerClasses = [$skippedClass];
            foreach ($configuredCheckerClasses as $configuredCheckerClass) {
                if ($configuredCheckerClass !== $skippedClass && is_a($configuredCheckerClass, $skippedClass, \true)) {
                    $checkerClasses[] = $configuredCheckerClass;
                }
            }
            foreach ($checkerClasses as $checkerClass) {
                $skips[] = $paths === null ? ['class' => $checkerClass] : ['class' => $checkerClass, 'paths' => array_values($paths)];
            }
        }
        // e.g. "SomeSniff.SomeCode"; the resolver also lists file paths with one dot here
        foreach ($this->skippedCriteriaResolver->resolveClassAndCodes() as $classAndCode => $paths) {
            if (!$this->isConfiguredSniffCode($classAndCode)) {
                continue;
            }
            $skips[] = $paths === null ? ['class' => $classAndCode] : ['class' => $classAndCode, 'paths' => array_values($paths)];
        }
        return $skips;
    }
    private function isConfiguredSniffCode(string $classAndCode): bool
    {
        [$class] = explode('.', $classAndCode);
        $found = \false;
        foreach ($this->sniffFileProcessor->getCheckers() as $sniff) {
            if ($sniff::class === $class) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @return array<class-string>
     */
    private function resolveConfiguredCheckerClasses(): array
    {
        $checkerClasses = [];
        foreach ($this->fixerFileProcessor->getCheckers() as $fixer) {
            $checkerClasses[] = $fixer::class;
        }
        foreach ($this->sniffFileProcessor->getCheckers() as $sniff) {
            $checkerClasses[] = $sniff::class;
        }
        return array_values(array_unique($checkerClasses));
    }
    /**
     * @return object|array<string, mixed>
     */
    private function extractSniffConfiguration(Sniff $sniff): object|array
    {
        $configuration = $this->ecsConfig->getCheckerConfiguration()[$sniff::class] ?? [];
        return $configuration === [] ? new stdClass() : $configuration;
    }
    /**
     * Reads a configured fixer's options off the ConfigurableFixerTrait's
     * `configuration` property. The property always holds the resolved defaults
     * (AbstractFixer resolves them on construction), so options left at their
     * default are dropped; only options set in the config or that differ from a
     * freshly built fixer are kept. An unconfigured or non-configurable fixer yields an empty object,
     * which ecs-rust reads as the config-less form.
     *
     * @return object|array<string, mixed>
     */
    private function extractFixerConfiguration(FixerInterface $fixer): object|array
    {
        if (!$fixer instanceof ConfigurableFixerInterface) {
            return new stdClass();
        }
        if (!property_exists($fixer, 'configuration')) {
            $configuration = $this->ecsConfig->getCheckerConfiguration()[$fixer::class] ?? [];
            return $configuration === [] ? new stdClass() : $configuration;
        }
        $reflectionProperty = new ReflectionProperty($fixer, 'configuration');
        if (\PHP_VERSION_ID < 80100) {
            $reflectionProperty->setAccessible(\true);
        }
        $configuration = $reflectionProperty->getValue($fixer);
        if (!is_array($configuration) || $configuration === []) {
            return new stdClass();
        }
        $fixerClass = $fixer::class;
        $defaults = $reflectionProperty->getValue(new $fixerClass());
        // an option set to its default can still matter, as other options can change it
        $setOptions = $this->ecsConfig->getCheckerConfiguration()[$fixerClass] ?? [];
        $changed = [];
        foreach ($configuration as $option => $value) {
            if (array_key_exists($option, $setOptions) || !is_array($defaults) || !array_key_exists($option, $defaults) || $defaults[$option] !== $value) {
                $changed[$option] = $value;
            }
        }
        // a deprecated option is gone from the configuration, but can still change how the new one works
        $changed += array_diff_key($setOptions, $configuration);
        if ($changed === []) {
            return new stdClass();
        }
        return $changed;
    }
}
