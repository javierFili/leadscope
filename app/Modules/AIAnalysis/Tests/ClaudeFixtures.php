<?php

namespace App\Modules\AIAnalysis\Tests;

trait ClaudeFixtures
{
    public static function claudeMessage(array $json, string $stop = 'end_turn'): array
    {
        return [
            'id' => 'msg_'.substr(md5(json_encode($json)), 0, 10), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($json, JSON_UNESCAPED_UNICODE)]],
            'stop_reason' => $stop, 'usage' => ['input_tokens' => 2100, 'output_tokens' => 640],
        ];
    }

    public static function aiFindings(): array
    {
        return ['findings' => [
            ['title' => 'Caricamento lento su mobile', 'category' => 'performance', 'severity' => 'high', 'description' => 'La pagina principale impiega troppo tempo.', 'evidence' => 'LCP 4,8 s', 'recommendation' => 'Ottimizzare le immagini.', 'confidence' => 0.9, 'source_metric' => 'mobile.lab.lcp'],
            ['title' => 'Invented problem', 'category' => 'security', 'severity' => 'critical', 'description' => 'Malware detected', 'evidence' => 'none', 'recommendation' => 'x', 'confidence' => 0.4, 'source_metric' => 'mobile.lab.malware'],
        ], 'notes' => ['Dati di campo non disponibili.']];
    }

    public static function aiOpportunities(): array
    {
        return ['opportunities' => [
            ['type' => 'performance_optimization', 'title' => 'Ottimizzazione prestazioni', 'rationale' => 'LCP elevato', 'supporting_evidence' => ['mobile.lab.lcp', 'mobile.scores.performance'], 'expected_benefit' => 'Pagine più rapide', 'priority' => 'high', 'confidence' => 0.85],
            ['type' => 'seo', 'title' => 'SEO locale', 'rationale' => 'Meta description assente', 'supporting_evidence' => ['finding.seo_meta_description'], 'expected_benefit' => 'Migliori snippet', 'priority' => 'medium', 'confidence' => 0.7],
            ['type' => 'booking_integration', 'title' => 'Prenotazioni', 'rationale' => 'Supposizione', 'supporting_evidence' => ['unknown.ref'], 'expected_benefit' => 'x', 'priority' => 'low', 'confidence' => 0.5],
        ], 'not_recommended' => [['type' => 'security', 'reason' => 'HTTPS già attivo']]];
    }

    public static function aiSummary(): array
    {
        return [
            'summary' => 'Il sito è lento su mobile.', 'main_problems' => [['title' => 'Lentezza', 'detail' => 'LCP 4,8 s', 'evidence_ref' => 'mobile.lab.lcp']],
            'strengths' => [['title' => 'HTTPS', 'detail' => 'Sito sicuro', 'evidence_ref' => 'signals.https']], 'opportunities' => [],
            'recommendations' => [['title' => 'Ottimizzare immagini', 'detail' => '...', 'priority' => 'high']], 'confidence' => 0.8,
            'unavailable_information' => ['Dati reali degli utenti'],
        ];
    }

    public static function aiEmail(string $extra = ''): array
    {
        return [
            'subject' => 'Alcune osservazioni sul sito di Trattoria', 'greeting' => 'Gentile Team,', 'introduction' => 'abbiamo analizzato il vostro sito.'.$extra,
            'main_message' => 'Su smartphone la pagina principale impiega circa 4,8 secondi.', 'findings' => [['text' => 'LCP 4,8 s', 'evidence_ref' => 'mobile.lab.lcp']],
            'value_proposition' => 'Possiamo aiutarvi.', 'call_to_action' => 'Vi andrebbe una breve chiamata?', 'closing' => 'Cordiali saluti,', 'signature' => '[Nome]', 'warnings' => [],
        ];
    }
}
