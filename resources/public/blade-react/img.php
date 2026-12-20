<?php
// Blade React Bridge image optimizer: resize + WebP, cached, originals untouched.
$u = (string)($_GET['u'] ?? '');
$w = max(64, min(1920, (int)($_GET['w'] ?? 1200)));
$path = urldecode((string)parse_url($u, PHP_URL_PATH));
if (!$path || str_contains($path, '..') || !preg_match('/\.(jpe?g|png|webp)$/i', $path)) { http_response_code(404); exit; }
$public = dirname(__DIR__);
$file = $public . $path;
if (!is_file($file) || !extension_loaded('gd')) { http_response_code(404); exit; }
$webp = function_exists('imagewebp');
$cacheDir = dirname($public) . '/storage/app/blade-react/img';
$cache = $cacheDir . '/' . sha1($path.'|'.$w.'|'.filemtime($file)) . ($webp ? '.webp' : '.jpg');
if (!is_file($cache)) {
    $info = @getimagesize($file);
    if (!$info) { http_response_code(404); exit; }
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file),
        default => false,
    };
    if (!$img) { http_response_code(404); exit; }
    if ($info[0] > $w) $img = imagescale($img, $w, (int)round($info[1]*$w/$info[0]), IMG_BILINEAR_FIXED);
    @mkdir($cacheDir, 0775, true);
    $webp ? imagewebp($img, $cache, 75) : imagejpeg($img, $cache, 78);
    imagedestroy($img);
}
header('Content-Type: ' . ($webp ? 'image/webp' : 'image/jpeg'));
header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . filesize($cache));
readfile($cache);
