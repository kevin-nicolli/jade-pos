<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RemembersReturnUrl
{
    private function rememberReturnUrl(Request $request, string $key): void
    {
        $previous = url()->previous();

        if ($previous !== $request->fullUrl() && $this->isSameHost($previous, $request)) {
            $request->session()->put($key, $previous);
        }
    }

    private function redirectToReturnUrl(Request $request, string $key, string $fallbackRoute): RedirectResponse
    {
        $url = $request->session()->pull($key);

        if (is_string($url) && $url !== '' && $this->isSameHost($url, $request)) {
            return redirect()->to($url);
        }

        return redirect()->route($fallbackRoute);
    }

    private function isSameHost(string $url, Request $request): bool
    {
        return parse_url($url, PHP_URL_HOST) === $request->getHost();
    }
}
