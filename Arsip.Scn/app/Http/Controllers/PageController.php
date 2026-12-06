<?php

namespace App\Http\Controllers;

use App\Http\Middleware\LocalOnlyAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function root(Request $request): RedirectResponse
    {
        if (LocalOnlyAdmin::isTunnelRequest($request)) {
            return redirect('/scanner');
        }

        return redirect($request->session()->has('admin_id') ? '/admin' : '/admin/login');
    }

    public function adminLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('admin_id')) {
            return redirect('/admin');
        }

        return view('admin.login');
    }

    public function adminDashboard(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('admin_id')) {
            return redirect('/admin/login');
        }

        return view('admin.index');
    }

    public function scannerPairing(Request $request): View
    {
        return view('scanner.pairing', [
            'qrCode' => (string) $request->query('code', ''),
        ]);
    }

    public function scannerHome(): View
    {
        return view('scanner.index');
    }
}
