<?php

namespace App\Modules\Crm\Domain\Enums;

enum ActivityType: string
{
    case Call = 'call';
    case Email = 'email';
    case Linkedin = 'linkedin';
    case Whatsapp = 'whatsapp';
    case Meeting = 'meeting';
    case Note = 'note';
    case Task = 'task';
    case Proposal = 'proposal';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
