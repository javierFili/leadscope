<?php

namespace App\Modules\Leads\Domain\Enums;

enum MatchClassification: string
{
    case ConfirmedMatch = 'confirmed_match';
    case PossibleMatch = 'possible_match';
    case DifferentCompany = 'different_company';
}
