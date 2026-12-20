# Blade React Bridge (Composer)

```bash
composer require kullworks/blade-react-bridge
php artisan vendor:publish --tag=blade-react-assets
php artisan vendor:publish --tag=blade-react-config   # optional
```

The middleware registers itself in the `web` group automatically.
No Blade changes needed. `?__raw=1` shows the original page.

## Private install (before Packagist)
Add to the project `composer.json`:
```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/YOUR-ACCOUNT/blade-react-bridge" }
]
```
then `composer require kullworks/blade-react-bridge:dev-main`.
