<?php

declare(strict_types=1);

namespace FoundryDemo;

use DateTime;
use DateTimeImmutable;
use Foundry\BotDetection;
use Foundry\Cast;
use Foundry\Crypt;
use Foundry\Csv;
use Foundry\Date;
use Foundry\Debug;
use Foundry\Encoding;
use Foundry\Faker;
use Foundry\FormBuilder;
use Foundry\Json;
use Foundry\Log;
use Foundry\Money;
use Foundry\Number;
use Foundry\Paginator;
use Foundry\RateLimiter;
use Foundry\Regex;
use Foundry\RoValidator;
use Foundry\SQLite;
use Foundry\SecurityHeaders;
use Foundry\Serializer;
use Foundry\Str;
use Foundry\Timer;
use Foundry\Token;
use Foundry\Url;
use Foundry\Validator;
use Foundry\Xlsx;
use Foundry\Xml;
use Foundry\Zip;
use Throwable;
use ZipArchive;

/**
 * Pure handlers for the 5 live Foundry demo scenarios.
 * Every scenario executes real classes from library/src/ with strict input bounds
 * and returns the classes used, exact PHP snippet, result payload, and runtime telemetry.
 */
final class Handlers
{
    /** @var array<string, string> class name => docs path */
    private const array CLASS_DOCS = [
        'BotDetection' => '/docs/bot-detection/',
        'Cast' => '/docs/cast/',
        'Crypt' => '/docs/crypt/',
        'Csv' => '/docs/csv/',
        'Date' => '/docs/date/',
        'Debug' => '/docs/debug/',
        'Encoding' => '/docs/encoding/',
        'Faker' => '/docs/faker/',
        'FormBuilder' => '/docs/form-builder/',
        'Json' => '/docs/json/',
        'Log' => '/docs/log/',
        'Money' => '/docs/money/',
        'Number' => '/docs/number/',
        'Paginator' => '/docs/paginator/',
        'RateLimiter' => '/docs/rate-limiter/',
        'Regex' => '/docs/regex/',
        'RoValidator' => '/docs/ro-validator/',
        'SQLite' => '/docs/sqlite/',
        'SecurityHeaders' => '/docs/security-headers/',
        'Serializer' => '/docs/serializer/',
        'Str' => '/docs/str/',
        'Timer' => '/docs/timer/',
        'Token' => '/docs/token/',
        'Url' => '/docs/url/',
        'Validator' => '/docs/validator/',
        'Xlsx' => '/docs/xlsx/',
        'Xml' => '/docs/xml/',
        'Zip' => '/docs/zip/',
    ];

    /** @return array<string, mixed> */
    public static function health(): array
    {
        return [
            'ok' => true,
            'runtime' => self::runtimeMeta(),
        ];
    }

