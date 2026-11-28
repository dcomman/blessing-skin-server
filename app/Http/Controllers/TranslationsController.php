<?php

namespace App\Http\Controllers;

use App\Services\LocaleRegistry;
use App\Services\Translations\JavaScript;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Spatie\TranslationLoader\LanguageLine;

/**
 * Per-language overrides of the shipped strings.
 *
 * Rows live in the `language_lines` table and win over resources/lang/*.yml at
 * runtime, so an administrator can fix a wording without touching the pack.
 * A row holds every language's override at once; each language page edits its
 * own column of that row.
 */
class TranslationsController extends Controller
{
    public function index(Request $request, LocaleRegistry $registry, string $locale)
    {
        abort_unless($registry->isInstalled($locale), 404);

        $lines = LanguageLine::orderBy('group')
            ->orderBy('key')
            ->paginate(20)
            ->withQueryString();

        return view('admin.i18n-lines', [
            'locale' => $locale,
            'name' => $registry->name($locale),
            'lines' => $lines,
        ]);
    }

    public function create(
        Request $request,
        Application $app,
        JavaScript $js,
        LocaleRegistry $registry,
        string $locale,
    ) {
        abort_unless($registry->isInstalled($locale), 404);

        $data = $request->validate([
            'group' => 'required|string|max:255',
            'key' => 'required|string|max:255',
            'text' => 'required|string',
        ]);

        $line = LanguageLine::where('group', $data['group'])
            ->where('key', $data['key'])
            ->first();

        if ($line === null) {
            $line = new LanguageLine();
            $line->group = $data['group'];
            $line->key = $data['key'];
        }

        $line->setTranslation($locale, $data['text']);
        $line->save();

        if ($data['group'] === 'front-end') {
            $js->resetTime($locale);
        }

        return redirect()
            ->route('admin.i18n.lines.view', ['locale' => $locale])
            ->with('success', trans('admin.i18n.added'));
    }

    public function update(
        Request $request,
        JavaScript $js,
        LocaleRegistry $registry,
        string $locale,
        LanguageLine $line,
    ) {
        abort_unless($registry->isInstalled($locale), 404);

        $data = $request->validate(['text' => 'required|string']);

        $line->setTranslation($locale, $data['text']);
        $line->save();

        if ($line->group === 'front-end') {
            $js->resetTime($locale);
        }

        return redirect()
            ->route('admin.i18n.lines.view', ['locale' => $locale])
            ->with('success', trans('admin.i18n.updated'));
    }

    public function delete(
        JavaScript $js,
        LocaleRegistry $registry,
        string $locale,
        LanguageLine $line,
    ) {
        abort_unless($registry->isInstalled($locale), 404);

        $line->delete();

        if ($line->group === 'front-end') {
            $js->resetTime($locale);
        }

        return redirect()
            ->route('admin.i18n.lines.view', ['locale' => $locale])
            ->with('success', trans('admin.i18n.deleted'));
    }
}
