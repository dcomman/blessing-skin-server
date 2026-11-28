# Plugin i18n contract

This is the contract a plugin must follow so its backend strings, views and front-end
strings reach the site's current locale. It is what `PluginManager::loadViewsAndTranslations()`
and `App\Services\Translations\JavaScript` actually implement — nothing here is aspirational.

## 1. Two identifiers, do not mix them up

| Manifest field | Example | Used for |
|---|---|---|
| `name` | `my-plugin` | directory name, asset URL, **front-end i18n root** |
| `namespace` | `MyPlugin` | **PHP `trans()` / `view()` namespace** |

`package.json` must declare both:

```json
{
  "name": "my-plugin",
  "version": "1.0.0",
  "namespace": "MyPlugin"
}
```

Confusing them is the most common mistake: `trans('my-plugin::messages.hello')` will silently
return the key, because the namespace is `MyPlugin`.

## 2. Directory layout

```
plugins/my-plugin/
├── package.json
├── lang/
│   ├── en/
│   │   ├── messages.yml        # backend strings
│   │   └── front-end.yml       # strings exposed to the browser
│   └── zh_CN/
│       ├── messages.yml
│       └── front-end.yml
└── views/
    └── index.twig
```

Locale directory names must match the keys in `config/locales.php`: `en`, `zh_CN`, `zh_TW`,
`ja_JP`, `ko_KR`, `ru_RU`, … (underscore, not dash). A locale you do not ship falls back to
`en` through Laravel's `fallback_locale`.

## 3. Backend strings

`lang/<locale>/messages.yml` is registered under the plugin namespace, so:

```php
trans('MyPlugin::messages.hello');
trans('MyPlugin::messages.greet', ['name' => $user->name]);
```

```yaml
# lang/zh_CN/messages.yml
hello: 你好
greet: 你好，:name
```

YAML is parsed the same way as the core `resources/lang/*.yml`; nested keys and lists both work.

## 4. Views

`views/` is registered under the same namespace:

```php
view('MyPlugin::index', ['items' => $items]);
```

```twig
{# views/index.twig #}
<h1>{{ trans('MyPlugin::messages.hello') }}</h1>
```

Twig and Blade are both resolvable; Twig is consistent with the core templates and gets the
same global helpers (`trans()`, `route()`, `url()`, `csrf_field()`).

## 5. Front-end strings

The browser bundle is assembled separately: `App\Services\Translations\JavaScript` reads
`lang/<locale>/front-end.yml` from **every enabled plugin**, and mounts the whole file at
`blessing.i18n.<name>`:

```js
blessing.i18n = {
  // core strings …
  "my-plugin": {
    "widget": { "title": "My widget" }
  }
}
```

So in plugin JavaScript:

```js
blessing.t('my-plugin.widget.title');
```

and in server-rendered templates use the backend translator against the same file:

```twig
{{ trans('MyPlugin::front-end.widget.title') }}
```

`blessing.t()` is a browser-only helper — templates are rendered before the bundle loads, so they
must go through `trans()`.

Note the root is `name`, **not** `namespace`, and the key has no `front-end.` prefix — the file
contents are mounted as-is.

The bundle is generated on demand and cached; editing `front-end.yml` invalidates it on the next
page load (the timestamp of the source file is compared against the cached one). If you deploy by
copying files and the mtime goes backwards, run `php artisan cache:clear` once.

## 6. Checklist

- [ ] `package.json` has both `name` and `namespace`
- [ ] every locale you ship uses an underscore code (`zh_CN`, not `zh-CN`)
- [ ] backend strings live in `lang/<locale>/*.yml`, referenced as `Namespace::file.key`
- [ ] browser strings live in `lang/<locale>/front-end.yml`, referenced as `blessing.t('name.key')`
- [ ] `en` is complete — it is the fallback for every other locale
