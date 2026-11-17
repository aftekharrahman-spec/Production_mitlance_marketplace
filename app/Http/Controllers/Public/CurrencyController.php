<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function update(Request $request, CurrencyService $currencies): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'string', 'size:3'],
        ]);

        $currency = $currencies->findActive((string) $data['currency']);
        if ($currency === null) {
            return back()->withErrors(['currency' => __('Unsupported display currency.')]);
        }

        $currencies->setDisplayCurrency($request, $currency);

        return back();
    }
}
