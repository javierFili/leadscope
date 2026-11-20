<?php

namespace App\Modules\AIAnalysis\Application\Services;

use App\Modules\AIAnalysis\Application\Definitions\BusinessOpportunitiesDefinition;
use App\Modules\AIAnalysis\Application\Definitions\CommercialOpportunityDefinition;
use App\Modules\AIAnalysis\Application\Definitions\CommercialReportDefinition;
use App\Modules\AIAnalysis\Application\Definitions\EmailGenerationDefinition;
use App\Modules\AIAnalysis\Application\Definitions\ExecutiveSummaryDefinition;
use App\Modules\AIAnalysis\Application\Definitions\WebsiteFindingsDefinition;
use App\Modules\AIAnalysis\Domain\Contracts\AnalysisDefinition;
use App\Modules\AIAnalysis\Domain\Contracts\RefinableDefinition;
use App\Modules\AIAnalysis\Domain\Models\AiPromptVersion;
use InvalidArgumentException;
use LogicException;

/** Definitions in code are the source of truth; each version is persisted (ai_prompt_versions). */
class DefinitionRegistry
{
    private const DEFINITIONS = [
        ExecutiveSummaryDefinition::class,
        WebsiteFindingsDefinition::class,
        BusinessOpportunitiesDefinition::class,
        EmailGenerationDefinition::class,
        CommercialReportDefinition::class,
        CommercialOpportunityDefinition::class,
    ];

    public function get(string $type): AnalysisDefinition
    {
        foreach (self::DEFINITIONS as $class) {
            $definition = app($class);
            if ($definition->type() === $type) {
                return $definition;
            }
        }
        throw new InvalidArgumentException("No AI definition for [$type]");
    }

    /** @return list<AnalysisDefinition> */
    public function all(): array
    {
        return array_map(fn ($c) => app($c), self::DEFINITIONS);
    }

    /** Persists (or returns) the prompt version; refuses silent changes without a version bump. */
    public function register(AnalysisDefinition $d): AiPromptVersion
    {
        // A refinement (second pass) prompt is versioned together with the main one.
        $system = $d instanceof RefinableDefinition
            ? $d->systemPrompt()."\n\n--- refinement pass ---\n".$d->refinementSystemPrompt()
            : $d->systemPrompt();
        $checksum = hash('sha256', $system."\n".$d->userTemplate()."\n".json_encode($d->schema()));
        $existing = AiPromptVersion::query()->where('type', $d->type())->where('version', $d->version())->first();
        if ($existing) {
            if ($existing->checksum !== $checksum) {
                throw new LogicException("Prompt [{$d->type()}] changed without bumping version {$d->version()}.");
            }

            return $existing;
        }

        AiPromptVersion::query()->where('type', $d->type())->update(['is_active' => false]);

        return AiPromptVersion::create([
            'type' => $d->type(), 'version' => $d->version(), 'schema_version' => $d->schemaVersion(),
            'system_prompt' => $system, 'user_template' => $d->userTemplate(), 'schema' => $d->schema(),
            'checksum' => $checksum, 'is_active' => true,
        ]);
    }
}
