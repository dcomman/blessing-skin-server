<?php

namespace App\Services;

use App\Models\Option;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * Runtime registry of the languages a site offers.
 *
 * Three sets are involved and they are easy to confuse:
 *
 *   installed  a directory with at least one .yml file exists under
 *              resources/lang — the language pack is physically present;
 *   added      the administrator put it on the list (option `locales_added`);
 *   enabled    added minus disabled (option `locales_disabled`).
 *
 * "Delete" in the admin panel only removes a language from `added`; the files
 * stay on disk so it can be added back without re-uploading. Nothing here ever
 * touches the language pack directories.
 */
class LocaleRegistry
{
    public const ADDED_OPTION = 'locales_added';
    public const DISABLED_OPTION = 'locales_disabled';
    public const META_OPTION = 'locales_meta';

    /**
     * Languages enabled before 7.2.0, when the list was hard-coded in
     * config/locales.php. The first bootstrap on an existing site copies
     * exactly this set, so the upgrade does not change the language menu.
     */
    protected const LEGACY_DEFAULT = ['en', 'zh_CN', 'zh_TW', 'es_ES', 'ru_RU'];

    /** Directories under resources/lang that are not languages. */
    protected const RESERVED = ['overrides'];

    protected Filesystem $filesystem;

    /** @var array<string, int>|null */
    protected ?array $entryCounts = null;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Language packs physically present on disk, keyed by locale id.
     *
     * @return array<string, array{id: string, name: string, short_name: string, entries: int}>
     */
    public function installed(): array
    {
        $counts = $this->entryCounts();
        $locales = [];

        foreach ($this->filesystem->directories(resource_path('lang')) as $dir) {
            $id = basename($dir);

            if (in_array($id, self::RESERVED, true) || !isset($counts[$id])) {
                continue;
            }

            $locales[$id] = [
                'id' => $id,
                'name' => $this->name($id),
                'short_name' => $this->shortName($id),
                'entries' => $counts[$id],
            ];
        }

        ksort($locales);

        return $locales;
    }

    /**
     * Locales the administrator added, in catalogue order.
     *
     * Deliberately option-backed only: this runs on every request through
     * DetectLanguagePrefer, so it must not scan the language directory (which
     * would also break tests that mock Filesystem/Cache). A pack that
     * disappeared from disk is caught by the admin list instead, where
     * coverage drops to 0.
     *
     * @return list<string>
     */
    public function added(): array
    {
        $this->bootstrap();

        return array_values(array_unique(
            $this->decode(option(self::ADDED_OPTION, '[]', true))
        ));
    }

    /**
     * @return list<string>
     */
    public function disabled(): array
    {
        $this->bootstrap();

        return array_values(array_filter(
            $this->decode(option(self::DISABLED_OPTION, '[]', true)),
            fn ($id) => in_array($id, $this->added(), true),
        ));
    }

    /**
     * Locales offered to visitors.
     *
     * @return list<string>
     */
    public function enabled(): array
    {
        return array_values(array_diff($this->added(), $this->disabled()));
    }

    /**
     * Installed packs that are not on the list yet.
     *
     * @return array<string, array{id: string, name: string, short_name: string, entries: int}>
     */
    public function available(): array
    {
        return array_diff_key($this->installed(), array_flip($this->added()));
    }

    public function isInstalled(string $locale): bool
    {
        return isset($this->entryCounts()[$locale]);
    }

    public function isAdded(string $locale): bool
    {
        return in_array($locale, $this->added(), true);
    }

    public function isEnabled(string $locale): bool
    {
        return in_array($locale, $this->enabled(), true);
    }

    /**
     * Add a locale to the list and switch it on in one step.
     */
    public function add(string $locale): void
    {
        $this->assertInstalled($locale);

        $added = $this->added();
        $disabled = $this->disabled();

        if (!in_array($locale, $added, true)) {
            $added[] = $locale;
        }

        $this->write(self::ADDED_OPTION, $this->sortByCatalogue($added));
        $this->write(self::DISABLED_OPTION, array_values(array_diff($disabled, [$locale])));
    }

