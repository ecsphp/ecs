<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Blink;

use Symplify\EasyCodingStandard\Blink\Exception\EcsRustBinaryNotFoundException;
use Symplify\EasyCodingStandard\DependencyInjection\SimpleParameterProvider;
use Symplify\EasyCodingStandard\ValueObject\Option;
/**
 * Resolves the "ecs-rust" binary that powers the experimental --blink mode.
 *
 * @see \Symplify\EasyCodingStandard\Tests\Blink\EcsRustBinaryLocatorTest
 */
final class EcsRustBinaryLocator
{
    /**
     * @var string
     */
    private const ENV_OVERRIDE = 'ECS_BLINK_BIN';
    public function __construct(
        // filled with per-platform blink binaries by the release build, see .github/workflows/buid_release.yaml
        /**
         * @readonly
         */
        private string $binDirectory = __DIR__ . '/../../bin'
    )
    {
    }
    public function locate(): string
    {
        $envBinary = getenv(self::ENV_OVERRIDE);
        if (is_string($envBinary) && $envBinary !== '' && is_file($envBinary)) {
            return $envBinary;
        }
        if (SimpleParameterProvider::hasParameter(Option::BLINK_BINARY)) {
            $configuredBinary = SimpleParameterProvider::getStringParameter(Option::BLINK_BINARY);
            if (!is_file($configuredBinary)) {
                throw new EcsRustBinaryNotFoundException(sprintf('The blink binary "%s" set by withBlinkBinary() in ecs.php was not found. Build it first, or run with "--no-blink" to use the PHP engine.', $configuredBinary));
            }
            return $configuredBinary;
        }
        $bundledBinary = $this->binDirectory . '/blink-' . $this->resolvePlatform();
        if (is_file($bundledBinary)) {
            // archive extraction can drop the executable bit
            if (!is_executable($bundledBinary)) {
                chmod($bundledBinary, 0755);
            }
            return $bundledBinary;
        }
        $pathBinary = $this->findOnPath('blink');
        if ($pathBinary !== null) {
            return $pathBinary;
        }
        throw new EcsRustBinaryNotFoundException(sprintf('The blink binary for --blink was not found in "%s" env, withBlinkBinary() or on PATH. Build it with "cargo build --release" in the rust/ directory and point "%s" to rust/target/release/ecs-rust.', self::ENV_OVERRIDE, self::ENV_OVERRIDE));
    }
    private function resolvePlatform(): string
    {
        $machine = strtolower(php_uname('m'));
        $arch = in_array($machine, ['aarch64', 'arm64'], \true) ? 'arm64' : 'amd64';
        $suffix = \PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        return strtolower(\PHP_OS_FAMILY) . '-' . $arch . $suffix;
    }
    private function findOnPath(string $binaryName): ?string
    {
        $path = (string) getenv('PATH');
        foreach (explode(\PATH_SEPARATOR, $path) as $directory) {
            if ($directory === '') {
                continue;
            }
            $candidate = $directory . \DIRECTORY_SEPARATOR . $binaryName;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
