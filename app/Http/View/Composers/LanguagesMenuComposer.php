<?php

namespace App\Http\View\Composers;

use App\Services\LocaleRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LanguagesMenuComposer
{
    protected Request $request;

    protected LocaleRegistry $registry;

    public function __construct(Request $request, LocaleRegistry $registry)
    {
        $this->request = $request;
        $this->registry = $registry;
    }

    public function compose(View $view)
    {
        $query = $this->request->query();
        $path = $this->request->path();

        // Only the locales the administrator switched on; the pack merely
        // being present on disk is not enough.
        $langs = collect($this->registry->enabled())->map(
            fn ($id) => [
                'id' => $id,
                'name' => $this->registry->name($id),
                'url' => url($path.'?'.http_build_query(array_merge($query, ['lang' => $id]))),
            ]
        );

        $view->with([
            'current' => $this->registry->name(app()->getLocale()),
            'langs' => $langs,
        ]);
    }
}
