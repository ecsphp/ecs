<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use PHP_CodeSniffer\Sniffs\Sniff;
use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use ReflectionProperty;
use stdClass;
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\EasyCodingStandard\FixerRunner\Application\FixerFileProcessor;
use Symplify\EasyCodingStandard\FixerRunner\WhitespacesFixerConfigFactory;
use Symplify\EasyCodingStandard\Skipper\SkipCriteriaResolver\SkippedCriteriaResolver;
use Symplify\EasyCodingStandard\SniffRunner\Application\SniffFileProcessor;
/**
 * Turns the resolved ecs.php configuration into the JSON shape the ecs-rust blink
 * runner consumes: paths, indent, rules (each a class and its config) and skips. See
 * docs/blink.md for the schema.
 */
final class BlinkConfigDumper
{
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\SniffRunner\Application\SniffFileProcessor
     */
    private $sniffFileProcessor;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\FixerRunner\Application\FixerFileProcessor
     */
    private $fixerFileProcessor;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Skipper\SkipCriteriaResolver\SkippedCriteriaResolver
     */
    private $skippedCriteriaResolver;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Config\ECSConfig
     */
    private $ecsConfig;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\FixerRunner\WhitespacesFixerConfigFactory
     */
    private $whitespacesFixerConfigFactory;
    public function __construct(SniffFileProcessor $sniffFileProcessor, FixerFileProcessor $fixerFileProcessor, SkippedCriteriaResolver $skippedCriteriaResolver, ECSConfig $ecsConfig, WhitespacesFixerConfigFactory $whitespacesFixerConfigFactory)
    {
        $this->sniffFileProcessor = $sniffFileProcessor;
        $this->fixerFileProcessor = $fixerFileProcessor;
        $this->skippedCriteriaResolver = $skippedCriteriaResolver;
        $this->ecsConfig = $ecsConfig;
        $this->whitespacesFixerConfigFactory = $whitespacesFixerConfigFactory;
    }
    /**
     * @param string[] $paths
     * @return array{paths: string[], indent: string, rules: array<array{class: string, config: object|array<string, mixed>}>, skips: array<array{path?: string, class?: string, paths?: string[]}>}
     */
    public function dump(array $paths): array
    {
        return ['paths' => array_values($paths), 'indent' => $this->whitespacesFixerConfigFactory->create()->getIndent(), 'rules' => $this->dumpRules(), 'skips' => $this->dumpSkips()];
    }
    /**
     * @return array<array{class: string, config: object|array<string, mixed>}>
     */
    private function dumpRules(): array
    {
        $rules = [];
        foreach ($this->fixerFileProcessor->getCheckers() as $fixer) {
            $rules[] = ['class' => get_class($fixer), 'config' => $this->extractFixerConfiguration($fixer)];
        }
        foreach ($this->sniffFileProcessor->getCheckers() as $sniff) {
            $rules[] = ['class' => get_class($sniff), 'config' => $this->extractSniffConfiguration($sniff)];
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
        return $skips;
    }
    /**
     * @return array<class-string>
     */
    private function resolveConfiguredCheckerClasses(): array
    {
        $checkerClasses = [];
        foreach ($this->fixerFileProcessor->getCheckers() as $fixer) {
            $checkerClasses[] = get_class($fixer);
        }
        foreach ($this->sniffFileProcessor->getCheckers() as $sniff) {
            $checkerClasses[] = get_class($sniff);
        }
        return array_values(array_unique($checkerClasses));
    }
    /**
     * @return object|array<string, mixed>
     */
    private function extractSniffConfiguration(Sniff $sniff)
    {
        $configuration = $this->ecsConfig->getCheckerConfiguration()[get_class($sniff)] ?? [];
        return $configuration === [] ? new stdClass() : $configuration;
    }
    /**
     * Reads a configured fixer's options off the ConfigurableFixerTrait's
     * `configuration` property. The property always holds the resolved defaults
     * (AbstractFixer resolves them on construction), so options left at their
     * default are dropped; only options that differ from a freshly built fixer
     * are kept. An unconfigured or non-configurable fixer yields an empty object,
     * which ecs-rust reads as the config-less form.
     *
     * @return object|array<string, mixed>
     */
    private function extractFixerConfiguration(FixerInterface $fixer)
    {
        if (!$fixer instanceof ConfigurableFixerInterface) {
            return new stdClass();
        }
        if (!property_exists($fixer, 'configuration')) {
            $configuration = $this->ecsConfig->getCheckerConfiguration()[get_class($fixer)] ?? [];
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
        $fixerClass = get_class($fixer);
        $defaults = $reflectionProperty->getValue(new $fixerClass());
        $changed = [];
        foreach ($configuration as $option => $value) {
            if (!is_array($defaults) || !array_key_exists($option, $defaults) || $defaults[$option] !== $value) {
                $changed[$option] = $value;
            }
        }
        if ($changed === []) {
            return new stdClass();
        }
        return $changed;
    }
}
