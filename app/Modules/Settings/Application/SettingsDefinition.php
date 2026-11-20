<?php

namespace App\Modules\Settings\Application;

/**
 * Declares every editable setting with its default (read from config) and
 * validation rules. Secrets are intentionally absent: they live in .env.
 */
final class SettingsDefinition
{
    /** @return array<string, array<string, array{default: mixed, rules: array<int, mixed>}>> */
    public static function all(): array
    {
        return [
            'general' => [
                'app_name' => ['default' => config('app.name'), 'rules' => ['required', 'string', 'max:80']],
                'language' => ['default' => config('app.locale'), 'rules' => ['required', 'in:es,it,en']],
                'timezone' => ['default' => config('app.timezone'), 'rules' => ['required', 'timezone']],
                'currency' => ['default' => 'EUR', 'rules' => ['required', 'in:EUR,USD,GBP']],
                'default_country' => ['default' => 'IT', 'rules' => ['required', 'string', 'size:2']],
            ],
            'discovery' => [
                'active_provider' => ['default' => config('discovery.default_provider'), 'rules' => ['required', 'string', 'in:'.implode(',', array_keys(config('discovery.providers')))]],
                'default_max_results' => ['default' => config('discovery.default_max_results'), 'rules' => ['required', 'integer', 'min:1', 'max:'.config('discovery.max_results_limit')]],
                'default_city' => ['default' => 'Roma', 'rules' => ['nullable', 'string', 'max:80']],
                'default_category' => ['default' => 'restaurant', 'rules' => ['nullable', 'string', 'max:60']],
                'default_language' => ['default' => config('google_places.language'), 'rules' => ['required', 'string', 'max:5']],
                'monthly_request_limit' => ['default' => config('google_places.monthly_request_limit'), 'rules' => ['required', 'integer', 'min:0', 'max:1000000']],
                'auto_analyze_new_companies' => ['default' => config('discovery.auto_analyze_new_companies'), 'rules' => ['boolean']],
            ],
            'ai' => [
                'model' => ['default' => config('anthropic.model'), 'rules' => ['required', 'string', 'in:'.implode(',', config('anthropic.available_models'))]],
                'max_tokens' => ['default' => config('anthropic.max_tokens'), 'rules' => ['required', 'integer', 'min:1024', 'max:64000']],
                'effort' => ['default' => config('anthropic.effort'), 'rules' => ['required', 'in:low,medium,high,xhigh,max']],
                'auto_run_after_website_analysis' => ['default' => true, 'rules' => ['boolean']],
                'output_language' => ['default' => 'it', 'rules' => ['required', 'in:it,en,es']],
                // Second AI pass: a marketing specialist reviews and rewrites each new email draft.
                'email_marketing_review' => ['default' => true, 'rules' => ['boolean']],
                // What the sender offers; the email AI may present these services (never prices/results).
                'agency_services' => ['default' => "- Realizzazione e rifacimento di siti web moderni, veloci e ottimizzati per smartphone\n- Sicurezza del sito: HTTPS e certificati, intestazioni di sicurezza, aggiornamenti e manutenzione\n- Presenza online: SEO locale, scheda Google Business Profile, gestione recensioni e social media\n- Agenti e chatbot con intelligenza artificiale per automatizzare i processi: risposte ai clienti 24/7, prenotazioni, richieste di preventivo, domande frequenti", 'rules' => ['nullable', 'string', 'max:3000']],
            ],
            'website_analysis' => [
                'strategy_mobile' => ['default' => true, 'rules' => ['boolean']],
                'strategy_desktop' => ['default' => true, 'rules' => ['boolean']],
                'categories' => ['default' => config('pagespeed.categories'), 'rules' => ['array', 'min:1']],
                'timeout' => ['default' => config('pagespeed.timeout'), 'rules' => ['required', 'integer', 'min:10', 'max:170']],
                'reanalysis_days' => ['default' => 30, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
            ],
            'email' => [
                'sender_name' => ['default' => config('mail.from.name'), 'rules' => ['nullable', 'string', 'max:120']],
                'sender_company' => ['default' => 'Solutiontec', 'rules' => ['nullable', 'string', 'max:120']],
                'reply_to' => ['default' => '', 'rules' => ['nullable', 'email', 'max:255']],
                'signature_html' => ['default' => '', 'rules' => ['nullable', 'string', 'max:5000']],
                'footer_team' => ['default' => 'Il team Solutiontec', 'rules' => ['nullable', 'string', 'max:120']],
                'footer_email' => ['default' => 'info@solutiontec.it', 'rules' => ['nullable', 'email', 'max:255']],
                'footer_phone' => ['default' => '06 456 658 57', 'rules' => ['nullable', 'string', 'max:40', 'regex:/^[\d\s+().\/-]+$/']],
                'footer_website' => ['default' => '', 'rules' => ['nullable', 'string', 'max:120', 'regex:/^(https?:\/\/)?[a-z0-9.-]+\.[a-z]{2,}(\/\S*)?$/i']],
                'brand_color' => ['default' => '#1E3A4C', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                'accent_color' => ['default' => '#8CC63F', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                // Internal copy of every outgoing email (BCC, invisible to the client). Empty = disabled.
                'always_bcc' => ['default' => 'info@solutiontec.it', 'rules' => ['nullable', 'email', 'max:255']],
                'require_review' => ['default' => true, 'rules' => ['boolean']],
                'require_legal_basis' => ['default' => config('compliance.require_legal_basis'), 'rules' => ['boolean']],
                'daily_send_limit' => ['default' => config('outreach.daily_send_limit'), 'rules' => ['required', 'integer', 'min:1', 'max:5000']],
            ],
        ];
    }
}
