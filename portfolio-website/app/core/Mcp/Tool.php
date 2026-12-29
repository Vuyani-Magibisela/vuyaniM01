<?php
namespace App\Core\Mcp;

/** A problem Claude can act on; its message is returned as the tool result. */
final class ToolError extends \RuntimeException {}

/** One tool: its description for Claude, its arguments, its handler and its behaviour hints. */
final class Tool {
    public const LIMIT = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25, 'description' => 'Most results to return.'];
    public const RECORD = ['type' => 'integer', 'minimum' => 1];
    /** A date, or an empty string where clearing it is allowed. */
    public const DATE = ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'YYYY-MM-DD.'];
    public const READ = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];

    /** @param array<string,array> $properties JSON Schema for each argument */
    public function __construct(public readonly string $name, private string $title, private string $description,
        private array $properties, private array $required, public readonly \Closure $handler, private array $hints = self::READ) {}

    public function describe(): array {
        $schema = ['type' => 'object', 'properties' => (object) $this->properties, 'additionalProperties' => false];
        if ($this->required) $schema['required'] = $this->required;
        return ['name' => $this->name, 'title' => $this->title, 'description' => $this->description, 'inputSchema' => $schema,
            'annotations' => ['title' => $this->title] + $this->hints + ['openWorldHint' => false]];
    }

    /** Checks arguments against the advertised schema and fills in defaults. */
    public function validate(array $arguments): array {
        if ($unknown = array_diff(array_keys($arguments), array_keys($this->properties))) throw new ToolError('Unknown argument: ' . implode(', ', $unknown) . '.');
        $out = [];
        foreach ($this->properties as $name => $rule) {
            if (!array_key_exists($name, $arguments)) {
                if (in_array($name, $this->required, true)) throw new ToolError("$name is required.");
                $out[$name] = $rule['default'] ?? null;
                continue;
            }
            $value = $arguments[$name];
            $valid = match ($rule['type']) {
                'string' => is_string($value) && mb_strlen($value) <= ($rule['maxLength'] ?? 200)
                    && (!isset($rule['enum']) || in_array($value, $rule['enum'], true))
                    && (!isset($rule['pattern']) || preg_match('/' . $rule['pattern'] . '/D', $value) === 1),
                'integer' => is_int($value) && $value >= ($rule['minimum'] ?? PHP_INT_MIN) && $value <= ($rule['maximum'] ?? PHP_INT_MAX),
                'boolean' => is_bool($value),
            };
            if (!$valid) {
                $hint = isset($rule['enum']) ? 'one of: ' . implode(', ', $rule['enum']) : 'a valid ' . $rule['type']
                    . (isset($rule['maximum']) ? " from {$rule['minimum']} to {$rule['maximum']}" : '');
                throw new ToolError("$name must be $hint.");
            }
            $out[$name] = $value;
        }
        return $out;
    }
}