    /**
     * Take a locale off the list. The pack stays on disk.
     */
    public function remove(string $locale): void
    {
        $this->assertReplaceable($locale);

        $added = $this->added();
        $disabled = $this->disabled();

        $this->write(self::ADDED_OPTION, array_values(array_diff($added, [$locale])));
        $this->write(self::DISABLED_OPTION, array_values(array_diff($disabled, [$locale])));
    }

    public function enable(string $locale): void
    {
        $this->assertInstalled($locale);

        if (!$this->isAdded($locale)) {
            $this->add($locale);

            return;
        }

        $this->write(self::DISABLED_OPTION, array_values(array_diff($this->disabled(), [$locale])));
    }

    public function disable(string $locale): void
    {
        $this->assertReplaceable($locale);

        $disabled = $this->disabled();
        if (!in_array($locale, $disabled, true)) {
            $disabled[] = $locale;
        }

        $this->write(self::DISABLED_OPTION, $disabled);
    }

    /**
     * Resolve an arbitrary tag (cookie, query string, Accept-Language, user
     * preference) to an enabled locale. Aliases are followed, and the target
     * must be a language this codebase knows (catalogue or uploaded meta), so
     * a hand-crafted ?lang= cannot activate an unknown id. Disabled or
     * unknown locales yield null so callers fall back to the default.
     */
    public function resolve(?string $locale): ?string
    {
        if (!is_string($locale) || $locale === '') {
            return null;
        }

        // Accept "zh-CN" as well as "zh_CN".
        $locale = str_replace('-', '_', $locale);

        $alias = $this->aliasOf($locale);
        if ($alias !== null) {
            $locale = $alias;
        }

        return $this->isEnabled($locale) && $this->isKnown($locale)
            ? $locale
            : null;
    }

    /**
     * Whether a locale may be taken off the list or switched off.
     *
     * Guards three cases that would leave the site without a usable language:
     * the fallback locale, the locale the admin is browsing in, and the last
     * enabled one.
     */
    public function canDisable(string $locale): bool
    {
        if (!$this->isAdded($locale)) {
            return false;
        }

        if ($locale === config('app.fallback_locale')) {
            return false;
        }

        if ($locale === app()->getLocale()) {
            return false;
        }

        return count($this->enabled()) > 1;
    }

    /**
     * The locale to fall back to. Only reads the option-backed list — this
     * runs on every request via DetectLanguagePrefer, so it must not touch
     * the filesystem (and a mocked Filesystem in tests stays quiet).
     */
    public function fallback(): string
    {
        $fallback = config('app.fallback_locale');

        return $this->isEnabled($fallback)
            ? $fallback
            : ($this->enabled()[0] ?? $fallback);
    }

    /**
     * Display name for a locale, honouring metadata uploaded with a pack.
     */
    public function name(string $locale): string
    {
        $meta = $this->meta($locale);

        return $meta['name'] ?? Arr::get(config("locales.$locale", []), 'name', $locale);
    }

    public function shortName(string $locale): string
    {
        $meta = $this->meta($locale);

        return $meta['short_name']
            ?? Arr::get(config("locales.$locale", []), 'short_name', str_replace('_', '-', $locale));
    }

    /**
     * Translation coverage of a pack relative to English, as a percentage.
     */
    public function coverage(string $locale): float
    {
        $counts = $this->entryCounts();
        $reference = $counts['en'] ?? 0;

        if ($reference === 0 || !isset($counts[$locale])) {
            return 0.0;
        }

        return round(min(1, $counts[$locale] / $reference) * 100, 1);
    }

    /**
     * Persist display metadata for a pack that is not in config/locales.php,
     * which is what an uploaded language pack uses.
     */
    public function rememberMeta(string $locale, array $meta): void
    {
        $all = $this->decode(option(self::META_OPTION, '{}', true));
        $all[$locale] = array_filter([
            'name' => $meta['name'] ?? null,
            'short_name' => $meta['short_name'] ?? null,
        ]);

        $this->write(self::META_OPTION, $all);
    }

