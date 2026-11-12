<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Application\Support\TechnologyDetector;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Technical information disclosed publicly by the homepage response and
 * /.well-known/security.txt. No plugin, directory or endpoint enumeration.
 * A version is only called outdated/vulnerable when it is EXPOSED and matches a
 * sourced rule in config/technologies.php.
 */
class TechnologyExposureAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'exposure';

    protected const CATEGORY = 'exposure';

    protected const VERSION = '1.0';

    private const ERROR_PATTERNS = [
        'php_error' => '/<b>(?:Warning|Fatal error|Parse error|Notice|Deprecated)<\/b>:\s.+? on line <b>\d+<\/b>/is',
        'stack_trace' => '/(?:Stack trace:|Traceback \(most recent call last\)|at [\w.$]+\([\w]+\.java:\d+\))/i',
        'sql_error' => '/(?:You have an error in your SQL syntax|SQLSTATE\[[0-9A-Z]{5}\]|mysql_fetch_|ORA-\d{5}:|Unclosed quotation mark)/i',
        'debug_page' => '/(?:Whoops! There was an error|Laravel\s+Ignition|Symfony\\\\Component\\\\ErrorHandler|DEBUG\s*=\s*True)/i',
    ];

    public function __construct(private readonly TechnologyDetector $detector) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        if (! $home->ok()) {
            return AnalyzerResult::notAvailable(__('The homepage could not be fetched: :error', ['error' => (string) $home->error]));
        }
        $page = $home->page;
        $h = $page->headers;
        $html = $context->homepageHtml();
        $url = $page->finalUrl;
        $f = [];
        $technologies = $this->detector->detect($page, $html);

        // Version disclosure in headers
        $versioned = [];
        foreach (['server', 'x-powered-by', 'x-aspnet-version', 'x-aspnetmvc-version', 'x-generator'] as $name) {
            if (isset($h[$name]) && preg_match('/\d+\.\d+/', $h[$name])) {
                $versioned[$name] = mb_substr($h[$name], 0, 120);
            }
        }
        $f[] = $versioned
            ? $this->issue('exposure_version_headers', Severity::Low, 'Software versions disclosed in HTTP headers', 'Response headers reveal exact software versions (:headers), which helps attackers pick known exploits.',
                'Hide version numbers (e.g. ServerTokens Prod / server_tokens off / expose_php = Off).', ['headers' => $versioned], 1.0, $url, null, ['headers' => implode('; ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($versioned), $versioned))])
            : $this->ok('exposure_version_headers', 'No versions disclosed in HTTP headers', ['server' => $h['server'] ?? null]);

        // Generator meta with version
        $generator = $html?->meta('generator');
        $f[] = ($generator && preg_match('/\d+\.\d+/', $generator))
            ? $this->issue('exposure_generator_version', Severity::Low, 'CMS version disclosed in the page', 'The page declares its generator and version: ":generator".',
                'Remove the generator meta tag or its version number.', ['generator' => $generator], 1.0, $url, null, ['generator' => $generator])
            : $this->ok('exposure_generator_version', 'No CMS version in generator meta', ['generator' => $generator]);

        // Exposed versions matching sourced end-of-life / vulnerability rules
        $flagged = false;
        foreach ($technologies as $t) {
            if ($rule = $this->detector->versionRule($t['name'], $t['version'])) {
                $flagged = true;
                $f[] = $this->issue('exposure_outdated_version', Severity::from($rule['severity']), $rule['kind'] === 'end_of_life' ? 'Unsupported software version exposed' : 'Software version with known vulnerabilities exposed',
                    ':technology :version is exposed by the site. :note', 'Plan an update to a supported version and keep it patched.',
                    ['technology' => $t['name'], 'version' => $t['version'], 'detection' => $t['confidence'], 'evidence' => $t['evidence'], 'rule_below' => $rule['below'], 'rule_reviewed_at' => config('technologies.version_rules.reviewed_at')],
                    $t['confidence'] === 'confirmed' ? 1.0 : 0.8, $t['name'], $rule['reference'], ['technology' => $t['name'], 'version' => $t['version'], 'note' => $rule['note']]);
            }
        }
        if (! $flagged) {
            $f[] = $this->ok('exposure_outdated_version', 'No exposed version matches a known end-of-life or vulnerability rule', ['versions' => collect($technologies)->filter(fn ($t) => $t['version'])->map(fn ($t) => "{$t['name']} {$t['version']}")->values()->all()], 0.7);
        }

        // Error messages / debug output on the homepage
        $errors = [];
        foreach (self::ERROR_PATTERNS as $kind => $pattern) {
            if (preg_match($pattern, substr($page->body, 0, 600_000), $m)) {
                $errors[$kind] = mb_substr(strip_tags($m[0]), 0, 160);
            }
        }
        $f[] = $errors
            ? $this->issue('exposure_error_messages', Severity::Medium, 'Error or debug messages visible', 'The homepage shows error/debug output (:kinds) that may reveal paths, queries or versions.',
                'Disable error display and debug mode in production and log errors server-side.', ['matches' => $errors], 0.9, $url, null, ['kinds' => implode(', ', array_keys($errors))])
            : $this->ok('exposure_error_messages', 'No error or debug messages on the homepage');

        if ($html && preg_match('/<title>\s*Index of \//i', $page->body)) {
            $f[] = $this->issue('exposure_directory_listing', Severity::Medium, 'Directory listing enabled', 'The homepage is an automatic "Index of /" directory listing.',
                'Disable directory listing (Options -Indexes / autoindex off) and publish an index page.', [], 1.0, $url);
        }

        // security.txt (RFC 9116): one public, well-known resource
        $sec = $context->fetchText('/.well-known/security.txt', 32_000);
        if ($sec->found() && preg_match('/^\s*Contact:/mi', $sec->page->body)) {
            $expired = preg_match('/^\s*Expires:\s*(.+)$/mi', $sec->page->body, $m) && ($t = strtotime(trim($m[1]))) && $t < time();
            $f[] = $expired
                ? $this->issue('exposure_security_txt', Severity::Low, 'security.txt expired', 'The security.txt file has an Expires date in the past.', 'Update the Expires field of /.well-known/security.txt.', ['url' => $sec->page->finalUrl], 1.0, $sec->page->finalUrl, 'https://www.rfc-editor.org/rfc/rfc9116')
                : $this->ok('exposure_security_txt', 'security.txt published', ['url' => $sec->page->finalUrl]);
        } elseif ($sec->ok()) {
            $f[] = $this->issue('exposure_security_txt', Severity::Info, 'No security.txt', 'No /.well-known/security.txt tells researchers how to report vulnerabilities.',
                'Publish a security.txt with a Contact and Expires field (RFC 9116).', ['status' => $sec->page->status], 1.0, $url, 'https://www.rfc-editor.org/rfc/rfc9116');
        } else {
            $f[] = $this->unavailable('exposure_security_txt', 'security.txt', 'security.txt could not be checked: :error', [], ['error' => (string) $sec->error]);
        }

        return AnalyzerResult::completed($f, ['technologies' => $technologies, 'server' => $h['server'] ?? null, 'powered_by' => $h['x-powered-by'] ?? null]);
    }
}
