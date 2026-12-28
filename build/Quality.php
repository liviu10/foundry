<?php

declare(strict_types=1);

namespace FoundrySite;

use SimpleXMLElement;

/**
 * Collects real PHPUnit, Pint, PHPStan, and CI workflow metrics at build time.
 * Never fabricates numbers: reads live JUnit XML output (or falls back to static
 * token scanning of library/tests/ when vendor/ is not installed).
 */
final class Quality
{
    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $requiredExtensions
     * @return array{
     *     source: string,
     *     test_files: int,
     *     tests: int,
     *     assertions: ?int,
     *     passed: ?int,
     *     errors: int,
     *     failures: int,
     *     skipped: int,
     *     exit_code: ?int,
     *     status: string,
     *     phpstan_level: ?string,
     *     pint_passed: ?bool,
     *     php_version: string,
     *     checked_at: string,
     *     ci_url: string,
     *     ci_workflow: ?string,
     *     missing_extensions: list<string>,
     * }
     */
    public static function collect(
        array $config,
        array $requiredExtensions = [],
        ?string $junitPath = null,
        bool $skipTests = false,
    ): array {
        $root = dirname((string) $config['source_dir'], 2);
        $libraryDir = dirname((string) $config['source_dir']);
        $testsDir = $libraryDir.'/tests';
        $testFiles = glob($testsDir.'/*Test.php') ?: [];
        sort($testFiles);

        $missingExtensions = [];
        foreach (array_unique($requiredExtensions) as $ext) {
            if (! extension_loaded($ext)) {
                $missingExtensions[] = $ext;
            }
        }
        sort($missingExtensions);

        $ciWorkflow = is_file($root.'/.github/workflows/ci.yml') ? 'ci.yml' : null;
        $repoUrl = rtrim((string) $config['repo_url'], '/');
        $ciUrl = $ciWorkflow !== null ? "{$repoUrl}/actions/workflows/{$ciWorkflow}" : "{$repoUrl}/actions";

        $phpstanLevel = self::readPhpstanLevel($libraryDir.'/phpstan.neon');
        $pintPassed = $skipTests ? null : self::runPint($libraryDir);

        $base = [
            'source' => 'static',
            'test_files' => count($testFiles),
            'tests' => self::countStaticTests($testFiles),
            'assertions' => null,
            'passed' => null,
            'errors' => 0,
            'failures' => 0,
            'skipped' => 0,
            'exit_code' => null,
            'status' => 'configured',
            'phpstan_level' => $phpstanLevel,
            'pint_passed' => $pintPassed,
            'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'checked_at' => date('Y-m-d'),
            'ci_url' => $ciUrl,
            'ci_workflow' => $ciWorkflow,
            'missing_extensions' => $missingExtensions,
        ];

        if ($junitPath !== null && is_file($junitPath)) {
            $parsed = self::parseJunit($junitPath, null);
            if ($parsed !== null) {
                return array_merge($base, $parsed);
            }
        }

        if (! $skipTests) {
            $phpunitBin = $libraryDir.'/vendor/bin/phpunit';
            $phpunitCfg = $libraryDir.'/phpunit.xml.dist';
            if (is_file($phpunitBin) && is_file($phpunitCfg)) {
                $run = self::runPhpunit($libraryDir, $phpunitBin, $phpunitCfg);
                if ($run !== null) {
                    return array_merge($base, $run);
                }
            }
        }

        return $base;
    }

    /**
     * @return array{
     *     source: string,
     *     tests: int,
     *     assertions: int,
     *     passed: int,
     *     errors: int,
     *     failures: int,
     *     skipped: int,
     *     exit_code: ?int,
     *     status: string,
     * }|null
     */
    private static function runPhpunit(string $libraryDir, string $phpunitBin, string $phpunitCfg): ?array
    {
        $tmpJunit = tempnam(sys_get_temp_dir(), 'foundry-junit-');
        if ($tmpJunit === false) {
            return null;
        }

        try {
            $cmd = [PHP_BINARY, $phpunitBin, '-c', $phpunitCfg, '--log-junit', $tmpJunit, '--no-progress'];
            $exitCode = self::execProcess($cmd, $libraryDir);
            if (! is_file($tmpJunit) || filesize($tmpJunit) === 0) {
                return null;
            }

            return self::parseJunit($tmpJunit, $exitCode);
        } finally {
            if (is_file($tmpJunit)) {
                @unlink($tmpJunit);
            }
        }
    }

    /**
     * @return array{
     *     source: string,
     *     tests: int,
     *     assertions: int,
     *     passed: int,
     *     errors: int,
     *     failures: int,
     *     skipped: int,
     *     exit_code: ?int,
     *     status: string,
     * }|null
     */
    private static function parseJunit(string $path, ?int $exitCode): ?array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $xml instanceof SimpleXMLElement) {
            return null;
        }

        $suite = $xml->getName() === 'testsuite' ? $xml : ($xml->testsuite[0] ?? null);
        if (! $suite instanceof SimpleXMLElement) {
            return null;
        }

        $tests = (int) ($suite['tests'] ?? 0);
        $assertions = (int) ($suite['assertions'] ?? 0);
        $errors = (int) ($suite['errors'] ?? 0);
        $failures = (int) ($suite['failures'] ?? 0);
        $skipped = (int) ($suite['skipped'] ?? 0);
        $passed = max(0, $tests - $errors - $failures - $skipped);

        $cleanPass = $tests > 0 && $errors === 0 && $failures === 0 && ($exitCode === null || $exitCode === 0);
        $status = $cleanPass ? 'passing' : ($passed > 0 ? 'partial' : 'failing');

        return [
            'source' => 'junit',
            'tests' => $tests,
            'assertions' => $assertions,
            'passed' => $passed,
            'errors' => $errors,
            'failures' => $failures,
            'skipped' => $skipped,
            'exit_code' => $exitCode,
            'status' => $status,
        ];
    }

    private static function runPint(string $libraryDir): ?bool
    {
        $pintBin = $libraryDir.'/vendor/bin/pint';
        if (! is_file($pintBin)) {
            return null;
        }

        $exitCode = self::execProcess([PHP_BINARY, $pintBin, '--test'], $libraryDir);

        return $exitCode !== null ? $exitCode === 0 : null;
    }

    private static function readPhpstanLevel(string $neonPath): ?string
    {
        if (! is_file($neonPath)) {
            return null;
        }
        $raw = (string) file_get_contents($neonPath);
        if (preg_match('/^\s*level:\s*([^\s#]+)/m', $raw, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /** @param  list<string>  $files */
    private static function countStaticTests(array $files): int
    {
        $count = 0;
        foreach ($files as $file) {
            $tokens = token_get_all((string) file_get_contents($file));
            $n = count($tokens);
            for ($i = 0; $i < $n; $i++) {
                if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                    continue;
                }
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && str_starts_with($tokens[$j][1], 'test')) {
                        $count++;
                    }
                    break;
                }
            }
        }

        return $count;
    }

    /** @param  list<string>  $cmd */
    private static function execProcess(array $cmd, string $cwd): ?int
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes, $cwd);
        if (! is_resource($proc)) {
            return null;
        }
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($proc);
    }
}
