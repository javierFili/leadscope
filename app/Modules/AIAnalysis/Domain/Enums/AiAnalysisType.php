<?php

namespace App\Modules\AIAnalysis\Domain\Enums;

enum AiAnalysisType: string
{
    case ExecutiveSummary = 'executive_summary';
    case WebsiteFindings = 'website_findings';
    case BusinessOpportunities = 'business_opportunities';
    case EmailGeneration = 'email_generation';
    case CommercialReport = 'commercial_report';
    case CommercialOpportunity = 'commercial_opportunity';

    public function label(): string
    {
        return match ($this) {
            self::ExecutiveSummary => 'Executive Summary',
            self::WebsiteFindings => 'Website Findings',
            self::BusinessOpportunities => 'Business Opportunities',
            self::EmailGeneration => 'Email Generation',
            self::CommercialReport => 'Commercial Report',
            self::CommercialOpportunity => 'Commercial Opportunity Summary',
        };
    }
}
