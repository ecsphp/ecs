<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Console\Command;

use ECSPrefix202612\Entropy\Console\Contract\CommandInterface;
use ECSPrefix202612\Entropy\Console\Contract\DefaultCommandInterface;
use Symplify\EasyCodingStandard\Application\EasyCodingStandardApplication;
use Symplify\EasyCodingStandard\Blink\BlinkCommitRunner;
use Symplify\EasyCodingStandard\Blink\BlinkConfigDumper;
use Symplify\EasyCodingStandard\Blink\BlinkRunner;
use Symplify\EasyCodingStandard\Blink\BlinkSupportResolver;
use Symplify\EasyCodingStandard\Configuration\ConfigInitializer;
use Symplify\EasyCodingStandard\Configuration\ConfigurationFactory;
use Symplify\EasyCodingStandard\Console\ExitCode;
use Symplify\EasyCodingStandard\Console\Output\ConsoleOutputFormatter;
use Symplify\EasyCodingStandard\Console\Style\EasyCodingStandardStyle;
use Symplify\EasyCodingStandard\MemoryLimitter;
use Symplify\EasyCodingStandard\Parallel\ValueObject\Bridge;
use Symplify\EasyCodingStandard\Reporter\ProcessedFileReporter;
final class CheckCommand implements CommandInterface, DefaultCommandInterface
{
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Reporter\ProcessedFileReporter
     */
    private $processedFileReporter;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\MemoryLimitter
     */
    private $memoryLimitter;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Configuration\ConfigInitializer
     */
    private $configInitializer;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Application\EasyCodingStandardApplication
     */
    private $easyCodingStandardApplication;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Configuration\ConfigurationFactory
     */
    private $configurationFactory;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Blink\BlinkRunner
     */
    private $blinkRunner;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Blink\BlinkCommitRunner
     */
    private $blinkCommitRunner;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Blink\BlinkConfigDumper
     */
    private $blinkConfigDumper;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Blink\BlinkSupportResolver
     */
    private $blinkSupportResolver;
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Console\Style\EasyCodingStandardStyle
     */
    private $easyCodingStandardStyle;
    public function __construct(ProcessedFileReporter $processedFileReporter, MemoryLimitter $memoryLimitter, ConfigInitializer $configInitializer, EasyCodingStandardApplication $easyCodingStandardApplication, ConfigurationFactory $configurationFactory, BlinkRunner $blinkRunner, BlinkCommitRunner $blinkCommitRunner, BlinkConfigDumper $blinkConfigDumper, BlinkSupportResolver $blinkSupportResolver, EasyCodingStandardStyle $easyCodingStandardStyle)
    {
        $this->processedFileReporter = $processedFileReporter;
        $this->memoryLimitter = $memoryLimitter;
        $this->configInitializer = $configInitializer;
        $this->easyCodingStandardApplication = $easyCodingStandardApplication;
        $this->configurationFactory = $configurationFactory;
        $this->blinkRunner = $blinkRunner;
        $this->blinkCommitRunner = $blinkCommitRunner;
        $this->blinkConfigDumper = $blinkConfigDumper;
        $this->blinkSupportResolver = $blinkSupportResolver;
        $this->easyCodingStandardStyle = $easyCodingStandardStyle;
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
     * @param bool   $blink        [EXPERIMENTAL] run the ecs-go Go binary instead of the PHP engine
     * @param bool   $noBlink      Force the PHP engine, even if every rule is available in blink
     * @param bool   $commit       [EXPERIMENTAL] with --blink, apply rules one by one and commit each separately
     * @param string $config       Path to config file
     * @param string $outputFormat Select output format
     * @param string $memoryLimit  Memory limit for check
     * @param string $port         [INTERNAL] parallel TCP port
     * @param string $identifier   [INTERNAL] parallel identifier
     * @param string ...$paths     The path(s) to be checked.
     *
     * @param bool   $pathIntersection Limit CLI paths to configured files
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
    public function run(bool $fix = \false, bool $clearCache = \false, bool $noProgressBar = \false, bool $noErrorTable = \false, bool $noDiffs = \false, bool $debug = \false, bool $dirty = \false, bool $blink = \false, bool $noBlink = \false, bool $pathIntersection = \false, bool $commit = \false, string $config = '', string $outputFormat = ConsoleOutputFormatter::NAME, string $memoryLimit = '', string $port = '', string $identifier = '', string ...$paths): int
    {
        if ($commit && !$blink) {
            $this->easyCodingStandardStyle->error('The --commit option works only together with --blink. It runs the ecs-go engine rule by rule and creates one git commit per rule. Re-run as: vendor/bin/ecs check --blink --commit');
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
        if ($pathIntersection && $paths !== [] && $configuration->getSources() === []) {
            return $this->processedFileReporter->report([Bridge::FILES_COUNT => 0], $configuration);
        }
        // experimental: hand the resolved config to the ecs-go Go binary and skip the PHP engine
        if ($blink) {
            $configData = $this->blinkConfigDumper->dump($configuration->getSources());
            if ($commit) {
                return $this->blinkCommitRunner->run($configData);
            }
            $blinkExitCode = $this->blinkRunner->run($configData, $fix, $configuration->shouldShowDiffs(), $configuration->getOutputFormat());
            return $blinkExitCode === ExitCode::SUCCESS ? ExitCode::SUCCESS : ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
        }
        // auto-blink: hand the run to ecs-go when it covers every configured rule,
        // else fall back to the PHP engine silently
        if (!$noBlink && $this->blinkRunner->supportsOutputFormat($configuration->getOutputFormat())) {
            $configData = $this->blinkConfigDumper->dump($configuration->getSources());
            if ($this->blinkSupportResolver->isFullySupported($configData)) {
                $blinkExitCode = $this->blinkRunner->run($configData, $fix, $configuration->shouldShowDiffs(), $configuration->getOutputFormat());
                return $blinkExitCode === ExitCode::SUCCESS ? ExitCode::SUCCESS : ExitCode::CHANGED_CODE_OR_FOUND_ERRORS;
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
