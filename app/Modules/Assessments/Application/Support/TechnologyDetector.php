<?php

namespace App\Modules\Assessments\Application\Support;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;

/**
 * Passive technology detection over ONE response (headers + HTML) using the
 * fingerprints of config/technologies.php. Distinguishes "confirmed" (named
 * explicitly by the site) from "probable" (indirect hints). Never requests
 * extra URLs.
 */
class TechnologyDetector
{
    /**
     * @return list<array{name: string, category: string, confidence: string, version: ?string, evidence: string}>
     */
    public function detect(FetchedPage $page, ?HtmlDocument $html): array
    {
        $headers = $page->headers;
        $body = substr($page->body, 0, 600_000);
        $generators = $html ? array_map(fn ($n) => HtmlDocument::clean($n->getAttribute('content')), $html->elements("//meta[translate(@name,'GENERATOR','generator')='generator']")) : [];
        $assets = $html ? array_merge(
            array_map(fn ($n) => $n->getAttribute('src'), $html->elements('//script[@src]')),
            array_map(fn ($n) => $n->getAttribute('href'), $html->elements('//link[@href]')),
        ) : [];
        $cookies = $this->cookieNames($page);

        $found = [];
        foreach ((array) config('technologies.fingerprints', []) as $fp) {
            foreach (['confirmed', 'probable'] as $level) {
                foreach ($fp[$level] ?? [] as $matcher) {
                    $match = $this->match($matcher, $headers, $generators, $body, $assets, $cookies);
                    if ($match === null) {
                        continue;
                    }
                    $existing = $found[$fp['name']] ?? null;
                    if (! $existing || ($existing['confidence'] === 'probable' && $level === 'confirmed') || (! $existing['version'] && $match['version'])) {
                        $found[$fp['name']] = [
                            'name' => $fp['name'], 'category' => $fp['category'],
                            'confidence' => $existing && $existing['confidence'] === 'confirmed' ? 'confirmed' : $level,
                            'version' => $match['version'] ?? ($existing['version'] ?? null), 'evidence' => mb_substr($match['evidence'], 0, 160),
                        ];
                    }
                }
            }
        }

        return array_values($found);
    }

    /**
     * Rules from config/technologies.php that apply to an EXPOSED version.
     *
     * @return array{kind: string, severity: string, reference: string, note: string, below: string}|null
     */
    public function versionRule(string $technology, ?string $version): ?array
    {
        if ($version === null || ! preg_match('/^\d+(\.\d+)*$/', $version)) {
            return null;
        }
        foreach ((array) config('technologies.version_rules.rules', []) as $rule) {
            if (strcasecmp($rule['technology'], $technology) === 0 && version_compare($version, $rule['below'], '<')) {
                return $rule;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function cookieNames(FetchedPage $page): array
    {
        return array_values(array_filter(array_map(fn ($c) => trim(explode('=', $c, 2)[0]), $page->headerLines['set-cookie'] ?? [])));
    }

    /** @return array{version: ?string, evidence: string}|null */
    private function match(array $m, array $headers, array $generators, string $body, array $assets, array $cookies): ?array
    {
        $try = function (string $subject, string $pattern, string $label) {
            if ($subject !== '' && @preg_match($pattern, $subject, $mm)) {
                return ['version' => isset($mm[1]) && $mm[1] !== '' ? $mm[1] : null, 'evidence' => $label.': '.mb_substr($mm[0], 0, 120)];
            }

            return null;
        };

        if (isset($m['header'])) {
            return $try((string) ($headers[$m['header']] ?? ''), $m['pattern'], $m['header'].' header');
        }
        if (isset($m['meta'])) {
            foreach ($generators as $g) {
                if ($r = $try($g, $m['pattern'], 'meta generator')) {
                    return $r;
                }
            }

            return null;
        }
        if (isset($m['script'])) {
            foreach ($assets as $src) {
                if ($r = $try($src, $m['script'], 'asset URL')) {
                    return $r;
                }
            }

            return null;
        }
        if (isset($m['cookie'])) {
            foreach ($cookies as $name) {
                if ($r = $try($name, $m['cookie'], 'cookie')) {
                    return ['version' => null] + $r;
                }
            }

            return null;
        }
        if (isset($m['html'])) {
            return $try($body, $m['html'], 'HTML');
        }

        return null;
    }
}