    /**
     * Demo 1: Native PHP vs. Foundry ("Fail loudly, never silently").
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function failLoudly(array $input): array
    {
        $timer = Timer::start();
        $case = self::strParam($input, 'case', 'date', 32);
        $raw = self::strParam($input, 'value', '', 512);

        $result = match ($case) {
            'cast' => self::failLoudlyCast($raw !== '' ? $raw : '12abc'),
            'money' => self::failLoudlyMoney($raw !== '' ? $raw : '100.00', self::intParam($input, 'parts', 3, 2, 12)),
            'json' => self::failLoudlyJson($raw !== '' ? $raw : '{"invoice": 42, "total": 199.99,}'),
            'number' => self::failLoudlyNumber($raw !== '' ? $raw : '1.234,50'),
            'encoding' => self::failLoudlyEncoding($raw !== '' ? $raw : "Constan\u{0163}a \u{015F}i Ia\u{015F}i (cedilla \u{015E}/\u{0162})"),
            default => self::failLoudlyDate($raw !== '' ? $raw : '31.02.2026'),
        };

        $timing = $timer->stop();

        return [
            'ok' => true,
            'scenario' => 'fail-loudly',
            'case' => $result['case'],
            'classes' => self::classRefs([...$result['classes'], 'Timer']),
            'input' => $result['input'],
            'native' => $result['native'],
            'foundry' => $result['foundry'],
            'code' => $result['code'],
            'timing' => self::timingMeta($timing),
            'runtime' => self::runtimeMeta(),
        ];
    }

    /**
     * Demo 2: Enterprise Romania (Faker + RoValidator + Validator + Date holidays/working days + Str).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function romania(array $input): array
    {
        $timer = Timer::start();
        $action = self::strParam($input, 'action', 'generate', 32);

        if ($action === 'workdays') {
            $startStr = self::strParam($input, 'start_date', '24.04.2026', 32);
            $days = self::intParam($input, 'days', 10, 1, 90);

            try {
                $start = Date::parse($startStr, Date::RO_DATE);
            } catch (Throwable $e) {
                $timing = $timer->stop();

                return [
                    'ok' => false,
                    'error' => $e->getMessage(),
                    'classes' => self::classRefs(['Date', 'Timer']),
                    'code' => "\$start = Date::parse(\$input, 'd.m.Y');\n\$deadline = Date::addWorkingDays(\$start, {$days});",
                    'timing' => self::timingMeta($timing),
                    'runtime' => self::runtimeMeta(),
                ];
            }

            $deadline = Date::addWorkingDays($start, $days);
            $calendarDays = Date::diffInDays($start, $deadline);

            $skippedHolidays = [];
            $weekends = 0;
            $cursor = $start->modify('+1 day');
            while ($cursor <= $deadline) {
                $iso = $cursor->format('Y-m-d');
                $yearHolidays = Date::holidays((int) $cursor->format('Y'));
                if (isset($yearHolidays[$iso])) {
                    $skippedHolidays[] = [
                        'date' => Date::format($cursor, 'j F Y'),
                        'iso' => $iso,
                        'name' => $yearHolidays[$iso],
                        'weekend' => Date::isWeekend($cursor),
                    ];
                } elseif (Date::isWeekend($cursor)) {
                    $weekends++;
                }
                $cursor = $cursor->modify('+1 day');
            }

            $year = (int) $start->format('Y');
            $easter = Date::orthodoxEaster($year);
            $timing = $timer->stop();

            return [
                'ok' => true,
                'scenario' => 'romania',
                'action' => 'workdays',
                'classes' => self::classRefs(['Date', 'Timer']),
                'start' => Date::format($start, 'l, j F Y'),
                'deadline' => Date::format($deadline, 'l, j F Y'),
                'deadline_ro' => Date::format($deadline, Date::RO_DATE),
                'working_days' => $days,
                'calendar_days' => $calendarDays,
                'weekends_skipped' => $weekends,
                'holidays_skipped' => $skippedHolidays,
                'orthodox_easter' => Date::format($easter, 'j F Y'),
                'total_holidays_in_year' => count(Date::holidays($year)),
                'code' => <<<PHP
                    \$start = Date::parse('{$startStr}', Date::RO_DATE);
                    \$deadline = Date::addWorkingDays(\$start, {$days});
                    \$holidays = Date::holidays({$year});
                    \$easter = Date::orthodoxEaster({$year});
                    PHP,
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        }

        if ($action === 'validate') {
            $data = [
                'cnp' => self::strParam($input, 'cnp', '', 64),
                'cui' => self::strParam($input, 'cui', '', 64),
                'iban' => self::strParam($input, 'iban', '', 64),
                'phone' => self::strParam($input, 'phone', '', 64),
                'email' => self::strParam($input, 'email', '', 120),
            ];

            $validator = new Validator($data, [
                'cnp' => ['required', 'cnp' => RoValidator::cnp(...)],
                'cui' => ['required', 'cui' => RoValidator::cui(...)],
                'iban' => ['required', 'iban' => RoValidator::iban(...)],
                'phone' => ['required', 'phone' => RoValidator::phone(...)],
                'email' => 'required|email|max:120',
            ]);

            $cnpInfo = null;
            $cnpError = null;
            if ($data['cnp'] !== '') {
                try {
                    $info = RoValidator::cnpInfo($data['cnp']);
                    $cnpInfo = [
                        'birthDate' => Date::format($info['birthDate'], 'j F Y'),
                        'age' => Date::age($info['birthDate']),
                        'sex' => $info['sex'] ?? 'Foreign resident',
                        'county' => $info['county'],
                        'foreigner' => $info['foreigner'],
                    ];
                } catch (Throwable $e) {
                    $cnpError = $e->getMessage();
                }
            }

            $normalizedPhone = null;
            if (RoValidator::phone($data['phone'])) {
                $normalizedPhone = RoValidator::normalizePhone($data['phone']);
            }

            $masked = [
                'cnp' => $data['cnp'] !== '' ? Str::mask($data['cnp'], '*', 3, -3) : '',
                'iban' => $data['iban'] !== '' ? Str::mask(preg_replace('/\s+/', '', $data['iban']) ?? $data['iban'], '*', 4, -4) : '',
                'email' => $data['email'] !== '' ? Str::mask($data['email'], '*', 2, max(1, (int) strpos($data['email'], '@') - 2)) : '',
            ];

            $timing = $timer->stop();

            return [
                'ok' => true,
                'scenario' => 'romania',
                'action' => 'validate',
                'classes' => self::classRefs(['RoValidator', 'Validator', 'Date', 'Str', 'Timer']),
                'passes' => $validator->passes(),
                'checks' => [
                    'cnp' => RoValidator::cnp($data['cnp']),
                    'cui' => RoValidator::cui($data['cui']),
                    'iban' => RoValidator::iban($data['iban']),
                    'phone' => RoValidator::phone($data['phone']),
                ],
                'errors' => $validator->errors(),
                'codes' => $validator->codes(),
                'cnp_info' => $cnpInfo,
                'cnp_error' => $cnpError,
                'normalized_phone' => $normalizedPhone,
                'masked' => $masked,
                'code' => <<<'PHP'
                    $validator = new Validator($data, [
                        'cnp'   => ['required', 'cnp' => RoValidator::cnp(...)],
                        'cui'   => ['required', 'cui' => RoValidator::cui(...)],
                        'iban'  => ['required', 'iban' => RoValidator::iban(...)],
                        'phone' => ['required', 'phone' => RoValidator::phone(...)],
                        'email' => 'required|email|max:120',
                    ]);
                    $info = RoValidator::cnpInfo($data['cnp']);
                    $phone = RoValidator::normalizePhone($data['phone']);
                    $maskedIban = Str::mask($iban, '*', 4, -4);
                    PHP,
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        }

        // Default action: deterministic generation via Faker
        $seed = self::intParam($input, 'seed', 42, 1, 999999);
        $faker = new Faker($seed);
        $person = $faker->person();
        $company = $faker->company();
        $iban = $faker->iban();
        $info = RoValidator::cnpInfo($person['cnp']);
        $timing = $timer->stop();

        return [
            'ok' => true,
            'scenario' => 'romania',
            'action' => 'generate',
            'classes' => self::classRefs(['Faker', 'RoValidator', 'Date', 'Str', 'Timer']),
            'seed' => $seed,
            'person' => [
                'name' => $person['name'],
                'sex' => $person['sex'],
                'birthDate' => Date::format($person['birthDate'], 'j F Y'),
                'age' => Date::age($person['birthDate']),
                'cnp' => $person['cnp'],
                'email' => $person['email'],
                'phone' => $person['phone'],
                'normalized_phone' => RoValidator::normalizePhone($person['phone']),
                'address' => $person['address']['full'],
                'county_code' => $info['county'],
            ],
            'company' => [
                'name' => $company['name'],
                'cui' => $company['cui'],
                'iban' => $iban,
                'masked_iban' => Str::mask($iban, '*', 4, -4),
            ],
            'code' => <<<PHP
                \$faker = new Faker(seed: {$seed});
                \$person = \$faker->person();
                \$company = \$faker->company();
                \$iban = \$faker->iban();
                \$info = RoValidator::cnpInfo(\$person['cnp']);
                PHP,
            'timing' => self::timingMeta($timing),
            'runtime' => self::runtimeMeta(),
        ];
    }

    /**
     * Demo 3: High-throughput streaming CSV & Excel (.xlsx) benchmark on modest resources.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function streaming(array $input): array
    {
        $action = self::strParam($input, 'action', 'benchmark', 32);

        if ($action === 'inspect') {
            return self::streamingInspect(self::strParam($input, 'csv', '', 65536));
        }

        $format = self::strParam($input, 'format', 'csv', 16) === 'xlsx' ? 'xlsx' : 'csv';
        $rows = self::intParam($input, 'rows', 10000, 1000, 100000);

        $tmpDir = self::makeTempDir('stream');
        $filePath = $tmpDir.'/benchmark.'.$format;

        $timer = Timer::start();
        $memBefore = memory_get_usage(false);

        try {
            $faker = new Faker(seed: 2026);
            $header = ['invoice_no', 'client_name', 'issued_at', 'amount', 'status', 'note'];
            $statuses = ['PAID', 'PENDING', 'OVERDUE'];
            $injectedErrors = 0;
            $formulaCount = 0;

            $writer = $format === 'xlsx'
                ? Xlsx::writer($filePath, header: $header, sheet: 'Invoices')
                : Csv::writer($filePath, header: $header);

            for ($i = 1; $i <= $rows; $i++) {
                $isBadRow = ($i % 250 === 0);
                $isFormulaRow = ($i % 500 === 0);
                if ($isBadRow) {
                    $injectedErrors++;
                }
                if ($isFormulaRow) {
                    $formulaCount++;
                }

                $writer->add([
                    'INV-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                    $faker->name(),
                    $isBadRow ? '31.02.2026' : sprintf('%02d.%02d.2026', ($i % 28) + 1, ($i % 12) + 1),
                    $isBadRow ? 'not-a-number' : number_format((($i * 37) % 95000) / 100 + 10, 2, '.', ''),
                    $statuses[$i % 3],
                    $isFormulaRow ? '=HYPERLINK("https://evil.example","Click")' : 'Standard invoice',
                ]);
            }
            $writer->close();
            $writeSeconds = $timer->lap('write');

            $fileBytes = (int) filesize($filePath);

            // Inspect raw formula-neutralized line for CSV proof
            $formulaSample = null;
            if ($format === 'csv') {
                $fh = fopen($filePath, 'rb');
                if ($fh !== false) {
                    while (($line = fgets($fh)) !== false) {
                        if (str_contains($line, 'HYPERLINK')) {
                            $formulaSample = trim($line);
                            break;
                        }
                    }
                    fclose($fh);
                }
            } else {
                $formulaSample = 'Stored as XML inline string (<t>), never as <f> formula element.';
            }

            $schema = [
                'invoice_no' => ['required' => true, 'max' => 20],
                'client_name' => ['required' => true, 'max' => 100],
                'issued_at' => ['required' => true, 'type' => 'date', 'format' => 'd.m.Y'],
                'amount' => ['required' => true, 'type' => 'decimal', 'scale' => 2, 'decimal' => '.'],
                'status' => ['required' => true, 'in' => $statuses],
                'note' => ['max' => 120],
            ];

            $validRows = 0;
            $validationErrors = 0;
            $batches = 0;
            $sampleErrors = [];
            $sampleRows = [];

            $importer = $format === 'xlsx'
                ? Xlsx::import(['benchmark.xlsx' => $filePath], $schema, batchSize: 2000)
                : Csv::import(['benchmark.csv' => $filePath], $schema, batchSize: 2000);

            foreach ($importer as $batch) {
                $batches++;
                $validRows += count($batch['rows']);
                $validationErrors += count($batch['errors']);
                if (count($sampleRows) < 3) {
                    foreach (array_slice($batch['rows'], 0, 3 - count($sampleRows)) as $r) {
                        $sampleRows[] = $r['data'];
                    }
                }
                if (count($sampleErrors) < 4) {
                    foreach (array_slice($batch['errors'], 0, 4 - count($sampleErrors)) as $err) {
                        $sampleErrors[] = $err;
                    }
                }
            }
            $importSeconds = $timer->lap('import');
            $timing = $timer->stop();

            $totalSeconds = max(0.0001, $timing['seconds']);
            $rowsPerSec = (int) round($rows / $totalSeconds);
            $importRowsPerSec = (int) round($rows / max(0.0001, $importSeconds));
            $memAfter = memory_get_usage(false);
            $peakMb = round($timing['peakMemory'] / 1048576, 2);

            $targetRows = 1_000_000;
            $factor = $targetRows / $rows;
            $extrapolated = [
                'target_rows' => $targetRows,
                'scale_factor' => round($factor, 2),
                'write_formatted' => Timer::format($writeSeconds * $factor),
                'import_formatted' => Timer::format($importSeconds * $factor),
                'total_formatted' => Timer::format($totalSeconds * $factor),
                'file_size' => Number::fileSize((int) round($fileBytes * $factor)),
                'peak_memory_mb' => $peakMb,
                'note' => 'Linear projection from this run inside the 0.5 CPU / 48 MB RAM container. Real-world throughput and memory vary with CPU speed and throttling, disk I/O (NVMe vs. HDD/tmpfs), column count and cell length, validation rules (e.g. regex or cross-file unique tracking), database write batching, and concurrent load.',
            ];

            $classList = $format === 'xlsx'
                ? ['Xlsx', 'Faker', 'Timer', 'Number']
                : ['Csv', 'Faker', 'Timer', 'Number'];

            $cls = $format === 'xlsx' ? 'Xlsx' : 'Csv';

            return [
                'ok' => true,
                'scenario' => 'streaming',
                'action' => 'benchmark',
                'format' => $format,
                'classes' => self::classRefs($classList),
                'metrics' => [
                    'rows_total' => $rows,
                    'rows_valid' => $validRows,
                    'rows_invalid' => max(0, $rows - $validRows),
                    'validation_errors' => $validationErrors,
                    'batches' => $batches,
                    'batch_size' => 2000,
                    'file_bytes' => $fileBytes,
                    'file_size' => Number::fileSize($fileBytes),
                    'write_ms' => round($writeSeconds * 1000, 1),
                    'import_ms' => round($importSeconds * 1000, 1),
                    'total_ms' => round($totalSeconds * 1000, 1),
                    'write_formatted' => Timer::format($writeSeconds),
                    'import_formatted' => Timer::format($importSeconds),
                    'total_formatted' => Timer::format($totalSeconds),
                    'rows_per_sec' => $rowsPerSec,
                    'import_rows_per_sec' => $importRowsPerSec,
                    'memory_delta_kb' => max(0, (int) round(($memAfter - $memBefore) / 1024)),
                    'memory_peak_mb' => $peakMb,
                    'memory_limit' => (string) ini_get('memory_limit'),
                    'formulas_neutralized' => $formulaCount,
                    'formula_sample' => $formulaSample,
                ],
                'extrapolation' => $extrapolated,
                'sample_rows' => $sampleRows,
                'sample_errors' => $sampleErrors,
                'download_url' => '/demo/api/streaming/download?format='.$format.'&rows='.min(2000, $rows),
                'code' => <<<PHP
                    \$timer = Timer::start();
                    \$out = {$cls}::writer(\$path, header: ['invoice_no', 'client_name', 'issued_at', 'amount', 'status', 'note']);
                    for (\$i = 1; \$i <= {$rows}; \$i++) {
                        \$out->add([/* streamed row */]);
                    }
                    \$out->close();

                    foreach ({$cls}::import(['benchmark.{$format}' => \$path], \$schema, batchSize: 2000) as \$batch) {
                        // O(1) memory: persist \$batch['rows'], log \$batch['errors'] (zero PII)
                    }
                    PHP,
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        } finally {
            self::removeTempDir($tmpDir);
        }
    }

    /**
     * Streams a real zero-dependency .xlsx or .csv file generated on the fly.
     *
     * @param  array<string, mixed>  $query
     */
    public static function streamingDownload(array $query): void
    {
        $format = self::strParam($query, 'format', 'xlsx', 16) === 'csv' ? 'csv' : 'xlsx';
        $rows = self::intParam($query, 'rows', 1000, 10, 5000);

        $tmpDir = self::makeTempDir('dl');
        $filePath = $tmpDir.'/foundry-demo.'.$format;

        try {
            $faker = new Faker(seed: 2026);
            $header = ['invoice_no', 'client_name', 'issued_at', 'amount', 'status', 'note'];
            $statuses = ['PAID', 'PENDING', 'OVERDUE'];

            $writer = $format === 'xlsx'
                ? Xlsx::writer($filePath, header: $header, sheet: 'Foundry Demo')
                : Csv::writer($filePath, header: $header);

            for ($i = 1; $i <= $rows; $i++) {
                $writer->add([
                    'INV-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                    $faker->name(),
                    sprintf('%02d.%02d.2026', ($i % 28) + 1, ($i % 12) + 1),
                    number_format((($i * 37) % 95000) / 100 + 10, 2, '.', ''),
                    $statuses[$i % 3],
                    $i === 5 ? '=HYPERLINK("https://evil.example","Neutralized")' : 'Generated by Foundry without dependencies',
                ]);
            }
            $writer->close();

            $filename = "foundry-demo-{$rows}.{$format}";
            if ($format === 'xlsx') {
                Xlsx::downloadFile($filePath, $filename);
            } else {
                Csv::downloadFile($filePath, $filename);
            }
        } finally {
            self::removeTempDir($tmpDir);
        }
    }

    /**
     * Demo 4: Security & Defense-in-Depth Sandbox (Crypt, Token, Xml, Log, Zip).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function security(array $input): array
    {
        $timer = Timer::start();
        $sub = self::strParam($input, 'sub', 'crypt', 32);
        $mode = self::strParam($input, 'mode', 'attack', 32);

        $result = match ($sub) {
            'token' => self::securityToken($mode),
            'xml' => self::securityXml($mode),
            'log' => self::securityLog(self::strParam($input, 'message', '', 300)),
            'zip' => self::securityZip(),
            'serializer' => self::securitySerializer(),
            'url' => self::securityUrl(),
            'headers' => self::securityHeaders(),
            'regex' => self::securityRegex(),
            'debug' => self::securityDebug(),
            default => self::securityCrypt($mode, self::strParam($input, 'plaintext', 'RO49AAAA1B31007593840000', 160)),
        };

        $timing = $timer->stop();

        return [
            'ok' => true,
            'scenario' => 'security',
            'sub' => $result['sub'],
            'mode' => $result['mode'],
            'classes' => self::classRefs([...$result['classes'], 'Timer']),
            'blocked' => $result['blocked'],
            'summary' => $result['summary'],
            'native' => $result['native'],
            'details' => $result['details'],
            'code' => $result['code'],
            'timing' => self::timingMeta($timing),
            'runtime' => self::runtimeMeta(),
        ];
    }

    /**
     * Demo 5: Zero-Boilerplate Web & Data Pipeline (SQLite :memory:, Paginator, FormBuilder, Validator, BotDetection, RateLimiter).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function pipeline(array $input, string $clientKey = 'demo'): array
    {
        $timer = Timer::start();
        $action = self::strParam($input, 'action', 'query', 32);

        if ($action === 'bot') {
            $mode = self::strParam($input, 'mode', 'human', 32);
            $secret = 'foundry-demo-bot-secret-key-32-bytes-minimum';
            $bot = new BotDetection($secret, minSeconds: 3, maxSeconds: 3600);
            $issuedAt = 1_700_000_000;
            $token = $bot->token('contact', $issuedAt);

            [$payload, $verifyAt, $attackDesc] = match ($mode) {
                'too_fast' => [['website' => '', '_form_time' => $token], $issuedAt + 1, 'Submitted 1s after render (minSeconds = 3)'],
                'honeypot' => [['website' => 'https://spam-bot.example', '_form_time' => $token], $issuedAt + 12, 'Hidden honeypot field filled by automated bot'],
                'forged' => [['website' => '', '_form_time' => substr($token, 0, -4).'XXXX'], $issuedAt + 12, 'HMAC timestamp token tampered in transit'],
                default => [['website' => '', '_form_time' => $token], $issuedAt + 8, 'Legitimate human submission (8s elapsed, empty honeypot)'],
            };

            $reason = $bot->reason($payload, 'contact', $verifyAt);
            $blocked = $reason !== null;
            $exception = null;
            if ($blocked) {
                try {
                    $bot->check($payload, 'contact', $verifyAt);
                } catch (Throwable $e) {
                    $exception = $e::class.': '.$e->getMessage();
                }
            }

            $timing = $timer->stop();

            return [
                'ok' => true,
                'scenario' => 'pipeline',
                'action' => 'bot',
                'classes' => self::classRefs(['BotDetection', 'Timer']),
                'mode' => $mode,
                'description' => $attackDesc,
                'blocked' => $blocked,
                'reason' => $reason,
                'exception' => $exception,
                'code' => <<<'PHP'
                    $bot = new BotDetection($secret, minSeconds: 3);
                    $token = $bot->token('contact');          // HMAC-signed timestamp
                    $bot->check($_POST, 'contact');           // checks honeypot + elapsed time + HMAC
                    PHP,
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        }

        if ($action === 'ratelimit') {
            $rlDir = sys_get_temp_dir().'/foundry-demo-rl';
            if (! is_dir($rlDir)) {
                @mkdir($rlDir, 0o770, true);
            }
            $limiter = new RateLimiter($rlDir);
            $key = 'demo:'.hash('sha256', $clientKey);
            $max = 5;
            $decay = 30;
            $reset = (bool) ($input['reset'] ?? false);

            if ($reset) {
                $limiter->clear($key);
                $allowed = true;
                $exception = null;
            } else {
                $allowed = true;
                $exception = null;
                try {
                    $limiter->enforce($key, $max, $decay);
                } catch (Throwable $e) {
                    $allowed = false;
                    $exception = $e::class.': '.$e->getMessage();
                }
            }

            $attempts = $limiter->attempts($key);
            $remaining = $limiter->remaining($key, $max);
            $retryAfter = $allowed ? 0 : $limiter->availableIn($key);
            $timing = $timer->stop();

            return [
                'ok' => true,
                'scenario' => 'pipeline',
                'action' => 'ratelimit',
                'classes' => self::classRefs(['RateLimiter', 'Timer']),
                'allowed' => $allowed,
                'reset' => $reset,
                'attempts' => $attempts,
                'max_attempts' => $max,
                'remaining' => $remaining,
                'retry_after' => $retryAfter,
                'decay_seconds' => $decay,
                'exception' => $exception,
                'code' => <<<'PHP'
                    $limiter = new RateLimiter('/tmp/foundry-demo-rl');
                    $limiter->enforce('demo:client-ip', maxAttempts: 5, decaySeconds: 30);
                    // On 6th hit within 30s -> throws RuntimeException; availableIn() gives retry seconds
                    PHP,
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        }

        // Default action: SQLite :memory: + Paginator + FormBuilder + Validator
        $db = new SQLite(':memory:', create: true);
        $db->execute('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL, city TEXT NOT NULL, balance REAL NOT NULL DEFAULT 0)');

        $faker = new Faker(seed: 101);
        $seedRows = [];
        for ($i = 1; $i <= 48; $i++) {
            $p = $faker->person();
            $seedRows[] = [
                'name' => $p['name'],
                'email' => $p['email'],
                'city' => $p['address']['city'],
                'balance' => round((($i * 173) % 49500) / 100 + 25, 2),
            ];
        }
        $db->insertMany('clients', $seedRows);

        $sortable = ['name' => 'name', 'city' => 'city', 'balance' => 'balance'];
        $requestedSort = self::strParam($input, 'sort', 'name', 64);
        $requestedOrder = self::strParam($input, 'order', 'asc', 16);
        $search = self::strParam($input, 'search', '', 80);
        $page = self::intParam($input, 'page', 1, 1, 20);

        $pager = Paginator::fromRequest(
            ['search' => $search, 'sort' => $requestedSort, 'order' => $requestedOrder, 'page' => (string) $page, 'per_page' => '6'],
            sortable: $sortable,
            defaultSort: 'name',
            defaultOrder: 'asc',
            perPage: 6,
            maxPerPage: 20,
        );

        [$whereSql, $whereParams] = $pager->searchCondition(['name', 'email', 'city']);
        $sql = "SELECT id, name, email, city, balance FROM clients WHERE {$whereSql} ORDER BY ".$pager->orderBy();
        $result = $db->paginate($sql, $whereParams, $pager->page, $pager->perPage);

        $columns = $db->fetchAll('PRAGMA table_info(clients)');
        $form = FormBuilder::fromSqlite($columns)
            ->except('id')
            ->addRules('email', 'email');

        $sortSanitized = $requestedSort !== '' && ! isset($sortable[$requestedSort]);
        $timing = $timer->stop();

        return [
            'ok' => true,
            'scenario' => 'pipeline',
            'action' => 'query',
            'classes' => self::classRefs(['SQLite', 'Paginator', 'FormBuilder', 'Validator', 'Faker', 'Timer']),
            'query' => [
                'requested_sort' => $requestedSort,
                'effective_sort' => $pager->sort,
                'effective_order' => $pager->order,
                'sort_rejected' => $sortSanitized,
                'sql' => $sql,
                'params' => $whereParams,
            ],
            'pagination' => [
                'page' => $result['page'],
                'pages' => $result['pages'],
                'total' => $result['total'],
                'per_page' => $result['per_page'],
            ],
            'items' => $result['items'],
            'form_builder' => [
                'fields' => $form->fields(),
                'rules' => $form->rules(),
            ],
            'code' => <<<'PHP'
                $db = new SQLite(':memory:', create: true);
                $pager = Paginator::fromRequest($_GET, sortable: ['name' => 'name', 'city' => 'city', 'balance' => 'balance'], defaultSort: 'name');
                [$where, $params] = $pager->searchCondition(['name', 'email', 'city']);
                $result = $db->paginate("SELECT id, name, email, city, balance FROM clients WHERE {$where} ORDER BY ".$pager->orderBy(), $params, $pager->page, 6);
                $form = FormBuilder::fromSqlite($db->fetchAll('PRAGMA table_info(clients)'))->except('id')->addRules('email', 'email');
                PHP,
            'timing' => self::timingMeta($timing),
            'runtime' => self::runtimeMeta(),
        ];
    }

    // ------------------------------------------------------------------ Demo 1 helpers

    /** @return array<string, mixed> */
    private static function failLoudlyDate(string $raw): array
    {
        $nativeDt = DateTime::createFromFormat('d.m.Y', $raw);
        $nativeResult = $nativeDt instanceof DateTime
            ? $nativeDt->format('Y-m-d').' (silently rolled over!)'
            : 'false (no exception thrown)';

        try {
            $parsed = Date::parse($raw, Date::RO_DATE);
            $foundry = [
                'status' => 'valid',
                'value' => Date::format($parsed, 'l, j F Y').' (DB: '.Date::toDb($parsed).')',
                'pii_safe' => true,
            ];
        } catch (Throwable $e) {
            $foundry = [
                'status' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'pii_safe' => ! str_contains($e->getMessage(), $raw),
            ];
        }

        return [
            'case' => 'date',
            'classes' => ['Date'],
            'input' => $raw,
            'native' => [
                'expression' => "DateTime::createFromFormat('d.m.Y', ".var_export($raw, true).')',
                'result' => $nativeResult,
                'pitfall' => 'Native createFromFormat() rolls 31.02.2026 into 2026-03-03 without throwing.',
            ],
            'foundry' => $foundry,
            'code' => "\$date = Date::parse(".var_export($raw, true).", 'd.m.Y');",
        ];
    }

    /** @return array<string, mixed> */
    private static function failLoudlyCast(string $raw): array
    {
        $nativeInt = (int) $raw;

        try {
            $strictInt = Cast::toInt($raw);
            $foundry = [
                'status' => 'valid',
                'value' => (string) $strictInt.' (strict int)',
                'pii_safe' => true,
            ];
        } catch (Throwable $e) {
            $foundry = [
                'status' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'pii_safe' => ! str_contains($e->getMessage(), $raw),
            ];
        }

        return [
            'case' => 'cast',
            'classes' => ['Cast'],
            'input' => $raw,
            'native' => [
                'expression' => '(int) '.var_export($raw, true),
                'result' => (string) $nativeInt,
                'pitfall' => "PHP silently casts '12abc' to 12 and '' to 0, corrupting IDs and quantities.",
            ],
            'foundry' => $foundry,
            'code' => '$id = Cast::toInt('.var_export($raw, true).');',
        ];
    }

    /** @return array<string, mixed> */
    private static function failLoudlyMoney(string $raw, int $parts): array
    {
        $floatVal = (float) $raw;
        $nativeSum = sprintf('%.17g', 0.1 + 0.2);
        $nativePart = round($floatVal / $parts, 2);
        $nativeRecombined = round($nativePart * $parts, 2);
        $nativeDrift = round($floatVal - $nativeRecombined, 2);

        if (! extension_loaded('bcmath')) {
            $foundry = [
                'status' => 'exception',
                'exception' => 'RuntimeException',
                'message' => 'bcmath extension is required on this PHP runtime.',
                'pii_safe' => true,
            ];
        } else {
            try {
                $exactSum = Money::add('0.10', '0.20');
                $installments = Money::allocate($raw, $parts);
                $totalCheck = Money::sum($installments);
                $foundry = [
                    'status' => 'valid',
                    'value' => "0.10 + 0.20 = '{$exactSum}' | {$parts} installments: [".implode(', ', $installments)."] (sum = {$totalCheck})",
                    'pii_safe' => true,
                ];
            } catch (Throwable $e) {
                $foundry = [
                    'status' => 'exception',
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'pii_safe' => ! str_contains($e->getMessage(), $raw),
                ];
            }
        }

        return [
            'case' => 'money',
            'classes' => ['Money'],
            'input' => "{$raw} / {$parts} installments",
            'native' => [
                'expression' => "0.1 + 0.2 & round({$floatVal} / {$parts}, 2) * {$parts}",
                'result' => "0.1 + 0.2 = {$nativeSum} | {$parts} x {$nativePart} = {$nativeRecombined} (lost: {$nativeDrift})",
                'pitfall' => 'IEEE-754 floats lose pennies on installment splits and accumulate rounding errors.',
            ],
            'foundry' => $foundry,
            'code' => "Money::add('0.10', '0.20');\nMoney::allocate(".var_export($raw, true).", {$parts});",
        ];
    }

    /** @return array<string, mixed> */
    private static function failLoudlyJson(string $raw): array
    {
        $native = json_decode($raw, true);
        $nativeResult = $native === null
            ? 'null (was input literal "null", or broken JSON?)'
            : json_encode($native, JSON_UNESCAPED_UNICODE);

        try {
            $decoded = Json::decode($raw);
            $foundry = [
                'status' => 'valid',
                'value' => Json::encode($decoded),
                'pii_safe' => true,
            ];
        } catch (Throwable $e) {
            $foundry = [
                'status' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'pii_safe' => ! str_contains($e->getMessage(), $raw),
            ];
        }

        return [
            'case' => 'json',
            'classes' => ['Json'],
            'input' => $raw,
            'native' => [
                'expression' => 'json_decode($input, true)',
                'result' => (string) $nativeResult,
                'pitfall' => 'Without JSON_THROW_ON_ERROR, invalid JSON silently returns null.',
            ],
            'foundry' => $foundry,
            'code' => '$data = Json::decode($input);',
        ];
    }

    /** @return array<string, mixed> */
    private static function failLoudlyNumber(string $raw): array
    {
        $nativeFloat = (float) $raw;

        try {
            $parsed = Number::parse($raw);
            $normalized = Number::normalize($raw);
            $foundry = [
                'status' => 'valid',
                'value' => "float: {$parsed} | normalized: '{$normalized}' | formatted: ".Number::format($parsed),
                'pii_safe' => true,
            ];
        } catch (Throwable $e) {
            $foundry = [
                'status' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'pii_safe' => ! str_contains($e->getMessage(), $raw),
            ];
        }

        return [
            'case' => 'number',
            'classes' => ['Number'],
            'input' => $raw,
            'native' => [
                'expression' => '(float) '.var_export($raw, true),
                'result' => (string) $nativeFloat,
                'pitfall' => "Casting European format '1.234,50' with (float) silently truncates it to 1.234!",
            ],
            'foundry' => $foundry,
            'code' => "\$val = Number::parse(".var_export($raw, true).");\n\$norm = Number::normalize(".var_export($raw, true).');',
        ];
    }

    /** @return array<string, mixed> */
    private static function failLoudlyEncoding(string $raw): array
    {
        $win1250 = Encoding::fromUtf8($raw, 'Windows-1250');
        $nativeBroken = @mb_convert_encoding($win1250, 'UTF-8', 'ISO-8859-1');
        $fixed = Encoding::fixRomanianDiacritics(Encoding::ensureUtf8($win1250, 'Windows-1250'));

        return [
            'case' => 'encoding',
            'classes' => ['Encoding'],
            'input' => $raw,
            'native' => [
                'expression' => "mb_convert_encoding(\$win1250Bytes, 'UTF-8', 'ISO-8859-1')",
                'result' => $nativeBroken.' (mojibake / wrong diacritics)',
                'pitfall' => 'mbstring does not support Windows-1250 and silently replaces or corrupts Romanian diacritics.',
            ],
            'foundry' => [
                'status' => 'valid',
                'value' => $fixed.' (valid UTF-8 with comma-below ș/ț)',
                'pii_safe' => true,
            ],
            'code' => "\$utf8 = Encoding::ensureUtf8(\$win1250Bytes, 'Windows-1250');\n\$clean = Encoding::fixRomanianDiacritics(\$utf8);",
        ];
    }

    // ------------------------------------------------------------------ Demo 3 custom inspect

    /** @return array<string, mixed> */
    private static function streamingInspect(string $csvText): array
    {
        $timer = Timer::start();
        if (trim($csvText) === '') {
            $csvText = "invoice_no;client_name;issued_at;amount;status;note\n"
                ."INV-0001;Elena Popescu;15.03.2026;1250.50;PAID;Normal row\n"
                ."INV-0002;Ion Șerban;31.02.2026;abc;PAID;Invalid date & amount\n"
                ."INV-0003;Maria Stan;20.04.2026;499.00;PENDING;=HYPERLINK(\"https://evil.test\",\"Click\")\n";
        }

        $tmpDir = self::makeTempDir('inspect');
        $path = $tmpDir.'/custom.csv';
        try {
            file_put_contents($path, $csvText);
            $rows = [];
            $errors = [];
            $schema = [
                'invoice_no' => ['required' => true, 'max' => 30],
                'client_name' => ['required' => true, 'max' => 100],
                'issued_at' => ['required' => true, 'type' => 'date', 'format' => ['d.m.Y', 'Y-m-d']],
                'amount' => ['required' => true, 'type' => 'decimal', 'scale' => 2, 'decimal' => '.'],
                'status' => ['required' => true, 'in' => ['PAID', 'PENDING', 'OVERDUE']],
                'note' => ['max' => 150],
            ];

            foreach (Csv::import(['upload.csv' => $path], $schema, batchSize: 500) as $batch) {
                foreach ($batch['rows'] as $r) {
                    if (count($rows) < 20) {
                        $rows[] = $r['data'];
                    }
                }
                foreach ($batch['errors'] as $e) {
                    if (count($errors) < 20) {
                        $errors[] = $e;
                    }
                }
            }
            $timing = $timer->stop();

            return [
                'ok' => true,
                'scenario' => 'streaming',
                'action' => 'inspect',
                'classes' => self::classRefs(['Csv', 'Timer']),
                'valid_count' => count($rows),
                'error_count' => count($errors),
                'sample_rows' => $rows,
                'sample_errors' => $errors,
                'code' => "foreach (Csv::import(['upload.csv' => \$path], \$schema, batchSize: 500) as \$batch) { ... }",
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        } catch (Throwable $e) {
            $timing = $timer->stop();

            return [
                'ok' => false,
                'scenario' => 'streaming',
                'action' => 'inspect',
                'classes' => self::classRefs(['Csv', 'Timer']),
                'error' => $e::class.': '.$e->getMessage(),
                'code' => "foreach (Csv::import(['upload.csv' => \$path], \$schema, batchSize: 500) as \$batch) { ... }",
                'timing' => self::timingMeta($timing),
                'runtime' => self::runtimeMeta(),
            ];
        } finally {
            self::removeTempDir($tmpDir);
        }
    }

    // ------------------------------------------------------------------ Demo 4 helpers

    /** @return array<string, mixed> */
    private static function securityCrypt(string $mode, string $plaintext): array
    {
        $keyOld = Crypt::generateKey();
        $keyNew = Crypt::generateKey();
        $ciphertext = Crypt::encrypt($plaintext, $keyOld, context: 'client.iban');

        if ($mode === 'rotate') {
            $decrypted = Crypt::decrypt($ciphertext, [$keyNew, $oldKey = $keyOld], context: 'client.iban');
            $rawNewKey = random_bytes(32);
            $rawOldKey = random_bytes(32);
            $iv = random_bytes(16);
            $nativeCt = openssl_encrypt($plaintext, 'aes-256-cbc', $rawOldKey, OPENSSL_RAW_DATA, $iv);
            $nativeWithNewKey = @openssl_decrypt((string) $nativeCt, 'aes-256-cbc', $rawNewKey, OPENSSL_RAW_DATA, $iv);

            return [
                'sub' => 'crypt',
                'mode' => 'rotate',
                'classes' => ['Crypt'],
                'blocked' => false,
                'summary' => 'Key rotation succeeded: ciphertext encrypted with previous key decrypted seamlessly via [$newKey, $oldKey].',
                'native' => [
                    'call' => "openssl_decrypt(\$ct, 'aes-256-cbc', \$newKey, OPENSSL_RAW_DATA, \$iv)",
                    'outcome' => $nativeWithNewKey === false ? 'false (all old rows instantly unreadable!)' : 'corrupted garbage bytes',
                    'cost' => 'Rotating a single hardcoded APP_KEY breaks every existing encrypted row unless you orchestrate downtime migrations — so teams often never rotate leaked keys.',
                ],
                'details' => [
                    'ciphertext_preview' => substr($ciphertext, 0, 44).'...',
                    'decrypted' => $decrypted,
                    'context' => 'client.iban',
                ],
                'code' => "\$ct = Crypt::encrypt(\$iban, \$oldKey, context: 'client.iban');\n\$plain = Crypt::decrypt(\$ct, [\$newKey, \$oldKey], context: 'client.iban');",
            ];
        }

        if ($mode === 'context_swap') {
            $rawKey = random_bytes(32);
            $iv = random_bytes(16);
            $nativeCt = openssl_encrypt($plaintext, 'aes-256-cbc', $rawKey, OPENSSL_RAW_DATA, $iv);
            $nativeSwapped = openssl_decrypt((string) $nativeCt, 'aes-256-cbc', $rawKey, OPENSSL_RAW_DATA, $iv);

            try {
                Crypt::decrypt($ciphertext, $keyOld, context: 'client.cnp');
                $msg = 'Unexpected success';
            } catch (Throwable $e) {
                $msg = $e::class.': '.$e->getMessage();
            }

            return [
                'sub' => 'crypt',
                'mode' => 'context_swap',
                'classes' => ['Crypt'],
                'blocked' => true,
                'summary' => 'Context-swap attack blocked: ciphertext bound to "client.iban" cannot be decrypted under "client.cnp".',
                'native' => [
                    'call' => "openssl_decrypt(\$ibanCiphertextMovedToCnpCol, 'aes-256-cbc', \$key, ...)",
                    'outcome' => 'Silently decrypted: '.(string) $nativeSwapped.' (accepted in wrong column!)',
                    'cost' => 'Without AAD context binding, an attacker or bug moving ciphertext between DB columns/users decrypts it cleanly (confused-deputy vulnerability).',
                ],
                'details' => [
                    'encrypt_context' => 'client.iban',
                    'decrypt_context' => 'client.cnp',
                    'exception' => $msg,
                ],
                'code' => "\$ct = Crypt::encrypt(\$iban, \$key, context: 'client.iban');\nCrypt::decrypt(\$ct, \$key, context: 'client.cnp'); // throws!",
            ];
        }

        // Default: tamper ciphertext (flip 1 character)
        $rawKey = random_bytes(32);
        $iv = random_bytes(16);
        $nativeCt = (string) openssl_encrypt($plaintext, 'aes-256-cbc', $rawKey, OPENSSL_RAW_DATA, $iv);
        // Flip 1 bit in the first block (CBC malleability: corrupts block 1 & flips bit in block 2 while passing PKCS#7 padding!)
        $nativeTampered = $nativeCt;
        $nativeTampered[0] = chr(ord($nativeTampered[0]) ^ 0x01);
        $nativeDecrypted = @openssl_decrypt($nativeTampered, 'aes-256-cbc', $rawKey, OPENSSL_RAW_DATA, $iv);
        $safeTail = is_string($nativeDecrypted)
            ? preg_replace('/[^\x20-\x7E]/', '?', substr($nativeDecrypted, -8))
            : null;
        $origTail = substr($plaintext, -8);
        $nativePreview = is_string($nativeDecrypted)
            ? "Silently returned corrupted plaintext (".strlen($nativeDecrypted)." bytes, tail silently altered '{$origTail}' -> '{$safeTail}') — NO exception!"
            : 'false (no exception; vulnerable to padding-oracle probing)';

        $last = substr($ciphertext, -1);
        $tampered = substr($ciphertext, 0, -1).($last === 'A' ? 'B' : 'A');
        try {
            Crypt::decrypt($tampered, $keyOld, context: 'client.iban');
            $msg = 'Unexpected success';
        } catch (Throwable $e) {
            $msg = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'crypt',
            'mode' => 'tamper',
            'classes' => ['Crypt'],
            'blocked' => true,
            'summary' => 'AES-256-GCM authentication tag rejected a 1-character modification in the ciphertext.',
            'native' => [
                'call' => "openssl_decrypt(\$tamperedCbc, 'aes-256-cbc', \$key, OPENSSL_RAW_DATA, \$iv)",
                'outcome' => $nativePreview,
                'cost' => 'Naive AES-CBC without HMAC has no integrity check: attackers can flip bits in decrypted amounts/IBANs or run padding-oracle attacks to recover plaintext.',
            ],
            'details' => [
                'original_tail' => '...'.substr($ciphertext, -12),
                'tampered_tail' => '...'.substr($tampered, -12),
                'exception' => $msg,
            ],
            'code' => "\$ct = Crypt::encrypt(\$iban, \$key, context: 'client.iban');\n// flip 1 char in \$ct\nCrypt::decrypt(\$tampered, \$key, context: 'client.iban'); // throws!",
        ];
    }

    /** @return array<string, mixed> */
    private static function securityToken(string $mode): array
    {
        $secret = 'foundry-demo-jwt-secret-key-at-least-32-bytes!';
        $now = 1_700_000_000;
        $jwt = Token::sign(['sub' => 42, 'role' => 'auditor'], $secret, ttl: 300, now: $now);

        if ($mode === 'valid') {
            $claims = Token::verify($jwt, $secret, now: $now + 10);

            return [
                'sub' => 'token',
                'mode' => 'valid',
                'classes' => ['Token'],
                'blocked' => false,
                'summary' => 'Valid HS256 JWT verified in constant time with mandatory expiration.',
                'native' => [
                    'call' => "\$sig === hash_hmac('sha256', \$data, \$secret)",
                    'outcome' => 'Works, but non-constant-time === comparison leaks signature bytes via timing and forgets exp/nbf checks.',
                    'cost' => 'Hand-rolled JWT verification routinely misses hash_equals(), exp enforcement, and algorithm pinning.',
                ],
                'details' => [
                    'token_preview' => substr($jwt, 0, 48).'...',
                    'claims' => $claims,
                ],
                'code' => "\$jwt = Token::sign(['sub' => 42, 'role' => 'auditor'], \$secret, ttl: 300);\n\$claims = Token::verify(\$jwt, \$secret);",
            ];
        }

        if ($mode === 'expired') {
            try {
                Token::verify($jwt, $secret, now: $now + 360);
                $msg = 'Unexpected success';
            } catch (Throwable $e) {
                $msg = $e::class.': '.$e->getMessage();
            }

            return [
                'sub' => 'token',
                'mode' => 'expired',
                'classes' => ['Token'],
                'blocked' => true,
                'summary' => 'Expired JWT rejected automatically (exp is mandatory in Token::sign).',
                'native' => [
                    'call' => "hash_equals(hash_hmac('sha256', \$payload, \$secret), \$sig)",
                    'outcome' => 'Returns TRUE forever — signature is still valid 6 minutes (or 6 years!) later.',
                    'cost' => 'Leaked password-reset links, magic logins, or webhook tokens remain exploitable indefinitely without enforced expiration.',
                ],
                'details' => ['ttl_seconds' => 300, 'verified_after_seconds' => 360, 'exception' => $msg],
                'code' => "Token::verify(\$jwt, \$secret, now: \$issuedAt + 360); // throws!",
            ];
        }

        // Default: alg:none downgrade attack
        $parts = explode('.', $jwt);
        $fakeHeader = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=');
        $fakePayload = rtrim(strtr(base64_encode('{"sub":42,"role":"admin"}'), '+/', '-_'), '=');
        $forged = $fakeHeader.'.'.$fakePayload.'.';
        $naiveDecoded = json_decode((string) base64_decode(strtr($fakePayload, '-_', '+/')), true);
        try {
            Token::verify($forged, $secret, now: $now + 5);
            $msg = 'Unexpected success';
        } catch (Throwable $e) {
            $msg = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'token',
            'mode' => 'alg_none',
            'classes' => ['Token'],
            'blocked' => true,
            'summary' => 'Classic JWT "alg: none" signature-bypass attack rejected immediately.',
            'native' => [
                'call' => "if (\$hdr['alg'] === 'none') return json_decode(base64_decode(\$parts[1]), true);",
                'outcome' => 'Silently accepted forged admin claims: '.json_encode($naiveDecoded).' with EMPTY signature!',
                'cost' => 'Trusting the attacker-controlled JWT header algorithm allows full authentication bypass / privilege escalation to admin.',
            ],
            'details' => [
                'forged_header' => '{"alg":"none","typ":"JWT"}',
                'exception' => $msg,
            ],
            'code' => "// Replace JWT header with alg:none, escalate role to admin, strip signature\nToken::verify(\$forgedJwt, \$secret); // throws!",
        ];
    }

    /** @return array<string, mixed> */
    private static function securityXml(string $mode): array
    {
        if ($mode === 'schema_pii') {
            $tmpDir = self::makeTempDir('xsd');
            try {
                $xsdPath = $tmpDir.'/invoice.xsd';
                file_put_contents($xsdPath, <<<'XSD'
                    <?xml version="1.0" encoding="UTF-8"?>
                    <xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
                      <xs:element name="Invoice">
                        <xs:complexType>
                          <xs:sequence>
                            <xs:element name="CustomerId" type="xs:integer"/>
                          </xs:sequence>
                        </xs:complexType>
                      </xs:element>
                    </xs:schema>
                    XSD);

                $sensitiveCnp = '1960101123456-INVALID';
                $xml = "<Invoice><CustomerId>{$sensitiveCnp}</CustomerId></Invoice>";

                // Native libxml error output (leaks the raw CNP directly into logs!)
                $prev = libxml_use_internal_errors(true);
                libxml_clear_errors();
                $nativeDoc = new \DOMDocument;
                $nativeDoc->loadXML($xml);
                $nativeDoc->schemaValidate($xsdPath);
                $nativeErrors = libxml_get_errors();
                $nativeRawMsg = isset($nativeErrors[0]) ? trim($nativeErrors[0]->message) : 'Validation failed';
                libxml_clear_errors();
                libxml_use_internal_errors($prev);

                $doc = Xml::document($xml);
                $errors = Xml::schemaErrors($doc, $xsdPath);

                return [
                    'sub' => 'xml',
                    'mode' => 'schema_pii',
                    'classes' => ['Xml'],
                    'blocked' => true,
                    'summary' => 'XSD validation failed and Foundry masked the sensitive document value from libxml errors.',
                    'native' => [
                        'call' => '$dom->schemaValidate($xsd); libxml_get_errors()[0]->message;',
                        'outcome' => 'LEAKED PII verbatim: '.$nativeRawMsg,
                        'cost' => 'Native libxml echoes the rejected XML value (CNP, IBAN, tax ID) straight into application logs, Sentry, and API responses — a direct GDPR violation.',
                    ],
                    'details' => [
                        'submitted_value' => $sensitiveCnp,
                        'schema_errors' => $errors,
                        'value_redacted' => ! str_contains(json_encode($errors) ?: '', '1960101123456'),
                    ],
                    'code' => "\$doc = Xml::document(\$xml);\n\$errors = Xml::schemaErrors(\$doc, 'invoice.xsd'); // values masked as '?'",
                ];
            } finally {
                self::removeTempDir($tmpDir);
            }
        }

        $xxe = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><Invoice><Note>&xxe;</Note></Invoice>';
        try {
            Xml::document($xxe);
            $msg = 'Unexpected success';
        } catch (Throwable $e) {
            $msg = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'xml',
            'mode' => 'xxe',
            'classes' => ['Xml'],
            'blocked' => true,
            'summary' => 'XXE / Billion Laughs attack blocked: DOCTYPE declarations and network entity loading are disabled by default.',
            'native' => [
                'call' => '$dom->loadXML($xml, LIBXML_NOENT); // or simplexml_load_string()',
                'outcome' => 'Parses DOCTYPE silently (returns DOMDocument, no exception); with LIBXML_NOENT it reads local files (/etc/passwd) or expands entity bombs.',
                'cost' => 'XXE leads to arbitrary server file disclosure (.env, keys, /etc/passwd), SSRF, or instant DoS via Billion Laughs entity expansion.',
            ],
            'details' => [
                'payload' => '<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>...',
                'exception' => $msg,
            ],
            'code' => 'Xml::document($xmlWithDoctype); // allowDoctype is false by default -> throws!',
        ];
    }

    /** @return array<string, mixed> */
    private static function securityLog(string $customMessage): array
    {
        $tmpDir = self::makeTempDir('log');
        try {
            $logPath = $tmpDir.'/demo.log';
            $logger = new Log($logPath, minLevel: 'info', channel: 'demo');
            $msg = $customMessage !== ''
                ? $customMessage
                : "Login failed for CNP 1900517420010\n[2026-12-28 00:00:00] demo.INFO Forged admin login";

            $ctx = [
                'password' => 'SuperSecret!2026',
                'authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.secret',
                'api_token' => 'sk_live_987654321',
                'user_id' => 42,
            ];

            $nativeLine = '[2026-12-28 12:00:00] demo.WARNING '.$msg.' '.json_encode($ctx);

            $logger->warning($msg, $ctx);
            $written = trim((string) file_get_contents($logPath));

            return [
                'sub' => 'log',
                'mode' => 'redaction',
                'classes' => ['Log'],
                'blocked' => true,
                'summary' => 'Sensitive context keys, Bearer tokens, Romanian CNPs, and newline log-injection attempts were automatically redacted/escaped.',
                'native' => [
                    'call' => "error_log(\$msg . ' ' . json_encode(\$ctx)) // or file_put_contents()",
                    'outcome' => 'Wrote 2 LINES (forged fake admin entry!) + leaked password, Bearer token, API key & CNP in plain text: '.$nativeLine,
                    'cost' => 'Plain-text passwords/tokens/CNPs land in log aggregators and backups (credential leak + GDPR breach), while raw newlines let attackers forge audit trail entries.',
                ],
                'details' => [
                    'raw_line_count' => substr_count($written, "\n") + 1,
                    'sanitized_log_line' => $written,
                    'secret_leaked' => str_contains($written, 'SuperSecret') || str_contains($written, '1900517420010') || str_contains($written, 'sk_live_'),
                ],
                'code' => <<<'PHP'
                    $log = new Log('/tmp/demo.log', minLevel: 'info', channel: 'demo');
                    $log->warning("Login failed for CNP 1900517420010\n[FAKE] Forged line", [
                        'password' => 'SuperSecret!2026',
                        'authorization' => 'Bearer eyJ...',
                        'api_token' => 'sk_live_987654321',
                    ]);
                    PHP,
            ];
        } finally {
            self::removeTempDir($tmpDir);
        }
    }

    /** @return array<string, mixed> */
    private static function securityZip(): array
    {
        $tmpDir = self::makeTempDir('zip');
        try {
            $zipPath = $tmpDir.'/malicious.zip';
            $extractDir = $tmpDir.'/out';
            mkdir($extractDir, 0o770, true);

            $za = new ZipArchive;
            $za->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $za->addFromString('safe.txt', 'ok');
            $za->addFromString('../../etc/evil.txt', 'pwned');
            $za->close();

            // Classic PHP ZipArchive::open() truthy-int bug demonstration on missing file
            $brokenZip = new ZipArchive;
            $openReturn = $brokenZip->open($tmpDir.'/does-not-exist.zip');

            try {
                Zip::extract($zipPath, $extractDir, maxBytes: 1024 * 1024, maxEntries: 50);
                $msg = 'Unexpected success';
            } catch (Throwable $e) {
                $msg = $e::class.': '.$e->getMessage();
            }

            $filesWritten = array_values(array_diff(scandir($extractDir) ?: [], ['.', '..']));

            return [
                'sub' => 'zip',
                'mode' => 'zip_slip',
                'classes' => ['Zip'],
                'blocked' => true,
                'summary' => 'Zip-slip path traversal ("../../etc/evil.txt") detected before extraction; 0 files written to disk.',
                'native' => [
                    'call' => 'if ($zip->open($path)) { $zip->extractTo($dir); }',
                    'outcome' => 'Double trap: (1) on missing/corrupt ZIP, open() returns int '.var_export($openReturn, true).' which is TRUTHY in PHP! (2) extractTo() does not reject zip-bombs, symlinks, or unsafe paths before writing partial files.',
                    'cost' => 'Zip-slip overwrites webroot/config files (RCE), zip-bombs exhaust server disk/RAM, and if ($zip->open(...)) silently enters the success branch on failure.',
                ],
                'details' => [
                    'archive_entries' => ['safe.txt', '../../etc/evil.txt'],
                    'files_written_to_disk' => count($filesWritten),
                    'exception' => $msg,
                ],
                'code' => "Zip::extract(\$zipPath, \$extractDir, maxBytes: 1_048_576, maxEntries: 50); // validates all entries BEFORE writing!",
            ];
        } finally {
            self::removeTempDir($tmpDir);
        }
    }

    /** @return array<string, mixed> */
    private static function securitySerializer(): array
    {
        $payload = serialize((object) ['role' => 'admin', 'cmd' => 'id']);
        $nativeObj = unserialize($payload);

        try {
            Serializer::unserialize($payload);
            $msg = 'Unexpected success';
        } catch (Throwable $e) {
            $msg = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'serializer',
            'mode' => 'object_injection',
            'classes' => ['Serializer'],
            'blocked' => true,
            'summary' => 'PHP Object Injection blocked: arbitrary class instantiation is forbidden by default (allowedClasses = []).',
            'native' => [
                'call' => 'unserialize($cookieOrCachePayload)',
                'outcome' => 'Silently instantiated '.get_debug_type($nativeObj).' object and runs __wakeup() / __destruct() magic methods!',
                'cost' => 'PHP Object Injection (POP gadget chains via unserialize) is one of the highest-impact Remote Code Execution (RCE) vectors in PHP.',
            ],
            'details' => [
                'payload' => $payload,
                'native_instantiated' => get_debug_type($nativeObj),
                'exception' => $msg,
            ],
            'code' => 'Serializer::unserialize($payload); // allowedClasses defaults to [], enforces maxDepth=64 -> throws!',
        ];
    }

    /** @return array<string, mixed> */
    private static function securityUrl(): array
    {
        $attacks = ['//evil.example/login', '/\\evil.example/login', 'https://evil.example/login', 'javascript:alert(1)'];
        $naiveBypass = [];
        $foundryResults = [];
        foreach ($attacks as $u) {
            if (str_starts_with($u, '/')) {
                $naiveBypass[] = $u;
            }
            $foundryResults[$u] = Url::isLocal($u) ? 'allowed' : 'blocked';
        }

        $hostBlocked = '';
        try {
            Url::current(['foundry.insightdevhub.ro'], ['HTTP_HOST' => 'attacker.evil', 'REQUEST_URI' => '/reset', 'HTTPS' => 'on']);
        } catch (Throwable $e) {
            $hostBlocked = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'url',
            'mode' => 'open_redirect',
            'classes' => ['Url'],
            'blocked' => true,
            'summary' => 'Open Redirect bypasses ("//evil.example", "/\\evil.example") and Host Header Poisoning ("attacker.evil") rejected.',
            'native' => [
                'call' => "if (str_starts_with(\$next, '/')) header('Location: '.\$next); // + \$_SERVER['HTTP_HOST']",
                'outcome' => 'Bypassed! Both '.implode(' and ', $naiveBypass).' start with "/" -> browsers redirect to evil.example! Untrusted HTTP_HOST builds https://attacker.evil/reset.',
                'cost' => 'Open redirects enable credential phishing right off your trusted domain; Host header poisoning hijacks password-reset emails.',
            ],
            'details' => [
                'open_redirect_checks' => $foundryResults,
                'host_header_attack' => $hostBlocked,
            ],
            'code' => "Url::isLocal('//evil.example/login'); // false\nUrl::current(['foundry.insightdevhub.ro']); // rejects untrusted HTTP_HOST",
        ];
    }

    /** @return array<string, mixed> */
    private static function securityHeaders(): array
    {
        $nonce = SecurityHeaders::nonce();
        $headers = SecurityHeaders::headers([], ['HTTPS' => 'on']);

        return [
            'sub' => 'headers',
            'mode' => 'csp_nonce',
            'classes' => ['SecurityHeaders'],
            'blocked' => false,
            'summary' => 'Generated cryptographic per-request CSP nonce and full A+ defensive header suite with zero config (CSP, HSTS, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP).',
            'native' => [
                'call' => '// Default PHP response (no security headers sent)',
                'outcome' => '0 defensive headers sent: inline XSS scripts execute freely, site can be iframed (clickjacking), browsers sniff MIME types, and HTTP downgrades are allowed.',
                'cost' => 'Missing CSP & defensive headers turn minor injection bugs into full account takeovers and fail security audits (Mozilla Observatory F grade).',
            ],
            'details' => [
                'generated_nonce' => $nonce,
                'headers_emitted' => $headers,
            ],
            'code' => "SecurityHeaders::send(); // strict CSP with per-request nonce + HSTS on HTTPS\n\$nonce = SecurityHeaders::nonce(); // for <script nonce=\"...\">",
        ];
    }

    /** @return array<string, mixed> */
    private static function securityRegex(): array
    {
        $pattern = '/(a+)+$/';
        $evilInput = str_repeat('a', 40).'!';

        $nativeResult = @preg_match($pattern, $evilInput);
        $nativeErr = preg_last_error_msg();

        try {
            Regex::test($pattern, $evilInput);
            $msg = 'Unexpected success';
        } catch (Throwable $e) {
            $msg = $e::class.': '.$e->getMessage();
        }

        return [
            'sub' => 'regex',
            'mode' => 'redos',
            'classes' => ['Regex'],
            'blocked' => true,
            'summary' => 'PCRE backtrack-limit exhaustion caught and converted into an explicit RuntimeException instead of silent false.',
            'native' => [
                'call' => "if (!preg_match('/(a+)+$/', \$input)) { /* allow */ }",
                'outcome' => 'Returned '.var_export($nativeResult, true).' ('.$nativeErr.') — falsy! A negated "!preg_match()" security check silently PASSES the attacker through!',
                'cost' => 'ReDoS inputs hit PREG_BACKTRACK_LIMIT_ERROR and return false (same truthiness as 0 = no match), bypassing WAF/validation denylists silently.',
            ],
            'details' => [
                'pattern' => $pattern,
                'native_return' => var_export($nativeResult, true).' ('.$nativeErr.')',
                'exception' => $msg,
            ],
            'code' => "Regex::test('/(a+)+$/', str_repeat('a', 40).'!'); // throws RuntimeException on backtrack limit!",
        ];
    }

    /** @return array<string, mixed> */
    private static function securityDebug(): array
    {
        $state = [
            'user' => 'ion.popescu@example.com',
            'password' => 'ProdPass#2026!',
            'api_token' => 'sk_live_secret_998877',
            'cnp' => '1900517420010',
            'iban' => 'RO49AAAA1B31007593840000',
        ];
        $nativeDump = print_r($state, true);
        $safeExport = Debug::export($state);

        return [
            'sub' => 'debug',
            'mode' => 'safe_export',
            'classes' => ['Debug'],
            'blocked' => true,
            'summary' => 'Debug::dump() is disabled by default (silent no-op unless Debug::enable() is called) and Debug::export() redacts passwords, tokens, CNPs & IBANs.',
            'native' => [
                'call' => 'var_dump($state) / print_r($state, true)',
                'outcome' => 'Dumps raw credentials into HTML/API response: '.preg_replace('/\s+/', ' ', trim($nativeDump)),
                'cost' => 'A single forgotten var_dump() in production exposes live passwords, tokens and customer PII to every visitor (and crashes on circular references).',
            ],
            'details' => [
                'dump_enabled_by_default' => Debug::isEnabled(),
                'sanitized_export' => $safeExport,
                'secret_leaked' => str_contains($safeExport, 'ProdPass') || str_contains($safeExport, 'sk_live_') || str_contains($safeExport, '1900517420010'),
            ],
            'code' => "Debug::isEnabled(); // false by default in production\n\$safe = Debug::export(\$state); // masks password, api_token, cnp, iban",
        ];
    }

    // ------------------------------------------------------------------ utilities

    /**
     * @param  list<string>  $names
     * @return list<array{name: string, url: string}>
     */
    private static function classRefs(array $names): array
    {
        $out = [];
        foreach (array_unique($names) as $name) {
            if (isset(self::CLASS_DOCS[$name])) {
                $out[] = ['name' => $name, 'url' => self::CLASS_DOCS[$name]];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $timing
     * @return array{ms: float, formatted: string, peak_memory_mb: float}
     */
    private static function timingMeta(array $timing): array
    {
        $seconds = (float) ($timing['seconds'] ?? 0.0);
        $peak = (int) ($timing['peakMemory'] ?? memory_get_peak_usage(true));

        return [
            'ms' => round($seconds * 1000, 2),
            'formatted' => Timer::format($seconds),
            'peak_memory_mb' => round($peak / 1048576, 2),
        ];
    }

    /** @return array{php: string, memory_limit: string, container_profile: string} */
    private static function runtimeMeta(): array
    {
        return [
            'php' => PHP_VERSION,
            'memory_limit' => (string) ini_get('memory_limit'),
            'container_profile' => '48 MB RAM · 0.5 CPU · read-only · no outbound network',
        ];
    }

    /** @param  array<string, mixed>  $input */
    private static function strParam(array $input, string $key, string $default, int $maxLen): string
    {
        $val = $input[$key] ?? null;
        if (! is_string($val)) {
            return $default;
        }

        return mb_substr($val, 0, $maxLen);
    }

    /** @param  array<string, mixed>  $input */
    private static function intParam(array $input, string $key, int $default, int $min, int $max): int
    {
        $val = $input[$key] ?? null;
        if (is_int($val)) {
            $n = $val;
        } elseif (is_string($val) && preg_match('/^-?\d+$/', trim($val))) {
            $n = (int) trim($val);
        } else {
            return $default;
        }

        return max($min, min($max, $n));
    }

    private static function makeTempDir(string $prefix): string
    {
        self::pruneStaleTempDirs();
        $dir = sys_get_temp_dir().'/foundry-demo-'.$prefix.'-'.bin2hex(random_bytes(6));
        mkdir($dir, 0o770, true);

        return $dir;
    }

    /** Removes orphaned foundry-demo-* temp directories older than 10 minutes (e.g. after timeout/restart). */
    private static function pruneStaleTempDirs(): void
    {
        $cutoff = time() - 600;
        $entries = glob(sys_get_temp_dir().'/foundry-demo-*') ?: [];
        foreach ($entries as $path) {
            if (basename($path) === 'foundry-demo-rl' || ! is_dir($path)) {
                continue;
            }
            $mtime = @filemtime($path);
            if ($mtime !== false && $mtime < $cutoff) {
                self::removeTempDir($path);
            }
        }
    }

    private static function removeTempDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir.'/'.$entry;
            is_dir($path) ? self::removeTempDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
