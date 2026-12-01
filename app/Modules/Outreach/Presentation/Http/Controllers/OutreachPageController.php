<?php

namespace App\Modules\Outreach\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AIAnalysis\Application\Definitions\EmailGenerationDefinition;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Application\AiEmailAssistant;
use App\Modules\Outreach\Application\DraftService;
use App\Modules\Outreach\Application\EmailBranding;
use App\Modules\Outreach\Application\VariableRenderer;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OutreachPageController extends Controller
{
    public const BOXES = ['drafts' => 'Email Drafts', 'review' => 'Pending Review', 'approved' => 'Approved', 'history' => 'Communication History'];

    public function index(string $box = 'drafts'): Response
    {
        $this->authorize('viewAny', EmailDraft::class);
        abort_unless(array_key_exists($box, self::BOXES), 404);

        return Inertia::render('Outreach/Index', ['box' => $box, 'boxes' => self::BOXES]);
    }

    /** Opens (or creates) the draft of a company and redirects to the composer. */
    public function compose(Request $request, Company $company, DraftService $drafts, AiEmailAssistant $assistant): RedirectResponse
    {
        $this->authorize('create', EmailDraft::class);
        $template = $request->filled('template') ? EmailTemplate::where('uuid', $request->query('template'))->where('active', true)->firstOrFail() : null;
        $draft = $drafts->openForCompany($company, $template);
        $assistant->autoGenerateIfNew($draft, templateChosen: $template !== null);

        return redirect()->route('emails.composer', $draft);
    }

    public function composer(EmailDraft $draft, VariableRenderer $variables): Response
    {
        $this->authorize('view', $draft);
        $company = $draft->company;

        return Inertia::render('Outreach/Composer', [
            'draftUuid' => $draft->uuid,
            'company' => $company->only(['uuid', 'name', 'website', 'city', 'area', 'website_score', 'opportunity_score']),
            'variables' => collect(VariableRenderer::VARIABLES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'value' => $variables->values($company)[$key]])->values(),
            'templates' => EmailTemplate::where('active', true)->orderBy('name')->get(['uuid', 'name', 'language', 'category']),
            'assistant' => ['actions' => array_keys(EmailGenerationDefinition::ACTIONS), 'approaches' => EmailGenerationDefinition::APPROACHES],
            'sender' => [
                'name' => settings('email.sender_name') ?: config('mail.from.name'),
                'email' => config('mail.from.address'),
                'company' => settings('email.sender_company'),
                'signature_html' => settings('email.signature_html'),
            ],
            'branding' => collect(app(EmailBranding::class)->get())->except('logo_path')->all(),
            'senderMissing' => app(EmailBranding::class)->missingSenderDetails(),
            'mailer' => config('mail.default'),
            'requireReview' => (bool) settings('email.require_review', true),
            'requireLegalBasis' => (bool) settings('email.require_legal_basis', config('compliance.require_legal_basis')),
        ]);
    }

    public function templates(): Response
    {
        Gate::authorize('templates.view');

        return Inertia::render('Outreach/Templates', [
            'languages' => config('outreach.languages'),
            'variables' => VariableRenderer::VARIABLES,
        ]);
    }
}
