<?php
return [
    // Paths that stay untouched (admin, dashboard, auth, feeds...).
    'except' => ['admin', 'admin/*', 'dashboard', 'dashboard/*', 'login', 'register', 'api', 'api/*', 'feed', 'feed/*', 'sitemap.xml', 'robots.txt'],
    'minify' => true,          // minify HTML
    'compress' => true,        // gzip HTML
    'optimize_assets' => true, // WebP/resized images + minified CSS/JS
    'page_cache' => 600,       // SPA page cache seconds, 0 disables
    'debugbar' => false,       // keep Debugbar on SPA requests
];
