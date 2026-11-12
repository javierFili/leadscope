<?php

/*
|--------------------------------------------------------------------------
| Assessment engine (shared by SecurityAssessment and TechnicalAssessment)
|--------------------------------------------------------------------------
| Passive checks only. See docs/security-methodology.md.
*/

return [
    // Politeness towards analyzed sites (they are NOT our clients).
    'http' => [
        'timeout' => (int) env('ASSESSMENT_HTTP_TIMEOUT', 10),          // seconds per request
        'per_domain_per_minute' => (int) env('ASSESSMENT_DOMAIN_RATE_LIMIT', 20),
        'request_budget' => (int) env('ASSESSMENT_REQUEST_BUDGET', 15),  // max HTTP requests per assessment
    ],

    // Evidence / observation size limits (bytes of JSON per finding / per analyzer run).
    'limits' => [
        'evidence_bytes' => 4000,
        'observation_bytes' => 16000,
    ],

    /*
    | Deterministic scoring. Each category starts at 100 and loses
    | penalty(severity) × confidence for every DETECTED finding (floor 0).
    | Categories whose analyzers could not run are excluded and reduce coverage.
    | Category weights live in score profiles (config/scoring.php → profiles).
    | Bump `scoring_version` whenever penalties change.
    */
    'scoring_version' => '1.0',
    'severity_penalties' => ['critical' => 70, 'high' => 40, 'medium' => 20, 'low' => 8, 'info' => 0],
];
