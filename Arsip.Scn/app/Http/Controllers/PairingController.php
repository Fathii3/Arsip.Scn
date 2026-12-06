<?php

namespace App\Http\Controllers;

use App\Enums\ArsipEnums;
use App\Http\Middleware\ConnectedDevice;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PairingController extends Controller
{
    public function createQr(Request $request): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $expiryMinutes = max(1, (int) config('services.arsip.qr_expiry_minutes', 3));

        // tandai expired buat qr lama biar gak numpuk
        DB::table('qr_pairing_token')
            ->where('status', ArsipEnums::QR_ACTIVE)
            ->where('expires_at', '<', now())
            ->update(['status' => ArsipEnums::QR_EXPIRED]);

        $rawCode = bin2hex(random_bytes(24));
        $expiresAt = now()->addMinutes($expiryMinutes);

        $id = DB::table('qr_pairing_token')->insertGetId([
            'created_by_admin_id' => $admin->id,
            'qr_token_hash' => hash('sha256', $rawCode),
            'status' => ArsipEnums::QR_ACTIVE,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        $publicUrl = null;
        $tunnelFile = storage_path('app/tunnel_url.txt');
        if (is_file($tunnelFile)) {
            $raw = (string) @file_get_contents($tunnelFile);
            $candidate = trim(ltrim($raw, "\xEF\xBB\xBF"));
            if (preg_match('/^https:\/\/[a-zA-Z0-9.-]+$/', $candidate)) {
                $publicUrl = $candidate;
            }
        }

        return response()->json([
            'ok' => true,
            'qr_id' => $id,
            'code' => $rawCode,
            'pairing_path' => '/scanner/pairing?code='.$rawCode,
            'public_url' => $publicUrl,
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in_seconds' => $expiryMinutes * 60,
        ]);
    }

    public function requestPairing(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:16', 'max:128'],
            'nama_perangkat' => ['required', 'string', 'min:2', 'max:150'],
            'tipe_os' => ['nullable', 'in:ANDROID,IOS,OTHER'],
            'device_identifier' => ['required', 'string', 'min:6', 'max:150'],
        ]);

        $qrHash = hash('sha256', trim($data['code']));
        ConnectedDevice::expireStaleSessions();

        $devName = trim($data['nama_perangkat']);
        $devUid = trim($data['device_identifier']);

        $result = DB::transaction(function () use ($data, $qrHash, $request, $devName, $devUid): array {
            $qr = DB::table('qr_pairing_token')
                ->where('qr_token_hash', $qrHash)
                ->lockForUpdate()
                ->first();

            if (! $qr) {
                return ['error' => [404, 'QR_NOT_FOUND', 'Kode QR tidak dikenal. Minta Admin membuat QR baru.']];
            }
            if ($qr->status !== ArsipEnums::QR_ACTIVE) {
                return ['error' => [409, 'QR_ALREADY_USED', 'Kode QR sudah pernah dipakai atau dicabut. Minta QR baru dari Admin.']];
            }
            if (now()->greaterThan($qr->expires_at)) {
                DB::table('qr_pairing_token')->where('id', $qr->id)->update(['status' => ArsipEnums::QR_EXPIRED]);

                return ['error' => [410, 'QR_EXPIRED', 'Kode QR sudah kedaluwarsa. Minta Admin membuat QR baru.']];
            }
            $existingByUid = DB::table('perangkat_hp')
                ->where('device_identifier', $devUid)
                ->whereNull('deleted_at')
                ->where('status', '!=', ArsipEnums::DEVICE_DELETED)
                ->orderByRaw("CASE status WHEN 'CONNECTED' THEN 1 WHEN 'WAITING_APPROVAL' THEN 2 WHEN 'BLOCKED' THEN 3 WHEN 'DISCONNECTED' THEN 4 WHEN 'REJECTED' THEN 5 ELSE 9 END")
                ->lockForUpdate()
                ->first();

            if ($existingByUid) {
                if ($existingByUid->status === ArsipEnums::DEVICE_BLOCKED) {
                    return ['error' => [403, 'DEVICE_BLOCKED', 'Perangkat HP ini diblokir Admin dan tidak dapat meminta pairing baru.']];
                }
                if ($existingByUid->status === ArsipEnums::DEVICE_CONNECTED) {
                    return ['error' => [409, 'DEVICE_ALREADY_CONNECTED', 'Perangkat HP ini sudah terhubung aktif. Tidak boleh duplikat.']];
                }
                if ($existingByUid->status === ArsipEnums::DEVICE_WAITING) {
                    return ['error' => [409, 'DEVICE_ALREADY_WAITING', 'Perangkat HP ini masih menunggu persetujuan Admin.']];
                }
            }

            $dupName = DB::table('perangkat_hp')
                ->whereRaw('LOWER(nama_perangkat) = ?', [mb_strtolower($devName)])
                ->whereNull('deleted_at')
                ->whereIn('status', [ArsipEnums::DEVICE_CONNECTED, ArsipEnums::DEVICE_WAITING])
                ->when($existingByUid, fn ($q) => $q->where('id', '!=', $existingByUid->id))
                ->lockForUpdate()
                ->exists();

            if ($dupName) {
                return ['error' => [409, 'DEVICE_NAME_DUPLICATE', "Nama perangkat '{$devName}' sudah dipakai perangkat aktif lain."]];
            }

            // kalau hp ini dulu pernah putus/ditolak, pakai ulang datanya biar gak dobel
            if ($existingByUid) {
                $id = (int) $existingByUid->id;
                DB::table('perangkat_hp')->where('id', $id)->update([
                    'nama_perangkat' => $devName,
                    'tipe_os' => $data['tipe_os'] ?? $existingByUid->tipe_os,
                    'auth_token_hash' => null,
                    'status' => ArsipEnums::DEVICE_WAITING,
                    'last_ip_address' => $request->ip(),
                    'requested_at' => now(),
                    'last_seen_at' => now(),
                ]);
            } else {
                $id = DB::table('perangkat_hp')->insertGetId([
                    'nama_perangkat' => $devName,
                    'tipe_os' => $data['tipe_os'] ?? 'OTHER',
                    'device_identifier' => $devUid,
                    'status' => ArsipEnums::DEVICE_WAITING,
                    'last_ip_address' => $request->ip(),
                    'requested_at' => now(),
                    'last_seen_at' => now(),
                ]);
            }

            DB::table('qr_pairing_token')->where('id', $qr->id)->update([
                'perangkat_id' => $id,
                'status' => ArsipEnums::QR_CLAIMED,
                'used_at' => now(),
            ]);

            return ['device_id' => $id];
        });

        if (isset($result['error'])) {
            [$status, $code, $msg] = $result['error'];

            return response()->json(['ok' => false, 'message' => $msg, 'code' => $code], $status);
        }

        return response()->json([
            'ok' => true,
            'device_id' => $result['device_id'],
            'status' => ArsipEnums::DEVICE_WAITING,
            'message' => 'Permintaan pairing terkirim. Menunggu persetujuan Admin di laptop.',
        ], 201);
    }

    public function pairingStatus(string $code): JsonResponse
    {
        $qr = DB::table('qr_pairing_token')
            ->where('qr_token_hash', hash('sha256', trim($code)))
            ->first();

        if (! $qr || ! $qr->perangkat_id) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi pairing tidak ditemukan.',
                'code' => 'PAIRING_NOT_FOUND',
            ], 404);
        }

        $device = DB::table('perangkat_hp')
            ->select('id', 'nama_perangkat', 'tipe_os', 'status')
            ->where('id', $qr->perangkat_id)
            ->first();

        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Perangkat tidak ditemukan.', 'code' => 'DEVICE_NOT_FOUND'], 404);
        }

        $authToken = null;
        if ($device->status === ArsipEnums::DEVICE_CONNECTED && $qr->status === ArsipEnums::QR_CLAIMED) {
            // ambil token sekali pakai dari cache lokal, gak pernah disimpan mentah di db
            $authToken = Cache::pull("pairing_pickup:{$qr->id}");
            if ($authToken !== null) {
                DB::table('qr_pairing_token')->where('id', $qr->id)->update(['status' => ArsipEnums::QR_USED]);
            }
        }

        return response()->json([
            'ok' => true,
            'status' => $device->status,
            'device' => $device,
            'auth_token' => $authToken,
        ]);
    }

    public function listDevices(): JsonResponse
    {
        ConnectedDevice::expireStaleSessions();
        $maxHours = ConnectedDevice::maxSessionHours();

        $devices = DB::table('perangkat_hp as p')
            ->leftJoin('admin as a', 'a.id', '=', 'p.status_updated_by_admin_id')
            ->select(
                'p.id', 'p.nama_perangkat', 'p.tipe_os', 'p.device_identifier',
                'p.status', 'p.last_ip_address', 'p.requested_at', 'p.approved_at',
                'p.last_seen_at', 'p.status_updated_at', 'a.nama_lengkap as updated_by_admin',
                DB::raw('p.auth_token_hash IS NOT NULL as has_token')
            )
            ->where('p.status', '!=', ArsipEnums::DEVICE_DELETED)
            ->whereNull('p.deleted_at')
            ->orderByRaw("CASE p.status WHEN 'WAITING_APPROVAL' THEN 1 WHEN 'CONNECTED' THEN 2 WHEN 'DISCONNECTED' THEN 3 WHEN 'BLOCKED' THEN 4 WHEN 'REJECTED' THEN 5 ELSE 9 END")
            ->orderByDesc('p.requested_at')
            ->get()
            ->map(function (object $d) use ($maxHours): object {
                $d->has_token = (bool) $d->has_token;
                $d->session_expires_at = ($d->status === ArsipEnums::DEVICE_CONNECTED && $d->approved_at)
                    ? Carbon::parse($d->approved_at)->addHours($maxHours)->toIso8601String()
                    : null;

                return $d;
            });

        return response()->json(['ok' => true, 'devices' => $devices, 'max_session_hours' => $maxHours]);
    }

    public function approveDevice(Request $request, int $id): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $device = DB::table('perangkat_hp')->where('id', $id)->whereNull('deleted_at')->first();

        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Perangkat tidak ditemukan.', 'code' => 'DEVICE_NOT_FOUND'], 404);
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $qr = DB::table('qr_pairing_token')
            ->where('perangkat_id', $id)
            ->where('status', ArsipEnums::QR_CLAIMED)
            ->orderByDesc('id')
            ->first();

        $conflict = DB::transaction(function () use ($id, $device, $admin, $tokenHash): ?string {
            if ($this->hasConnectedConflict($id, $device)) {
                return 'Perangkat atau nama perangkat yang sama sudah sedang terhubung (CONNECTED).';
            }

            DB::table('perangkat_hp')->where('id', $id)->update([
                'auth_token_hash' => $tokenHash,
                'status' => ArsipEnums::DEVICE_CONNECTED,
                'approved_at' => now(),
                'status_updated_by_admin_id' => $admin->id,
                'status_updated_at' => now(),
            ]);

            DB::table('log_perangkat_hp')->insert([
                'perangkat_id' => $id,
                'admin_id' => $admin->id,
                'aksi' => 'APPROVE',
                'keterangan' => 'Perangkat disetujui untuk mengakses scanner.',
                'created_at' => now(),
            ]);

            return null;
        });

        if ($conflict !== null) {
            return response()->json(['ok' => false, 'message' => $conflict, 'code' => 'DEVICE_DUPLICATE_CONNECTED'], 409);
        }

        if ($qr) {
            // shortcut: token dipegang 10 menit di cache lokal; kalau hp keburu ditutup, tinggal bikin qr baru
            Cache::put("pairing_pickup:{$qr->id}", $rawToken, now()->addMinutes(10));
        }

        return response()->json([
            'ok' => true,
            'message' => 'Perangkat berhasil disetujui dan terhubung.',
            'device_id' => $id,
            'status' => ArsipEnums::DEVICE_CONNECTED,
        ]);
    }

    public function updateDeviceStatus(Request $request, int $id): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $data = $request->validate([
            'status' => ['required', 'in:REJECTED,DISCONNECTED,BLOCKED,DELETED,CONNECTED'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $device = DB::table('perangkat_hp')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Perangkat tidak ditemukan.', 'code' => 'DEVICE_NOT_FOUND'], 404);
        }

        $newStatus = $data['status'];
        $update = [
            'status' => $newStatus,
            'status_updated_by_admin_id' => $admin->id,
            'status_updated_at' => now(),
        ];

        if ($newStatus === ArsipEnums::DEVICE_DELETED) {
            $update['deleted_at'] = now();
            $update['auth_token_hash'] = null;
        } elseif ($newStatus === ArsipEnums::DEVICE_REJECTED || $newStatus === ArsipEnums::DEVICE_DISCONNECTED) {
            $update['auth_token_hash'] = null;
        } elseif ($newStatus === ArsipEnums::DEVICE_CONNECTED) {
            if (! $device->auth_token_hash) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Sesi perangkat ini sudah terputus/habis. Minta HP memindai QR baru untuk menyambung ulang.',
                    'code' => 'REPAIR_REQUIRED',
                ], 409);
            }
            $update['approved_at'] = now();
        }

        $aksi = ArsipEnums::DEVICE_CONTROL_MAP[$newStatus] ?? 'DISCONNECT';

        $conflict = DB::transaction(function () use ($id, $device, $newStatus, $update, $admin, $aksi, $data): ?string {
            if ($newStatus === ArsipEnums::DEVICE_CONNECTED && $this->hasConnectedConflict($id, $device)) {
                return 'Tidak bisa mengaktifkan karena perangkat atau nama yang sama sudah CONNECTED.';
            }

            DB::table('perangkat_hp')->where('id', $id)->update($update);

            DB::table('log_perangkat_hp')->insert([
                'perangkat_id' => $id,
                'admin_id' => $admin->id,
                'aksi' => $aksi,
                'keterangan' => $data['keterangan'] ?? "Status diubah menjadi {$update['status']}",
                'created_at' => now(),
            ]);

            return null;
        });

        if ($conflict !== null) {
            return response()->json(['ok' => false, 'message' => $conflict, 'code' => 'DEVICE_DUPLICATE_CONNECTED'], 409);
        }

        return response()->json([
            'ok' => true,
            'message' => "Status perangkat diperbarui menjadi {$newStatus}.",
            'status' => $newStatus,
        ]);
    }

    private function hasConnectedConflict(int $excludeId, object $device): bool
    {
        return DB::table('perangkat_hp')
            ->where('id', '!=', $excludeId)
            ->where('status', ArsipEnums::DEVICE_CONNECTED)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($device) {
                $q->where('device_identifier', $device->device_identifier)
                    ->orWhereRaw('LOWER(nama_perangkat) = ?', [mb_strtolower($device->nama_perangkat)]);
            })
            ->lockForUpdate()
            ->exists();
    }
}
