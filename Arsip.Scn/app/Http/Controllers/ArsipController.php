<?php

namespace App\Http\Controllers;

use App\Enums\ArsipEnums;
use App\Services\DynamicTableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArsipController extends Controller
{
    public function __construct(private readonly DynamicTableService $dynamicTable) {}

    public function storeFromScanner(Request $request): JsonResponse
    {
        $device = $request->attributes->get('device');

        return $this->persistArsip($request, (int) $device->id, null);
    }

    public function pending(Request $request): JsonResponse
    {
        $query = $this->baseArsipQuery()->where('a.status', ArsipEnums::ARSIP_PENDING);

        if ($request->filled('bagian_id')) {
            $query->where('a.bagian_id', (int) $request->query('bagian_id'));
        }
        if ($request->filled('jenis_berkas_id')) {
            $query->where('a.jenis_berkas_id', (int) $request->query('jenis_berkas_id'));
        }

        $items = $query->orderByDesc('a.scanned_at')->limit(100)->get()->map(fn (object $r) => $this->formatArsipRow($r));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function show(int $id): JsonResponse
    {
        $row = $this->baseArsipQuery()->where('a.id', $id)->first();
        if (! $row) {
            return response()->json(['ok' => false, 'message' => 'Arsip tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        return response()->json(['ok' => true, 'item' => $this->formatArsipRow($row)]);
    }

    public function storeFromAdmin(Request $request): JsonResponse
    {
        $admin = $request->attributes->get('admin');

        return $this->persistArsip($request, null, (int) $admin->id);
    }

    /** Simpan arsip baru, dipakai bareng sama scanner HP (PENDING) dan input admin (APPROVED). */
    private function persistArsip(Request $request, ?int $deviceId, ?int $adminId): JsonResponse
    {
        // tolak kalau ada kiriman file/foto, yang disimpan cuma teksnya aja
        if ($request->hasAny(['image_base64', 'foto', 'photo', 'file', 'image'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Data arsip tidak boleh menyertakan file atau buffer foto.',
                'code' => 'ZERO_PHOTO_ONLY',
            ], 400);
        }

        $data = $request->validate([
            'boks_id' => ['required', 'integer', 'exists:boks,id'],
            'bagian_id' => ['nullable', 'integer', 'exists:bagian,id'],
            'bagian_custom' => ['nullable', 'string', 'max:150'],
            'jenis_berkas_id' => ['nullable', 'integer', 'exists:jenis_berkas,id'],
            'jenis_berkas_custom' => ['nullable', 'string', 'max:150'],
            'judul_dokumen' => ['required', 'string', 'min:2', 'max:255'],
            'nomor_dokumen' => ['nullable', 'string', 'max:150'],
            'nomor_cif' => ['nullable', 'regex:/^\d+$/', 'max:30'],
            'nomor_rekening' => ['nullable', 'regex:/^\d+$/', 'max:40'],
            'nama_nasabah_pihak' => ['nullable', 'string', 'max:200'],
            'tanggal_dokumen' => ['nullable', 'date'],
            'data_field_json' => ['nullable', 'array'],
            'raw_ocr_text' => ['nullable', 'string', 'max:50000'],
            'is_koreksi_petugas' => ['nullable', 'boolean'],
            'catatan_verifikasi' => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($data['bagian_id']) && trim((string) ($data['bagian_custom'] ?? '')) === '') {
            return response()->json(['ok' => false, 'message' => 'Pilih Bagian atau isi Bagian Custom.', 'code' => 'BAGIAN_REQUIRED'], 422);
        }
        if (empty($data['jenis_berkas_id']) && trim((string) ($data['jenis_berkas_custom'] ?? '')) === '') {
            return response()->json(['ok' => false, 'message' => 'Pilih Kategori Berkas atau isi Kategori Custom.', 'code' => 'JENIS_REQUIRED'], 422);
        }

        $fieldsMap = $this->validateAndNormalizeTypedFields(
            ! empty($data['jenis_berkas_id']) ? (int) $data['jenis_berkas_id'] : null,
            $this->sanitizeFieldMap($data['data_field_json'] ?? []),
            true,
        );
        $jenisBerkas = ! empty($data['jenis_berkas_id'])
            ? DB::table('jenis_berkas')->where('id', (int) $data['jenis_berkas_id'])->first()
            : null;

        $isAdmin = $adminId !== null;
        $status = $isAdmin ? ArsipEnums::ARSIP_APPROVED : ArsipEnums::ARSIP_PENDING;
        $now = now()->toDateTimeString();
        $derived = $this->deriveSummaryColumns($fieldsMap);

        $arsipId = DB::transaction(function () use ($deviceId, $adminId, $isAdmin, $status, $now, $data, $fieldsMap, $jenisBerkas, $derived): int {
            $row = [
                'perangkat_id' => $deviceId,
                'boks_id' => (int) $data['boks_id'],
                'bagian_id' => $data['bagian_id'] ?? null,
                'bagian_custom' => empty($data['bagian_id']) ? trim((string) ($data['bagian_custom'] ?? '')) : null,
                'jenis_berkas_id' => $data['jenis_berkas_id'] ?? null,
                'jenis_berkas_custom' => empty($data['jenis_berkas_id']) ? trim((string) ($data['jenis_berkas_custom'] ?? '')) : null,
                'nomor_dokumen' => ($data['nomor_dokumen'] ?? null) ?: $derived['nomor_dokumen'],
                'nomor_cif' => ($data['nomor_cif'] ?? null) ?: $derived['nomor_cif'],
                'nomor_rekening' => ($data['nomor_rekening'] ?? null) ?: $derived['nomor_rekening'],
                'judul_dokumen' => trim($data['judul_dokumen']),
                'nama_nasabah_pihak' => ($data['nama_nasabah_pihak'] ?? null) ?: $derived['nama_nasabah_pihak'],
                'tanggal_dokumen' => ($data['tanggal_dokumen'] ?? null) ?: $derived['tanggal_dokumen'],
                'data_field_json' => json_encode($fieldsMap, JSON_UNESCAPED_UNICODE),
                'raw_ocr_text' => $isAdmin ? null : ($data['raw_ocr_text'] ?? null),
                'is_koreksi_petugas' => $isAdmin ? 0 : (! empty($data['is_koreksi_petugas']) ? 1 : 0),
                'status' => $status,
                'scanned_at' => $now,
                'updated_at' => $now,
            ];

            if ($isAdmin) {
                $row['verified_by_admin_id'] = $adminId;
                $row['verified_at'] = $now;
                $row['catatan_verifikasi'] = $data['catatan_verifikasi'] ?? 'Input langsung oleh Admin';
            }

            $id = DB::table('arsip_dokumen')->insertGetId($row);

            if ($jenisBerkas && $jenisBerkas->nama_tabel_fisik) {
                $this->dynamicTable->syncRow(
                    $jenisBerkas->nama_tabel_fisik,
                    $id,
                    $deviceId,
                    (int) $data['boks_id'],
                    $status,
                    $fieldsMap,
                    $isAdmin ? $now : null,
                );
            }

            if ($isAdmin) {
                DB::table('log_verifikasi_arsip')->insert([
                    'arsip_id' => $id,
                    'admin_id' => $adminId,
                    'aksi' => 'APPROVE',
                    'data_sebelum' => null,
                    'data_sesudah' => json_encode(['status' => $status, 'judul_dokumen' => trim($data['judul_dokumen'])], JSON_UNESCAPED_UNICODE),
                    'catatan' => $data['catatan_verifikasi'] ?? 'Input manual langsung oleh Admin',
                    'created_at' => $now,
                ]);
            }

            return $id;
        });

        return response()->json([
            'ok' => true,
            'id' => $arsipId,
            'status' => $status,
            'message' => $isAdmin
                ? 'Arsip baru berhasil disimpan langsung ke daftar APPROVED.'
                : 'Arsip berhasil dikirim ke antrean verifikasi Admin.',
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $before = DB::table('arsip_dokumen')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $before) {
            return response()->json(['ok' => false, 'message' => 'Arsip tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $data = $request->validate([
            'boks_id' => ['sometimes', 'integer', 'exists:boks,id'],
            'judul_dokumen' => ['sometimes', 'string', 'min:2', 'max:255'],
            'nomor_dokumen' => ['nullable', 'string', 'max:150'],
            'nomor_cif' => ['nullable', 'regex:/^\d+$/', 'max:30'],
            'nomor_rekening' => ['nullable', 'regex:/^\d+$/', 'max:40'],
            'nama_nasabah_pihak' => ['nullable', 'string', 'max:200'],
            'tanggal_dokumen' => ['nullable', 'date'],
            'data_field_json' => ['nullable', 'array'],
            'catatan_verifikasi' => ['nullable', 'string', 'max:1000'],
        ]);

        $fieldsMap = array_key_exists('data_field_json', $data)
            ? $this->validateAndNormalizeTypedFields(
                $before->jenis_berkas_id ? (int) $before->jenis_berkas_id : null,
                $this->sanitizeFieldMap($data['data_field_json'] ?? []),
                false,
            )
            : (json_decode((string) $before->data_field_json, true) ?: []);

        $newBoksId = (int) ($data['boks_id'] ?? $before->boks_id);
        $aksi = ($newBoksId !== (int) $before->boks_id) ? 'EDIT_LOKASI' : 'EDIT_DATA';
        $hasFieldsUpdate = array_key_exists('data_field_json', $data);
        $derived = $hasFieldsUpdate ? $this->deriveSummaryColumns($fieldsMap) : [];

        $updatePayload = [
            'boks_id' => $newBoksId,
            'judul_dokumen' => isset($data['judul_dokumen']) ? trim($data['judul_dokumen']) : $before->judul_dokumen,
            'nomor_dokumen' => array_key_exists('nomor_dokumen', $data) ? $data['nomor_dokumen'] : ($hasFieldsUpdate ? ($derived['nomor_dokumen'] ?? $before->nomor_dokumen) : $before->nomor_dokumen),
            'nomor_cif' => array_key_exists('nomor_cif', $data) ? $data['nomor_cif'] : ($hasFieldsUpdate ? ($derived['nomor_cif'] ?? $before->nomor_cif) : $before->nomor_cif),
            'nomor_rekening' => array_key_exists('nomor_rekening', $data) ? $data['nomor_rekening'] : ($hasFieldsUpdate ? ($derived['nomor_rekening'] ?? $before->nomor_rekening) : $before->nomor_rekening),
            'nama_nasabah_pihak' => array_key_exists('nama_nasabah_pihak', $data) ? $data['nama_nasabah_pihak'] : ($hasFieldsUpdate ? ($derived['nama_nasabah_pihak'] ?? $before->nama_nasabah_pihak) : $before->nama_nasabah_pihak),
            'tanggal_dokumen' => array_key_exists('tanggal_dokumen', $data) ? $data['tanggal_dokumen'] : ($hasFieldsUpdate ? ($derived['tanggal_dokumen'] ?? $before->tanggal_dokumen) : $before->tanggal_dokumen),
            'data_field_json' => json_encode($fieldsMap, JSON_UNESCAPED_UNICODE),
            'catatan_verifikasi' => array_key_exists('catatan_verifikasi', $data) ? $data['catatan_verifikasi'] : $before->catatan_verifikasi,
            'updated_at' => now(),
        ];

        $jenisBerkas = $before->jenis_berkas_id
            ? DB::table('jenis_berkas')->where('id', $before->jenis_berkas_id)->first()
            : null;

        DB::transaction(function () use ($id, $before, $updatePayload, $admin, $aksi, $fieldsMap, $jenisBerkas): void {
            DB::table('arsip_dokumen')->where('id', $id)->update($updatePayload);

            if ($jenisBerkas && $jenisBerkas->nama_tabel_fisik) {
                $this->dynamicTable->syncRow(
                    $jenisBerkas->nama_tabel_fisik,
                    $id,
                    $before->perangkat_id !== null ? (int) $before->perangkat_id : null,
                    (int) $updatePayload['boks_id'],
                    (string) $before->status,
                    $fieldsMap,
                    $before->verified_at,
                );
            }

            DB::table('log_verifikasi_arsip')->insert([
                'arsip_id' => $id,
                'admin_id' => $admin->id,
                'aksi' => $aksi,
                'data_sebelum' => json_encode($before, JSON_UNESCAPED_UNICODE),
                'data_sesudah' => json_encode($updatePayload, JSON_UNESCAPED_UNICODE),
                'catatan' => $updatePayload['catatan_verifikasi'] ?? 'Perubahan oleh Admin',
                'created_at' => now(),
            ]);
        });

        return response()->json(['ok' => true, 'message' => 'Perubahan arsip berhasil disimpan.']);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $before = DB::table('arsip_dokumen')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $before) {
            return response()->json(['ok' => false, 'message' => 'Arsip tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $verifiedAt = now()->toDateTimeString();
        $jenisBerkas = $before->jenis_berkas_id
            ? DB::table('jenis_berkas')->where('id', $before->jenis_berkas_id)->first()
            : null;

        DB::transaction(function () use ($id, $before, $admin, $verifiedAt, $jenisBerkas, $request): void {
            DB::table('arsip_dokumen')->where('id', $id)->update([
                'status' => ArsipEnums::ARSIP_APPROVED,
                'verified_by_admin_id' => $admin->id,
                'verified_at' => $verifiedAt,
                'catatan_verifikasi' => $request->input('catatan_verifikasi', $before->catatan_verifikasi),
                'updated_at' => now(),
            ]);

            if ($jenisBerkas && $jenisBerkas->nama_tabel_fisik) {
                $this->dynamicTable->updateStatus($jenisBerkas->nama_tabel_fisik, $id, ArsipEnums::ARSIP_APPROVED, $verifiedAt);
            }

            DB::table('log_verifikasi_arsip')->insert([
                'arsip_id' => $id,
                'admin_id' => $admin->id,
                'aksi' => 'APPROVE',
                'data_sebelum' => json_encode(['status' => $before->status]),
                'data_sesudah' => json_encode(['status' => ArsipEnums::ARSIP_APPROVED, 'verified_at' => $verifiedAt]),
                'catatan' => $request->input('catatan_verifikasi', 'Arsip disetujui Admin'),
                'created_at' => now(),
            ]);
        });

        return response()->json(['ok' => true, 'message' => 'Arsip disetujui (APPROVED) dan siap dicari.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $admin = $request->attributes->get('admin');
        $before = DB::table('arsip_dokumen')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $before) {
            return response()->json(['ok' => false, 'message' => 'Arsip tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $deletedAt = now()->toDateTimeString();
        $jenisBerkas = $before->jenis_berkas_id
            ? DB::table('jenis_berkas')->where('id', $before->jenis_berkas_id)->first()
            : null;

        // pakai soft delete aja biar riwayat arsip tetap aman
        DB::transaction(function () use ($id, $before, $admin, $deletedAt, $jenisBerkas, $request): void {
            DB::table('arsip_dokumen')->where('id', $id)->update([
                'status' => ArsipEnums::ARSIP_DELETED,
                'deleted_at' => $deletedAt,
                'updated_at' => now(),
            ]);

            if ($jenisBerkas && $jenisBerkas->nama_tabel_fisik) {
                $this->dynamicTable->updateStatus($jenisBerkas->nama_tabel_fisik, $id, ArsipEnums::ARSIP_DELETED, $before->verified_at, $deletedAt);
            }

            DB::table('log_verifikasi_arsip')->insert([
                'arsip_id' => $id,
                'admin_id' => $admin->id,
                'aksi' => 'DELETE',
                'data_sebelum' => json_encode(['status' => $before->status]),
                'data_sesudah' => json_encode(['status' => ArsipEnums::ARSIP_DELETED, 'deleted_at' => $deletedAt]),
                'catatan' => $request->input('catatan', 'Arsip dihapus (soft delete) saat verifikasi'),
                'created_at' => now(),
            ]);
        });

        return response()->json(['ok' => true, 'message' => 'Arsip dihapus (soft delete).']);
    }

    public function search(Request $request): JsonResponse
    {
        $query = $this->baseArsipQuery()->where('a.status', ArsipEnums::ARSIP_APPROVED);
        $q = trim((string) $request->query('q', ''));

        if ($q !== '') {
            $tokens = preg_split('/\s+/', $q) ?: [];
            $booleanExpr = implode(' ', array_map(
                fn (string $t): string => '+'.preg_replace('/[^\p{L}\p{N}_]/u', '', $t).'*',
                array_filter($tokens, fn (string $t): bool => mb_strlen(preg_replace('/[^\p{L}\p{N}_]/u', '', $t) ?? '') >= 3)
            ));

            $isMysql = DB::getDriverName() !== 'sqlite';
            $like = '%'.$q.'%';
            $query->where(function ($sub) use ($booleanExpr, $like, $isMysql) {
                if ($isMysql && $booleanExpr !== '') {
                    $sub->whereRaw(
                        'MATCH(a.nomor_dokumen, a.nomor_cif, a.nomor_rekening, a.judul_dokumen, a.nama_nasabah_pihak, a.raw_ocr_text) AGAINST (? IN BOOLEAN MODE)',
                        [$booleanExpr]
                    );
                }
                $sub->orWhere('a.nomor_dokumen', 'LIKE', $like)
                    ->orWhere('a.nomor_cif', 'LIKE', $like)
                    ->orWhere('a.nomor_rekening', 'LIKE', $like)
                    ->orWhere('a.judul_dokumen', 'LIKE', $like)
                    ->orWhere('a.nama_nasabah_pihak', 'LIKE', $like)
                    ->orWhere('a.raw_ocr_text', 'LIKE', $like);
            });
        }

        if ($request->filled('bagian_id')) {
            $query->where('a.bagian_id', (int) $request->query('bagian_id'));
        }
        if ($request->filled('jenis_berkas_id')) {
            $query->where('a.jenis_berkas_id', (int) $request->query('jenis_berkas_id'));
        }
        if ($request->filled('lemari_id')) {
            $query->where('l.id', (int) $request->query('lemari_id'));
        }
        if ($request->filled('rak_id')) {
            $query->where('r.id', (int) $request->query('rak_id'));
        }
        if ($request->filled('boks_id')) {
            $query->where('b.id', (int) $request->query('boks_id'));
        }

        $items = $query->orderByDesc('a.verified_at')->limit(100)->get()->map(fn (object $r) => $this->formatArsipRow($r));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    /** Ambil isi tabel fisik kategori (arsip_cat_<slug>), sekalian bisa export CSV. */
    public function categoryTable(Request $request, int $jenisBerkasId): JsonResponse|StreamedResponse
    {
        $cat = DB::table('jenis_berkas as jb')
            ->join('bagian as b', 'b.id', '=', 'jb.bagian_id')
            ->select('jb.*', 'b.nama_bagian', 'b.kode_bagian')
            ->where('jb.id', $jenisBerkasId)
            ->first();

        if (! $cat || ! $cat->nama_tabel_fisik) {
            return response()->json(['ok' => false, 'message' => 'Tabel fisik kategori tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $fields = DB::table('template_field_berkas')
            ->where('jenis_berkas_id', $jenisBerkasId)
            ->orderBy('urutan')
            ->get();

        $fieldNames = $fields->pluck('nama_field')->all();
        $status = $request->query('status');
        $q = $request->query('q');
        $rows = $this->dynamicTable->fetchRows(
            $cat->nama_tabel_fisik,
            $fieldNames,
            is_string($status) ? $status : null,
            is_string($q) ? $q : null,
            $request->query('export') === 'csv' ? 5000 : 150
        );

        if ($request->query('export') === 'csv') {
            $filename = $cat->nama_tabel_fisik.'_'.now()->format('Ymd_His').'.csv';

            return response()->streamDownload(function () use ($fields, $rows): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM untuk Excel
                $header = ['ID Arsip', 'Status', 'Judul Dokumen', 'Lokasi Fisik', 'Ruangan'];
                foreach ($fields as $f) {
                    $header[] = $f->label_field;
                }
                $header[] = 'Perangkat HP';
                $header[] = 'Waktu Scan';
                fputcsv($out, $header);

                foreach ($rows as $row) {
                    $line = [$row->arsip_id, $row->status, $row->judul_dokumen, $row->lokasi_fisik, $row->ruangan ?? ''];
                    foreach ($fields as $f) {
                        $col = $f->nama_field;
                        $line[] = $row->$col ?? '';
                    }
                    $line[] = $row->nama_perangkat;
                    $line[] = $row->scanned_at;
                    fputcsv($out, array_map([$this, 'escapeCsvCell'], $line));
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->json([
            'ok' => true,
            'kategori' => $cat,
            'columns' => $fields,
            'rows' => $rows,
        ]);
    }

    private function baseArsipQuery()
    {
        return DB::table('arsip_dokumen as a')
            ->leftJoin('perangkat_hp as p', 'p.id', '=', 'a.perangkat_id')
            ->join('boks as b', 'b.id', '=', 'a.boks_id')
            ->join('rak as r', 'r.id', '=', 'b.rak_id')
            ->join('lemari as l', 'l.id', '=', 'r.lemari_id')
            ->leftJoin('bagian as bg', 'bg.id', '=', 'a.bagian_id')
            ->leftJoin('jenis_berkas as jb', 'jb.id', '=', 'a.jenis_berkas_id')
            ->leftJoin('admin as adm', 'adm.id', '=', 'a.verified_by_admin_id')
            ->select(
                'a.*',
                DB::raw("COALESCE(p.nama_perangkat, 'Input Admin') as nama_perangkat"),
                'b.kode_boks', 'b.nama_boks', 'b.rak_id',
                'r.kode_rak', 'r.nama_rak', 'r.lemari_id',
                'l.kode_lemari', 'l.nama_lemari', 'l.ruangan',
                DB::raw('COALESCE(bg.nama_bagian, a.bagian_custom) as nama_bagian'),
                DB::raw('COALESCE(jb.nama_berkas, a.jenis_berkas_custom) as nama_berkas'),
                'jb.nama_tabel_fisik',
                'adm.nama_lengkap as verified_by_admin'
            )
            ->whereNull('a.deleted_at');
    }

    /** @return array<string, mixed> */
    private function formatArsipRow(object $r): array
    {
        $arr = (array) $r;
        $arr['data_field_json'] = is_string($r->data_field_json)
            ? (json_decode($r->data_field_json, true) ?: [])
            : ($r->data_field_json ?: []);
        $arr['lokasi_fisik'] = "{$r->kode_lemari} > {$r->kode_rak} > {$r->kode_boks}";

        return $arr;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function sanitizeFieldMap(array $input): array
    {
        $clean = [];
        foreach ($input as $k => $v) {
            $key = trim((string) $k);
            if ($key === '') {
                continue;
            }
            $clean[$key] = is_scalar($v) ? trim((string) $v) : '';
        }

        return $clean;
    }

    /**
     * Cek dan rapikan isi kolom dinamis sesuai tipe datanya (huruf, angka, rupiah, tanggal).
     *
     * @param array<string, string> $fieldsMap
     * @return array<string, string>
     */
    private function validateAndNormalizeTypedFields(?int $jenisBerkasId, array $fieldsMap, bool $checkRequired): array
    {
        if (! $jenisBerkasId) {
            return $fieldsMap;
        }

        $specs = DB::table('template_field_berkas')
            ->select('nama_field', 'label_field', 'tipe_data', 'is_required')
            ->where('jenis_berkas_id', $jenisBerkasId)
            ->get();

        $errors = [];
        foreach ($specs as $spec) {
            $key = $spec->nama_field;
            $label = $spec->label_field;
            $val = trim((string) ($fieldsMap[$key] ?? ''));

            if ($val === '') {
                if ($checkRequired && (bool) $spec->is_required) {
                    $errors["data_field_json.{$key}"] = ["Kolom {$label} wajib diisi."];
                }
                continue;
            }

            switch (strtoupper((string) $spec->tipe_data)) {
                case 'NUMBER':
                    if (! preg_match('/^\d+$/', $val)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} (NUMBER) hanya boleh berisi angka 0-9."];
                    }
                    break;

                case 'CURRENCY':
                    $stripped = preg_replace('/^Rp\.?\s*/i', '', $val);
                    $stripped = preg_replace('/,-$/', '', (string) $stripped);
                    $stripped = str_replace(['.', ' '], '', (string) $stripped);
                    if (! preg_match('/^\d+(?:,\d{1,2})?$/', $stripped)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} (CURRENCY) harus berupa nominal angka Rupiah yang valid."];
                    } else {
                        $parts = explode(',', $stripped, 2);
                        $formatted = 'Rp '.number_format((int) $parts[0], 0, ',', '.');
                        $fieldsMap[$key] = isset($parts[1]) ? $formatted.','.$parts[1] : $formatted;
                    }
                    break;

                case 'DATE':
                    $normalized = $this->normalizeStrictDate($val);
                    if ($normalized === null) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} (DATE) harus berupa tanggal yang valid (YYYY-MM-DD)."];
                    } else {
                        $fieldsMap[$key] = $normalized;
                    }
                    break;

                case 'TEXT_UPPER':
                    if (mb_strlen($val) > 255) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} maksimal 255 karakter."];
                    } elseif (! preg_match('/^[A-Za-z ]+$/', $val)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} hanya boleh berisi huruf kapital dan spasi, tanpa angka atau simbol."];
                    } else {
                        $fieldsMap[$key] = strtoupper($val);
                    }
                    break;

                case 'ALPHANUMERIC':
                    if (mb_strlen($val) > 255) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} maksimal 255 karakter."];
                    } elseif (! preg_match('/^[A-Za-z0-9 ]+$/', $val)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} hanya boleh berisi huruf, angka, dan spasi tanpa simbol."];
                    }
                    break;

                case 'STATUS':
                    if (mb_strlen($val) > 100) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} maksimal 100 karakter."];
                    } elseif (! preg_match('/^[A-Za-z0-9 ]+$/', $val)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} harus berupa pilihan status yang valid."];
                    } else {
                        $fieldsMap[$key] = preg_replace('/\s+/', ' ', $val) ?? $val;
                    }
                    break;

                default: // TEXT (hanya huruf besar/kecil & spasi, tanpa angka/simbol)
                    if (mb_strlen($val) > 255) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} maksimal 255 karakter."];
                    } elseif (! preg_match('/^[A-Za-z ]+$/', $val)) {
                        $errors["data_field_json.{$key}"] = ["Kolom {$label} hanya boleh berisi huruf (besar/kecil) dan spasi, tanpa angka atau simbol."];
                    }
                    break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $fieldsMap;
    }

    private function normalizeStrictDate(string $raw): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $raw : null;
        }
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $raw, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];

            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        return null;
    }

    private function escapeCsvCell(mixed $val): string
    {
        $str = (string) ($val ?? '');

        return preg_match('/^[=+\-@]/', $str) ? "'".$str : $str;
    }

    /**
     * @param array<string, string> $fieldsMap
     * @return array{nomor_dokumen: ?string, nomor_cif: ?string, nomor_rekening: ?string, nama_nasabah_pihak: ?string, tanggal_dokumen: ?string}
     */
    private function deriveSummaryColumns(array $fieldsMap): array
    {
        $pickedDate = $this->pickFromMap($fieldsMap, ['tanggal_dokumen', 'tanggal_transaksi', 'tanggal_akad', 'tanggal_surat', 'tanggal']);

        return [
            'nomor_dokumen' => $this->pickFromMap($fieldsMap, ['no_akad', 'no_surat', 'no_voucher', 'no_aplikasi', 'no_referensi', 'nomor_dokumen']),
            'nomor_cif' => $this->pickFromMap($fieldsMap, ['no_cif', 'cif', 'nomor_cif']),
            'nomor_rekening' => $this->pickFromMap($fieldsMap, ['no_rekening', 'nomor_rekening', 'rekening_asal']),
            'nama_nasabah_pihak' => $this->pickFromMap($fieldsMap, ['nama_nasabah', 'nama', 'atas_nama', 'nama_penerima']),
            'tanggal_dokumen' => $pickedDate !== null ? $this->normalizeStrictDate($pickedDate) : null,
        ];
    }

    /**
     * @param array<string, string> $map
     * @param list<string> $keys
     */
    private function pickFromMap(array $map, array $keys): ?string
    {
        foreach ($keys as $k) {
            if (! empty($map[$k])) {
                return $map[$k];
            }
        }

        return null;
    }
}
