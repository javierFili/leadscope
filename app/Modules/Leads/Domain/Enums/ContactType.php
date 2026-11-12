<?php

namespace App\Modules\Leads\Domain\Enums;

enum ContactType: string
{
    case Email = 'email';
    case Phone = 'phone';
    case Website = 'website';
    case ContactForm = 'contact_form';
}