    /**
     * @return array{name?: string, short_name?: string}
     */
    protected function meta(string $locale): array
    {
        $all = $this->decode(option(self::META_OPTION, '{}', true));

        return is_array($all[$locale] ?? null) ? $all[$locale] : [];
    }

    protected function aliasOf(string $locale): ?string
    {
        $alias = Arr::get(config("locales.$locale", []), 'alias');

        return is_string($alias) && Arr::has(config('locales', []), $alias) ? $alias : null;
    }

    /**
     * First use: enable the five languages the old config/locales.php
     * offered, both on fresh installs and on upgraded sites — this matches
     * the pre-7.2.0 behaviour in either case. No disk access here: the
     * bootstrap runs inside the first request on a fresh database.
     */
    protected function bootstrap(): void
    {
        if (option(self::ADDED_OPTION, null, true) !== null) {
            return;
        }

        $this->write(self::ADDED_OPTION, self::LEGACY_DEFAULT);
        $this->write(self::DISABLED_OPTION, []);
    }

    /**
     * Whether the codebase knows the locale: shipped catalogue entry, an
     * alias target, or metadata remembered from an uploaded pack. This is the
     * option/config-backed stand-in for isInstalled() on hot paths.
     */
    protected function isKnown(string $locale): bool
    {
        if (Arr::has(config('locales', []), $locale)) {
            return true;
        }

        $all = $this->decode(option(self::META_OPTION, '{}', true));

        return isset($all[$locale]);
    }

    protected function assertInstalled(string $locale): void
    {
        if (!$this->isInstalled($locale)) {
            throw new \InvalidArgumentException("Language pack [$locale] is not installed.");
        }
    }

    protected function assertReplaceable(string $locale): void
    {
        if (!$this->canDisable($locale)) {
            throw new \InvalidArgumentException("Language [$locale] cannot be disabled.");
        }
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    protected function sortByCatalogue(array $ids): array
    {
        $order = array_keys(config('locales', []));
        usort($ids, function ($a, $b) use ($order) {
            $ia = array_search($a, $order, true);
            $ib = array_search($b, $order, true);

            return [$ia === false ? PHP_INT_MAX : $ia, $a] <=> [$ib === false ? PHP_INT_MAX : $ib, $b];
        });

        return array_values(array_unique($ids));
    }

    /**
     * Entry counts per locale, cached for ten minutes. Counting keeps the
     * admin list from parsing 13 packs on every request.
     *
     * @return array<string, int>
     */
    protected function entryCounts(): array
    {
        if ($this->entryCounts !== null) {
            return $this->entryCounts;
        }

        return $this->entryCounts = Cache::remember('locale-entry-counts', 600, function () {
            $counts = [];

            foreach ($this->filesystem->directories(resource_path('lang')) as $dir) {
                $id = basename($dir);

                if (in_array($id, self::RESERVED, true)) {
                    continue;
                }

                $entries = 0;
                foreach (glob($dir.'/*.yml') ?: [] as $file) {
                    $entries += $this->countEntries($file);
                }

                // A directory without any .yml is not a language pack.
                if ($entries > 0) {
                    $counts[$id] = $entries;
                }
            }

            return $counts;
        });
    }

    /**
     * Count leaf lines of a YAML file. Good enough for a coverage figure and
     * avoids parsing 143 files with a full YAML reader.
     */
    protected function countEntries(string $file): int
    {
        $entries = 0;

        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, ':')) {
                continue;
            }

            [, $value] = explode(':', $line, 2);

            if (trim($value) !== '') {
                $entries++;
            }
        }

        return $entries;
    }

    /**
     * @return array<mixed>
     */
    protected function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function write(string $key, array $value): void
    {
        option([$key => json_encode($value, JSON_UNESCAPED_UNICODE)]);

        // Option writes land in the database, but a site may be running from
        // storage/options.php. Drop it so the next request sees the change.
        // Native calls here on purpose: tests mock Filesystem, and this runs
        // inside the very first request of a fresh install.
        $optionsFile = storage_path('options.php');
        if (is_file($optionsFile)) {
            @unlink($optionsFile);
        }

        app()->forgetInstance(Option::class);
    }
}
