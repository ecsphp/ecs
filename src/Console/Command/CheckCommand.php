<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Console\Command;

use ECSPrefix202701\Entropy\Console\Contract\CommandInterface;
use ECSPrefix202701\Entropy\Console\Contract\DefaultCommandInterface;
use Symplify\EasyCodingStandard\Application\EasyCodingStandardApplication;
use Symplify\EasyCodingStandard\Blink\BlinkCommitRunner;
use Symplify\EasyCodingStandard\Blink\BlinkConfigDumper;
use Symplify\EasyCodingStandard\Blink\BlinkRunner;
use Symplify\EasyCodingStandard\Blink\BlinkSupportResolver;
use Symplify\EasyCodingStandard\Configuration\ConfigInitializer;
use Symplify\EasyCodingStandard\Configuration\ConfigurationFactory;
use Symplify\EasyCodingStandard\Configuration\Migration\ConfigFileMigrator;
use Symplify\EasyCodingStandard\Console\ExitCode;
use Symplify\EasyCodingStandard\Console\Output\ConsoleOutputFormatter;
use Symplify\EasyCodingStandard\Console\Style\EasyCodingStandardStyle;
use Symplify\EasyCodingStandard\MemoryLimitter;
use Symplify\EasyCodingStandard\Parallel\ValueObject\Bridge;
use Symplify\EasyCodingStandard\Reporter\ProcessedFileReporter;
final class CheckCommand implements CommandInterface, DefaultCommandInterface
{
    public function __construct(
        /**
         * @readonly
         */
        private ProcessedFileReporter $processedFileReporter,
        /**
         * @readonly
         */
        private MemoryLimitter $memoryLimitter,
        /**
         * @readonly
         */
        private ConfigInitializer $configInitializer,
        /**
         * @readonly
         */
        private EasyCodingStandardApplication $easyCodingStandardApplication,
        /**
         * @readonly
         */
        private ConfigurationFactory $configurationFactory,
        /**
         * @readonly
         */
        private BlinkRunner $blinkRunner,
        /**
         * @readonly
         */
        private BlinkCommitRunner $blinkCommitRunner,
        /**
         * @readonly
         */
        private BlinkConfigDumper $blinkConfigDumper,
        /**
         * @readonly
         */
        private BlinkSupportResolver $blinkSupportResolver,
        /**
         * @readonly
         */
        private EasyCodingStandardStyle $easyCodingStandardStyle,
        /**
         * @readonly
         */
        private ConfigFileMigrator $configFileMigrator
    )
    {
    }
    public function getName(): string
    {
        return 'check';
    }
    public function getDescription(): string
    {
        return 'Check coding standard in one or more directories';
    }
    /**
     * @param bool   $dirty        Check only files with uncommitted git changes
     * @param bool   $blink        [EXPERIMENTAL] run the ecs-rust binary instead of the PHP engine
     * @param bool   $noBlink      Force the PHP engine, even if every rule is available in blink
     * @param bool   $pathIntersection Limit CLI paths to configured files
     * @param bool   $commit       [EXPERIMENTAL] with --blink, apply rules one by one and commit each separately
     * @param bool   $migrate      Convert the old ecs.php format to ECSConfig::configure() and exit
     * @param string $config       Path to config file
     * @param string $outputFormat Select output format
     * @param string $memoryLimit  Memory limit for check
     * @param string $port         [INTERNAL] parallel TCP port
     * @param string $identifier   [INTERNAL] parallel identifier
     * @param string ...$paths     The path(s) to be checked.
     *
     * @option $config
     * @option $outputFormat
     * @option $memoryLimit
     * @option $port
     * @option $identifier
     *
     * @api invoked via reflection by the Entropy console application
     *
     * @return ExitCode::*
     */
    public function run(bool $fix = \false, bool $clearCache = \false, bool $noProgressBar = \false, bool $noErrorTable = \false, bool $noDiffs = \false, bool $debug = \false, bool $dirty = \false, bool $blink = \false, bool $noBlink = \false, bool $pathIntersection = \false, bool $commit = \false, bool $migrate = \false, string $config = '', string $outputFormat = ConsoleOutputFormatter::NAME, string $memoryLimit = '', string $port = '', string $identifier = '', string ...$paths): int
    {
        if ($migrate) {
            return $this->configFileMigrator->migrate($config !== '' ? $config : getcwd() . '/ecs.php');
        }
        if ($commit && !$blink) {
            $this->easyCodingStandardStyle->error('The --commit option works only together with --blink. It runs the ecs-rust engine rule by rule and creates one git commit per rule. Re-run as: vendor/bin/ecs check --blink --commit');
            return ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
        }
        if ($blink && $noBlink) {
            $this->easyCodingStandardStyle->error('The --blink and --no-blink options cannot be used together.');
            return ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
        }
        // create ecs.php config file if does not exist yet, unless an explicit --config was provided
        if ($config === '' && !$this->configInitializer->areSomeCheckersRegistered()) {
            $this->configInitializer->createConfig((string) getcwd());
            return ExitCode::SUCCESS;
        }
        $configuration = $this->configurationFactory->create(array_values($paths), $fix, $clearCache, $noProgressBar, $noErrorTable, $noDiffs, $outputFormat, $config !== '' ? $config : null, $port, $identifier, $memoryLimit !== '' ? $memoryLimit : null, $debug, $dirty, $pathIntersection);
        // blink would check the whole working directory without paths
        if ($configuration->getSources() === []) {
            return $this->processedFileReporter->report([Bridge::FILES_COUNT => 0], $configuration);
        }
        // experimental: hand the resolved config to the ecs-rust binary and skip the PHP engine
        if ($blink) {
            $configData = $this->blinkConfigDumper->dump($configuration->getSources());
            $ignoredOptions = $this->blinkSupportResolver->resolveIgnoredOptions($configData);
            if ($ignoredOptions !== []) {
                $this->easyCodingStandardStyle->error(sprintf('Blink does not support these rule options: %s. Run without --blink to use the PHP engine.', implode(', ', $ignoredOptions)));
                return ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
            }
            if ($commit) {
                return $this->blinkCommitRunner->run($configData);
            }
            $blinkExitCode = $this->blinkRunner->run($configData, $fix, $configuration->shouldShowDiffs(), $configuration->getOutputFormat());
            return $blinkExitCode === ExitCode::SUCCESS ? ExitCode::SUCCESS : ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
        }
        // auto-blink: hand the run to ecs-rust when it covers every configured rule,
        // else fall back to the PHP engine; silently, unless the binary is set in ecs.php
        if (!$noBlink && $this->blinkRunner->supportsOutputFormat($configuration->getOutputFormat())) {
            $configData = $this->blinkConfigDumper->dump($configuration->getSources());
            if ($this->blinkSupportResolver->isFullySupported($configData)) {
                $blinkExitCode = $this->blinkRunner->run($configData, $fix, $configuration->shouldShowDiffs(), $configuration->getOutputFormat());
                return $blinkExitCode === ExitCode::SUCCESS ? ExitCode::SUCCESS : ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
            }
            // the JSON report must stay valid
            if ($configuration->getOutputFormat() === ConsoleOutputFormatter::NAME) {
                $missingRules = $this->blinkSupportResolver->resolveRulesMissingInConfiguredBinary($configData);
                if ($missingRules !== []) {
                    $this->easyCodingStandardStyle->warning(sprintf('The blink binary does not know these rules or options, so the slower PHP engine is used: %s. Rebuild the binary with them, or run with "--no-blink" to hide this warning.', implode(', ', $missingRules)));
                }
            }
        }
        $this->memoryLimitter->adjust($configuration);
        $startTime = microtime(\true);
        $errorsAndDiffs = $this->easyCodingStandardApplication->run($configuration);
        $exitCode = $this->processedFileReporter->report($errorsAndDiffs, $configuration);
        if ($configuration->getOutputFormat() === ConsoleOutputFormatter::NAME) {
            $this->printRunFooter($errorsAndDiffs[Bridge::FILES_COUNT] ?? 0, $startTime);
        }
        return $exitCode;
    }
    private function printRunFooter(int $filesCount, float $startTime): void
    {
        $elapsedMilliseconds = (int) round((microtime(\true) - $startTime) * 1000);
        $peakMemoryMegabytes = (int) round(memory_get_peak_usage(\true) / 1024 / 1024);
        $elapsedTime = $elapsedMilliseconds > 5000 ? sprintf('%.2f s', $elapsedMilliseconds / 1000) : sprintf('%dms', $elapsedMilliseconds);
        $this->easyCodingStandardStyle->newLine();
        $this->easyCodingStandardStyle->writeln(sprintf('<fg=grey> // %d files · %s · %d MB</>', $filesCount, $elapsedTime, $peakMemoryMegabytes));
    }
}
