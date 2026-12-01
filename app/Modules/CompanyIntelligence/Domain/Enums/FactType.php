<?php

namespace App\Modules\CompanyIntelligence\Domain\Enums;

enum FactType: string
{
    case Fact = 'fact';           // verifiable source (website, assessment, registry, provider, person)
    case Inference = 'inference'; // derived from weaker signals or proposed by AI
    case Unknown = 'unknown';     // explicitly searched and not found: nobody may invent it
}
