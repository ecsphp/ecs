<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Application;

use Symplify\EasyCodingStandard\Caching\ChangedFilesDetector;
use Symplify\EasyCodingStandard\Skipper\Skipper\Skipper;
use Symplify\EasyCodingStandard\SniffRunner\ValueObject\Error\CodingStandardError;
use Symplify\EasyCodingStandard\ValueObject\Configuration;
use Symplify\EasyCodingStandard\ValueObject\Error\FileDiff;
final class SingleFileProcessor
{
    public function __construct(
        /**
         * @readonly
         */
        private Skipper $skipper,
        /**
         * @readonly
         */
        private ChangedFilesDetector $changedFilesDetector,
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Application\FileProcessorCollector $fileProcessorCollector
    )
    {
    }
    /**
     * @return array{file_diffs?: FileDiff[], coding_standard_errors?: CodingStandardError[]}
     */
    public function processFilePath(string $filePath, Configuration $configuration): array
    {
        if ($this->skipper->shouldSkipFilePath($filePath)) {
            return [];
        }
        $errorsAndDiffs = [];
        $fileProcessors = $this->fileProcessorCollector->getFileProcessors();
        foreach ($fileProcessors as $fileProcessor) {
            if ($fileProcessor->getCheckers() === []) {
                continue;
            }
            $currentErrorsAndFileDiffs = $fileProcessor->processFile($filePath, $configuration);
            if ($currentErrorsAndFileDiffs === []) {
                continue;
            }
            $errorsAndDiffs = array_merge($errorsAndDiffs, $currentErrorsAndFileDiffs);
        }
        // cache only a clean file, so a broken one or one that failed is analysed in next run too
        if ($errorsAndDiffs === []) {
            $this->changedFilesDetector->addFilePath($filePath);
        } else {
            $this->changedFilesDetector->invalidateFilePath($filePath);
        }
        return $errorsAndDiffs;
    }
}
