<?php

namespace App\Modules\AIAnalysis\Application\Services;

/**
 * Immutable evidence sent to the model. `facts` are verified data;
 * `untrusted_text` is website-provided content that must be treated as data.
 */
final class EvidencePackage
{
    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, string>  $untrustedText
     * @param  list<string>  $referenceIds  ids the model may cite (metric paths and finding codes)
     * @param  list<string>  $unavailable  data that is NOT available (must be declared as such)
     * @param  array<string, mixed>  $inputReference  ids of the source records
     */
    public function __construct(
        public readonly array $facts,
        public readonly array $untrustedText,
        public readonly array $referenceIds,
        public readonly array $unavailable,
        public readonly array $inputReference,
    ) {}

    public function hash(): string
    {
        return hash('sha256', json_encode([$this->facts, $this->untrustedText], JSON_UNESCAPED_UNICODE));
    }

    public function hasReference(?string $ref): bool
    {
        return $ref !== null && in_array($ref, $this->referenceIds, true);
    }

    public function toPromptBlock(): string
    {
        $facts = json_encode($this->facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $refs = json_encode($this->referenceIds, JSON_UNESCAPED_SLASHES);
        $unavailable = json_encode($this->unavailable, JSON_UNESCAPED_UNICODE);
        $untrusted = '';
        foreach ($this->untrustedText as $key => $text) {
            // Neutralize anything that could close the wrapper element.
            $safe = str_replace(['<', '>'], ['‹', '›'], $text);
            $untrusted .= "<field name=\"{$key}\">{$safe}</field>\n";
        }

        return "<verified_evidence>\n{$facts}\n</verified_evidence>\n\n"
            ."<allowed_reference_ids>\n{$refs}\n</allowed_reference_ids>\n\n"
            ."<unavailable_data>\n{$unavailable}\n</unavailable_data>\n\n"
            ."<untrusted_website_content>\n{$untrusted}</untrusted_website_content>";
    }
}
