<?php

namespace App\Http\Controllers;

use App\Services\LocaleRegistry;
use App\Services\Unzip;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

class LocaleController extends Controller
{
    public function __construct(
        protected LocaleRegistry $registry,
        protected Filesystem $filesystem,
    ) {
    }

    public function index()
    {
        $added = [];
        foreach ($this->registry->added() as $id) {
            $added[] = $this->present($id, enabled: $this->registry->isEnabled($id));
        }

        $available = [];
        foreach ($this->registry->available() as $id => $info) {
            $available[] = $this->present($id, enabled: false);
        }

        return view('admin.i18n', [
            'added' => $added,
            'available' => $available,
            'fallback' => $this->registry->fallback(),
        ]);
    }

    public function add(Request $request, string $locale)
    {
        $this->guard($locale);

        $this->registry->add($locale);

        return redirect()
            ->route('admin.i18n.view')
            ->with('success', trans('admin.i18n.locales.added', ['name' => $this->registry->name($locale)]));
    }

    public function enable(Request $request, string $locale)
    {
        $this->guard($locale);

        $this->registry->enable($locale);

        return redirect()
            ->route('admin.i18n.view')
            ->with('success', trans('admin.i18n.locales.enabled', ['name' => $this->registry->name($locale)]));
    }

    public function disable(Request $request, string $locale)
    {
        $this->guard($locale);

        if (!$this->registry->canDisable($locale)) {
            return redirect()
                ->route('admin.i18n.view')
                ->with('error', trans('admin.i18n.locales.cannot_disable', [
                    'name' => $this->registry->name($locale),
                ]));
        }

        $this->registry->disable($locale);

        return redirect()
            ->route('admin.i18n.view')
            ->with('success', trans('admin.i18n.locales.disabled', ['name' => $this->registry->name($locale)]));
    }

    public function remove(Request $request, string $locale)
    {
        $this->guard($locale);

        if (!$this->registry->canDisable($locale)) {
            return redirect()
                ->route('admin.i18n.view')
                ->with('error', trans('admin.i18n.locales.cannot_remove', [
                    'name' => $this->registry->name($locale),
                ]));
        }

        $this->registry->remove($locale);

        return redirect()
            ->route('admin.i18n.view')
            ->with('success', trans('admin.i18n.locales.removed', [
                'name' => $this->registry->name($locale),
            ]));
    }

    /**
     * Install a language pack from a zip.
     *
     * Accepted layouts: `ja_JP/*.yml`, `*.yml` next to an info.yml that names
     * the locale, or a single top-level directory. Anything else is rejected —
     * this endpoint must never write outside resources/lang/<locale>.
     */
    public function upload(Request $request, Unzip $unzip)
    {
        $request->validate([
            'file' => 'required|file|mimes:zip',
            'locale' => 'nullable|string|regex:/^[A-Za-z]{2,3}(_[A-Za-z0-9]{2,8})*$/',
        ]);

        $tmp = storage_path('app/locale-upload-'.uniqid());

        try {
            $unzip->extract($request->file('file')->getPathname(), $tmp);
        } catch (\Throwable $e) {
            return $this->uploadFailed($e->getMessage());
        }

        // Normalise: find the directory that actually holds the .yml files.
        [$source, $locale] = $this->locatePack($tmp, $request->input('locale'));

        if ($source === null || $locale === null) {
            $this->filesystem->deleteDirectory($tmp);

            return $this->uploadFailed(trans('admin.i18n.locales.upload_unrecognised'));
        }

        $errors = Validator::make(
            ['locale' => $locale],
            ['locale' => ['required', 'regex:/^[A-Za-z]{2,3}(_[A-Za-z0-9]{2,8})*$/']],
        )->errors();

        if ($errors->isNotEmpty()) {
            $this->filesystem->deleteDirectory($tmp);

            return $this->uploadFailed($errors->first());
        }

        $target = resource_path("lang/$locale");
        $this->filesystem->ensureDirectoryExists($target);

        foreach (glob($source.'/*.yml') ?: [] as $file) {
            $this->filesystem->copy($file, $target.'/'.basename($file));
        }

        $meta = $this->readInfo($source);
        if ($meta !== []) {
            $this->registry->rememberMeta($locale, $meta);
        }

        $this->filesystem->deleteDirectory($tmp);
        Cache::forget('locale-entry-counts');

        $this->registry->add($locale);

        return redirect()
            ->route('admin.i18n.view')
            ->with('success', trans('admin.i18n.locales.uploaded', [
                'name' => $this->registry->name($locale),
            ]));
    }

    protected function present(string $id, bool $enabled): array
    {
        return [
            'id' => $id,
            'name' => $this->registry->name($id),
            'short_name' => $this->registry->shortName($id),
            'coverage' => $this->registry->coverage($id),
            'enabled' => $enabled,
            'can_disable' => $this->registry->canDisable($id),
        ];
    }

    /**
     * @return array{0: string|null, 1: string|null} [source directory, locale id]
     */
    protected function locatePack(string $tmp, ?string $requested): array
    {
        $subdirs = array_values(array_filter(
            glob($tmp.'/*', GLOB_ONLYDIR) ?: [],
            fn ($dir) => count(glob($dir.'/*.yml') ?: []) > 0,
        ));

        // `ja_JP/*.yml` — the directory name is the locale.
        if (count($subdirs) === 1) {
            return [$subdirs[0], basename($subdirs[0])];
        }

        // Loose `*.yml` at the archive root.
        if (count(glob($tmp.'/*.yml') ?: []) > 0) {
            $locale = $requested ?: ($this->readInfo($tmp)['locale'] ?? null);

            return [$tmp, $locale];
        }

        return [null, null];
    }

    /**
     * Optional info.yml shipped with a pack:
     *
     *   name: 日本語
     *   short_name: ja
     *
     * `locale` is only consulted when the archive has no top-level directory.
     */
    protected function readInfo(string $dir): array
    {
        $path = $dir.'/info.yml';

        if (!$this->filesystem->exists($path)) {
            return [];
        }

        try {
            $info = Yaml::parseFile($path);
        } catch (\Throwable) {
            return [];
        }

        if (!is_array($info)) {
            return [];
        }

        return array_filter([
            'name' => is_string($info['name'] ?? null) ? $info['name'] : null,
            'short_name' => is_string($info['short_name'] ?? null) ? $info['short_name'] : null,
            'locale' => is_string($info['locale'] ?? null) ? $info['locale'] : null,
        ]);
    }

    protected function uploadFailed(string $message)
    {
        return redirect()
            ->route('admin.i18n.view')
            ->with('error', $message);
    }

    /**
     * Reject locale ids that are not installed, so a hand-crafted request
     * cannot touch arbitrary directories.
     */
    protected function guard(string $locale): void
    {
        abort_unless($this->registry->isInstalled($locale), 404);
    }
}
