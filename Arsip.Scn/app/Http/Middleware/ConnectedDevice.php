<?php

namespace App\Http\Middleware;

use App\Enums\ArsipEnums;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ConnectedDevice
{
    public static function maxSessionHours(): int
    {
        return max(1, (int) config('services.arsip.device_max_hours', 3));
    }

    /** Putus otomatis HP yang udah kelewat batas jam sesi. */
    public static function expireStaleSessions(): int
    {
        $cutoff = now()->subHours(self::maxSessionHours());

        return DB::table('perangkat_hp')
            ->where('status', ArsipEnums::DEVICE_CONNECTED)
            ->whereNull('deleted_at')
            ->whereNotNull('approved_at')
            ->where('approved_at', '<=', $cutoff)
            ->update([
                'status' => ArsipEnums::DEVICE_DISCONNECTED,
                'auth_token_hash' => null,
                'status_updated_at' => now(),
            ]);
    }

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

        $maxHours = self::maxSessionHours();
        if ($device->approved_at && now()->greaterThanOrEqualTo(Carbon::parse($device->approved_at)->addHours($maxHours))) {
            DB::table('perangkat_hp')->where('id', $device->id)->update([
                'status' => ArsipEnums::DEVICE_DISCONNECTED,
                'auth_token_hash' => null,
                'status_updated_at' => now(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => "Sesi koneksi HP telah mencapai batas maksimal {$maxHours} jam. Silakan scan QR ulang ke Admin.",
                'code' => 'DEVICE_SESSION_EXPIRED',
                'status' => ArsipEnums::DEVICE_DISCONNECTED,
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
