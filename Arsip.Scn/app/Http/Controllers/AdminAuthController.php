<?php

namespace App\Http\Controllers;

use App\Enums\ArsipEnums;
use App\Http\Middleware\ConnectedDevice;
use App\Services\OcrProxyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $admin = DB::table('admin')
            ->where('username', trim($data['username']))
            ->first();

        if (! $admin || ! $admin->is_active || ! Hash::check($data['password'], $admin->password_hash)) {
            return response()->json([
                'ok' => false,
                'message' => 'Username atau password salah.',
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        $request->session()->regenerate();
        $request->session()->put('admin_id', $admin->id);

        return response()->json([
            'ok' => true,
            'admin' => [
                'id' => $admin->id,
                'username' => $admin->username,
                'nama_lengkap' => $admin->nama_lengkap,
                'role' => $admin->role,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true, 'message' => 'Berhasil keluar.']);
    }

    public function me(Request $request, OcrProxyService $ocrProxy): JsonResponse
    {
        ConnectedDevice::expireStaleSessions();
        $admin = $request->attributes->get('admin');

        $summary = [
            'total_arsip' => DB::table('arsip_dokumen')->whereNull('deleted_at')->where('status', '!=', ArsipEnums::ARSIP_DELETED)->count(),
            'pending_arsip' => DB::table('arsip_dokumen')->where('status', ArsipEnums::ARSIP_PENDING)->count(),
            'approved_arsip' => DB::table('arsip_dokumen')->where('status', ArsipEnums::ARSIP_APPROVED)->count(),
            'waiting_devices' => DB::table('perangkat_hp')
                ->where('status', ArsipEnums::DEVICE_WAITING)
                ->whereNull('deleted_at')
                ->count(),
            'connected_devices' => DB::table('perangkat_hp')
                ->where('status', ArsipEnums::DEVICE_CONNECTED)
                ->whereNull('deleted_at')
                ->count(),
            'total_bagian' => DB::table('bagian')->where('is_active', 1)->count(),
            'total_kategori' => DB::table('jenis_berkas')->where('is_active', 1)->count(),
            'db_driver' => DB::getDriverName(),
            'ocr_ready' => $ocrProxy->isHealthy(),
        ];

        return response()->json([
            'ok' => true,
            'admin' => $admin,
            'summary' => $summary,
        ]);
    }
}
