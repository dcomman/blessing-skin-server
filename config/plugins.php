<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Plugins Directory
    |--------------------------------------------------------------------------
    |
    | The absolute path for loading plugins.
    | Defaults to `base_path()."/plugins"`.
    |
    */
    'directory' => env('PLUGINS_DIR'),

    /*
    |--------------------------------------------------------------------------
    | Plugins Assets URL
    |--------------------------------------------------------------------------
    |
    | The URL to access plugin's assets (CSS, JavaScript etc.).
    | Defaults to `http://site_url/plugins`.
    |
    */
    'url' => env('PLUGINS_URL'),

    /*
    |--------------------------------------------------------------------------
    | Legacy Version Bridge
    |--------------------------------------------------------------------------
    |
    | Plugins written for the 4.x-6.x era declare version constraints that
    | can never match the 7.x application version. Since compatibility is
    | now enforced by the vendor check (framework components bundled by a
    | plugin are blocked at install and enabling time), the version wall is
    | bridged: a constraint is also considered satisfied if it matches this
    | legacy target version. Set to `null` to restore strict checking.
    |
    */
    'legacy_target' => '6.0.2',

    /*
    |--------------------------------------------------------------------------
    | Plugins Market Source
    |--------------------------------------------------------------------------
    |
    | Specify where to get plugins' metadata for plugin market.
    |
    */

    /*
    | Bundled Market
    |
    | The release ships a small vetted market in resources/plugins/market:
    | registry metadata plus original plugin archives. It is used by default
    | so installs work without reaching the community CDN. Set to false to
    | fall back to the remote registry below.
    |
    */
    'bundled_market' => env('PLUGINS_BUNDLED_MARKET', true),

    'registry' => env(
        'PLUGINS_REGISTRY',
        'https://bs-plugins.littleservice.cn/registry_{lang}.json'
    ),

    /*
    |--------------------------------------------------------------------------
    | Plugins Market Localization
    |--------------------------------------------------------------------------
    |
    | Supported languages of plugins market registry will be listed here.
    |
    */
    'locales' => ['en', 'zh_CN'],
];
