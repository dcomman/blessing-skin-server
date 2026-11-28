<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Available Languages
    |--------------------------------------------------------------------------
    |
    | The catalogue of languages this codebase knows about. Whether a language
    | is actually offered to visitors is decided at runtime by
    | App\Services\LocaleRegistry and stored in the `locales_added` option, so
    | an entry here only makes the language *addable* from the admin panel.
    |
    | `name` uses the language's own endonym, except Chinese: both variants are
    | written in Simplified Chinese to stay consistent with the default UI
    | language. zh_TW is 中文（繁体）— "正體" is a political framing rather than
    | a language name, and it is not used anywhere in this project.
    |
    | Entries with only an `alias` are alternate tags resolved to a real
    | language, so browsers sending zh-HK or en-US land on something usable.
    |
    */

    'zh_CN' => [
        'name' => '中文（简体）',
        'short_name' => 'zh-CN',
    ],
    'zh_HANS_CN' => [
        'alias' => 'zh_CN',
    ],
    'zh_TW' => [
        'name' => '中文（繁体）',
        'short_name' => 'zh-TW',
    ],
    'zh_HANT_TW' => [
        'alias' => 'zh_TW',
    ],
    'zh_HK' => [
        'alias' => 'zh_TW',
    ],
    'zh_MO' => [
        'alias' => 'zh_TW',
    ],
    'en' => [
        'name' => 'English',
        'short_name' => 'en',
    ],
    'en_US' => [
        'alias' => 'en',
    ],
    'en_GB' => [
        'alias' => 'en',
    ],
    'de_DE' => [
        'name' => 'Deutsch',
        'short_name' => 'de',
    ],
    'el_GR' => [
        'name' => 'Ελληνικά',
        'short_name' => 'el',
    ],
    'es_ES' => [
        'name' => 'Español',
        'short_name' => 'es',
    ],
    'fr_FR' => [
        'name' => 'Français',
        'short_name' => 'fr',
    ],
    'it_IT' => [
        'name' => 'Italiano',
        'short_name' => 'it',
    ],
    'ja_JP' => [
        'name' => '日本語',
        'short_name' => 'ja',
    ],
    'ko_KR' => [
        'name' => '한국어',
        'short_name' => 'ko',
    ],
    'nl_NL' => [
        'name' => 'Nederlands',
        'short_name' => 'nl',
    ],
    'pt_PT' => [
        'name' => 'Português',
        'short_name' => 'pt',
    ],
    'ru_RU' => [
        'name' => 'Русский',
        'short_name' => 'ru',
    ],
    'ru' => [
        'alias' => 'ru_RU',
    ],

];
