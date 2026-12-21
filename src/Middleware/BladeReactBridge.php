<?php
namespace KullWorks\BladeReactBridge\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BladeReactBridge
{
    // BLADE_REACT_MODE: front (default) = public site only,
    // dashboard = admin/dashboard paths only, both = everywhere.
    protected function inScope(Request $request): bool
    {
        $mode = strtolower((string) config('blade-react.mode', 'front'));
        if ($mode === 'both') {
            return true;
        }
        $isDashboard = false;
        foreach ((array) config('blade-react.dashboard_paths', ['admin', 'admin/*', 'dashboard', 'dashboard/*']) as $pattern) {
            if ($request->is($pattern)) {
                $isDashboard = true;
                break;
            }
        }
        return $mode === 'dashboard' ? $isDashboard : ! $isDashboard;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->inScope($request)) {
            return $next($request);
        }

        if ($request->header('X-Blade-React') && config('blade-react.debugbar', false) === false) {
            config(['debugbar.enabled' => false]);
        }

        // The tool serves optimized copies of the site's own assets:
        // images resized + WebP, CSS/JS minified + gzipped, all with
        // long immutable cache headers. Originals are never touched.
        if ($request->is('blade-react/img')) {
            return $this->serveImage($request);
        }
        if ($request->is('blade-react/asset')) {
            return $this->serveAsset($request);
        }

        $cacheFile = $this->pageCacheFile($request);
        if ($cacheFile && is_file($cacheFile) && time() - filemtime($cacheFile) < (int) config('blade-react.page_cache', 600)) {
            $cached = str_replace('__BR_CSRF__', csrf_token(), (string) file_get_contents($cacheFile));
            return $this->pageResponse($request, $cached, true);
        }
        // SPA fragment requests never show the debug bar (it cannot update
        // across SPA navigations anyway); disabling it before rendering
        // cuts both server time and a large inline dataset per navigation.

        $response = $next($request);

        // Prefetch requests must not age session flash data (validation
        // errors, success messages) before the real navigation reads it.
        if ($request->header('X-Blade-React-Prefetch') && function_exists('session') && session()->isStarted()) {
            session()->reflash();
        }

        if ($request->boolean('__raw') || $request->header('X-No-Blade-React') || $request->header('X-Inertia')) {
            return $response;
        }

        $mode = strtolower((string) config('blade-react.mode', 'front'));
        foreach ((array) config('blade-react.except', []) as $pattern) {
            // In dashboard/both mode the dashboard paths are in scope even
            // though the default except list contains them.
            if ($mode !== 'front' && in_array($pattern, (array) config('blade-react.dashboard_paths', []), true)) {
                continue;
            }
            if ($request->is($pattern)) {
                return $response;
            }
        }

        $contentType = (string) $response->headers->get('Content-Type');
        $content = $response->getContent();
        if (! str_contains($contentType, 'text/html') || ! is_string($content) || ! str_contains($content, '</body>')) {
            return $response;
        }

        // Make page scripts inert. The React runtime executes them once,
        // after React owns the DOM, instead of the browser executing them
        // against DOM nodes that React is about to replace.
        $content = preg_replace_callback('/<script\b([^>]*)>/i', function (array $m) {
            $attrs = $m[1];
            if (str_contains($attrs, 'data-blade-react-runtime')) {
                return $m[0];
            }
            // Respect Turbo/Turbolinks opt-out: these scripts (e.g. Debugbar)
            // run once natively and must not re-run on SPA navigation.
            if (preg_match('/data-turbo(?:links)?-eval\s*=\s*([\"\'])false\1/i', $attrs)) {
                return $m[0];
            }
            if (preg_match('/\btype\s*=\s*(["\'])(.*?)\1/i', $attrs, $type)) {
                $original = strtolower(trim($type[2]));
                if (! in_array($original, ['', 'text/javascript', 'application/javascript', 'module'], true)) {
                    return $m[0]; // JSON-LD, templates, etc. stay untouched.
                }
                $attrs = preg_replace('/\btype\s*=\s*(["\']).*?\1/i', 'type="text/blade-react" data-original-type="'.e($original ?: 'text/javascript').'"', $attrs, 1);
            } else {
                $attrs .= ' type="text/blade-react" data-original-type="text/javascript"';
            }
            return '<script'.$attrs.'>';
        }, $content);

