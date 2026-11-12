<?php

namespace App\Modules\Integrations\Tests\Unit;

use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeSchemaValidator;
use PHPUnit\Framework\TestCase;

class ClaudeSchemaValidatorTest extends TestCase
{
    private array $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['title', 'severity', 'confidence', 'tags'],
        'properties' => [
            'title' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 20],
            'severity' => ['type' => 'string', 'enum' => ['low', 'high']],
            'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
            'source' => ['type' => ['string', 'null']],
            'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string']],
        ],
    ];

    public function test_valid_document_passes(): void
    {
        $this->assertSame([], (new ClaudeSchemaValidator)->validate(['title' => 'Slow page', 'severity' => 'high', 'confidence' => 0.9, 'source' => null, 'tags' => ['perf']], $this->schema));
    }

    public function test_reports_every_violation(): void
    {
        $errors = (new ClaudeSchemaValidator)->validate(['title' => 'x', 'severity' => 'medium', 'confidence' => 1.4, 'tags' => ['a', 'b', 'c'], 'extra' => 1], $this->schema);
        $joined = implode("\n", $errors);
        $this->assertStringContainsString('$.title is shorter', $joined);
        $this->assertStringContainsString('$.severity must be one of', $joined);
        $this->assertStringContainsString('$.confidence must be <= 1', $joined);
        $this->assertStringContainsString('$.tags must contain at most 2', $joined);
        $this->assertStringContainsString('$.extra is not allowed', $joined);
    }

    public function test_missing_required_and_wrong_types(): void
    {
        $errors = (new ClaudeSchemaValidator)->validate(['title' => 123, 'tags' => 'nope'], $this->schema);
        $this->assertContains('$.severity is required', $errors);
        $this->assertContains('$.title must be of type string', $errors);
        $this->assertContains('$.tags must be of type array', $errors);
    }

    public function test_api_schema_strips_unsupported_constraints_recursively(): void
    {
        $api = (new ClaudeSchemaValidator)->forApi($this->schema);
        $this->assertArrayNotHasKey('minLength', $api['properties']['title']);
        $this->assertArrayNotHasKey('maximum', $api['properties']['confidence']);
        $this->assertArrayNotHasKey('maxItems', $api['properties']['tags']);
        $this->assertFalse($api['additionalProperties']);
        $this->assertSame(['low', 'high'], $api['properties']['severity']['enum']);
    }

    public function test_stripped_limits_are_kept_as_hints_in_the_description(): void
    {
        // Real case (Madrid run): without hints Claude returned 8 problems for a "max 6" list and the analysis failed.
        $api = (new ClaudeSchemaValidator)->forApi($this->schema);
        $this->assertStringContainsString('At most', $api['properties']['tags']['description']);
        $this->assertStringContainsString('Maximum value: 1', $api['properties']['confidence']['description']);
        $this->assertStringContainsString('At least', $api['properties']['title']['description']);
    }
}
