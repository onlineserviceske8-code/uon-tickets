<?php
/**
 * ProFreeHost -> Vercel API bridge.
 *
 * The browser only talks to this site's own /api/... paths, so no CORS issues.
 * This file forwards the request to the live Vercel deployment and returns the
 * exact status/body. Nothing from .env is needed here: secrets stay on Vercel.
 */

declare(strict_types=1);

// Live tickets API deployment (verified via /api/health).
$BACKEND = 'https://talanta-sports-city-tickets.vercel.app';

$requestUri = $_SERVER['REQUEST_URI'] ?? '/api/';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/api/';
if (strpos($path, '/api/') !== 0) {
    $path = '/api/' . ltrim($path, '/');
}
$query = parse_url($requestUri, PHP_URL_QUERY);
$target = $BACKEND . $path . ($query ? '?' . $query : '');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST', 'OPTIONS', 'HEAD'], true)) {
    http_response_code(405);
    header('Content-Type: application/json');
    header('Allow: GET, POST, OPTIONS, HEAD');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$body = file_get_contents('php://input');

// Preserve the visitor IP so Vercel's per-IP rate limit still works.
$forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
$clientIp = trim(explode(',', (string) $forwarded)[0]);

$skip = [
    'host', 'connection', 'content-length', 'transfer-encoding',
    'accept-encoding', 'origin', 'referer', 'cookie',
    'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto',
    'cf-connecting-ip', 'cf-ipcountry', 'user-agent', 'expect',
];

$headers = [];
if (function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        if (!in_array(strtolower($name), $skip, true)) {
            $headers[] = $name . ': ' . $value;
        }
    }
}
$headers[] = 'X-Forwarded-For: ' . $clientIp;
$headers[] = 'Accept: application/json';

if ($body !== '' && $method === 'POST') {
    $hasType = false;
    foreach ($headers as $h) {
        if (stripos($h, 'content-type:') === 0) {
            $hasType = true;
            break;
        }
    }
    if (!$hasType) {
        $headers[] = 'Content-Type: application/json';
    }
}

$status = 502;
$contentType = 'application/json';
$extraHeaders = [];
$data = false;

if (function_exists('curl_init')) {
    $ch = curl_init($target);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($curl, $header) use (&$extraHeaders) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);
            if (count($parts) === 2 && strtolower(trim($parts[0])) === 'content-disposition') {
                $extraHeaders[] = trim($parts[1]);
            }
            return $len;
        },
    ]);
    if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $data = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/json';
    $error = curl_error($ch);
    curl_close($ch);
    if ($data === false) {
        $data = json_encode(['error' => 'Upstream unavailable', 'detail' => $error]);
    }
} else {
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 30,
            'follow_location' => 1,
        ],
    ]);
    $data = @file_get_contents($target, false, $context);
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $h, $m)) {
                $status = (int) $m[1];
            }
            if (stripos($h, 'content-disposition:') === 0) {
                $extraHeaders[] = trim(substr($h, strlen('content-disposition:')));
            }
            if (stripos($h, 'content-type:') === 0) {
                $contentType = trim(substr($h, strlen('content-type:')));
            }
        }
    }
    if ($data === false) {
        $data = json_encode(['error' => 'Upstream unavailable']);
    }
}

http_response_code($status ?: 502);
header('Content-Type: ' . $contentType);
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex,nofollow');
foreach ($extraHeaders as $h) {
    header($h);
}
echo $data;
