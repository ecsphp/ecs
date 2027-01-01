<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use PhpToken;
use Symplify\EasyCodingStandard\Exception\Configuration\ConfigMigrationException;
/**
 * Moves statements of the old config closure to the fluent config
 */
final class StatementMigrator
{
    /**
     * @var string
     */
    private const CONFIG = 'config';
    /**
     * @var string
     */
    private const PARAMETERS = 'parameters';
    /**
     * @var string
     */
    private const SERVICES = 'services';
    /**
     * ECSConfig method, by the name of the old parameter
     *
     * @var array<string, string>
     */
    private const PARAMETER_TO_METHOD = ['paths' => 'paths', 'sets' => 'sets', 'skip' => 'skip', 'file_extensions' => 'fileExtensions', 'indentation' => 'indentation', 'line_ending' => 'lineEnding', 'cache_directory' => 'cacheDirectory', 'cache_namespace' => 'cacheNamespace', 'parallel' => 'parallel'];
    /**
     * @var array<string, string>
     */
    private const METHOD_TO_FLUENT_METHOD = ['paths' => 'withPaths', 'skip' => 'withSkip', 'fileExtensions' => 'withFileExtensions', 'blinkBinary' => 'withBlinkBinary'];
    /**
     * @var array<string, array{string, string}>
     */
    private const METHOD_TO_NAMED_ARGUMENT = ['indentation' => ['withSpacing', 'indentation'], 'lineEnding' => ['withSpacing', 'lineEnding'], 'cacheDirectory' => ['withCache', 'directory'], 'cacheNamespace' => ['withCache', 'namespace']];
    public function __construct(
        /**
         * @readonly
         */
        private \Symplify\EasyCodingStandard\Configuration\Migration\TokenSplitter $tokenSplitter
    )
    {
    }
    /**
     * @param list<PhpToken> $bodyTokens
     * @return string[] comments behind the last statement
     */
    public function migrate(array $bodyTokens, string $configVariable, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): array
    {
        $variableTypes = [$configVariable => self::CONFIG];
        $statements = $this->tokenSplitter->split($bodyTokens, ';');
        $comments = [];
        foreach ($statements as $statement) {
            [$newComments, $code] = $this->separateLeadingComments($statement);
            $comments = array_merge($comments, $newComments);
            if ($code === []) {
                continue;
            }
            $assignedVariableType = $this->matchAssignedVariableType($code, $variableTypes);
            if ($assignedVariableType !== null) {
                $variableTypes[$code[0]->text] = $assignedVariableType;
                continue;
            }
            $this->migrateStatement($code, $variableTypes, $comments, $fluentConfig);
            $comments = [];
        }
        return $comments;
    }
    /**
     * @param list<PhpToken> $statement
     * @return array{string[], list<PhpToken>}
     */
    private function separateLeadingComments(array $statement): array
    {
        $comments = [];
        foreach ($statement as $position => $token) {
            if (!$token->isIgnorable()) {
                return [$comments, array_slice($statement, $position)];
            }
            if ($token->is([\T_COMMENT, \T_DOC_COMMENT])) {
                $comments[] = $token->text;
            }
        }
        return [$comments, []];
    }
    /**
     * Matches "$parameters = $containerConfigurator->parameters()"
     *
     * @param list<PhpToken> $statement
     * @param array<string, string> $variableTypes
     */
    private function matchAssignedVariableType(array $statement, array $variableTypes): ?string
    {
        $code = $this->tokenSplitter->join($this->tokenSplitter->removeIgnorable($statement));
        $matches = [];
        if (preg_match('#^\$\w+=(\$\w+)->(parameters|services)\(\)$#', $code, $matches) !== 1) {
            return null;
        }
        return ($variableTypes[$matches[1]] ?? null) === self::CONFIG ? $matches[2] : null;
    }
    /**
     * @param list<PhpToken> $statement
     * @param array<string, string> $variableTypes
     * @param string[] $comments
     */
    private function migrateStatement(array $statement, array $variableTypes, array $comments, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): void
    {
        $type = $variableTypes[$statement[0]->text] ?? null;
        $calls = $this->resolveMethodCalls($statement);
        // $containerConfigurator->services()->set(...)
        if ($type === self::CONFIG && in_array($calls[0][0] ?? null, [self::PARAMETERS, self::SERVICES], \true)) {
            $type = $calls[0][0];
            array_shift($calls);
        }
        $isMigrated = $calls !== [] && match ($type) {
            self::SERVICES => $this->migrateService($calls, $comments, $fluentConfig),
            self::PARAMETERS => $this->migrateParameter($calls, $comments, $fluentConfig),
            self::CONFIG => count($calls) === 1 && $this->migrateConfigCall($calls[0][0], $calls[0][1], $comments, $fluentConfig),
            default => \false,
        };
        if (!$isMigrated) {
            throw new ConfigMigrationException(sprintf('This code on line %d cannot be migrated, update it manually: "%s"', $statement[0]->line, $this->tokenSplitter->join($statement)));
        }
    }
    /**
     * @param list<PhpToken> $statement
     * @return list<array{string, list<list<PhpToken>>}> method names and their arguments, empty if there is any other code
     */
    private function resolveMethodCalls(array $statement): array
    {
        $calls = [];
        $position = 1;
        $tokens = $statement;
        $counter = count($tokens);
        while (\true) {
            while ($position < $counter && $tokens[$position]->is(\T_WHITESPACE)) {
                ++$position;
            }
            if ($position >= $counter) {
                return $calls;
            }
            $isMethodCall = $tokens[$position]->is(\T_OBJECT_OPERATOR) && ($tokens[$position + 1] ?? null)?->is(\T_STRING) && ($tokens[$position + 2] ?? null)?->is('(');
            if (!$isMethodCall) {
                return [];
            }
            $closingPosition = $this->tokenSplitter->findClosingPosition($tokens, $position + 2);
            $arguments = array_slice($tokens, $position + 3, $closingPosition - $position - 3);
            $calls[] = [$tokens[$position + 1]->text, $this->splitByComma($arguments)];
            $position = $closingPosition + 1;
        }
    }
    /**
     * @param non-empty-list<array{string, list<list<PhpToken>>}> $calls
     * @param string[] $comments
     */
    private function migrateService(array $calls, array $comments, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): bool
    {
        [$method, $arguments] = $calls[0];
        $calls = array_slice($calls, 1);
        // autowiring is always on
        if ($method === 'defaults') {
            return array_diff(array_column($calls, 0), ['autowire', 'autoconfigure', 'public']) === [];
        }
        if ($method !== 'set' || count($arguments) !== 1) {
            return \false;
        }
        $rule = $this->tokenSplitter->join($arguments[0]);
        if ($calls === []) {
            $fluentConfig->addRule($rule, $comments);
            return \true;
        }
        $properties = [];
        foreach ($calls as [$callMethod, $callArguments]) {
            if (count($callArguments) !== 2) {
                return \false;
            }
            $name = $this->tokenSplitter->join($callArguments[0]);
            // ->call('configure', [[...]])
            if ($callMethod === 'call' && trim($name, '\'"') === 'configure' && count($calls) === 1) {
                $configureArguments = $this->resolveArrayItems($callArguments[1]);
                if ($configureArguments === null || count($configureArguments) !== 1) {
                    return \false;
                }
                $configuration = $this->tokenSplitter->join($configureArguments[0]);
                $fluentConfig->addCall('withConfiguredRule', $rule . ', ' . $configuration, $comments, $rule);
                return \true;
            }
            if ($callMethod !== 'property') {
                return \false;
            }
            $properties[] = '        ' . $name . ' => ' . $this->tokenSplitter->join($callArguments[1]) . ",\n";
        }
        $configuration = "[\n" . implode('', $properties) . '    ]';
        $fluentConfig->addCall('withConfiguredRule', $rule . ', ' . $configuration, $comments, $rule);
        return \true;
    }
    /**
     * @param list<array{string, list<list<PhpToken>>}> $calls
     * @param string[] $comments
     */
    private function migrateParameter(array $calls, array $comments, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): bool
    {
        foreach ($calls as [$method, $arguments]) {
            if ($method !== 'set' || count($arguments) !== 2) {
                return \false;
            }
            $name = $this->tokenSplitter->join($arguments[0]);
            $name = strtolower(trim((string) preg_replace('#^.*\bOption::#', '', $name), '\'"'));
            $configMethod = self::PARAMETER_TO_METHOD[$name] ?? null;
            if ($configMethod === null) {
                return \false;
            }
            $configArguments = [$arguments[1]];
            if ($configMethod === 'parallel') {
                $value = strtolower($this->tokenSplitter->join($arguments[1]));
                if (!in_array($value, ['true', 'false'], \true)) {
                    return \false;
                }
                $configMethod = $value === 'true' ? 'parallel' : 'disableParallel';
                $configArguments = [];
            }
            if (!$this->migrateConfigCall($configMethod, $configArguments, $comments, $fluentConfig)) {
                return \false;
            }
            $comments = [];
        }
        return \true;
    }
    /**
     * @param list<list<PhpToken>> $arguments
     * @param string[] $comments
     */
    private function migrateConfigCall(string $method, array $arguments, array $comments, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): bool
    {
        $argumentCodes = array_map(\Closure::fromCallable([$this->tokenSplitter, 'join']), $arguments);
        if ($method === 'parallel') {
            $parallelArguments = preg_replace('#^seconds\s*:#', 'timeoutSeconds:', $argumentCodes);
            $fluentConfig->addCall('withParallel', implode(', ', $parallelArguments), $comments);
            return \true;
        }
        if ($method === 'disableParallel') {
            $fluentConfig->addCall('withoutParallel', '', $comments);
            return \true;
        }
        if ($method === 'ruleWithConfiguration' && count($arguments) === 2) {
            $fluentConfig->addCall('withConfiguredRule', implode(', ', $argumentCodes), $comments, $argumentCodes[0]);
            return \true;
        }
        if (count($arguments) !== 1) {
            return \false;
        }
        if (isset(self::METHOD_TO_FLUENT_METHOD[$method])) {
            $fluentConfig->addCall(self::METHOD_TO_FLUENT_METHOD[$method], $argumentCodes[0], $comments);
            return \true;
        }
        if (isset(self::METHOD_TO_NAMED_ARGUMENT[$method])) {
            [$fluentMethod, $argumentName] = self::METHOD_TO_NAMED_ARGUMENT[$method];
            $fluentConfig->addNamedArgument($fluentMethod, $argumentName, $argumentCodes[0], $comments);
            return \true;
        }
        return match ($method) {
            'import' => $this->addItems([$arguments[0]], $comments, \Closure::fromCallable([$fluentConfig, 'addSet'])),
            'rule' => $this->addItems([$arguments[0]], $comments, \Closure::fromCallable([$fluentConfig, 'addRule'])),
            'sets' => $this->addItems($this->resolveArrayItems($arguments[0]), $comments, \Closure::fromCallable([$fluentConfig, 'addSet'])),
            'rules' => $this->addItems($this->resolveArrayItems($arguments[0]), $comments, \Closure::fromCallable([$fluentConfig, 'addRule'])),
            'rulesWithConfiguration' => $this->migrateRulesWithConfiguration($arguments[0], $comments, $fluentConfig),
            default => \false,
        };
    }
    /**
     * @param list<PhpToken> $argument
     * @param string[] $comments
     */
    private function migrateRulesWithConfiguration(array $argument, array $comments, \Symplify\EasyCodingStandard\Configuration\Migration\FluentConfig $fluentConfig): bool
    {
        $items = $this->resolveArrayItems($argument);
        if ($items === null) {
            return \false;
        }
        foreach ($items as $item) {
            [$itemComments, $code] = $this->separateLeadingComments($item);
            $ruleAndConfiguration = $this->tokenSplitter->split($code, '=>');
            if (count($ruleAndConfiguration) !== 2) {
                return \false;
            }
            [$rule, $configuration] = array_map(\Closure::fromCallable([$this->tokenSplitter, 'join']), $ruleAndConfiguration);
            $fluentConfig->addCall('withConfiguredRule', $rule . ', ' . $configuration, array_merge($comments, $itemComments), $rule);
            $comments = [];
        }
        return \true;
    }
    /**
     * @param list<list<PhpToken>>|null $items
     * @param string[] $comments
     * @param callable(string, string[]): void $addItem
     */
    private function addItems(?array $items, array $comments, callable $addItem): bool
    {
        if ($items === null) {
            return \false;
        }
        foreach ($this->moveCommentsBeforeItems($items) as $item) {
            [$itemComments, $code] = $this->separateLeadingComments($item);
            // "...$rules" or "SomeRule::class /* why */"
            if (($code[0] ?? null)?->is(\T_ELLIPSIS) || $this->tokenSplitter->hasComment($code)) {
                return \false;
            }
            $addItem($this->tokenSplitter->join($code), array_merge($comments, $itemComments));
            $comments = [];
        }
        return \true;
    }
    /**
     * The comment in "SomeRule::class, // why" is behind the comma, so it would end up above the next item
     *
     * @param list<list<PhpToken>> $items
     * @return list<list<PhpToken>>
     */
    private function moveCommentsBeforeItems(array $items): array
    {
        foreach ($items as $key => $item) {
            if ($key === 0) {
                continue;
            }
            $commentPosition = ($item[0] ?? null)?->is(\T_WHITESPACE) ? 1 : 0;
            if (!($item[$commentPosition] ?? null)?->is(\T_COMMENT)) {
                continue;
            }
            if ($commentPosition === 1 && str_contains($item[0]->text, "\n")) {
                continue;
            }
            array_unshift($items[$key - 1], $item[$commentPosition]);
            $items[$key] = array_slice($item, $commentPosition + 1);
        }
        return $items;
    }
    /**
     * @param list<PhpToken> $tokens
     * @return list<list<PhpToken>>|null null if not an array literal
     */
    private function resolveArrayItems(array $tokens): ?array
    {
        $tokens = array_values($tokens);
        while (($tokens[0] ?? null)?->is(\T_WHITESPACE)) {
            array_shift($tokens);
        }
        if (($tokens[0] ?? null)?->is(\T_ARRAY)) {
            array_shift($tokens);
        } elseif (!($tokens[0] ?? null)?->is('[')) {
            return null;
        }
        $closingPosition = $this->tokenSplitter->findClosingPosition($tokens, 0);
        if ($this->tokenSplitter->join(array_slice($tokens, $closingPosition + 1)) !== '') {
            return null;
        }
        return $this->splitByComma(array_slice($tokens, 1, $closingPosition - 1));
    }
    /**
     * @param list<PhpToken> $tokens
     * @return list<list<PhpToken>>
     */
    private function splitByComma(array $tokens): array
    {
        $items = $this->tokenSplitter->split($tokens, ',');
        // trailing comma
        if ($this->tokenSplitter->join($items[count($items) - 1]) === '') {
            array_pop($items);
        }
        return $items;
    }
}
