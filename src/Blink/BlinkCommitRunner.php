<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use Symplify\EasyCodingStandard\Console\ExitCode;
use Symplify\EasyCodingStandard\Console\Style\EasyCodingStandardStyle;
/**
 * Drives --blink --commit: applies the resolved rules one at a time, each in its
 * own ecs-rust fix run, and turns every rule that changed files into a single git
 * commit. One rule = one commit.
 *
 * @see \Symplify\EasyCodingStandard\Tests\Blink\BlinkCommitRunnerTest
 */
final class BlinkCommitRunner
{
    /**
     * All is fixed, or some errors are left to be fixed manually
     * @var mixed[]
     */
    private const FINISHED_EXIT_CODES = [0, 1];
    public function __construct(
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Blink\BlinkRunner $blinkRunner,
        /**
         * @readonly
         */
        private EasyCodingStandardStyle $easyCodingStandardStyle
    )
    {
    }
    /**
     * @param array{paths: string[], extensions: string[], indent: string, rules: array<array{class: string, config: object|array<string, mixed>}>, skips: array<mixed>} $configData
     * @return ExitCode::*
     */
    public function run(array $configData): int
    {
        if ($configData['rules'] === []) {
            $this->easyCodingStandardStyle->warning('No rules resolved, nothing to commit.');
            return ExitCode::SUCCESS;
        }
        // a commit takes all changes, so those made before the run would end up in it
        if ($this->hasChanges()) {
            $this->easyCodingStandardStyle->error('The --commit option needs a clean working tree. Commit or stash your changes first.');
            return ExitCode::FAILURE;
        }
        $committedCount = 0;
        foreach ($configData['rules'] as $rule) {
            $singleRuleConfig = array_merge($configData, ['rules' => [$rule]]);
            $blinkExitCode = $this->blinkRunner->run($singleRuleConfig, \true);
            if (!in_array($blinkExitCode, self::FINISHED_EXIT_CODES, \true)) {
                $this->easyCodingStandardStyle->error(sprintf('Blink failed on "%s" with exit code %d.', $rule['class'], $blinkExitCode));
                return ExitCode::FAILURE;
            }
            if (!$this->hasChanges()) {
                continue;
            }
            $message = $this->createCommitMessage($rule['class']);
            if (!$this->commit($message)) {
                $this->easyCodingStandardStyle->error(sprintf('Unable to commit "%s". Its changes are left in the working tree.', $message));
                return ExitCode::FAILURE;
            }
            $this->easyCodingStandardStyle->writeln('<fg=green>✓</> ' . $message);
            ++$committedCount;
        }
        $this->easyCodingStandardStyle->success(sprintf('%d rule(s) committed', $committedCount));
        return ExitCode::SUCCESS;
    }
    /**
     * Builds "[Group] ShortName" from the rule class, where the group is the
     * namespace segment just above the class (e.g. ...\Fixer\Import\OrderedImportsFixer
     * yields "[Import] OrderedImportsFixer"). Falls back to the bare short name.
     */
    public function createCommitMessage(string $ruleClass): string
    {
        $parts = explode('\\', $ruleClass);
        $shortName = array_pop($parts);
        $group = array_pop($parts);
        if ($group === null) {
            return $shortName;
        }
        return sprintf('[%s] %s', $group, $shortName);
    }
    /**
     * @phpstan-impure
     */
    private function hasChanges(): bool
    {
        exec('git status --porcelain --untracked-files=no 2>/dev/null', $statusLines, $exitCode);
        return $exitCode === 0 && array_filter($statusLines, static fn(string $line): bool => $line !== '') !== [];
    }
    private function commit(string $message): bool
    {
        exec('git add --update 2>/dev/null');
        exec(sprintf('git commit --message %s', escapeshellarg($message)), $outputLines, $exitCode);
        return $exitCode === 0;
    }
}
