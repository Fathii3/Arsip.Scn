<?php

namespace App\Http\Middleware;

use App\Enums\ArsipEnums;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ConnectedDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawToken = $request->header('X-Device-Token') ?: $request->bearerToken();
        if (! is_string($rawToken) || trim($rawToken) === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Token perangkat HP wajib dikirim.',
                'code' => 'DEVICE_TOKEN_MISSING',
            ], 401);
        }

        $tokenHash = hash('sha256', trim($rawToken));
        $device = DB::table('perangkat_hp')
            ->select('id', 'nama_perangkat', 'tipe_os', 'status', 'approved_at', 'deleted_at')
            ->where('auth_token_hash', $tokenHash)
            ->first();

        if (! $device || $device->deleted_at !== null) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi perangkat tidak aktif atau server baru dinyalakan ulang. Silakan scan QR lagi.',
                'code' => 'DEVICE_UNAUTHORIZED',
            ], 401);
        }

        if ($device->status !== ArsipEnums::DEVICE_CONNECTED) {
            return response()->json([
                'ok' => false,
                'message' => 'Akses perangkat dinonaktifkan (status: '.$device->status.').',
                'code' => 'DEVICE_NOT_CONNECTED',
                'status' => $device->status,
            ], 403);
        }

        DB::table('perangkat_hp')->where('id', $device->id)->update([
            'last_seen_at' => now(),
            'last_ip_address' => $request->ip(),
        ]);

        $request->attributes->set('device', $device);

        return $next($request);
    }
}
