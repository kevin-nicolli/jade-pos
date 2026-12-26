<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request)
    {
        $isShell = (string) $request->query('shell') === '1';

        if (! $isShell && ! $request->user()) {
            return redirect()->guest(route('login'));
        }

        $response = response()->view($isShell ? 'inbox.shell' : 'inbox.index');

        if (! $isShell) {
            $response->header('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
