<?php

namespace App\Modules\Outreach\Database\Seeders;

use App\Modules\Outreach\Application\TemplateService;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use Illuminate\Database\Seeder;

/** Initial Italian templates (configuration content, editable from the UI). */
class EmailTemplateSeeder extends Seeder
{
    public function run(TemplateService $templates): void
    {
        $items = [
            [
                'name' => 'Primo contatto — analisi del sito', 'language' => 'it', 'category' => 'first_contact',
                'subject' => '{{company_name}}: alcune osservazioni sul vostro sito web',
                'body_html' => '<p>Gentile Team di {{company_name}},</p>'
                    .'<p>mi chiamo {{sender_name}} e lavoro per {{sender_company}}. Abbiamo analizzato il sito {{company_website}} con strumenti pubblici di Google (PageSpeed Insights) e abbiamo individuato alcuni aspetti che potrebbero rendere più efficace la vostra presenza online, soprattutto per chi vi cerca da smartphone.</p>'
                    .'<p>Se l\'argomento è di vostro interesse, saremo lieti di inviarvi una breve analisi con i risultati e alcune proposte concrete, senza alcun impegno.</p>'
                    .'<p>{{signature}}</p>',
            ],
            [
                'name' => 'Invio report di analisi', 'language' => 'it', 'category' => 'report_delivery',
                'subject' => 'Analisi del sito web di {{company_name}}',
                'body_html' => '<p>Gentile Team di {{company_name}},</p>'
                    .'<p>come anticipato, vi inviamo in allegato il report con i risultati dell\'analisi del vostro sito web, con le principali evidenze tecniche e alcune raccomandazioni prioritarie.</p>'
                    .'<p>Restiamo a disposizione per illustrarvelo in una breve chiamata nei tempi a voi più comodi.</p>'
                    .'<p>{{signature}}</p>',
            ],
            [
                'name' => 'Follow-up cortese', 'language' => 'it', 'category' => 'follow_up',
                'subject' => 'Re: osservazioni sul sito di {{company_name}}',
                'body_html' => '<p>Gentile Team di {{company_name}},</p>'
                    .'<p>vi scrivo brevemente per sapere se avete avuto modo di leggere il nostro messaggio precedente sul vostro sito web.</p>'
                    .'<p>Se preferite non ricevere ulteriori comunicazioni, è sufficiente indicarcelo o utilizzare il link in fondo a questa email.</p>'
                    .'<p>{{signature}}</p>',
            ],
        ];

        foreach ($items as $item) {
            if (! EmailTemplate::where('name', $item['name'])->exists()) {
                $templates->create($item);
            }
        }
    }
}
