<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Skipper\Matcher;

use SplFileInfo;
use Symplify\EasyCodingStandard\Skipper\FileSystem\FnMatchPathNormalizer;
final class FileInfoMatcher
{
    /**
     * @readonly
     * @var \Symplify\EasyCodingStandard\Skipper\FileSystem\FnMatchPathNormalizer
     */
    private $fnMatchPathNormalizer;
    public function __construct(FnMatchPathNormalizer $fnMatchPathNormalizer)
    {
        $this->fnMatchPathNormalizer = $fnMatchPathNormalizer;
    }
    /**
     * @param string[] $filePatterns
     * @param \SplFileInfo|string $fileInfo
     */
    public function doesFileInfoMatchPatterns($fileInfo, array $filePatterns): bool
    {
        $filePath = $fileInfo instanceof SplFileInfo ? $fileInfo->getRealPath() : $fileInfo;
        $ignoredPaths = [];
        foreach ($filePatterns as $filePattern) {
            // in ecs.php, the path can be absolute
            if ($filePath === $filePattern) {
                return \true;
            }
            $ignoredPath = $this->fnMatchPathNormalizer->normalizeForFnmatch($filePattern);
            if ($ignoredPath === '') {
                continue;
            }
            if ($this->doesFilePathMatchPattern($filePath, $ignoredPath)) {
                return \true;
            }
            $ignoredPaths[] = $ignoredPath;
        }
        if ($ignoredPaths === []) {
            return \false;
        }
        // realpath() is slow, so resolve the file once, and only if no pattern matched it as given
        $realFilePath = realpath($filePath);
        if ($realFilePath === \false) {
            return \false;
        }
        $normalizedRealFilePath = $this->normalizePath($realFilePath);
        $found = \false;
        foreach ($ignoredPaths as $ignoredPath) {
            if ($this->matchesRealpath($ignoredPath, $normalizedRealFilePath)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * Supports both relative and absolute $file path. They differ for PHP-CS-Fixer and PHP_CodeSniffer.
     */
    private function doesFilePathMatchPattern(string $filePath, string $ignoredPath): bool
    {
        if (strncmp($filePath, $ignoredPath, strlen($ignoredPath)) === 0) {
            return \true;
        }
        if (substr_compare($filePath, $ignoredPath, -strlen($ignoredPath)) === 0) {
            return \true;
        }
        return $this->matchesFnmatch($ignoredPath, $filePath);
    }
    private function matchesFnmatch(string $matchingPath, string $filePath): bool
    {
        $normalizedMatchingPath = $this->normalizePath($matchingPath);
        $normalizedFilePath = $this->normalizePath($filePath);
        if (fnmatch($normalizedMatchingPath, $normalizedFilePath)) {
            return \true;
        }
        // in case of relative compare
        return fnmatch('*/' . $normalizedMatchingPath, $normalizedFilePath);
    }
    private function matchesRealpath(string $matchingPath, string $normalizedFilePath): bool
    {
        /** @var non-empty-string|false $realPathMatchingPath */
        $realPathMatchingPath = realpath($matchingPath);
        if ($realPathMatchingPath === \false) {
            // a glob has no realpath, so match it against the file's: the file may be given relative to cwd
            return fnmatch($this->normalizePath($matchingPath), $normalizedFilePath);
        }
        $normalizedMatchingPath = $this->normalizePath($realPathMatchingPath);
        // skip define direct path
        if (is_file($normalizedMatchingPath)) {
            return $normalizedMatchingPath === $normalizedFilePath;
        }
        // ensure add / suffix to ensure no same prefix directory
        if (is_dir($normalizedMatchingPath)) {
            $normalizedMatchingPath = rtrim($normalizedMatchingPath, '/') . '/';
        }
        return strncmp($normalizedFilePath, $normalizedMatchingPath, strlen($normalizedMatchingPath)) === 0;
    }
    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
