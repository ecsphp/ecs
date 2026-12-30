<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\ValueObject;

final class Option
{
    /**
     * @var string
     */
    public const FIX = 'fix';
    /**
     * @var string
     */
    public const CLEAR_CACHE = 'clear-cache';
    /**
     * @var string
     */
    public const NO_ERROR_TABLE = 'no-error-table';
    /**
     * @var string
     */
    public const NO_DIFFS = 'no-diffs';
    /**
     * @api
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::skip()
     * @var string
     */
    public const SKIP = 'skip';
    /**
     * Alias for SOURCE
     *
     * @api
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::paths()
     * @var string
     */
    public const PATHS = 'paths';
    /**
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::cacheDirectory()
     * @var string
     */
    public const CACHE_DIRECTORY = 'cache_directory';
    /**
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::lineEnding()
     * @var string
     */
    public const LINE_ENDING = 'line_ending';
    /**
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::indentation()
     * @var string
     */
    public const INDENTATION = 'indentation';
    /**
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::cacheNamespace()
     * @var string
     */
    public const CACHE_NAMESPACE = 'cache_namespace';
    /**
     * @deprecated Use @see \Symplify\EasyCodingStandard\Config\ECSConfig::fileExtensions()
     * @var string
     */
    public const FILE_EXTENSIONS = 'file_extensions';
    /**
     * @api
     * @var string
     */
    public const INDENTATION_SPACES = 'spaces';
    /**
     * @api
     * @var string
     */
    public const INDENTATION_TAB = 'tab';
    /**
     * @see \Symplify\EasyCodingStandard\Config\ECSConfig::parallel()
     * @var string
     */
    public const PARALLEL = 'parallel';
    /**
     * @see \Symplify\EasyCodingStandard\Config\ECSConfig::parallel()
     * @var string
     */
    public const PARALLEL_JOB_SIZE = 'parallel_job_size';
    /**
     * @var string
     */
    public const PARALLEL_IDENTIFIER = 'identifier';
    /**
     * @see \Symplify\EasyCodingStandard\Config\ECSConfig::parallel()
     * @var string
     */
    public const PARALLEL_MAX_NUMBER_OF_PROCESSES = 'max-number-of-processes';
    /**
     * @var string
     */
    public const MEMORY_LIMIT = 'memory-limit';
    /**
     * @see \Symplify\EasyCodingStandard\Config\ECSConfig::parallel()
     * @var string
     */
    public const PARALLEL_TIMEOUT_IN_SECONDS = 'parallel-timeout-in-seconds';
    /**
     * @see \Symplify\EasyCodingStandard\Config\ECSConfig::blinkBinary()
     * @var string
     */
    public const BLINK_BINARY = 'blink_binary';
}
