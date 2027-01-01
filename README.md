# The Fastest Coding Standard for PHP

[![Downloads total](https://img.shields.io/packagist/dt/symplify/easy-coding-standard.svg?style=flat-square)](https://packagist.org/packages/symplify/easy-coding-standard/stats)

Easy Coding Standard (ECS) is a single tool that runs [PHP_CodeSniffer](https://github.com/squizlabs/PHP_CodeSniffer) and [PHP-CS-Fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer) rules together, configured through one simple PHP file.

**Fixes all of Symfony in 3 seconds. php-cs-fixer and PHP_CodeSniffer take over 2 minutes.**

| `--fix` on a fresh clone | Symfony `src` (13,103 files) | Laravel `src` (1,749 files) |
| --- | ---: | ---: |
| **ECS** | **2.9 s** | **1.0 s** |
| php-cs-fixer | 141.6 s | 25.8 s |
| PHP_CodeSniffer | 133.7 s | 26.7 s |

See [full benchmark](#blazing-fast-with---blink).

<br>

## Killer Features

- Blazing fast - fixes all **13,103 files of Symfony in 2.9 s**, 49x faster than php-cs-fixer (141.6 s)
- Install on **any PHP 8.0-PHP 8.5** project with any dependencies
- Use [**13 prepared sets**](#prepared-sets) to save time
- Use [PHP-CS-Fixer or PHP_CodeSniffer](https://tomasvotruba.com/blog/2017/05/03/combine-power-of-php-code-sniffer-and-php-cs-fixer-in-3-lines/) - anything you like

<br>

## Install

```bash
composer require symplify/easy-coding-standard --dev
```

### On PHP 5.3 - 7.4

ECS itself needs PHP 8.0+. On older PHP, install [blink](https://github.com/TomasVotruba/blink). It is the Rust engine of ECS as a standalone binary for Linux and macOS, so it does not need PHP to run:

```bash
composer config repositories.blink vcs https://github.com/TomasVotruba/blink
composer require --dev tomasvotruba/blink:dev-main
```

There is no `ecs.php` here, the rules are in `blink.toml`:

```toml
[ecs]
paths = ["src", "tests"]

rules = [
    'PhpCsFixer\Fixer\Basic\BracesPositionFixer',
    'PhpCsFixer\Fixer\Whitespace\StatementIndentationFixer',
]
```

```bash
vendor/bin/blink        # check
vendor/bin/blink --fix  # fix
```

Always create the config, as some of the default rules write PHP 7 syntax. The [blink README](https://github.com/TomasVotruba/blink#configure) has a list of rules safe for PHP 5.3+.

<br>

## Usage

```bash
vendor/bin/ecs
```

The first run creates an `ecs.php` config with your directories and a first rule. Run it again to see suggested diffs - then add `--fix` to apply them:

```bash
vendor/bin/ecs --fix
```

Check specific paths instead of the configured ones by passing them as arguments:

```bash
vendor/bin/ecs src tests
```

That's it!

<br>

## Blazing fast with `--blink`

ECS bundles a Rust engine ("blink") that applies the same rules as the PHP run, across all CPU cores. Pass `--blink` to use it:

```bash
vendor/bin/ecs check --blink          # report
vendor/bin/ecs check --blink --fix    # rewrite in place
```

When every rule in your `ecs.php` is covered by the Rust engine, a plain `vendor/bin/ecs check` uses it automatically and falls back to the PHP engine otherwise.

Wall-clock `--fix` over a fresh clone, each tool with a representative rule set (ECS and `phpcbf` run across all cores; php-cs-fixer runs sequentially, as shipped):

| engine | symfony `src` (13,103 files) | laravel `src` (1,749 files) |
| --- | ---: | ---: |
| **ECS** | **2.9 s** | **1.0 s** |
| php-cs-fixer (`@PER-CS`, `@Symfony`) | 141.6 s | 25.8 s |
| PHP_CodeSniffer (`phpcbf`, PSR-12) | 133.7 s | 26.7 s |

Different tools apply different rules, so this compares each at a representative job, not rule for rule. Numbers vary with hardware.

### Custom rules in Rust

A custom PHP rule in `ecs.php` makes ECS fall back to the PHP engine. To keep the speed, port the rule to Rust and build your own binary with it.

Create a small Rust project in your repository, e.g. with `cargo new tools/ecs`. Its `tools/ecs/src/main.rs` registers the rules, much like `ecs.php`:

```rust
// tools/ecs/src/main.rs
use std::process::ExitCode;

use ecs_rust::extend::{ECSConfig, Fixer};

fn main() -> ExitCode {
    ECSConfig::configure()
        .with_rules([MyFixer::class, AnotherFixer::class])
        .run()
}
```

Your `ecs.php` stays as it is, with the rules listed there. Build the binary and point ECS at it:

```bash
cargo build --release --manifest-path tools/ecs/Cargo.toml
ECS_BLINK_BIN=tools/ecs/target/release/ecs vendor/bin/ecs check
```

Or set it in `ecs.php` with `->withBlinkBinary(__DIR__ . '/tools/ecs/target/release/ecs')`.

See [the setup](https://github.com/ecsphp/ecs-src/blob/main/docs/blink.md#custom-rules-in-rust) and [a full rule](https://github.com/ecsphp/ecs-src/blob/main/rust/examples/custom_rule.rs). Do you have custom rules in Go? See [UPGRADE.md](UPGRADE.md).

<br>

## Configure

Most of the time, you'll be happy with the default configuration. The most relevant part is configuring paths and sets.

### Prepared Sets

`->withPreparedSets()` bundles curated rule sets. Enable the whole `common` set, or pick single topics:

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withPreparedSets(
        arrays: true,
        spaces: true,
        namespaces: true,
        docblocks: true,
        controlStructures: true,
        comments: true,
        casing: true,
        cleanup: true,
    );
```

Standalone sets, not part of `common`:

| Set | What it covers |
| --- | --- |
| `psr12` | the [PSR-12](https://www.php-fig.org/psr/psr-12/) coding style |
| `perCs` | the [PER Coding Style](https://www.php-fig.org/per/coding-style/) (PHP-CS-Fixer's `@PER-CS`) |
| `standaloneLine` | each constructor param on its own line |
| `laravel` | the [Laravel Pint](https://github.com/laravel/pint/blob/main/resources/presets/laravel.php) ruleset |

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withPreparedSets(laravel: true);
```

`common: true` enables all of these at once:

| Set | What it covers |
| --- | --- |
| `arrays` | array syntax, spacing, trailing commas, indentation |
| `spaces` | whitespace, operator/type spacing, blank lines |
| `namespaces` | imports ordering, unused/needless-alias imports |
| `docblocks` | phpdoc tags, types, alignment, cleanup |
| `controlStructures` | control flow, casing, operators, class structure |
| `comments` | comment style, spacing, empty-comment cleanup |
| `casing` | native function/type, magic method, literal casing |
| `cleanup` | dead statements, useless returns/casts, unused closure imports |
| `cleanCode` | dead code, unused imports, redundant syntax |

<br>

### Single Rules

Prefer to start slow? Pick single rules, and configure them if needed:

```php
use PhpCsFixer\Fixer\ArrayNotation\ArraySyntaxFixer;
use PhpCsFixer\Fixer\ListNotation\ListSyntaxFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withRules([
        ListSyntaxFixer::class,
    ])
    ->withConfiguredRule(
        ArraySyntaxFixer::class,
        ['syntax' => 'long']
    );
```

<br>

### Check All Root Files

Do you want to check all `*.php` files in your root (`ecs.php`, `rector.php` etc.)? Instead of listing them one by one, use `->withRootFiles()` method:

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withRootFiles();
```

<br>

### Gradual Adoption with Levels

Want to adopt a coding standard step by step instead of all at once? Use `with*Level()` methods to start from the safest rules and raise the level as your codebase catches up:

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSpacesLevel(0)
    ->withArrayLevel(0)
    ->withControlStructuresLevel(0)
    ->withDocblockLevel(0);
```

Each level enables the first N+1 rules from a curated list, ordered from safest to most invasive. Bump the number once your codebase is clean on the current level.

<br>

### How to Skip Files/Rules?

Love the sets of rules, but want to skip single rule or some files?

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withSkip([
        // skip single rule
        ArraySyntaxFixer::class,

        // skip single rule in specific paths
        ArraySyntaxFixer::class => [
            __DIR__ . '/src/ValueObject/',
        ],

        // skip directory by absolute or * mask
        __DIR__ . '/src/Migrations',

        // skip directories by mask
        __DIR__ . '/src/*/Legacy',
    ]);
```

<br>

### Limit CLI paths to configured files

With `withPaths([__DIR__ . '/src'])` and `withSkip([__DIR__ . '/src/Migrations'])`, run:

```bash
vendor/bin/ecs check --path-intersection src/App.php src/Migrations/V1.php tools/Build.php
```

Only `src/App.php` is checked. Without `--path-intersection`, CLI paths replace configured paths.

<br>

### Less Common Options

You probably won't use these, but they can give you more control over the internal process:

```php
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\EasyCodingStandard\ValueObject\Option;

return ECSConfig::configure()
    // file extensions to scan
    ->withFileExtensions(['php'])

    // configure cache paths and namespace - useful e.g. Gitlab CI caching, where getcwd() produces always different path
    ->withCache(
        directory: sys_get_temp_dir() . '/_changed_files_detector_tests',
        namespace: getcwd() // normalized to directory separator
    )

    // print contents with specific indent rules
    ->withSpacing(indentation: Option::INDENTATION_SPACES, lineEnding: PHP_EOL)

    // modify parallel run
    ->withParallel(timeoutSeconds: 120, maxNumberOfProcess: 32, jobSize: 20);
```

Mentioned values are default ones.

<br>

### Controlling Output Format

You may want to use ECS to generate reports for third-party tooling.

We currently provide formatters for:

- `console`:  Human-oriented printing à la PHP CS Fixer.
- `json`:  A custom JSON blob for arbitrary tooling.

You can use the output format option as below

```bash
vendor/bin/ecs --output-format=json
```

<br>

## FAQ

### How do I migrate an old `ecs.php`?

If your config still returns a closure with `ContainerConfigurator` or `ECSConfig`, convert it to `ECSConfig::configure()`:

```bash
vendor/bin/ecs check --migrate
```

Code that cannot be converted is reported with its line, and the file stays as it was.


### How do I clear cache?

```bash
vendor/bin/ecs --clear-cache
```

### How can I see all used rules?

```bash
vendor/bin/ecs list-checkers
```

Do you look for json format?

```bash
vendor/bin/ecs list-checkers --output-format json
```

<br>

<sub>This is the deployed package. Development happens in the [ecs-src](https://github.com/easy-coding-standard/ecs-src) repository - report issues and send pull requests there.</sub>
