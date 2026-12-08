<?php

namespace App\Http\Controllers;

use App\Enums\ArsipEnums;
use App\Services\DynamicTableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public function __construct(private readonly DynamicTableService $dynamicTable) {}

    // 1. lokasi fisik (lemari -> rak -> boks)
    public function lokasi(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'lemari' => DB::table('lemari')->orderBy('kode_lemari')->get(),
            'rak' => DB::table('rak as r')
                ->join('lemari as l', 'l.id', '=', 'r.lemari_id')
                ->select('r.*', 'l.kode_lemari', 'l.nama_lemari')
                ->orderBy('l.kode_lemari')->orderBy('r.kode_rak')->get(),
            'boks' => DB::table('boks as b')
                ->join('rak as r', 'r.id', '=', 'b.rak_id')
                ->join('lemari as l', 'l.id', '=', 'r.lemari_id')
                ->select('b.*', 'r.lemari_id', 'r.kode_rak', 'r.nama_rak', 'l.kode_lemari', 'l.nama_lemari', 'l.ruangan')
                ->orderBy('l.kode_lemari')->orderBy('r.kode_rak')->orderBy('b.kode_boks')->get(),
        ]);
    }

    public function storeLemari(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode_lemari' => ['required', 'string', 'max:50'],
            'nama_lemari' => ['required', 'string', 'max:150'],
            'ruangan' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $kode = strtoupper(trim($data['kode_lemari']));
        if (DB::table('lemari')->where('kode_lemari', $kode)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Kode lemari sudah dipakai.', 'code' => 'DUPLICATE_CODE'], 409);
        }

        $id = DB::table('lemari')->insertGetId([
            'kode_lemari' => $kode,
            'nama_lemari' => trim($data['nama_lemari']),
            'ruangan' => isset($data['ruangan']) ? trim($data['ruangan']) : null,
            'keterangan' => isset($data['keterangan']) ? trim($data['keterangan']) : null,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Lemari berhasil ditambahkan.'], 201);
    }

    public function deleteLemari(int $id): JsonResponse
    {
        if (DB::table('rak')->where('lemari_id', $id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Hapus rak di dalam lemari ini terlebih dahulu.', 'code' => 'HAS_CHILDREN'], 409);
        }
        DB::table('lemari')->where('id', $id)->delete();

        return response()->json(['ok' => true, 'message' => 'Lemari dihapus.']);
    }

    public function storeRak(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lemari_id' => ['required', 'integer', 'exists:lemari,id'],
            'kode_rak' => ['required', 'string', 'max:50'],
            'nama_rak' => ['required', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $kode = strtoupper(trim($data['kode_rak']));
        if (DB::table('rak')->where('lemari_id', $data['lemari_id'])->where('kode_rak', $kode)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Kode rak sudah ada di lemari tersebut.', 'code' => 'DUPLICATE_CODE'], 409);
        }

        $id = DB::table('rak')->insertGetId([
            'lemari_id' => (int) $data['lemari_id'],
            'kode_rak' => $kode,
            'nama_rak' => trim($data['nama_rak']),
            'keterangan' => isset($data['keterangan']) ? trim($data['keterangan']) : null,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Rak berhasil ditambahkan.'], 201);
    }

    public function deleteRak(int $id): JsonResponse
    {
        if (DB::table('boks')->where('rak_id', $id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Hapus boks di dalam rak ini terlebih dahulu.', 'code' => 'HAS_CHILDREN'], 409);
        }
        DB::table('rak')->where('id', $id)->delete();

        return response()->json(['ok' => true, 'message' => 'Rak dihapus.']);
    }

    public function storeBoks(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rak_id' => ['required', 'integer', 'exists:rak,id'],
            'kode_boks' => ['required', 'string', 'max:50'],
            'nama_boks' => ['required', 'string', 'max:150'],
            'kapasitas' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $kode = strtoupper(trim($data['kode_boks']));
        if (DB::table('boks')->where('rak_id', $data['rak_id'])->where('kode_boks', $kode)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Kode boks sudah ada di rak tersebut.', 'code' => 'DUPLICATE_CODE'], 409);
        }

        $id = DB::table('boks')->insertGetId([
            'rak_id' => (int) $data['rak_id'],
            'kode_boks' => $kode,
            'nama_boks' => trim($data['nama_boks']),
            'kapasitas' => $data['kapasitas'] ?? null,
            'keterangan' => isset($data['keterangan']) ? trim($data['keterangan']) : null,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Boks berhasil ditambahkan.'], 201);
    }

    public function deleteBoks(int $id): JsonResponse
    {
        if (DB::table('arsip_dokumen')->where('boks_id', $id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Boks sudah berisi arsip sehingga tidak dapat dihapus.', 'code' => 'IN_USE'], 409);
        }
        DB::table('boks')->where('id', $id)->delete();

        return response()->json(['ok' => true, 'message' => 'Boks dihapus.']);
    }

    // 2. kamus ceklis kolom filter ocr
    public function listFieldPresets(): JsonResponse
    {
        $presets = DB::table('master_field_preset')
            ->where('is_active', 1)
            ->orderBy('label_field')
            ->get();

        return response()->json(['ok' => true, 'presets' => $presets]);
    }

    public function storeFieldPreset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label_field' => ['required', 'string', 'min:2', 'max:150'],
            'nama_field' => ['nullable', 'string', 'max:64'],
            'tipe_data' => ['required', Rule::in(ArsipEnums::FIELD_TYPES)],
            'kata_kunci_label' => ['nullable', 'string', 'max:150'],
            'regex_pattern' => ['nullable', 'string', 'max:255'],
        ]);

        $namaField = $this->dynamicTable->sanitizeFieldName(($data['nama_field'] ?? '') ?: $data['label_field']);

        if (DB::table('master_field_preset')->where('nama_field', $namaField)->exists()) {
            return response()->json([
                'ok' => false,
                'message' => "Kolom filter '{$namaField}' sudah ada di Kamus Ceklis.",
                'code' => 'DUPLICATE_FIELD',
            ], 409);
        }

        $id = DB::table('master_field_preset')->insertGetId([
            'nama_field' => $namaField,
            'label_field' => trim($data['label_field']),
            'tipe_data' => $data['tipe_data'],
            'kata_kunci_label' => isset($data['kata_kunci_label']) && trim($data['kata_kunci_label']) !== ''
                ? trim($data['kata_kunci_label'])
                : trim($data['label_field']),
            'regex_pattern' => isset($data['regex_pattern']) && trim($data['regex_pattern']) !== ''
                ? trim($data['regex_pattern'])
                : null,
            'is_active' => 1,
            'created_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'preset' => DB::table('master_field_preset')->where('id', $id)->first(),
            'message' => 'Kolom filter ditambahkan ke Kamus Ceklis.',
        ], 201);
    }

    public function updateFieldPreset(Request $request, int $id): JsonResponse
    {
        $preset = DB::table('master_field_preset')->where('id', $id)->first();
        if (! $preset) {
            return response()->json(['ok' => false, 'message' => 'Kolom filter tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $data = $request->validate([
            'label_field' => ['required', 'string', 'min:2', 'max:150'],
            'tipe_data' => ['required', Rule::in(ArsipEnums::FIELD_TYPES)],
            'kata_kunci_label' => ['nullable', 'string', 'max:150'],
            'regex_pattern' => ['nullable', 'string', 'max:255'],
        ]);

        $payload = [
            'label_field' => trim($data['label_field']),
            'tipe_data' => $data['tipe_data'],
            'kata_kunci_label' => isset($data['kata_kunci_label']) && trim($data['kata_kunci_label']) !== ''
                ? trim($data['kata_kunci_label'])
                : trim($data['label_field']),
            'regex_pattern' => isset($data['regex_pattern']) && trim($data['regex_pattern']) !== ''
                ? trim($data['regex_pattern'])
                : null,
        ];

        DB::transaction(function () use ($id, $preset, $payload): void {
            DB::table('master_field_preset')->where('id', $id)->update($payload);
            // ikut samakan label, tipe, & kata kunci pada dokumen yang memakai kolom preset ini
            DB::table('template_field_berkas')
                ->where('nama_field', $preset->nama_field)
                ->update($payload);
        });

        return response()->json([
            'ok' => true,
            'preset' => DB::table('master_field_preset')->where('id', $id)->first(),
            'message' => 'Template kolom berhasil diperbarui.',
        ]);
    }

    public function deleteFieldPreset(int $id): JsonResponse
    {
        $preset = DB::table('master_field_preset')->where('id', $id)->first();
        if (! $preset) {
            return response()->json(['ok' => false, 'message' => 'Kolom filter tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        if (DB::table('template_field_berkas')->where('nama_field', $preset->nama_field)->exists()) {
            return response()->json([
                'ok' => false,
                'message' => "Kolom '{$preset->label_field}' masih dipakai di dokumen/kategori arsip sehingga tidak dapat dihapus.",
                'code' => 'IN_USE',
            ], 409);
        }

        DB::table('master_field_preset')->where('id', $id)->delete();

        return response()->json(['ok' => true, 'message' => 'Kolom filter dihapus dari Kamus Ceklis.']);
    }

    // 3. bagian / divisi
    public function listBagian(): JsonResponse
    {
        $bagian = DB::table('bagian as b')
            ->leftJoin('jenis_berkas as jb', fn ($j) => $j->on('jb.bagian_id', '=', 'b.id')->where('jb.is_active', 1))
            ->select('b.*', DB::raw('COUNT(jb.id) as jumlah_kategori'))
            ->where('b.is_active', 1)
            ->groupBy('b.id', 'b.kode_bagian', 'b.nama_bagian', 'b.ikon_nama', 'b.is_active', 'b.created_at')
            ->orderBy('b.nama_bagian')
            ->get();

        return response()->json(['ok' => true, 'bagian' => $bagian]);
    }

    public function storeBagian(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_bagian' => ['required', 'string', 'min:2', 'max:150'],
            'kode_bagian' => ['nullable', 'string', 'max:50'],
            'ikon_nama' => ['nullable', 'string', 'max:50'],
        ]);

        $rawKode = ($data['kode_bagian'] ?? '') ?: preg_replace('/[^A-Za-z0-9]+/', '_', $data['nama_bagian']);
        $kode = strtoupper(substr(trim((string) $rawKode, '_'), 0, 24) ?: 'BAG');

        if (DB::table('bagian')->where('kode_bagian', $kode)->exists()) {
            return response()->json(['ok' => false, 'message' => "Kode bagian '{$kode}' sudah terdaftar.", 'code' => 'DUPLICATE_CODE'], 409);
        }

        $id = DB::table('bagian')->insertGetId([
            'kode_bagian' => $kode,
            'nama_bagian' => trim($data['nama_bagian']),
            'ikon_nama' => trim((string) (($data['ikon_nama'] ?? '') ?: 'folder')),
            'is_active' => 1,
            'created_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'bagian' => DB::table('bagian')->where('id', $id)->first(),
            'message' => 'Bagian baru berhasil dibuat.',
        ], 201);
    }

    public function deleteBagian(int $id): JsonResponse
    {
        if (DB::table('jenis_berkas')->where('bagian_id', $id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Bagian masih memiliki kategori berkas.', 'code' => 'HAS_CHILDREN'], 409);
        }
        DB::table('bagian')->where('id', $id)->delete();

        return response()->json(['ok' => true, 'message' => 'Bagian dihapus.']);
    }

    // 4. jenis dokumen + ceklis kolom + bikin tabel fisiknya otomatis
    public function listJenisBerkas(): JsonResponse
    {
        $categories = DB::table('jenis_berkas as jb')
            ->join('bagian as b', 'b.id', '=', 'jb.bagian_id')
            ->select('jb.*', 'b.kode_bagian', 'b.nama_bagian', 'b.ikon_nama')
            ->where('jb.is_active', 1)
            ->orderBy('b.nama_bagian')
            ->orderBy('jb.nama_berkas')
            ->get();

        $fieldsByCat = DB::table('template_field_berkas')
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->groupBy('jenis_berkas_id');

        $existingTables = array_flip($this->dynamicTable->listExistingCategoryTables());
        $countsByCat = DB::table('arsip_dokumen')
            ->select('jenis_berkas_id', DB::raw('COUNT(*) as total'))
            ->whereNull('deleted_at')
            ->where('status', '!=', ArsipEnums::ARSIP_DELETED)
            ->whereNotNull('jenis_berkas_id')
            ->groupBy('jenis_berkas_id')
            ->pluck('total', 'jenis_berkas_id')
            ->all();

        $result = $categories->map(function (object $cat) use ($fieldsByCat, $existingTables, $countsByCat): array {
            $tableExists = $cat->nama_tabel_fisik ? isset($existingTables[$cat->nama_tabel_fisik]) : false;

            return [
                'id' => $cat->id,
                'bagian_id' => $cat->bagian_id,
                'kode_bagian' => $cat->kode_bagian,
                'nama_bagian' => $cat->nama_bagian,
                'kode_berkas' => $cat->kode_berkas,
                'nama_berkas' => $cat->nama_berkas,
                'nama_tabel_fisik' => $cat->nama_tabel_fisik,
                'tabel_fisik_ada' => $tableExists,
                'jumlah_arsip' => (int) ($countsByCat[$cat->id] ?? 0),
                'deskripsi' => $cat->deskripsi,
                'fields' => ($fieldsByCat[$cat->id] ?? collect())->values()->all(),
            ];
        });

        return response()->json(['ok' => true, 'jenis_berkas' => $result]);
    }

    public function storeJenisBerkas(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bagian_id' => ['required', 'integer', 'exists:bagian,id'],
            'nama_berkas' => ['required', 'string', 'min:2', 'max:150'],
            'kode_berkas' => ['nullable', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string', 'max:500'],
            'field_preset_ids' => ['nullable', 'array'],
            'field_preset_ids.*' => ['integer', 'exists:master_field_preset,id'],
            'required_preset_ids' => ['nullable', 'array'],
            'required_preset_ids.*' => ['integer'],
            'summary_preset_ids' => ['nullable', 'array'],
            'summary_preset_ids.*' => ['integer'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.label_field' => ['required_with:custom_fields', 'string', 'max:150'],
            'custom_fields.*.tipe_data' => ['nullable', Rule::in(ArsipEnums::FIELD_TYPES)],
            'custom_fields.*.kata_kunci_label' => ['nullable', 'string', 'max:150'],
            'custom_fields.*.regex_pattern' => ['nullable', 'string', 'max:255'],
            'custom_fields.*.is_required' => ['nullable', 'boolean'],
            'custom_fields.*.show_in_summary' => ['nullable', 'boolean'],
            'custom_fields.*.save_to_preset' => ['nullable', 'boolean'],
        ]);

        $bagian = DB::table('bagian')->where('id', $data['bagian_id'])->first();
        $rawKode = ($data['kode_berkas'] ?? '') ?: preg_replace('/[^A-Za-z0-9]+/', '-', $data['nama_berkas']);
        $kode = strtoupper(substr(trim((string) $rawKode, '-'), 0, 40) ?: 'KAT');

        if (DB::table('jenis_berkas')->where('bagian_id', $bagian->id)->where('kode_berkas', $kode)->exists()) {
            return response()->json(['ok' => false, 'message' => "Kode kategori '{$kode}' sudah ada pada bagian ini.", 'code' => 'DUPLICATE_CODE'], 409);
        }

        $fieldsToCreate = $this->resolveCategoryFields($data);
        if (count($fieldsToCreate) === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'Pilih minimal 1 kolom filter (ceklis dari kamus atau tambah field baru) untuk membuat tabel kategori.',
                'code' => 'FIELDS_REQUIRED',
            ], 422);
        }

        $tableName = $this->dynamicTable->buildUniqueTableName($bagian->kode_bagian, $kode);

        // simpan data jenis dokumen & daftar kolomnya dulu dalam transaksi
        $jenisId = DB::transaction(function () use ($bagian, $kode, $data, $tableName, $fieldsToCreate): int {
            $id = DB::table('jenis_berkas')->insertGetId([
                'bagian_id' => $bagian->id,
                'kode_berkas' => $kode,
                'nama_berkas' => trim($data['nama_berkas']),
                'nama_tabel_fisik' => $tableName,
                'deskripsi' => isset($data['deskripsi']) ? trim($data['deskripsi']) : null,
                'is_active' => 1,
                'created_at' => now(),
            ]);

            $this->insertTemplateFields($id, $fieldsToCreate);

            return $id;
        });

        // bikin tabel fisiknya di luar transaksi karena CREATE TABLE di mysql otomatis commit
        try {
            $this->dynamicTable->createCategoryTable($tableName, $fieldsToCreate);
        } catch (\Throwable $e) {
            DB::table('jenis_berkas')->where('id', $jenisId)->delete();
            throw $e;
        }

        return response()->json([
            'ok' => true,
            'id' => $jenisId,
            'nama_tabel_fisik' => $tableName,
            'fields' => $fieldsToCreate,
            'message' => "Kategori dibuat beserta tabel fisik MySQL `{$tableName}`.",
        ], 201);
    }

    public function updateJenisBerkasFields(Request $request, int $id): JsonResponse
    {
        $cat = DB::table('jenis_berkas')->where('id', $id)->first();
        if (! $cat) {
            return response()->json(['ok' => false, 'message' => 'Kategori tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        $data = $request->validate([
            'nama_berkas' => ['nullable', 'string', 'min:2', 'max:150'],
            'field_preset_ids' => ['nullable', 'array'],
            'field_preset_ids.*' => ['integer', 'exists:master_field_preset,id'],
            'required_preset_ids' => ['nullable', 'array'],
            'required_preset_ids.*' => ['integer'],
            'summary_preset_ids' => ['nullable', 'array'],
            'summary_preset_ids.*' => ['integer'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.label_field' => ['required_with:custom_fields', 'string', 'max:150'],
            'custom_fields.*.tipe_data' => ['nullable', Rule::in(ArsipEnums::FIELD_TYPES)],
            'custom_fields.*.kata_kunci_label' => ['nullable', 'string', 'max:150'],
            'custom_fields.*.regex_pattern' => ['nullable', 'string', 'max:255'],
            'custom_fields.*.is_required' => ['nullable', 'boolean'],
            'custom_fields.*.show_in_summary' => ['nullable', 'boolean'],
            'custom_fields.*.save_to_preset' => ['nullable', 'boolean'],
        ]);

        $namaBerkas = isset($data['nama_berkas']) ? trim($data['nama_berkas']) : null;
        if ($namaBerkas !== null && $namaBerkas !== '') {
            $dup = DB::table('jenis_berkas')
                ->where('bagian_id', $cat->bagian_id)
                ->where('id', '!=', $id)
                ->whereRaw('LOWER(nama_berkas) = ?', [strtolower($namaBerkas)])
                ->exists();
            if ($dup) {
                return response()->json([
                    'ok' => false,
                    'message' => "Judul dokumen '{$namaBerkas}' sudah ada pada bagian ini.",
                    'code' => 'DUPLICATE_NAME',
                ], 409);
            }
        }

        $fields = $this->resolveCategoryFields($data);
        if (count($fields) === 0) {
            return response()->json(['ok' => false, 'message' => 'Minimal 1 kolom filter harus dicentang.', 'code' => 'FIELDS_REQUIRED'], 422);
        }

        DB::transaction(function () use ($id, $fields, $namaBerkas): void {
            if ($namaBerkas !== null && $namaBerkas !== '') {
                DB::table('jenis_berkas')->where('id', $id)->update(['nama_berkas' => $namaBerkas]);
            }
            DB::table('template_field_berkas')->where('jenis_berkas_id', $id)->delete();
            $this->insertTemplateFields($id, $fields);
        });

        // tambah kolom baru ke tabel fisik kalau ada ceklis baru (kolom lama tetap aman)
        if ($cat->nama_tabel_fisik) {
            $this->dynamicTable->ensureColumnsExist($cat->nama_tabel_fisik, $fields);
        }

        return response()->json([
            'ok' => true,
            'nama_berkas' => ($namaBerkas !== null && $namaBerkas !== '') ? $namaBerkas : $cat->nama_berkas,
            'nama_tabel_fisik' => $cat->nama_tabel_fisik,
            'message' => 'Judul dokumen dan daftar ceklis kolom berhasil diperbarui.',
        ]);
    }

    public function deleteJenisBerkas(int $id): JsonResponse
    {
        $cat = DB::table('jenis_berkas')->where('id', $id)->first();
        if (! $cat) {
            return response()->json(['ok' => false, 'message' => 'Kategori tidak ditemukan.', 'code' => 'NOT_FOUND'], 404);
        }

        if (DB::table('arsip_dokumen')->where('jenis_berkas_id', $id)->exists()) {
            return response()->json([
                'ok' => false,
                'message' => 'Kategori sudah memiliki data arsip sehingga tidak dapat dihapus.',
                'code' => 'IN_USE',
            ], 409);
        }

        DB::table('jenis_berkas')->where('id', $id)->delete();

        if ($cat->nama_tabel_fisik && $this->dynamicTable->tableExists($cat->nama_tabel_fisik)) {
            $this->dynamicTable->assertValidTableName($cat->nama_tabel_fisik);
            DB::statement("DROP TABLE IF EXISTS `{$cat->nama_tabel_fisik}`");
        }

        return response()->json(['ok' => true, 'message' => 'Kategori dan tabel fisiknya (yang masih kosong) dihapus.']);
    }

    // 5. ambil data master buat hp scanner (wajib status CONNECTED)
    public function scannerMasterData(Request $request): JsonResponse
    {
        $device = $request->attributes->get('device');
        $fieldsByCat = DB::table('template_field_berkas')->orderBy('urutan')->get()->groupBy('jenis_berkas_id');

        $categories = DB::table('jenis_berkas')
            ->where('is_active', 1)
            ->orderBy('nama_berkas')
            ->get()
            ->map(fn (object $c): array => [
                'id' => $c->id,
                'bagian_id' => $c->bagian_id,
                'kode_berkas' => $c->kode_berkas,
                'nama_berkas' => $c->nama_berkas,
                'deskripsi' => $c->deskripsi,
                'fields' => ($fieldsByCat[$c->id] ?? collect())->values()->all(),
            ]);

        return response()->json([
            'ok' => true,
            'device' => $device,
            'lokasi' => [
                'lemari' => DB::table('lemari')->orderBy('kode_lemari')->get(),
                'rak' => DB::table('rak')->orderBy('kode_rak')->get(),
                'boks' => DB::table('boks')->orderBy('kode_boks')->get(),
            ],
            'bagian' => DB::table('bagian')->where('is_active', 1)->orderBy('nama_bagian')->get(),
            'jenis_berkas' => $categories,
        ]);
    }

    /**
     * Gabungkan kolom dari ceklis kamus + kolom tambahan baru (cegah nama kembar).
     *
     * @param array<string, mixed> $data
     * @return list<array{nama_field: string, label_field: string, tipe_data: string, regex_pattern: ?string, kata_kunci_label: ?string, is_required: bool}>
     */
    private function resolveCategoryFields(array $data): array
    {
        $fields = [];
        $seen = [];
        $requiredSet = array_flip(array_map('intval', $data['required_preset_ids'] ?? []));
        $hasSummaryPick = array_key_exists('summary_preset_ids', $data);
        $summarySet = $hasSummaryPick ? array_flip(array_map('intval', $data['summary_preset_ids'] ?? [])) : [];

        $presetIds = array_map('intval', $data['field_preset_ids'] ?? []);
        if ($presetIds) {
            $presets = DB::table('master_field_preset')
                ->whereIn('id', $presetIds)
                ->get()
                ->keyBy('id');

            foreach ($presetIds as $pid) {
                $p = $presets->get($pid);
                if (! $p || isset($seen[$p->nama_field])) {
                    continue;
                }
                $seen[$p->nama_field] = true;
                $fields[] = [
                    'nama_field' => $p->nama_field,
                    'label_field' => $p->label_field,
                    'tipe_data' => $p->tipe_data,
                    'regex_pattern' => $p->regex_pattern,
                    'kata_kunci_label' => $p->kata_kunci_label,
                    'is_required' => isset($requiredSet[$pid]),
                    'show_in_summary' => $hasSummaryPick ? isset($summarySet[$pid]) : true,
                ];
            }
        }

        foreach ($data['custom_fields'] ?? [] as $cf) {
            $label = trim((string) ($cf['label_field'] ?? ''));
            if ($label === '') {
                continue;
            }
            $nama = $this->dynamicTable->sanitizeFieldName($label);
            if (isset($seen[$nama])) {
                continue;
            }
            $seen[$nama] = true;
            $tipe = in_array($cf['tipe_data'] ?? 'TEXT', ArsipEnums::FIELD_TYPES, true)
                ? $cf['tipe_data']
                : 'TEXT';
            $kataKunci = trim((string) ($cf['kata_kunci_label'] ?? '')) ?: $label;
            $regex = trim((string) ($cf['regex_pattern'] ?? '')) ?: null;

            if (! empty($cf['save_to_preset']) && ! DB::table('master_field_preset')->where('nama_field', $nama)->exists()) {
                DB::table('master_field_preset')->insert([
                    'nama_field' => $nama,
                    'label_field' => $label,
                    'tipe_data' => $tipe,
                    'kata_kunci_label' => $kataKunci,
                    'regex_pattern' => $regex,
                    'is_active' => 1,
                    'created_at' => now(),
                ]);
            }

            $fields[] = [
                'nama_field' => $nama,
                'label_field' => $label,
                'tipe_data' => $tipe,
                'regex_pattern' => $regex,
                'kata_kunci_label' => $kataKunci,
                'is_required' => ! empty($cf['is_required']),
                'show_in_summary' => array_key_exists('show_in_summary', $cf) ? (bool) $cf['show_in_summary'] : true,
            ];
        }

        return $fields;
    }

    /** @param list<array<string, mixed>> $fields */
    private function insertTemplateFields(int $jenisId, array $fields): void
    {
        $rows = [];
        foreach ($fields as $idx => $f) {
            $rows[] = [
                'jenis_berkas_id' => $jenisId,
                'nama_field' => $f['nama_field'],
                'label_field' => $f['label_field'],
                'tipe_data' => $f['tipe_data'],
                'regex_pattern' => $f['regex_pattern'],
                'kata_kunci_label' => $f['kata_kunci_label'],
                'is_required' => $f['is_required'] ? 1 : 0,
                'show_in_summary' => $f['show_in_summary'] ? 1 : 0,
                'urutan' => $idx + 1,
            ];
        }
        if ($rows !== []) {
            DB::table('template_field_berkas')->insert($rows);
        }
    }
}
