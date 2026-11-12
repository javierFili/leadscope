<?php

namespace App\Modules\Integrations\Infrastructure\Anthropic;

/**
 * Minimal JSON-Schema validator for the subset used by the platform
 * (type, properties, required, additionalProperties, enum, items, anyOf,
 * minimum/maximum, minLength/maxLength, minItems/maxItems).
 *
 * Also produces the API-compatible version of a schema: Anthropic structured
 * outputs do not support numeric/string/array-length constraints, so those are
 * stripped for the request and enforced here after the response.
 */
class ClaudeSchemaValidator
{
    private const UNSUPPORTED_BY_API = ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minLength', 'maxLength', 'minItems', 'maxItems', 'pattern', 'uniqueItems'];

    /** @param array<string, mixed> $schema */
    public function forApi(array $schema): array
    {
        // Stripped constraints are moved into the description so the model still knows them
        // (otherwise it cannot respect limits that are then enforced locally).
        $hints = $this->constraintHints($schema);
        foreach (self::UNSUPPORTED_BY_API as $keyword) {
            unset($schema[$keyword]);
        }
        if ($hints !== []) {
            $schema['description'] = trim(($schema['description'] ?? '')."\n".implode('; ', $hints).'.');
        }
        foreach (['properties', '$defs', 'definitions'] as $mapKey) {
            if (isset($schema[$mapKey]) && is_array($schema[$mapKey])) {
                $schema[$mapKey] = array_map(fn ($s) => is_array($s) ? $this->forApi($s) : $s, $schema[$mapKey]);
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = $this->forApi($schema['items']);
        }
        foreach (['anyOf', 'allOf', 'oneOf'] as $listKey) {
            if (isset($schema[$listKey])) {
                $schema[$listKey] = array_map(fn ($s) => $this->forApi($s), $schema[$listKey]);
            }
        }
        if (($schema['type'] ?? null) === 'object' || isset($schema['properties'])) {
            $schema['additionalProperties'] = false;
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function constraintHints(array $schema): array
    {
        $labels = [
            'minimum' => 'Minimum value: %s', 'maximum' => 'Maximum value: %s',
            'exclusiveMinimum' => 'Must be greater than %s', 'exclusiveMaximum' => 'Must be less than %s',
            'multipleOf' => 'Must be a multiple of %s',
            'minLength' => 'At least %s characters', 'maxLength' => 'At most %s characters (hard limit)',
            'minItems' => 'At least %s items', 'maxItems' => 'At most %s items (hard limit)',
            'pattern' => 'Must match the pattern %s', 'uniqueItems' => 'Items must be unique',
        ];
        $hints = [];
        foreach ($labels as $keyword => $label) {
            if (isset($schema[$keyword]) && ($keyword !== 'uniqueItems' || $schema[$keyword] === true)) {
                $hints[] = sprintf($label, is_scalar($schema[$keyword]) ? (string) $schema[$keyword] : json_encode($schema[$keyword]));
            }
        }

        return $hints;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string> human readable errors (empty = valid)
     */
    public function validate(mixed $data, array $schema, string $path = '$'): array
    {
        $errors = [];

        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                if ($this->validate($data, $option, $path) === []) {
                    return [];
                }
            }

            return ["$path does not match any allowed schema"];
        }

        if (isset($schema['type']) && ! $this->matchesType($data, $schema['type'])) {
            return ["$path must be of type ".implode('|', (array) $schema['type'])];
        }

        if (isset($schema['enum']) && ! in_array($data, $schema['enum'], true)) {
            $errors[] = "$path must be one of: ".implode(', ', array_map('json_encode', $schema['enum']));
        }

        if (is_string($data)) {
            if (isset($schema['minLength']) && mb_strlen($data) < $schema['minLength']) {
                $errors[] = "$path is shorter than {$schema['minLength']} characters";
            }
            if (isset($schema['maxLength']) && mb_strlen($data) > $schema['maxLength']) {
                $errors[] = "$path is longer than {$schema['maxLength']} characters";
            }
        }

        if (is_int($data) || is_float($data)) {
            if (isset($schema['minimum']) && $data < $schema['minimum']) {
                $errors[] = "$path must be >= {$schema['minimum']}";
            }
            if (isset($schema['maximum']) && $data > $schema['maximum']) {
                $errors[] = "$path must be <= {$schema['maximum']}";
            }
        }

        if (is_array($data) && array_is_list($data) && $this->expects($schema, 'array')) {
            if (isset($schema['minItems']) && count($data) < $schema['minItems']) {
                $errors[] = "$path must contain at least {$schema['minItems']} items";
            }
            if (isset($schema['maxItems']) && count($data) > $schema['maxItems']) {
                $errors[] = "$path must contain at most {$schema['maxItems']} items";
            }
            if (isset($schema['items'])) {
                foreach ($data as $i => $item) {
                    $errors = array_merge($errors, $this->validate($item, $schema['items'], "{$path}[{$i}]"));
                }
            }
        }

        if (is_array($data) && $this->expects($schema, 'object')) {
            foreach ($schema['required'] ?? [] as $required) {
                if (! array_key_exists($required, $data)) {
                    $errors[] = "$path.$required is required";
                }
            }
            $properties = $schema['properties'] ?? [];
            foreach ($data as $key => $value) {
                if (isset($properties[$key])) {
                    $errors = array_merge($errors, $this->validate($value, $properties[$key], "$path.$key"));
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "$path.$key is not allowed";
                }
            }
        }

        return $errors;
    }

    private function expects(array $schema, string $type): bool
    {
        return in_array($type, (array) ($schema['type'] ?? []), true);
    }

    private function matchesType(mixed $data, string|array $types): bool
    {
        foreach ((array) $types as $type) {
            $ok = match ($type) {
                'object' => is_array($data) && ($data === [] || ! array_is_list($data)),
                'array' => is_array($data) && array_is_list($data),
                'string' => is_string($data),
                'integer' => is_int($data),
                'number' => is_int($data) || is_float($data),
                'boolean' => is_bool($data),
                'null' => $data === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
