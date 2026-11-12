<?php

namespace App\Modules\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** lang/es.json and lang/it.json are keyed by the English source text (shared by Laravel and Vue). */
class TranslationDictionaryTest extends TestCase
{
    /** @return array<string, string> */
    private function load(string $locale): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 5)."/lang/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_spanish_and_italian_cover_the_same_keys(): void
    {
        $es = $this->load('es');
        $it = $this->load('it');

        $this->assertGreaterThan(1000, count($es));
        $this->assertSame([], array_values(array_diff(array_keys($es), array_keys($it))), 'Keys missing in it.json');
        $this->assertSame([], array_values(array_diff(array_keys($it), array_keys($es))), 'Keys missing in es.json');
    }

    public function test_texts_written_by_analyzers_are_translated(): void
    {
        // Finding titles/descriptions are stored in English and translated on display. Texts chosen with
        // a ternary escaped the key extraction once (real Madrid run): scan every sentence-like literal.
        $root = dirname(__DIR__, 5);
        $es = $this->load('es');
        $notDisplayed = ['/^Platform score/', '/^Deterministic score/', '/^Finding a contact channel/'];
        $missing = [];
        foreach (['SecurityAssessment', 'TechnicalAssessment', 'Assessments/Application', 'CommercialOpportunity/Application'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/app/Modules/$dir"));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Tests/')) {
                    continue;
                }
                preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($file->getPathname()), $m);
                foreach ($m[1] as $literal) {
                    $text = str_replace("\\'", "'", $literal);
                    if (mb_strlen($text) < 8 || ! str_contains($text, ' ') || preg_match('/^[A-Z]/', $text) !== 1
                        || preg_match('/(SELECT|select|->|::|\$|\\\\)/', $text) === 1) {
                        continue;
                    }
                    foreach ($notDisplayed as $pattern) {
                        if (preg_match($pattern, $text) === 1) {
                            continue 2;
                        }
                    }
                    if (! isset($es[$text])) {
                        $missing[$text] = basename($file->getPathname());
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'Analyzer texts without translation');
    }

    public function test_placeholders_are_preserved_and_values_not_empty(): void
    {
        foreach (['es', 'it'] as $locale) {
            foreach ($this->load($locale) as $source => $translation) {
                $this->assertNotSame('', trim($translation), "[{$locale}] empty translation for: {$source}");
                preg_match_all('/:[a-z_]+/', $source, $a);
                preg_match_all('/:[a-z_]+/', $translation, $b);
                sort($a[0]);
                sort($b[0]);
                $this->assertSame($a[0], $b[0], "[{$locale}] placeholder mismatch for: {$source}");
            }
        }
    }
}
