<?php

declare(strict_types=1);

/*
 * Hardened JSON/Download front controller for the isolated Foundry PHP 8.3 demo container.
 * Exposed solely behind Nginx at /demo/api/*.
 */

require __DIR__.'/bootstrap.php';

use FoundryDemo\Handlers;

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

$sendJson = static function (int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
};

try {
    if ($uri === '/demo/api/health' && ($method === 'GET' || $method === 'HEAD')) {
        $sendJson(200, Handlers::health());
    }

    if ($uri === '/demo/api/streaming/download' && $method === 'GET') {
        Handlers::streamingDownload($_GET);
        exit;
    }

    if ($method !== 'POST') {
        $sendJson(405, ['ok' => false, 'error' => 'Method not allowed.']);
    }

    $rawBody = (string) file_get_contents('php://input');
    if (strlen($rawBody) > 131_072) {
        $sendJson(413, ['ok' => false, 'error' => 'Request payload exceeds the 128 KB demo limit.']);
    }

    $input = [];
    if (trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            $sendJson(400, ['ok' => false, 'error' => 'JSON body must be an object.']);
        }
        $input = $decoded;
    }

    $clientKey = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'demo');

    $response = match ($uri) {
        '/demo/api/fail-loudly' => Handlers::failLoudly($input),
        '/demo/api/romania' => Handlers::romania($input),
        '/demo/api/streaming' => Handlers::streaming($input),
        '/demo/api/security' => Handlers::security($input),
        '/demo/api/pipeline' => Handlers::pipeline($input, $clientKey),
        default => null,
    };

    if ($response === null) {
        $sendJson(404, ['ok' => false, 'error' => 'Unknown demo endpoint.']);
    }

    $sendJson(200, $response);
} catch (JsonException) {
    $sendJson(400, ['ok' => false, 'error' => 'Malformed JSON request body.']);
} catch (Throwable $e) {
    error_log('foundry-demo ['.$uri.']: '.$e::class.': '.$e->getMessage());
    $sendJson(500, ['ok' => false, 'error' => 'Internal demo error.']);
}