        if (! $request->header('X-Blade-React')) {
            $runtime = public_path('blade-react/runtime.js');
            $version = file_exists($runtime) ? filemtime($runtime) : time();
            $script = '<script data-blade-react-runtime src="/blade-react/runtime.js?v='.$version.'" defer></script>';
            $content = str_ireplace('</body>', $script.'</body>', $content);
        }

        if (config('blade-react.optimize_assets', true)) {
            $content = $this->rewriteAssets($content, $request);
        }

        if (config('blade-react.minify', true)) {
            $content = $this->minify($content);
        }

        if ($cacheFile && ! $response->headers->has('Set-Cookie')) {
            // Cache with CSRF tokens blanked; each visitor gets their own
            // session token injected back on serve.
            $cached = preg_replace('/(name="_token" value=")[^"]*(")/', '$1__BR_CSRF__$2', $content);
            $cached = preg_replace('/(name="csrf-token" content=")[^"]*(")/', '$1__BR_CSRF__$2', $cached);
            @mkdir(dirname($cacheFile), 0775, true);
            @file_put_contents($cacheFile, $cached, LOCK_EX);
        }
        return $this->pageResponse($request, $content, false, $response);
    }

    private function pageCacheFile(Request $request): ?string
    {
        if (! config('blade-react.page_cache', 600) || ! $request->isMethod('GET')
            || ! $request->header('X-Blade-React') || $request->boolean('__raw')
            || (function_exists('auth') && auth()->check())) {
            return null;
        }
        // Never serve or store a cached page when the session carries
        // validation errors, old input or flash messages: the cached
        // copy would silently swallow them.
        if (function_exists('session')) {
            foreach (['errors', '_old_input', 'success', 'status', 'warning', 'error'] as $flashKey) {
                if (session()->has($flashKey)) return null;
            }
        }
        // Never serve or store a cached page when the session carries
        // validation errors, old input or flash messages: the cached
        // copy would silently swallow them.
        if (function_exists('session')) {
            foreach (['errors', '_old_input', 'success', 'status', 'warning', 'error'] as $flashKey) {
                if (session()->has($flashKey)) return null;
            }
        }
        foreach ((array) config('blade-react.except', []) as $pattern) {
            if ($request->is($pattern)) return null;
        }
        return storage_path('app/blade-react/pages/'.sha1($request->fullUrl()).'.html');
    }

    private function pageResponse(Request $request, string $content, bool $hit, ?Response $response = null): Response
    {
        $response ??= new Response();

        // Compress when the server stack does not: HTML this size usually
        // shrinks 75-85%, which is the single biggest transfer saving.
        if (! $hit && config('blade-react.compress', true)
            && str_contains((string) $request->header('Accept-Encoding'), 'gzip')
            && ! $response->headers->has('Content-Encoding')
            && strlen($content) > 1024
            && function_exists('gzencode')) {
            $content = gzencode($content, 6);
            $response->headers->set('Content-Encoding', 'gzip');
            $response->headers->set('Vary', 'Accept-Encoding, X-Blade-React');
        }

        $response->setContent($content);
        $response->headers->set('X-Blade-React', '1');
        if (! $response->headers->has('Content-Encoding')) {
            $response->headers->set('Vary', 'X-Blade-React');
        }
        $response->headers->remove('Content-Length');
        $response->headers->set('X-Blade-React-Cache', $hit ? 'HIT' : 'MISS');
        return $response;
    }

    private function localPath(string $url, Request $request): ?string
    {
        $parts = parse_url(html_entity_decode($url, ENT_QUOTES));
        if (! $parts || empty($parts['path'])) return null;
        if (! empty($parts['host']) && $parts['host'] !== $request->getHost()) return null;
        $path = urldecode($parts['path']);
        if (str_contains($path, '..') || str_starts_with($path, '/blade-react/')) return null;
        return $path;
    }

    private function rewriteAssets(string $html, Request $request): string
    {
        // Images: responsive WebP through the tool, originals untouched.
        $html = preg_replace_callback('/<img\b([^>]*)>/i', function (array $m) use ($request) {
            $attrs = $m[1];
            if (preg_match('/\bsrcset\s*=/i', $attrs)) return $m[0];
            if (! preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src)) return $m[0];
            $path = $this->localPath($src[2], $request);
            if (! $path || ! preg_match('/\.(jpe?g|png|webp)$/i', $path)) return $m[0];
            if (preg_match('/\bwidth\s*=\s*["\']?(\d+)/i', $attrs, $w) && (int) $w[1] <= 200) return $m[0];
            if (preg_match('/class\s*=\s*["\'][^"\']*logo/i', $attrs)) return $m[0];
            $u = urlencode($path);
            $srcset = "/blade-react/img.php?u={$u}&w=480 480w, /blade-react/img.php?u={$u}&w=768 768w, /blade-react/img.php?u={$u}&w=1200 1200w";
            $attrs = preg_replace('/\bsrc\s*=\s*(["\']).*?\1/i', 'src="/blade-react/img.php?u='.$u.'&w=1200"', $attrs, 1);
            return '<img'.$attrs.' srcset="'.$srcset.'" sizes="(max-width: 768px) 100vw, 1200px">';
        }, $html);

        // CSS/JS: minified + gzipped copies with immutable caching.
        $html = preg_replace_callback('/<(link|script)\b([^>]*)>/i', function (array $m) use ($request) {
            $attrs = $m[2];
            $attr = $m[1] === 'link' ? 'href' : 'src';
            if ($m[1] === 'link' && ! preg_match('/rel\s*=\s*["\']stylesheet/i', $attrs)) return $m[0];
            if (! preg_match('/\b'.$attr.'\s*=\s*(["\'])(.*?)\1/i', $attrs, $src)) return $m[0];
            $path = $this->localPath($src[2], $request);
            if (! $path || ! preg_match('/\.(css|js)$/i', $path)) return $m[0];
            $file = public_path(ltrim($path, '/'));
            if (! is_file($file)) return $m[0];
            $url = '/blade-react/asset.php?u='.urlencode($path).'&v='.filemtime($file);
            $attrs = preg_replace('/\b'.$attr.'\s*=\s*(["\']).*?\1/i', $attr.'="'.$url.'"', $attrs, 1);
            return '<'.$m[1].$attrs.'>';
        }, $html);
        return $html;
    }

    private function serveImage(Request $request): Response
    {
        $path = $this->localPath((string) $request->query('u', ''), $request);
        $width = max(64, min(1920, (int) $request->query('w', 1200)));
        if (! $path || ! preg_match('/\.(jpe?g|png|webp)$/i', $path)) return new Response('Not found', 404);
        $file = public_path(ltrim($path, '/'));
        if (! is_file($file) || ! extension_loaded('gd')) return new Response('Not found', 404);
        $webp = function_exists('imagewebp');
        $cache = storage_path('app/blade-react/img/'.sha1($path.'|'.$width.'|'.filemtime($file)).($webp ? '.webp' : '.jpg'));
        if (! is_file($cache)) {
            $info = @getimagesize($file);
            if (! $info) return new Response('Not found', 404);
            $img = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
                IMAGETYPE_PNG => @imagecreatefrompng($file),
                IMAGETYPE_WEBP => @imagecreatefromwebp($file),
                default => false,
            };
            if (! $img) return new Response('Not found', 404);
            if ($info[0] > $width) {
                $img = imagescale($img, $width, (int) round($info[1] * $width / $info[0]), IMG_BILINEAR_FIXED);
            }
            @mkdir(dirname($cache), 0775, true);
            $webp ? imagewebp($img, $cache, 75) : imagejpeg($img, $cache, 78);
            imagedestroy($img);
        }
        return $this->fileResponse($cache, $webp ? 'image/webp' : 'image/jpeg', $request);
    }

    private function serveAsset(Request $request): Response
    {
        $path = $this->localPath((string) $request->query('u', ''), $request);
        if (! $path || ! preg_match('/\.(css|js)$/i', $path)) return new Response('Not found', 404);
        $file = public_path(ltrim($path, '/'));
        if (! is_file($file)) return new Response('Not found', 404);
        $isCss = str_ends_with(strtolower($path), '.css');
        $cache = storage_path('app/blade-react/assets/'.sha1($path.'|'.filemtime($file)).($isCss ? '.css' : '.js'));
        if (! is_file($cache)) {
            $code = (string) file_get_contents($file);
            if ($isCss) {
                // Resolve relative url() against the original folder first.
                $dir = rtrim(dirname($path), '/').'/';
                $code = preg_replace_callback('/url\(\s*(["\']?)([^)"\']+)\1\s*\)/i', function ($m) use ($dir) {
                    $u = trim($m[2]);
                    if (preg_match('#^(https?:)?//#i', $u) || str_starts_with($u, 'data:') || str_starts_with($u, '/') || str_starts_with($u, '#')) return $m[0];
                    return 'url('.$dir.$u.')';
                }, $code);
                $code = preg_replace('#/\*.*?\*/#s', '', $code);
                $code = preg_replace('/\s+/', ' ', $code);
                $code = preg_replace('/\s*([{}:;,>])\s*/', '$1', $code);
                $code = str_replace(';}', '}', $code);
            } else {
                // Conservative JS: blank-line/indent trim only; gzip does the rest.
                $code = preg_replace('/^[ \t]+/m', '', $code);
                $code = preg_replace("/\n{2,}/", "\n", $code);
            }
            @mkdir(dirname($cache), 0775, true);
            @file_put_contents($cache, trim($code), LOCK_EX);
        }
        return $this->fileResponse($cache, $isCss ? 'text/css' : 'application/javascript', $request, true);
    }

    private function fileResponse(string $file, string $type, Request $request, bool $gzip = false): Response
    {
        $body = (string) file_get_contents($file);
        $headers = [
            'Content-Type' => $type.'; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => '"'.sha1($file.filemtime($file)).'"',
        ];
        if ($request->header('If-None-Match') === $headers['ETag']) {
            return new Response('', 304, $headers);
        }
        if ($gzip && function_exists('gzencode') && str_contains((string) $request->header('Accept-Encoding'), 'gzip')) {
            $body = gzencode($body, 9);
            $headers['Content-Encoding'] = 'gzip';
            $headers['Vary'] = 'Accept-Encoding';
        }
        return new Response($body, 200, $headers);
    }

    private function minify(string $html): string
    {
        // Protect pre/textarea/script/style bodies, then strip comments
        // and collapse inter-tag whitespace everywhere else.
        $protected = [];
        $html = preg_replace_callback(
            '/<(pre|textarea|script|style)\b[^>]*>.*?<\/\1>/is',
            function (array $m) use (&$protected) {
                $protected[] = $m[0];
                return "\x00BR".(count($protected) - 1)."\x00";
            },
            $html
        );
        $html = preg_replace('/<!--(?!\[if).*?-->/s', '', $html);
        $html = preg_replace('/>\s+</', '><', $html);
        $html = preg_replace('/\s{2,}/', ' ', $html);
        return preg_replace_callback('/\x00BR(\d+)\x00/', fn (array $m) => $protected[(int) $m[1]], $html);
    }
}
