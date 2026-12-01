<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use DOMDocument;
use DOMXPath;

/**
 * People the company itself publishes on its website (team/about pages): a name next to a job title.
 * Conservative on purpose: a name is kept only when a recognizable job title is adjacent. Nothing is guessed
 * (no email patterns, no profiles): what is not published is not stored.
 */
class PublishedPeopleExtractor
{
    private const TITLE_WORDS = ['gerente', 'director', 'directora', 'jefe', 'jefa', 'presidente', 'presidenta', 'fundador', 'fundadora', 'socio', 'socia',
        'manager', 'head', 'coordinador', 'coordinadora', 'responsable', 'ceo', 'cto', 'cfo', 'coo', 'propietario', 'propietaria', 'owner', 'founder',
        'diretor', 'diretora', 'gerente', 'direttore', 'titolare', 'administrador', 'administradora', 'subgerente', 'vicepresidente'];

    private const MAX_PEOPLE = 20;

    /** @return list<array{full_name: string, job_title: string}> */
    public function extract(FetchedPage $page): array
    {
        if (! str_contains(strtolower($page->headers['content-type'] ?? 'text/html'), 'html') || trim($page->body) === '') {
            return [];
        }
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$page->body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $people = $this->jsonLd($xpath);
        foreach ($xpath->query('//script|//style|//noscript|//template|//nav|//footer') as $node) {
            $node->parentNode?->removeChild($node);
        }
        $texts = [];
        foreach ($xpath->query('//body//text()') as $t) {
            $v = trim(preg_replace('/\s+/u', ' ', html_entity_decode($t->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if ($v !== '' && mb_strlen($v) <= 120) {
                $texts[] = $v;
            }
        }
        foreach ($texts as $i => $text) {
            // "Ana Rojas – Gerente General" in one text node
            $parts = preg_split('/\s*[–—|:,]\s*|\s+-\s+/u', $text, 2);
            if (count($parts) === 2 && $this->isName($parts[0]) && $this->isTitle($parts[1])) {
                $people[] = ['full_name' => $parts[0], 'job_title' => $parts[1]];

                continue;
            }
            if ($this->isName($text)) {
                foreach ([$i + 1, $i - 1] as $j) {
                    if (isset($texts[$j]) && $this->isTitle($texts[$j]) && ! $this->isName($texts[$j])) {
                        $people[] = ['full_name' => $text, 'job_title' => $texts[$j]];
                        break;
                    }
                }
            }
        }

        return array_slice(array_values(collect($people)->unique(fn ($p) => mb_strtolower($p['full_name']))->all()), 0, self::MAX_PEOPLE);
    }

    /** @return list<array{full_name: string, job_title: string}> */
    private function jsonLd(DOMXPath $xpath): array
    {
        $found = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $node) {
            $data = json_decode($node->nodeValue, true);
            $walk = function ($v) use (&$walk, &$found) {
                if (! is_array($v)) {
                    return;
                }
                if (($v['@type'] ?? null) === 'Person' && is_string($v['name'] ?? null) && is_string($v['jobTitle'] ?? null) && $this->isName($v['name'])) {
                    $found[] = ['full_name' => trim($v['name']), 'job_title' => trim($v['jobTitle'])];
                }
                array_walk($v, fn ($x) => $walk($x));
            };
            $walk($data);
        }

        return $found;
    }

    public function isName(string $text): bool
    {
        $text = trim($text);
        if (mb_strlen($text) < 5 || mb_strlen($text) > 60 || $this->isTitle($text)) {
            return false;
        }
        $word = "[A-ZÁÉÍÓÚÑÜÇ][a-záéíóúñüçãõâêô'’\\-]+";

        return (bool) preg_match("/^(?:{$word})(?:\\s+(?:de|del|la|las|los|y|da|das|do|dos|di|{$word}|[A-Z]\\.)){1,4}$/u", $text);
    }

    public function isTitle(string $text): bool
    {
        $lower = mb_strtolower($text);
        if (mb_strlen($text) > 80) {
            return false;
        }
        foreach (self::TITLE_WORDS as $w) {
            if (preg_match('/(^|\W)'.preg_quote($w, '/').'(\W|$)/u', $lower)) {
                return true;
            }
        }

        return false;
    }
}
