<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use ECSPrefix202701\Nette\Utils\FileSystem;
use Symplify\EasyCodingStandard\Console\ExitCode;
use Symplify\EasyCodingStandard\Console\Style\EasyCodingStandardStyle;
use Symplify\EasyCodingStandard\Exception\Configuration\ConfigMigrationException;
final class ConfigFileMigrator
{
    public function __construct(
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Configuration\Migration\ConfigMigrator $configMigrator,
        /**
         * @readonly
         */
        private EasyCodingStandardStyle $easyCodingStandardStyle
    )
    {
    }
    /**
     * @return ExitCode::*
     */
    public function migrate(string $configFile): int
    {
        if (!is_file($configFile)) {
            $this->easyCodingStandardStyle->error(sprintf('Config "%s" was not found', $configFile));
            return ExitCode::FAILURE;
        }
        $contents = FileSystem::read($configFile);
        try {
            if ($this->configMigrator->isFluent($contents)) {
                $this->easyCodingStandardStyle->success(sprintf('Config "%s" already uses "ECSConfig::configure()", nothing to migrate', $configFile));
                return ExitCode::SUCCESS;
            }
            $migratedConfig = $this->configMigrator->migrate($contents);
        } catch (ConfigMigrationException $configMigrationException) {
            $this->easyCodingStandardStyle->error(sprintf('Config "%s" was not changed. %s', $configFile, $configMigrationException->getMessage()));
            return ExitCode::FAILURE;
        }
        FileSystem::write($configFile, $migratedConfig->getContents(), null);
        if ($migratedConfig->getRemovedSets() !== []) {
            $this->easyCodingStandardStyle->warning(sprintf('These sets do not exist in ECS anymore and were removed: %s', implode(', ', $migratedConfig->getRemovedSets())));
        }
        $this->easyCodingStandardStyle->success(sprintf('Config "%s" was migrated to "ECSConfig::configure()". Review it and re-run ECS', $configFile));
        return ExitCode::SUCCESS;
    }
}
