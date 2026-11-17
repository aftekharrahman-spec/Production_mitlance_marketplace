<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\LocaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request, LocaleService $locales): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(LocaleService::CODES)],
        ]);

        $locales->setLocale($request, (string) $data['locale']);

        return back();
    }
}
