<?php
// Blade React Bridge CSS/JS optimizer: minify + gzip, cached, originals untouched.
$u = (string)($_GET['u'] ?? '');
$path = urldecode((string)parse_url($u, PHP_URL_PATH));
if (!$path || str_contains($path, '..') || !preg_match('/\.(css|js)$/i', $path)) { http_response_code(404); exit; }
$public = dirname(__DIR__);
$file = $public . $path;
if (!is_file($file)) { http_response_code(404); exit; }
$isCss = str_ends_with(strtolower($path), '.css');
$cacheDir = dirname($public) . '/storage/app/blade-react/assets';
$cache = $cacheDir . '/' . sha1($path.'|'.filemtime($file)) . ($isCss ? '.css' : '.js');
if (!is_file($cache)) {
    $code = (string)file_get_contents($file);
    if ($isCss) {
        $dir = rtrim(dirname($path), '/') . '/';
        $code = preg_replace_callback('/url\(\s*(["\']?)([^)"\']+)\1\s*\)/i', function ($m) use ($dir) {
            $x = trim($m[2]);
            if (preg_match('#^(https?:)?//#i', $x) || str_starts_with($x, 'data:') || str_starts_with($x, '/') || str_starts_with($x, '#')) return $m[0];
            return 'url(' . $dir . $x . ')';
        }, $code);
        $code = preg_replace('#/\*.*?\*/#s', '', $code);
        $code = preg_replace('/\s+/', ' ', $code);
        $code = preg_replace('/\s*([{}:;,>])\s*/', '$1', $code);
        $code = str_replace(';}', '}', $code);
    } else {
        $code = preg_replace('/^[ \t]+/m', '', $code);
        $code = preg_replace("/\n{2,}/", "\n", $code);
    }
    @mkdir($cacheDir, 0775, true);
    @file_put_contents($cache, trim($code), LOCK_EX);
}
$body = (string)file_get_contents($cache);
header('Content-Type: ' . ($isCss ? 'text/css' : 'application/javascript') . '; charset=UTF-8');
header('Cache-Control: public, max-age=31536000, immutable');
if (function_exists('gzencode') && str_contains((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip')) {
    $body = gzencode($body, 9);
    header('Content-Encoding: gzip');
    header('Vary: Accept-Encoding');
}
header('Content-Length: ' . strlen($body));
echo $body;
