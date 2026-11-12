# Security methodology (passive assessment)

The analyzed sites belong to companies that are **not clients**: we have no authorization for intrusive testing.
The Security Assessment therefore only observes what any visitor's browser or a public DNS resolver can see.

## Allowed (implemented)

- Normal HTTP/HTTPS `GET` requests to the homepage, `http://host/`, `https://host/`, `robots.txt`, `sitemap.xml`,
  `/.well-known/security.txt` and up to 4 same-site links (technical assessment, broken-link check).
- Reading response headers, cookies **attributes** (never values) and the public HTML (parsed with `LIBXML_NONET`, never executed).
- Standard TLS handshakes (default + optional single TLS 1.0 and TLS 1.1 handshakes) to read the certificate and negotiated protocol.
- Public DNS queries (A, AAAA, MX, TXT, CAA, a few well-known DKIM selectors) and, if enabled, DNSSEC status via DNS-over-HTTPS.
- Reputation lookup through a commercial-use provider (Google Web Risk) when configured.

## Forbidden (never implemented)

SQL injection, XSS payloads, brute force (passwords, directories, subdomains), port scanning, exploitation, authentication bypass,
form submission, password testing, denial of service, aggressive endpoint/plugin enumeration, automatic execution of pentest tools,
shell commands built from URLs or user data.

## Statements the platform never makes

- "The site is secure" — `not_detected` only means the check did not observe the problem.
- "The CMS/component is vulnerable" because it looks old — only an **exposed** version matching a **sourced** rule
  (`config/technologies.php`, with reference URL and review date) produces an "outdated/vulnerable version" finding.
- "DKIM is missing" — selectors cannot be enumerated; absence for common selectors is `not_available` (inconclusive).
- "The domain is compromised" because SPF is permissive — it is reported as a configuration weakness.
- That the result is a penetration test or a certified audit (stated in the UI, the API data and the PDF report).

## Protection of our own platform (SSRF)

Every URL (company website, redirects, robots/sitemap/security.txt, internal links) goes through the existing
`WebsiteAnalysis\Application\Security\UrlSafetyValidator` + `SafeHttpFetcher`, reinforced for this extension:

- Only `http`/`https`, ports 80/443, no credentials in URLs, no `localhost`/`.local`/`.internal`/`.lan`/`.corp`/`.home.arpa` names.
- Numeric/hex/octal IPv4 spellings (`2130706433`, `0x7f.0.0.1`, `0177.0.0.1`, `127.1`) are rejected instead of being resolved by libc (**new**).
- Every resolved address must be public: private, loopback, link-local (incl. `169.254.169.254` cloud metadata), CGNAT
  (incl. `100.100.100.200`), reserved, multicast, unspecified, IPv6 ULA/link-local/multicast, IPv4-mapped IPv6.
- Redirects are followed manually (max 4) and **re-validated and re-resolved at every hop**; connections are pinned to the validated IP
  (`CURLOPT_RESOLVE`) against DNS rebinding. TLS handshakes connect to the validated IP with SNI, never to a re-resolved name.
- Limits: connect 6 s / total 10 s per request, body ≤ 1.5 MB (aborted while downloading even without `Content-Length`, **new**),
  content-type allow list per resource (unexpected bodies discarded, **new**), request budget per assessment and rate limit per domain (**new**).
- `UnsafeUrlException::isBlockedDestination()` distinguishes a forbidden destination from an unreachable site (**new**), so blocked
  redirects are reported as `not_available`, never followed.

Tests: `app/Modules/Assessments/Tests/Feature/SsrfProtectionTest.php` (37 forbidden destinations, redirect to metadata endpoint,
DNS change between hops, assessment of a site resolving to a private IP, blocked sub-resource redirect, size/content-type limits,
per-domain rate limit) plus the existing `UrlSafetyValidatorTest`.

## Data minimization

Stored: findings with small evidence (≤ 4 KB JSON), analyzer observations (≤ 16 KB JSON), versions and dates.
Not stored: full HTML, full HTTP responses, cookie values, certificate bodies.
