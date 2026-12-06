<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->session()->get('admin_id');
        if (! $adminId) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi admin telah berakhir. Silakan login kembali.',
                'code' => 'ADMIN_UNAUTHORIZED',
            ], 401);
        }

        $admin = DB::table('admin')
            ->select('id', 'username', 'nama_lengkap', 'role', 'is_active')
            ->where('id', $adminId)
            ->where('is_active', 1)
            ->first();

        if (! $admin) {
            $request->session()->forget('admin_id');
            return response()->json([
                'ok' => false,
                'message' => 'Akun admin tidak aktif atau tidak ditemukan.',
                'code' => 'ADMIN_INACTIVE',
            ], 401);
        }

        $request->attributes->set('admin', $admin);

        return $next($request);
    }
}
