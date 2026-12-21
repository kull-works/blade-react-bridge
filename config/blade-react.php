<?php
return [
    // Paths that stay untouched (admin, dashboard, auth, feeds...).
    'except' => ['admin', 'admin/*', 'dashboard', 'dashboard/*', 'login', 'register', 'api', 'api/*', 'feed', 'feed/*', 'sitemap.xml', 'robots.txt'],
    'mode' => env('BLADE_REACT_MODE', 'front'),                  // front | dashboard | both
    'dashboard_paths' => ['admin', 'admin/*', 'dashboard', 'dashboard/*'],
    'minify' => env('BLADE_REACT_MINIFY', true),                // minify HTML
    'compress' => env('BLADE_REACT_COMPRESS', true),            // gzip HTML
    'optimize_assets' => env('BLADE_REACT_OPTIMIZE_ASSETS', true), // WebP/resized images + minified CSS/JS
    'page_cache' => (int) env('BLADE_REACT_PAGE_CACHE', 600),   // SPA page cache seconds, 0 disables
    'debugbar' => env('BLADE_REACT_DEBUGBAR', false),           // keep Debugbar on SPA requests
];
