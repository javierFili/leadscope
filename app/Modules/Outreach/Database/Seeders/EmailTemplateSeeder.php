<?php

namespace App\Modules\Outreach\Database\Seeders;

use App\Modules\Outreach\Application\TemplateService;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use Illuminate\Database\Seeder;

/**
 * Initial templates (configuration content, editable from the UI): Spanish (default since
 * LeadScope 2.0) and the original Italian ones. Idempotent and additive: a template is
 * created only when no template with its name exists, so nothing is deleted or overwritten.
 */
class EmailTemplateSeeder extends Seeder
{
    public function run(TemplateService $templates): void
    {
        $items = [
            [
                'name' => 'Primer contacto — revisión del sitio', 'language' => 'es', 'category' => 'first_contact',
                'subject' => '{{company_name}}: algunas observaciones sobre su sitio web',
                'body_html' => '<p>Estimado equipo de {{company_name}}:</p>'
                    .'<p>Mi nombre es {{sender_name}} y trabajo en {{sender_company}}. Revisamos el sitio {{company_website}} con herramientas públicas de Google (PageSpeed Insights) y anotamos algunos puntos que podrían mejorar su presencia en internet, sobre todo para quienes lo visitan desde el celular.</p>'
                    .'<p>Si el tema le interesa, con gusto le enviamos un breve informe con los resultados y algunas propuestas concretas, sin ningún compromiso.</p>'
                    .'<p>{{signature}}</p>',
            ],
            [
                'name' => 'Envío del informe de análisis', 'language' => 'es', 'category' => 'report_delivery',
                'subject' => 'Análisis del sitio web de {{company_name}}',
                'body_html' => '<p>Estimado equipo de {{company_name}}:</p>'
                    .'<p>Como le comentamos, le enviamos adjunto el informe con los resultados del análisis de su sitio web, con las principales observaciones técnicas y algunas recomendaciones prioritarias.</p>'
                    .'<p>Quedamos a su disposición para explicárselo en una breve llamada cuando le resulte más cómodo.</p>'
                    .'<p>{{signature}}</p>',
            ],
            [
                'name' => 'Seguimiento cordial', 'language' => 'es', 'category' => 'follow_up',
                'subject' => 'Re: observaciones sobre el sitio de {{company_name}}',
                'body_html' => '<p>Estimado equipo de {{company_name}}:</p>'
                    .'<p>Le escribo brevemente para saber si tuvo oportunidad de leer nuestro mensaje anterior sobre su sitio web.</p>'
                    .'<p>Si prefiere no recibir más comunicaciones, basta con indicárnoslo o usar el enlace al final de este correo.</p>'
                    .'<p>{{signature}}</p>',
            ],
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
