![Blade React Bridge](art/banner.png)

[![Latest Version](https://img.shields.io/packagist/v/kullworks/blade-react-bridge)](https://packagist.org/packages/kullworks/blade-react-bridge)
[![PHP Version](https://img.shields.io/packagist/dependency-v/kullworks/blade-react-bridge/php)](https://packagist.org/packages/kullworks/blade-react-bridge)
[![Downloads](https://img.shields.io/packagist/dt/kullworks/blade-react-bridge)](https://packagist.org/packages/kullworks/blade-react-bridge)
[![License](https://img.shields.io/badge/license-proprietary-purple)](LICENSE)

# Blade React Bridge

Turn native Laravel Blade into a React single-page application — without
writing any React.

Laravel executes your Blade exactly as usual. The bridge takes the final
HTML, converts it in the browser into a React element tree, and lets React
handle reconciliation, SPA navigation, forms, history and script lifecycle.
Your controllers, views and routes do not change.

It also lightens the site automatically:

- HTML minification and gzip
- Images resized and served as WebP with `srcset`
- CSS/JS minified, gzipped and cached immutably for a year
- SPA page cache and link prefetch for fast navigation
- Debugbar disabled on SPA fragment requests

Measured on a real Botble site: homepage assets 14.1 MB -> 1.27 MB,
HTML transfer 460 KB -> 50 KB, cached navigation ~0.75 s.

## Installation

```bash
composer require kullworks/blade-react-bridge
php artisan vendor:publish --tag=blade-react-assets
```

The middleware registers itself in the `web` group automatically.
Optionally publish the configuration:

```bash
php artisan vendor:publish --tag=blade-react-config
```


## Requirements and supported versions

| Dependency | Supported | Unsupported |
| --- | --- | --- |
| PHP | 8.1 – 8.4 | < 8.1, 9.x (not released/tested) |
| Laravel | 9.x, 10.x, 11.x, 12.x, 13.x | < 9.x, 14.x (not released/tested) |
| illuminate/support | ^9.0 \| ^10.0 \| ^11.0 \| ^12.0 \| ^13.0 | other majors |
| ext-gd | required (image optimization) | — |
| ext-json | required | — |

No other Composer packages are required. React and ReactDOM are bundled
inside `runtime.js`; you do not install them separately, and Node.js is
not needed at runtime.

Versioning follows Semantic Versioning: the current release line is
**1.x** (see [Releases](https://github.com/kull-works/blade-react-bridge/releases)
and [Packagist](https://packagist.org/packages/kullworks/blade-react-bridge)
for the exact latest version).

## Configuration

`config/blade-react.php`:

| Key | Default | Meaning |
| --- | --- | --- |
| `except` | admin/dashboard/login/api/feed... | Paths left untouched |
| `minify` | `true` | Minify HTML |
| `compress` | `true` | Gzip HTML |
| `optimize_assets` | `true` | WebP images + minified CSS/JS |
| `page_cache` | `600` | SPA page cache seconds (`0` disables) |
| `debugbar` | `false` | Keep Debugbar on SPA requests |


### Environment variables

Control the bridge from `.env` without publishing the config:

```dotenv
BLADE_REACT_MODE=front
BLADE_REACT_PAGE_CACHE=600
BLADE_REACT_MINIFY=true
BLADE_REACT_COMPRESS=true
BLADE_REACT_OPTIMIZE_ASSETS=true
BLADE_REACT_DEBUGBAR=false
```

`BLADE_REACT_MODE` selects where the bridge runs: `front` (default,
public site only), `dashboard` (admin/dashboard paths only, for
Blade dashboards), or `both`. Inertia/React dashboards are always
skipped automatically.

`BLADE_REACT_PAGE_CACHE` is the SPA page-cache lifetime in seconds.
Set it to `0` to disable the page cache entirely (content changes then
appear immediately, at the cost of slower navigation).

Add `?__raw=1` to any URL to see the original page without the bridge.

## How it works

```text
Native Blade
  -> Laravel executes Blade normally
  -> final HTML
  -> browser parses it into a DOM
  -> DOM converted into a React element tree
  -> React renders and manages SPA navigation without reloads
```

Because Laravel still executes the real Blade, everything Blade can do
keeps working: `@extends`, `@include`, `@php`, custom directives, Eloquent
methods, Carbon, pagination HTML, CSRF, validation errors and old input.

Script lifecycle is managed per page: classic library scripts (jQuery,
plugins) load once and persist, inline and module scripts re-run per page,
listeners/timers/observers from page scripts are cleaned up on navigation,
and `DOMContentLoaded`/`load` handlers fire on every SPA page.

## Notes

- Every navigation still renders Blade on the server; the page cache and
  prefetch hide most of that latency for guests.
- Livewire, WebSockets and strict CSP without `'unsafe-eval'` need extra
  adapters and are not covered yet.
- Original image/CSS/JS files are never modified; optimized copies are
  cached under `storage/app/blade-react/`.

## License

Proprietary — © 2026 KullWorks. All rights reserved. See [LICENSE](LICENSE). No use, copying or redistribution without written permission from KullWorks.
