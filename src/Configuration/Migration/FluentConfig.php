<?php

declare (strict_types=1);
namespace Symplify\EasyCodingStandard\Configuration\Migration;

use Symplify\EasyCodingStandard\Exception\Configuration\ConfigMigrationException;
use Symplify\EasyCodingStandard\ValueObject\Set\SetList;
/**
 * Collects PHP code of the old config and prints it as ECSConfig::configure() calls
 */
final class FluentConfig
{
    /**
     * @var array<string, string>
     */
    private const SET_TO_ARGUMENT = ['PSR_12' => 'psr12', 'PER_CS' => 'perCs', 'COMMON' => 'common', 'LARAVEL' => 'laravel', 'ARRAY' => 'arrays', 'COMMENTS' => 'comments', 'DOCBLOCK' => 'docblocks', 'SPACES' => 'spaces', 'NAMESPACES' => 'namespaces', 'CONTROL_STRUCTURES' => 'controlStructures', 'CASING' => 'casing', 'CLEANUP' => 'cleanup', 'CLEAN_CODE' => 'cleanCode', 'STANDALONE_LINE' => 'standaloneLine'];
    /**
     * Sets not included in the "common" one, so they can be combined with it
     *
     * @var string[]
     */
    private const STANDALONE_SETS = ['PSR_12', 'PER_CS', 'COMMON', 'LARAVEL', 'CLEAN_CODE', 'STANDALONE_LINE'];
    /**
     * Method name, or a unique key, to the code of its call
     *
     * @var array<string, string>
     */
    private array $calls = [];
    /**
     * Comments above the call of the same key
     *
     * @var array<string, string[]>
     */
    private array $comments = [];
    /**
     * @var string[]
     */
    private array $sets = [];
    /**
     * @var string[]
     */
    private array $removedSets = [];
    /**
     * Rules and comments between them
     *
     * @var string[]
     */
    private array $ruleLines = [];
    /**
     * @var array<string, array<string, string>>
     */
    private array $namedArguments = [];
    /**
     * @param string[] $comments
     */
    public function addCall(string $method, string $arguments, array $comments, string $key = ''): void
    {
        $key = $key === '' ? $method : $key;
        if (isset($this->calls[$key])) {
            throw new ConfigMigrationException(sprintf('The config sets the value for "%s()" more than once. Merge it to one place first', $method));
        }
        $this->calls[$key] = sprintf('->%s(%s)', $method, $arguments);
        $this->addComments($key, $comments);
    }
    /**
     * @param string[] $comments
     */
    public function addNamedArgument(string $method, string $name, string $value, array $comments): void
    {
        $this->namedArguments[$method][$name] = $value;
        $this->calls[$method] = '';
        $this->addComments($method, $comments);
    }
    /**
     * @param string[] $comments
     */
    public function addSet(string $set, array $comments): void
    {
        $this->addComments('sets', $comments);
        // only comments behind the last set
        if ($set === '') {
            return;
        }
        $setName = $this->matchSetName($set);
        if ($setName !== null && !defined(SetList::class . '::' . $setName)) {
            $this->removedSets[] = $set;
            return;
        }
        $this->sets[] = $set;
        $this->calls['sets'] = '';
    }
    /**
     * @param string[] $comments
     */
    public function addRule(string $rule, array $comments): void
    {
        $this->calls['rules'] = '';
        $this->ruleLines = array_merge($this->ruleLines, $comments);
        // the same rule twice is an error in withRules()
        $ruleLine = $rule . ',';
        if ($rule !== '' && !in_array($ruleLine, $this->ruleLines, \true)) {
            $this->ruleLines[] = $ruleLine;
        }
    }
    /**
     * @return string[]
     */
    public function getRemovedSets(): array
    {
        return array_values(array_unique($this->removedSets));
    }
    /**
     * @param string[] $trailingComments
     */
    public function print(array $trailingComments): string
    {
        $lines = ['return ECSConfig::configure()'];
        foreach ($this->calls as $key => $call) {
            foreach ($this->comments[$key] ?? [] as $comment) {
                $lines[] = '    ' . $comment;
            }
            $lines[] = '    ' . match (\true) {
                $key === 'sets' => $this->printSets(),
                $key === 'rules' => '->withRules(' . $this->printList($this->ruleLines) . ')',
                isset($this->namedArguments[$key]) => sprintf('->%s(%s)', $key, $this->printNamedArguments($this->namedArguments[$key])),
                default => $call,
            };
        }
        if ($trailingComments === []) {
            return implode("\n", $lines) . ';';
        }
        foreach ($trailingComments as $trailingComment) {
            $lines[] = '    ' . $trailingComment;
        }
        return implode("\n", $lines) . "\n;";
    }
    private function printSets(): string
    {
        $arguments = [];
        $setNames = [];
        foreach ($this->sets as $set) {
            $setName = $this->matchSetName($set);
            if ($setName === null || !isset(self::SET_TO_ARGUMENT[$setName])) {
                return $this->printWithSets();
            }
            $setNames[] = $setName;
            $arguments[self::SET_TO_ARGUMENT[$setName]] = 'true';
        }
        // withPreparedSets() refuses "common" next to the sets it includes
        if (in_array('COMMON', $setNames, \true) && array_diff($setNames, self::STANDALONE_SETS) !== []) {
            return $this->printWithSets();
        }
        return '->withPreparedSets(' . $this->printNamedArguments($arguments) . ')';
    }
    private function printWithSets(): string
    {
        $setLines = array_map(static fn(string $set): string => $set . ',', $this->sets);
        return '->withSets(' . $this->printList($setLines) . ')';
    }
    private function matchSetName(string $set): ?string
    {
        $matches = [];
        $pattern = '#^(?:\\\\?Symplify\\\\EasyCodingStandard\\\\ValueObject\\\\Set\\\\)?SetList::(\w+)$#';
        return preg_match($pattern, $set, $matches) === 1 ? $matches[1] : null;
    }
    /**
     * @param string[] $lines
     */
    private function printList(array $lines): string
    {
        return "[\n        " . implode("\n        ", $lines) . "\n    ]";
    }
    /**
     * @param array<string, string> $arguments
     */
    private function printNamedArguments(array $arguments): string
    {
        $printedArguments = [];
        foreach ($arguments as $name => $value) {
            $printedArguments[] = $name . ': ' . $value;
        }
        return implode(', ', $printedArguments);
    }
    /**
     * @param string[] $comments
     */
    private function addComments(string $key, array $comments): void
    {
        $this->comments[$key] = array_merge($this->comments[$key] ?? [], $comments);
    }
}
