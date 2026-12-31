<?php

declare(strict_types=1);

/*
 * Per-page SEO metadata: CTR-oriented meta descriptions (125-158 chars, never truncated),
 * targeted long-tail keywords (for <meta name="keywords"> and Schema.org JSON-LD),
 * and contextual internal links ('related') for every Foundry class.
 */

return [
    'pages' => [
        '/' => [
            'title' => 'Foundry PHP — 53 Zero-Dependency PHP 8.3+ Utility Classes',
            'description' => '53 standalone, single-file PHP 8.3+ utility classes with zero dependencies: streaming CSV & Excel .xlsx, validation, databases, HTTP, UUID v7 and webhooks.',
            'keywords' => 'PHP utility library, zero dependency PHP, standalone PHP classes, PHP 8.3 utilities, PHP 8.4, PHP 8.5, single-file PHP library, strict PHP exceptions, Foundry PHP',
        ],
        '/docs/' => [
            'title' => 'Documentation — 53 Standalone PHP 8.3+ Classes | Foundry',
            'description' => 'Complete API reference and guides for 53 Foundry PHP 8.3+ utility classes: installation, strict exceptions, streaming CSV/XLSX, databases and security.',
            'keywords' => 'Foundry PHP documentation, PHP 8.3 class reference, zero-dependency PHP docs, standalone PHP API reference, PHP utility catalog',
        ],
        '/demo/' => [
            'title' => 'Live PHP 8.3 Sandbox Demo — 100k CSV/XLSX & Security | Foundry',
            'description' => 'Run Foundry PHP 8.3 live in a 48 MB RAM sandbox: benchmark 100k-row CSV & Excel .xlsx streaming in ~5 MB RAM and test Native PHP vs Foundry security traps.',
            'keywords' => 'PHP live demo, PHP xlsx streaming benchmark, PHP 100k rows Excel 5MB RAM, PHP security sandbox, Native PHP vs Foundry, Romanian CNP CUI IBAN demo',
        ],
    ],

    'classes' => [
        'ErrorHandler' => [
            'description' => 'Strict PHP 8.3+ error handler: turns warnings into ErrorException, logs deprecations, catches fatal OOM errors and returns safe 500 JSON or text responses.',
            'keywords' => 'PHP error handler, PHP ErrorException, PHP handle fatal error OOM, PHP shutdown handler 500, PHP global exception handler, PHP 8.3 ErrorHandler',
            'related' => ['Log', 'Debug', 'Response', 'SecurityHeaders'],
        ],
        'Json' => [
            'description' => 'Strict PHP JSON encode, decode and atomic file I/O with JSON_THROW_ON_ERROR, UTF-8 BOM stripping, 64-bit integer safety and zero silent null failures.',
            'keywords' => 'PHP strict JSON decode, PHP json_decode exception, PHP JSON_THROW_ON_ERROR wrapper, PHP atomic JSON file write, PHP strip BOM JSON',
            'related' => ['File', 'Serializer', 'Request', 'Response'],
        ],
        'File' => [
            'description' => 'Safe PHP file utility for streaming reads, atomic writes via tempnam and rename, safe mkdir, realpath checks and finfo MIME detection without warnings.',
            'keywords' => 'PHP atomic file write, PHP safe file read, PHP stream file copy, PHP finfo MIME type, PHP mkdir race condition, PHP File helper',
            'related' => ['Upload', 'Json', 'Zip', 'Cache'],
        ],
        'Regex' => [
            'description' => 'Strict PHP preg_match, preg_replace and preg_split wrapper throwing descriptive exceptions on invalid regex patterns or PCRE backtrack errors. Zero deps.',
            'keywords' => 'PHP preg_match exception, PHP regex wrapper, PHP PCRE error handling, safe preg_replace PHP, PHP 8.3 regex helper',
            'related' => ['Str', 'Validator', 'Cast', 'Encoding'],
        ],
        'Cast' => [
            'description' => 'Strict PHP type conversion for int, float, bool and string: rejects silent coercion like "12abc", "1,5", NaN or empty strings with explicit exceptions.',
            'keywords' => 'PHP strict type casting, PHP string to int strict, PHP safe cast float bool, prevent PHP type juggling, PHP Cast utility',
            'related' => ['Validator', 'Request', 'Number', 'Env'],
        ],
        'Encoding' => [
            'description' => 'Convert Windows-1250 to UTF-8 in PHP, normalize Romanian cedilla to comma diacritics (ș, ț), validate UTF-8 strings and strip BOM safely with zero dependencies.',
            'keywords' => 'PHP Windows-1250 to UTF-8, PHP Romanian diacritics cedilla comma, PHP UTF-8 validation, PHP strip BOM, PHP iconv wrapper',
            'related' => ['Str', 'Csv', 'File', 'Xml'],
        ],
        'Upload' => [
            'description' => 'Secure PHP file upload handler: inspects real MIME bytes with finfo, enforces extension allowlists, caps size and generates random filenames against RCE.',
            'keywords' => 'secure PHP file upload, PHP finfo MIME validation, PHP upload allowlist, PHP random filename upload, prevent PHP upload RCE',
            'related' => ['File', 'Image', 'Request', 'Zip'],
        ],
        'Process' => [
            'description' => 'Run external commands safely in PHP via proc_open with argv arrays (zero shell injection), stdin piping, strict exit code checks and enforced timeouts.',
            'keywords' => 'PHP safe exec proc_open, prevent PHP command injection, PHP run process timeout, PHP shell_exec alternative, PHP Process wrapper',
            'related' => ['ErrorHandler', 'Timer', 'File', 'Log'],
        ],
        'Zip' => [
            'description' => 'Secure PHP ZipArchive wrapper for creating and extracting ZIP archives with built-in protection against Zip-Slip path traversal, symlink attacks and ZIP bombs.',
            'keywords' => 'PHP ZipArchive safe extract, PHP prevent Zip Slip, PHP ZIP bomb protection, PHP create zip securely, PHP Zip utility',
            'related' => ['File', 'Upload', 'Xlsx', 'Response'],
        ],
        'Image' => [
            'description' => 'Safe PHP GD image validation, decompression-bomb protection, aspect-ratio resizing, center-cropped thumbnails and format conversion (PNG, JPEG, WebP, GIF).',
            'keywords' => 'PHP GD resize image, PHP image decompression bomb, PHP thumbnail crop GD, PHP convert PNG to WebP, PHP image validation',
            'related' => ['Upload', 'File', 'Response', 'Cache'],
        ],
        'Ini' => [
            'description' => 'Strict PHP .ini file parser with line-accurate error reporting, zero silent type coercion and explicit exceptions on malformed syntax or missing files.',
            'keywords' => 'PHP parse_ini_file strict, PHP INI parser exception, PHP config INI no coercion, PHP 8.3 INI reader',
            'related' => ['Env', 'Config', 'Json', 'File'],
        ],
        'Base64' => [
            'description' => 'Strict RFC 4648 Base64, URL-safe Base64url and hex encoding/decoding in PHP: rejects non-canonical padding and invalid bytes instead of returning false.',
            'keywords' => 'PHP strict base64_decode, PHP base64url encode decode, RFC 4648 PHP, PHP hex2bin safe wrapper, PHP Base64 utility',
            'related' => ['Token', 'Crypt', 'Webhook', 'Encoding'],
        ],
        'Serializer' => [
            'description' => 'Hardened PHP unserialize() wrapper blocking arbitrary object instantiation (allowed_classes: false), enforcing max_depth and stopping object injection.',
            'keywords' => 'PHP safe unserialize, prevent PHP object injection, PHP unserialize allowed_classes, PHP max_depth serialize, secure Serializer PHP',
            'related' => ['Json', 'Cache', 'Session', 'Crypt'],
        ],
        'Str' => [
            'description' => 'UTF-8 PHP string helpers: URL slugs, diacritic transliteration, IBAN/card/email masking, case conversion and HTML escaping e() in one zero-dep PHP file.',
            'keywords' => 'PHP UTF-8 string helper, PHP slug generator diacritics, PHP mask IBAN credit card, PHP HTML escape e(), PHP Str class',
            'related' => ['Encoding', 'Regex', 'Arr', 'View'],
        ],
        'Arr' => [
            'description' => 'Strict PHP array utilities: dot-notation access throwing on missing keys, pluck, keyBy, groupBy, sortBy, flatten and type-safe lookups with zero deps.',
            'keywords' => 'PHP array dot notation, PHP array pluck groupBy keyBy, strict PHP array helper, PHP Arr class zero dependencies',
            'related' => ['Config', 'Str', 'Cast', 'Validator'],
        ],
        'Date' => [
            'description' => 'Strict PHP DateTimeImmutable parsing (rejects 31.02 rollovers), localized formatting, Romanian public holidays (Orthodox Easter) and business-day math.',
            'keywords' => 'PHP strict date parsing, PHP Romanian public holidays, PHP Orthodox Easter algorithm, PHP business days calculator, PHP DateTimeImmutable helper',
            'related' => ['RoValidator', 'Validator', 'Timer', 'Faker'],
        ],
        'Number' => [
            'description' => 'Format and parse Romanian and European numbers (1.234,50) in PHP without thread-unsafe setlocale(), plus human file sizes and percentages. Single-file PHP 8.3+.',
            'keywords' => 'PHP European number format, PHP parse 1.234,50 without setlocale, PHP Romanian number parser, PHP format bytes, PHP Number helper',
            'related' => ['Money', 'Cast', 'Date', 'Validator'],
        ],
        'Money' => [
            'description' => 'Exact PHP money arithmetic using bcmath strings (never floats): add, sub, mul, div, VAT percentages, half-up rounding, lossless allocation and parsing.',
            'keywords' => 'PHP exact money math bcmath, PHP avoid float money, PHP money allocate installments, PHP parse European currency string, PHP Money class',
            'related' => ['Number', 'Cast', 'Validator', 'Csv'],
        ],
        'Validator' => [
            'description' => 'Zero-dependency PHP form and API validator with pipe rules, keyed custom closures, stable error codes for translations and typed validated() output.',
            'keywords' => 'PHP validator without Laravel, zero dependency PHP form validation, PHP API request validator, PHP validation rules custom closure',
            'related' => ['RoValidator', 'Request', 'FormBuilder', 'Cast'],
        ],
        'RoValidator' => [
            'description' => 'Validate Romanian CNP (checksum, date, county), CUI/CIF (mod-11), IBAN (ISO 7064 mod-97), phone numbers, postal codes and ID card series in pure PHP 8.3+.',
            'keywords' => 'PHP validare CNP, PHP validare CUI CIF, PHP validare IBAN Romania, Romanian CNP validator PHP, PHP RoValidator, validare cod postal PHP',
            'related' => ['Validator', 'Date', 'Faker', 'Money'],
        ],
        'MySQL' => [
            'description' => 'Hardened PHP PDO wrapper for MySQL/MariaDB: verified SQL identifiers, prepared queries, chunked insertMany, streaming cursor, transactions and paging.',
            'keywords' => 'PHP MySQL PDO wrapper, secure PHP PDO class, PHP MySQL streaming cursor, PHP bulk insertMany transaction, PHP 8.3 MySQL wrapper',
            'related' => ['SQLite', 'Oracle', 'Paginator', 'FormBuilder'],
        ],
        'Oracle' => [
            'description' => 'Strict PHP oci8 wrapper for Oracle Database 11.2+: ORA errors as exceptions, ROWNUM pagination, sequences, CLOB handling, transactions and cursors.',
            'keywords' => 'PHP Oracle oci8 wrapper, PHP Oracle 11g ROWNUM pagination, PHP oci8 exceptions, PHP Oracle insertMany, PHP Oracle database class',
            'related' => ['MySQL', 'SQLite', 'Paginator', 'Env'],
        ],
        'SQLite' => [
            'description' => 'Strict PHP PDO wrapper for SQLite: never silently creates missing DB files, enables foreign_keys PRAGMA and WAL mode, with transactions, cursors and pagination.',
            'keywords' => 'PHP SQLite PDO wrapper, PHP SQLite WAL foreign keys, PHP SQLite prevent auto create, PHP SQLite streaming cursor, PHP 8.3 SQLite',
            'related' => ['MySQL', 'Oracle', 'Paginator', 'Cache'],
        ],
        'Paginator' => [
            'description' => 'Safe PHP URL pagination, sorting and search constrained to whitelisted SQL columns to block ORDER BY injection across MySQL, Oracle and SQLite.',
            'keywords' => 'PHP safe pagination sorting, prevent ORDER BY SQL injection PHP, PHP URL paginator whitelist, PHP database pagination class',
            'related' => ['MySQL', 'SQLite', 'Oracle', 'Request'],
        ],
        'Csv' => [
            'description' => 'Stream millions of CSV rows in PHP with O(1) memory: auto-detected delimiters, UTF-8 BOM & Windows-1250 support, formula defense and batch validation.',
            'keywords' => 'PHP streaming CSV import, PHP read large CSV O(1) memory, PHP CSV formula injection protection, PHP Windows-1250 CSV, PHP batch CSV validator',
            'related' => ['Xlsx', 'Encoding', 'File', 'Money'],
        ],
        'Xlsx' => [
            'description' => 'Read and write Excel .xlsx files in PHP without PhpSpreadsheet: O(1) memory streaming for 100k–1M+ rows, anti-ZIP-bomb guard and batch validation.',
            'keywords' => 'PHP read xlsx without PhpSpreadsheet, PHP write Excel xlsx zero dependencies, PHP streaming Excel O(1) memory, PHP import 100k rows xlsx, PHP Xlsx class',
            'related' => ['Csv', 'Zip', 'Upload', 'Timer'],
        ],
        'Xml' => [
            'description' => 'Secure PHP XML parsing immune to XXE/DOCTYPE attacks, XSD validation (ANAF e-Factura UBL), XPath queries and O(1) XMLReader/XMLWriter streaming.',
            'keywords' => 'PHP secure XML XXE protection, PHP XSD validation ANAF e-Factura, PHP XMLReader streaming, PHP DOMXPath wrapper, PHP XMLWriter helper',
            'related' => ['Xlsx', 'Encoding', 'File', 'HttpClient'],
        ],
        'Env' => [
            'description' => 'Zero-dependency PHP .env file loader (phpdotenv syntax) with schema validation, mandatory key checks and typed int/bool/float/string getters.',
            'keywords' => 'PHP load .env without Composer, zero dependency phpdotenv PHP, typed PHP env loader, PHP Env validation class',
            'related' => ['Config', 'Ini', 'Cast', 'Crypt'],
        ],
        'Config' => [
            'description' => 'Read nested PHP configuration arrays with dot notation and typed getters; missing keys or wrong types throw explicit exceptions instead of null.',
            'keywords' => 'PHP config dot notation, strict PHP configuration class, PHP typed config getter, zero dependency PHP Config',
            'related' => ['Env', 'Arr', 'Ini', 'Cache'],
        ],
        'Log' => [
            'description' => 'PSR-3 compliant PHP file logger with automatic masking of passwords, Bearer tokens and Romanian CNPs, newline log-forging protection and daily log rotation.',
            'keywords' => 'PHP PSR-3 file logger zero dependencies, PHP log secret masking, prevent PHP log injection, PHP daily log rotation, PHP Log class',
            'related' => ['ErrorHandler', 'Debug', 'File', 'Request'],
        ],
        'HttpClient' => [
            'description' => 'Hardened PHP cURL HTTP client with explicit exceptions, SSL checks, timeouts, maxBytes cap, redirect origin safety and SSRF/DNS-rebinding protection.',
            'keywords' => 'PHP cURL wrapper exceptions, PHP HttpClient without Guzzle, PHP SSRF protection block private IPs, PHP DNS rebinding CURLOPT_RESOLVE, PHP HTTP client',
            'related' => ['Webhook', 'Retry', 'Json', 'Url'],
        ],
        'Cache' => [
            'description' => 'Concurrency-safe JSON file cache in PHP with flock locking, atomic writes, TTL expiration, tag/prefix pruning and remember() closure caching. Zero dependencies.',
            'keywords' => 'PHP file cache atomic flock, PHP cache remember closure, zero dependency PHP Cache, PHP JSON file caching',
            'related' => ['File', 'Json', 'RateLimiter', 'Serializer'],
        ],
        'Retry' => [
            'description' => 'Execute transient PHP operations (HTTP APIs, webhooks, SMTP, locks) with configurable exponential backoff, full jitter, max attempts and exception filtering.',
            'keywords' => 'PHP retry exponential backoff jitter, PHP retry transient failures, PHP resilient HTTP retry, PHP Retry utility',
            'related' => ['HttpClient', 'Webhook', 'Mailer', 'Timer'],
        ],
        'RateLimiter' => [
            'description' => 'Concurrency-safe PHP fixed and sliding window rate limiter backed by flock files: throttle login endpoints, API keys or client IPs with Retry-After headers.',
            'keywords' => 'PHP rate limiter without Redis, PHP sliding window rate limit flock, PHP API throttling IP, PHP login brute force protection',
            'related' => ['Request', 'Response', 'BotDetection', 'Cache'],
        ],
        'Crypt' => [
            'description' => 'Authenticated AES-256-GCM encryption in PHP (OpenSSL) with AAD context binding, zero-downtime key rotation and standalone constant-time HMAC-SHA256 helpers.',
            'keywords' => 'PHP AES-256-GCM encryption, PHP AEAD context binding, PHP encryption key rotation, PHP OpenSSL encrypt decrypt safe, PHP HMAC-SHA256',
            'related' => ['Token', 'Webhook', 'Base64', 'Env'],
        ],
        'Token' => [
            'description' => 'Generate CSPRNG random tokens and sign/verify HS256 JWTs in PHP with mandatory exp, strict alg validation (blocks alg:none) and secret rotation support.',
            'keywords' => 'PHP JWT without library, PHP HS256 JWT alg none protection, PHP JWT key rotation, PHP cryptographically secure token, PHP Token class',
            'related' => ['Crypt', 'Webhook', 'Base64', 'Uuid'],
        ],
        'Uuid' => [
            'description' => 'Pure PHP 8.3+ RFC 9562 UUID v4 and time-ordered, monotonic UUID v7 generator with strict validation, v7 timestamp extraction and 16-byte binary tools.',
            'keywords' => 'PHP UUID v7 generator, PHP RFC 9562 UUID v4 v7, monotonic UUID v7 PHP, PHP UUID without Ramsey, PHP UUID BINARY(16) toBytes',
            'related' => ['Token', 'Webhook', 'MySQL', 'SQLite'],
        ],
        'Webhook' => [
            'description' => 'Sign and verify PHP webhooks with HMAC-SHA256, anti-replay timestamps, secret rotation, verify-then-parse JSON, Standard Webhooks v1 and GitHub HMAC.',
            'keywords' => 'PHP webhook signature verification, PHP HMAC-SHA256 webhook anti-replay, Standard Webhooks PHP, Stripe GitHub Shopify webhook PHP, PHP Webhook class',
            'related' => ['Crypt', 'HttpClient', 'Request', 'Retry'],
        ],
        'Mailer' => [
            'description' => 'Send multipart HTML/plain-text emails with attachments in PHP over native SMTP (STARTTLS, implicit TLS, AUTH PLAIN/LOGIN, proxy support) without PHPMailer.',
            'keywords' => 'PHP SMTP email without PHPMailer, native PHP SMTP STARTTLS, PHP send email attachment zero dependencies, PHP Mailer class',
            'related' => ['Retry', 'File', 'View', 'Env'],
        ],
        'Request' => [
            'description' => 'Immutable PHP HTTP request wrapper with typed getters (int, float, bool, date), maxBytes-capped JSON/body decoding, trusted proxy IP and upload access.',
            'keywords' => 'PHP typed HTTP request, PHP Request without Symfony, PHP maxBytes json body DoS, PHP trusted proxy X-Forwarded-For, PHP Request class',
            'related' => ['Response', 'Validator', 'Webhook', 'RateLimiter'],
        ],
        'Response' => [
            'description' => 'Immutable PHP HTTP response builder for JSON, HTML, redirects, streaming downloads and hardened cookies (HttpOnly, Secure, SameSite=Lax) via send().',
            'keywords' => 'PHP immutable HTTP response, PHP streaming file download, PHP secure cookie SameSite HttpOnly, PHP JSON response helper',
            'related' => ['Request', 'SecurityHeaders', 'Session', 'View'],
        ],
        'Session' => [
            'description' => 'Hardened PHP session manager with explicit start(), HttpOnly/SameSite/Secure cookies, fixation regeneration, idle timeout, flash data and old() input.',
            'keywords' => 'secure PHP session manager, PHP session idle timeout, PHP session fixation regenerate, PHP flash data old input, PHP Session class',
            'related' => ['Csrf', 'Flash', 'Response', 'SecurityHeaders'],
        ],
        'Csrf' => [
            'description' => 'Session-bound anti-CSRF token generation and constant-time verification for PHP POST, PUT, PATCH and DELETE requests with form fields and headers.',
            'keywords' => 'PHP CSRF token protection, PHP anti-CSRF hash_equals, PHP form CSRF field, zero dependency PHP Csrf class',
            'related' => ['Session', 'Request', 'BotDetection', 'FormBuilder'],
        ],
        'View' => [
            'description' => 'Isolated PHP template renderer confined to a base directory (blocks path traversal and symlinks), with layouts, partials and context-safe HTML escaping.',
            'keywords' => 'PHP native template engine, isolated PHP view renderer, PHP template path traversal protection, PHP layouts partials without Twig',
            'related' => ['Str', 'Response', 'FormBuilder', 'Breadcrumbs'],
        ],
        'Url' => [
            'description' => 'Build RFC 3986 query URLs, resolve canonical URLs against trusted hosts and validate local redirects (isLocal) to prevent open-redirect attacks in PHP.',
            'keywords' => 'PHP prevent open redirect, PHP URL builder query string, PHP trusted host URL, PHP isLocal redirect check, PHP Url helper',
            'related' => ['Response', 'Request', 'HttpClient', 'Paginator'],
        ],
        'SecurityHeaders' => [
            'description' => 'Send hardened PHP security headers in one call: per-request CSP nonce, HSTS, X-Frame-Options, nosniff, COOP, CORP, Referrer and Permissions-Policy.',
            'keywords' => 'PHP Content Security Policy nonce, PHP HSTS security headers, PHP X-Frame-Options Permissions-Policy, A+ security headers PHP',
            'related' => ['Response', 'Session', 'ErrorHandler', 'Csrf'],
        ],
        'BotDetection' => [
            'description' => 'Invisible, privacy-friendly PHP anti-bot protection for public forms using honeypots and HMAC submission timing checks without CAPTCHAs or tracking.',
            'keywords' => 'PHP honeypot anti-bot, PHP form spam protection without CAPTCHA, PHP HMAC submission timing check, PHP BotDetection class',
            'related' => ['Csrf', 'RateLimiter', 'Request', 'FormBuilder'],
        ],
        'Breadcrumbs' => [
            'description' => 'Build hierarchical breadcrumb trails in PHP and emit Schema.org BreadcrumbList JSON-LD for search engines while keeping HTML markup in your templates.',
            'keywords' => 'PHP breadcrumbs JSON-LD, Schema.org BreadcrumbList PHP, SEO breadcrumbs generator PHP, PHP Breadcrumbs helper',
            'related' => ['View', 'Url', 'Paginator', 'Str'],
        ],
        'Flash' => [
            'description' => 'One-time PHP flash messages (success, warning, error, info) across POST-Redirect-GET flows, stored in Session and returned as pure arrays for templates.',
            'keywords' => 'PHP flash messages POST redirect GET, PHP session flash alerts, PHP Flash utility class',
            'related' => ['Session', 'Response', 'View', 'Csrf'],
        ],
        'FormBuilder' => [
            'description' => 'Generate structured PHP form definitions and matching Validator rules directly from database table column metadata while keeping HTML markup in your templates.',
            'keywords' => 'PHP form builder from database schema, PHP auto generate validation rules, data-driven PHP forms, PHP FormBuilder class',
            'related' => ['Validator', 'MySQL', 'Csrf', 'View'],
        ],
        'Debug' => [
            'description' => 'Safe PHP dump() and dd() debugging utilities disabled by default in production (requires Debug::enable()) with automatic password and token redaction.',
            'keywords' => 'PHP safe dump dd, PHP var_dump mask passwords, production-safe PHP debug helper, PHP Debug class',
            'related' => ['Log', 'ErrorHandler', 'Timer', 'Serializer'],
        ],
        'Timer' => [
            'description' => 'High-precision PHP hrtime() stage profiling, peak memory tracking and statistical micro-benchmarking (min, median, p95, throughput) in a single PHP 8.3+ file.',
            'keywords' => 'PHP hrtime profiler, PHP micro benchmark p95 median, PHP memory peak tracker, PHP Timer utility',
            'related' => ['Debug', 'Csv', 'Xlsx', 'Retry'],
        ],
        'Faker' => [
            'description' => 'Zero-dependency PHP test data generator for Romania: mathematically valid CNP, CUI/CIF, IBAN, phone numbers, counties, names and seeded deterministic sequences.',
            'keywords' => 'PHP fake Romanian CNP CUI IBAN, PHP test data generator without FakerPHP, deterministic seeded Faker PHP, PHP Faker Romania',
            'related' => ['RoValidator', 'Date', 'Csv', 'Xlsx'],
        ],
    ],

    'faq' => [
        '/' => [
            [
                'q' => 'How is Foundry different from Composer packages like Symfony or Laravel helpers?',
                'a' => 'Every Foundry utility is a single, standalone PHP 8.3+ file with zero third-party or internal dependencies. You copy only the classes you need into your repository with no vendor tree to audit or upgrade, and every failure throws an explicit SPL exception instead of returning false or null.',
            ],
            [
                'q' => 'Can I read and write Excel .xlsx files in PHP without PhpSpreadsheet?',
                'a' => 'Yes. Foundry\\Xlsx streams both reading and writing using native PHP ZipArchive, XMLReader and XMLWriter in O(1) memory (~5 MB peak RAM for 100,000 rows), with built-in anti-ZIP-bomb checks and batch schema validation.',
            ],
            [
                'q' => 'Does Foundry support PHP 8.3, PHP 8.4, and PHP 8.5?',
                'a' => 'Yes. All 53 classes and 1,749 PHPUnit tests (59,980 assertions) are continuously tested in GitHub Actions across PHP 8.3, PHP 8.4, and PHP 8.5 alongside PHPStan level max (0 errors), Laravel Pint, and Rector.',
            ],
            [
                'q' => 'Does Foundry include RFC 9562 UUID v7 and HMAC webhook verification?',
                'a' => 'Yes. Foundry\\Uuid generates cryptographically random UUID v4 and time-ordered, monotonic UUID v7 with timestamp extraction and BINARY(16) conversion. Foundry\\Webhook provides replay-protected HMAC-SHA256 signing, secret rotation, Standard Webhooks v1, and GitHub/Shopify HMAC checks.',
            ],
        ],
        '/demo/' => [
            [
                'q' => 'How much RAM does Foundry\\Xlsx use to process 100,000 Excel rows?',
                'a' => 'In the live Foundry sandbox capped at 48 MB container RAM and PHP memory_limit=24M, generating, writing and batch-validating 100,000 CSV or Excel .xlsx rows peaks at around 5 MB of PHP memory.',
            ],
            [
                'q' => 'Is the live demo sandbox isolated from the host server?',
                'a' => 'Yes. The demo runs inside an unprivileged, read-only PHP 8.3-FPM Alpine container with 48 MB RAM, 0.5 CPU, all Linux capabilities dropped, and an internal-only Docker network with zero outbound internet access.',
            ],
        ],
    ],
];
