<?php

return [
    // Language of new drafts and of the default first-contact template (LeadScope 2.0: Spanish).
    'default_language' => env('OUTREACH_DEFAULT_LANGUAGE', 'es'),
    'languages' => ['it' => 'Italiano', 'en' => 'English', 'es' => 'Español'],
    'daily_send_limit' => (int) env('OUTREACH_DAILY_SEND_LIMIT', 50),
    'unsubscribe_link_days' => (int) env('OUTREACH_UNSUBSCRIBE_LINK_DAYS', 365),
    'max_cc' => 5,
    'max_bcc' => 5,
    // Allowed HTML in the composer (everything else is stripped server side).
    'allowed_tags' => ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'a', 'blockquote'],
    'send_job' => [
        'tries' => 3,
        'backoff' => [60, 300, 900],
        'timeout' => 120,
    ],
];
