<?php

/*
|--------------------------------------------------------------------------
| Passive technology fingerprints (Security exposure + Technical stack)
|--------------------------------------------------------------------------
|
| Only data already present in the homepage response is inspected: response
| headers, <meta name="generator">, script/link URLs, raw HTML and cookie
| names. No plugin/path enumeration is ever performed.
|
| `confirmed` matchers name the technology explicitly (generator meta, Server
| or X-Powered-By header); `probable` matchers are indirect hints (asset paths).
| The first capture group, when present, is the exposed version.
|
| Matcher kinds: header (name + pattern), meta (name + pattern), html (pattern),
| script (pattern over <script src>/<link href>), cookie (pattern over cookie names).
|
*/

return [
    'fingerprints' => [
        // --- CMS / site builders --------------------------------------------
        ['name' => 'WordPress', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/WordPress\s*([\d.]+)?/i']],
            'probable' => [['html' => '#/wp-content/|/wp-includes/#i'], ['header' => 'link', 'pattern' => '#api\.w\.org#i']]],
        ['name' => 'Joomla', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/Joomla!?\s*-?\s*([\d.]+)?/i']],
            'probable' => [['html' => '#/media/jui/|/components/com_#i']]],
        ['name' => 'Drupal', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/Drupal\s*([\d.]+)?/i'], ['header' => 'x-generator', 'pattern' => '/Drupal\s*([\d.]+)?/i']],
            'probable' => [['header' => 'x-drupal-cache', 'pattern' => '/.+/'], ['html' => '#/sites/default/files/#i']]],
        ['name' => 'Wix', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/Wix\.com/i']],
            'probable' => [['header' => 'x-wix-request-id', 'pattern' => '/.+/'], ['html' => '#static\.wixstatic\.com|parastorage\.com#i']]],
        ['name' => 'Squarespace', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/Squarespace/i']],
            'probable' => [['html' => '#static1\.squarespace\.com#i']]],
        ['name' => 'Webflow', 'category' => 'cms',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/Webflow/i']],
            'probable' => [['html' => '#data-wf-site=#i']]],
        ['name' => 'Jimdo', 'category' => 'cms', 'confirmed' => [], 'probable' => [['html' => '#jimdo(cdn)?\.com#i']]],
        ['name' => 'Shopify', 'category' => 'ecommerce',
            'confirmed' => [['header' => 'x-shopid', 'pattern' => '/.+/']],
            'probable' => [['html' => '#cdn\.shopify\.com#i']]],
        ['name' => 'WooCommerce', 'category' => 'ecommerce',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/WooCommerce\s*([\d.]+)?/i']],
            'probable' => [['html' => '#woocommerce#i']]],
        ['name' => 'PrestaShop', 'category' => 'ecommerce',
            'confirmed' => [['meta' => 'generator', 'pattern' => '/PrestaShop/i']],
            'probable' => [['html' => '#prestashop#i']]],
        ['name' => 'Magento', 'category' => 'ecommerce', 'confirmed' => [], 'probable' => [['html' => '#Mage\.Cookies|/static/version\d+/#i']]],

        // --- Frameworks & JavaScript libraries ---------------------------------
        ['name' => 'jQuery', 'category' => 'js_library', 'confirmed' => [], 'probable' => [['script' => '#jquery[.-]?(\d+\.\d+(?:\.\d+)?)?(?:\.slim)?(?:\.min)?\.js#i']]],
        ['name' => 'Bootstrap', 'category' => 'frontend', 'confirmed' => [], 'probable' => [['script' => '#bootstrap(?:@|[.-])?(\d+\.\d+(?:\.\d+)?)?(?:/dist)?[^"\']*?(?:\.min)?\.(?:css|js)#i']]],
        ['name' => 'React', 'category' => 'framework', 'confirmed' => [], 'probable' => [['html' => '#data-reactroot|react-dom(?:\.production)?(?:\.min)?\.js#i']]],
        ['name' => 'Vue.js', 'category' => 'framework', 'confirmed' => [], 'probable' => [['script' => '#vue(?:@(\d+\.\d+\.\d+))?[^"\']*?(?:\.min)?\.js#i'], ['html' => '#\sdata-v-[0-9a-f]{6,}#i']]],
        ['name' => 'Angular', 'category' => 'framework', 'confirmed' => [['html' => '#ng-version="([\d.]+)"#i']], 'probable' => []],
        ['name' => 'Next.js', 'category' => 'framework', 'confirmed' => [['header' => 'x-powered-by', 'pattern' => '/Next\.js\s*([\d.]+)?/i']], 'probable' => [['html' => '#__NEXT_DATA__|/_next/static/#']]],
        ['name' => 'Nuxt', 'category' => 'framework', 'confirmed' => [], 'probable' => [['html' => '#__NUXT__|/_nuxt/#']]],
        ['name' => 'Elementor', 'category' => 'frontend', 'confirmed' => [['meta' => 'generator', 'pattern' => '/Elementor\s*([\d.]+)?/i']], 'probable' => [['html' => '#elementor-#i']]],
        ['name' => 'Laravel', 'category' => 'framework', 'confirmed' => [], 'probable' => [['cookie' => '/^laravel_session$/i']]],

        // --- Servers / platforms ---------------------------------------------------
        ['name' => 'Apache', 'category' => 'server', 'confirmed' => [['header' => 'server', 'pattern' => '#Apache(?:/([\d.]+))?#i']], 'probable' => []],
        ['name' => 'nginx', 'category' => 'server', 'confirmed' => [['header' => 'server', 'pattern' => '#nginx(?:/([\d.]+))?#i']], 'probable' => []],
        ['name' => 'LiteSpeed', 'category' => 'server', 'confirmed' => [['header' => 'server', 'pattern' => '#LiteSpeed#i']], 'probable' => []],
        ['name' => 'Microsoft IIS', 'category' => 'server', 'confirmed' => [['header' => 'server', 'pattern' => '#Microsoft-IIS(?:/([\d.]+))?#i']], 'probable' => []],
        ['name' => 'Cloudflare', 'category' => 'cdn', 'confirmed' => [['header' => 'server', 'pattern' => '#cloudflare#i']], 'probable' => [['header' => 'cf-ray', 'pattern' => '/.+/']]],
        ['name' => 'PHP', 'category' => 'language', 'confirmed' => [['header' => 'x-powered-by', 'pattern' => '#PHP(?:/([\d.]+))?#i']], 'probable' => [['cookie' => '/^PHPSESSID$/i']]],
        ['name' => 'ASP.NET', 'category' => 'framework', 'confirmed' => [['header' => 'x-aspnet-version', 'pattern' => '/([\d.]+)/'], ['header' => 'x-powered-by', 'pattern' => '/ASP\.NET/i']], 'probable' => [['cookie' => '/^ASP\.NET_SessionId$/i']]],
        ['name' => 'Express', 'category' => 'framework', 'confirmed' => [['header' => 'x-powered-by', 'pattern' => '/Express/i']], 'probable' => []],

        // --- Analytics & marketing ---------------------------------------------------
        ['name' => 'Google Analytics', 'category' => 'analytics', 'confirmed' => [], 'probable' => [['html' => '#googletagmanager\.com/gtag/js|google-analytics\.com/(?:analytics|ga)\.js#i']]],
        ['name' => 'Google Tag Manager', 'category' => 'analytics', 'confirmed' => [], 'probable' => [['html' => '#googletagmanager\.com/gtm\.js|GTM-[A-Z0-9]{4,}#']]],
        ['name' => 'Meta Pixel', 'category' => 'analytics', 'confirmed' => [], 'probable' => [['html' => '#connect\.facebook\.net/[^"\']*/fbevents\.js#i']]],
        ['name' => 'Matomo', 'category' => 'analytics', 'confirmed' => [], 'probable' => [['html' => '#matomo\.js|piwik\.js#i']]],
        ['name' => 'Hotjar', 'category' => 'analytics', 'confirmed' => [], 'probable' => [['html' => '#static\.hotjar\.com#i']]],

        // --- Booking / ordering platforms ---------------------------------------------
        ['name' => 'TheFork', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#thefork\.(?:it|com)|lafourchette#i']]],
        ['name' => 'OpenTable', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#opentable\.#i']]],
        ['name' => 'Quandoo', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#quandoo\.#i']]],
        ['name' => 'SevenRooms', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#sevenrooms\.com#i']]],
        ['name' => 'Booking.com', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#booking\.com/hotel#i']]],
        ['name' => 'Calendly', 'category' => 'booking', 'confirmed' => [], 'probable' => [['html' => '#calendly\.com/#i']]],
        ['name' => 'Just Eat', 'category' => 'ordering', 'confirmed' => [], 'probable' => [['html' => '#justeat\.(?:it|com)|just-eat\.#i']]],
        ['name' => 'Deliveroo', 'category' => 'ordering', 'confirmed' => [], 'probable' => [['html' => '#deliveroo\.#i']]],
        ['name' => 'Glovo', 'category' => 'ordering', 'confirmed' => [], 'probable' => [['html' => '#glovoapp\.com#i']]],
        ['name' => 'Uber Eats', 'category' => 'ordering', 'confirmed' => [], 'probable' => [['html' => '#ubereats\.com#i']]],

        // --- Forms ----------------------------------------------------------------------
        ['name' => 'Contact Form 7', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#wpcf7#i']]],
        ['name' => 'WPForms', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#wpforms#i']]],
        ['name' => 'Gravity Forms', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#gform_wrapper#i']]],
        ['name' => 'Google Forms', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#docs\.google\.com/forms#i']]],
        ['name' => 'Typeform', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#typeform\.com#i']]],
        ['name' => 'HubSpot Forms', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#js\.hsforms\.net#i']]],
        ['name' => 'reCAPTCHA', 'category' => 'forms', 'confirmed' => [], 'probable' => [['html' => '#google\.com/recaptcha|recaptcha/api\.js#i']]],
    ],

    /*
    | Versions known to be unsupported or affected by a published vulnerability.
    | A claim is only made when the version is EXPOSED by the site and matches
    | one of these rules. Each rule cites its source. Data reviewed: 2026-11.
    */
    'version_rules' => [
        'reviewed_at' => '2026-11-01',
        'rules' => [
            ['technology' => 'PHP', 'below' => '8.2', 'kind' => 'end_of_life', 'severity' => 'medium',
                'reference' => 'https://www.php.net/supported-versions.php', 'note' => 'PHP branches below 8.2 no longer receive security fixes.'],
            ['technology' => 'Drupal', 'below' => '8', 'kind' => 'end_of_life', 'severity' => 'medium',
                'reference' => 'https://www.drupal.org/psa-2023-06-07', 'note' => 'Drupal 7 reached end of life on 5 January 2025.'],
            ['technology' => 'Joomla', 'below' => '4', 'kind' => 'end_of_life', 'severity' => 'medium',
                'reference' => 'https://www.joomla.org/announcements/release-news/5893-joomla-3-10-12-and-4-2-9-security-and-bugfix-release.html', 'note' => 'Joomla 3 reached end of life in August 2023.'],
            ['technology' => 'jQuery', 'below' => '3.5.0', 'kind' => 'known_vulnerability', 'severity' => 'low',
                'reference' => 'https://nvd.nist.gov/vuln/detail/CVE-2020-11022', 'note' => 'jQuery versions below 3.5.0 are affected by CVE-2020-11022/CVE-2020-11023 (XSS in DOM manipulation methods).'],
            ['technology' => 'Apache', 'below' => '2.4', 'kind' => 'end_of_life', 'severity' => 'medium',
                'reference' => 'https://httpd.apache.org/', 'note' => 'Apache httpd 2.2 reached end of life in 2017.'],
        ],
    ],
];
