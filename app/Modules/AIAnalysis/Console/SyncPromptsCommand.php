<?php

namespace App\Modules\AIAnalysis\Console;

use App\Modules\AIAnalysis\Application\Services\DefinitionRegistry;
use Illuminate\Console\Command;

class SyncPromptsCommand extends Command
{
    protected $signature = 'ai:sync-prompts';

    protected $description = 'Register the current prompt/schema versions of every AI analysis type';

    public function handle(DefinitionRegistry $registry): int
    {
        foreach ($registry->all() as $definition) {
            $version = $registry->register($definition);
            $this->line("{$definition->type()} → v{$version->version} (schema {$version->schema_version})");
        }

        return self::SUCCESS;
    }
}
