<?php

namespace Database\Seeders;

use App\Enums\ArsipEnums;
use App\Services\DynamicTableService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Isi data contoh operasional bank (lokasi, bagian, jenis dokumen, & contoh arsip) tanpa hapus data yang sudah ada. */
class DemoArsipSeeder extends Seeder
{
    public function run(): void
    {
        $dyn = app(DynamicTableService::class);
        $adminId = (int) (DB::table('admin')->value('id') ?: 1);

        // 1. lokasi fisik (lemari -> rak -> boks)
        $l1 = $this->upsertBy('lemari', ['kode_lemari' => 'L-01'], [
            'nama_lemari' => 'Lemari Arsip Operasional', 'ruangan' => 'Ruang Arsip Lt. 1',
        ]);
        $l2 = $this->upsertBy('lemari', ['kode_lemari' => 'L-02'], [
            'nama_lemari' => 'Lemari Arsip Pembiayaan', 'ruangan' => 'Ruang Arsip Lt. 2',
        ]);

        $r11 = $this->upsertBy('rak', ['lemari_id' => $l1, 'kode_rak' => 'R-01'], ['nama_rak' => 'Rak Teller & CS']);
        $r12 = $this->upsertBy('rak', ['lemari_id' => $l1, 'kode_rak' => 'R-02'], ['nama_rak' => 'Rak Pembukaan Rekening']);
        $r21 = $this->upsertBy('rak', ['lemari_id' => $l2, 'kode_rak' => 'R-01'], ['nama_rak' => 'Rak Akad Murabahah']);

        $boksTeller = $this->upsertBy('boks', ['rak_id' => $r11, 'kode_boks' => 'B-01'], ['nama_boks' => 'Boks Slip 2026-01', 'kapasitas' => 200]);
        $boksCs = $this->upsertBy('boks', ['rak_id' => $r12, 'kode_boks' => 'B-01'], ['nama_boks' => 'Boks CIF 2026-01', 'kapasitas' => 150]);
        $boksPby = $this->upsertBy('boks', ['rak_id' => $r21, 'kode_boks' => 'B-01'], ['nama_boks' => 'Boks Akad 2026-01', 'kapasitas' => 100]);

        // 2. daftar bagian (pakai ulang CS kalau udah ada)
        $bagCs = $this->upsertBy('bagian', ['kode_bagian' => 'CS'], ['nama_bagian' => 'Customer Service', 'ikon_nama' => 'headset', 'is_active' => 1]);
        $bagTlr = $this->upsertBy('bagian', ['kode_bagian' => 'TLR'], ['nama_bagian' => 'Teller', 'ikon_nama' => 'banknote', 'is_active' => 1]);
        $bagPby = $this->upsertBy('bagian', ['kode_bagian' => 'PBY'], ['nama_bagian' => 'Pembiayaan', 'ikon_nama' => 'file-signature', 'is_active' => 1]);

        // 3. jenis dokumen + bikin tabel fisiknya
        $catCif = $this->ensureCategory($dyn, $bagCs, 'CS', 'PEMBUKAAN-REKENING', 'Pembukaan Rekening (CIF)', [
            'no_cif', 'no_rekening', 'nik', 'nama_nasabah', 'jenis_produk', 'alamat', 'tanggal_dokumen',
        ]);
        $catSlip = $this->ensureCategory($dyn, $bagTlr, 'TLR', 'SLIP-SETORAN-TUNAI', 'Slip Setoran Tunai', [
            'no_rekening', 'nama_nasabah', 'nominal', 'nama_penyetor', 'no_referensi', 'tanggal_dokumen',
        ]);
        $catAkad = $this->ensureCategory($dyn, $bagPby, 'PBY', 'AKAD-MURABAHAH', 'Akad Pembiayaan Murabahah', [
            'no_akad', 'jenis_akad', 'no_cif', 'nama_nasabah', 'plafon_pembiayaan', 'no_agunan', 'tanggal_dokumen',
        ]);

        // 4. contoh arsip (3 pending buat tes verifikasi + 6 approved biar bisa langsung dicari)
        $samples = [
            // contoh teller: slip setoran tunai
            [
                'cat' => $catSlip, 'bagian_id' => $bagTlr, 'boks_id' => $boksTeller, 'status' => ArsipEnums::ARSIP_PENDING,
                'judul' => 'Slip Setoran Tunai - Budi Santoso',
                'nomor_dokumen' => 'VAL2026090301', 'nomor_cif' => null, 'nomor_rekening' => '7190283910',
                'nama' => 'Budi Santoso', 'tanggal' => '2026-09-03',
                'fields' => [
                    'no_rekening' => '7190283910', 'nama_nasabah' => 'Budi Santoso', 'nominal' => 'Rp 2.500.000',
                    'nama_penyetor' => 'Siti Aminah', 'no_referensi' => 'VAL2026090301', 'tanggal_dokumen' => '2026-09-03',
                ],
                'raw_ocr' => "BANK SYARIAH INDONESIA - SLIP SETORAN TUNAI\nTgl Transaksi: 03/09/2026   No. Validasi: VAL2026090301\nNo. Rekening: 7190283910\nNama Pemilik Rekening: Budi Santoso\nDisetor Oleh: Siti Aminah\nNominal: Rp 2.500.000",
            ],
            [
                'cat' => $catSlip, 'bagian_id' => $bagTlr, 'boks_id' => $boksTeller, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Slip Setoran Tunai - Rahmawati Putri',
                'nomor_dokumen' => 'VAL2026090214', 'nomor_cif' => null, 'nomor_rekening' => '7190441122',
                'nama' => 'Rahmawati Putri', 'tanggal' => '2026-09-02',
                'fields' => [
                    'no_rekening' => '7190441122', 'nama_nasabah' => 'Rahmawati Putri', 'nominal' => 'Rp 12.750.000',
                    'nama_penyetor' => 'Hendra Wijaya', 'no_referensi' => 'VAL2026090214', 'tanggal_dokumen' => '2026-09-02',
                ],
                'raw_ocr' => "SLIP SETORAN TUNAI\nTanggal: 02/09/2026   Ref: VAL2026090214\nNo. Rekening: 7190441122\nNama Nasabah: Rahmawati Putri\nPenyetor: Hendra Wijaya\nJumlah Setoran: Rp 12.750.000",
            ],
            [
                'cat' => $catSlip, 'bagian_id' => $bagTlr, 'boks_id' => $boksTeller, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Slip Setoran Tunai - Muhammad Iqbal',
                'nomor_dokumen' => 'VAL2026090108', 'nomor_cif' => null, 'nomor_rekening' => '7190558899',
                'nama' => 'Muhammad Iqbal', 'tanggal' => '2026-09-01',
                'fields' => [
                    'no_rekening' => '7190558899', 'nama_nasabah' => 'Muhammad Iqbal', 'nominal' => 'Rp 5.000.000',
                    'nama_penyetor' => 'Muhammad Iqbal', 'no_referensi' => 'VAL2026090108', 'tanggal_dokumen' => '2026-09-01',
                ],
                'raw_ocr' => "SLIP SETORAN TUNAI\nTanggal: 01/09/2026   No. Referensi: VAL2026090108\nNo. Rekening: 7190558899\nNama: Muhammad Iqbal\nPenyetor: Muhammad Iqbal\nNominal: Rp 5.000.000",
            ],

            // contoh cs: pembukaan rekening (cif)
            [
                'cat' => $catCif, 'bagian_id' => $bagCs, 'boks_id' => $boksCs, 'status' => ArsipEnums::ARSIP_PENDING,
                'judul' => 'Pembukaan Rekening CIF - Ahmad Fauzi',
                'nomor_dokumen' => 'CIF00482910', 'nomor_cif' => '00482910', 'nomor_rekening' => '7201189045',
                'nama' => 'Ahmad Fauzi', 'tanggal' => '2026-09-03',
                'fields' => [
                    'no_cif' => '00482910', 'no_rekening' => '7201189045', 'nik' => '3273011508920004',
                    'nama_nasabah' => 'Ahmad Fauzi', 'jenis_produk' => 'Tabungan Easy Wadiah',
                    'alamat' => 'Jl Merdeka No 18 Bandung', 'tanggal_dokumen' => '2026-09-03',
                ],
                'raw_ocr' => "FORMULIR PEMBUKAAN REKENING PERORANGAN\nNo. CIF: 00482910   Tanggal: 03/09/2026\nNo. Rekening: 7201189045\nNIK: 3273011508920004\nNama Lengkap: Ahmad Fauzi\nProduk: Tabungan Easy Wadiah\nAlamat: Jl Merdeka No 18 Bandung",
            ],
            [
                'cat' => $catCif, 'bagian_id' => $bagCs, 'boks_id' => $boksCs, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Pembukaan Rekening CIF - Nurul Hidayah',
                'nomor_dokumen' => 'CIF00482755', 'nomor_cif' => '00482755', 'nomor_rekening' => '7201187412',
                'nama' => 'Nurul Hidayah', 'tanggal' => '2026-08-29',
                'fields' => [
                    'no_cif' => '00482755', 'no_rekening' => '7201187412', 'nik' => '3174054403950002',
                    'nama_nasabah' => 'Nurul Hidayah', 'jenis_produk' => 'Tabungan Haji Indonesia',
                    'alamat' => 'Jl Sudirman No 42 Jakarta Selatan', 'tanggal_dokumen' => '2026-08-29',
                ],
                'raw_ocr' => "FORMULIR PEMBUKAAN REKENING\nNo. CIF: 00482755   Tanggal: 29/08/2026\nNo. Rekening: 7201187412\nNIK: 3174054403950002\nNama Lengkap: Nurul Hidayah\nProduk: Tabungan Haji Indonesia\nAlamat: Jl Sudirman No 42 Jakarta Selatan",
            ],
            [
                'cat' => $catCif, 'bagian_id' => $bagCs, 'boks_id' => $boksCs, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Pembukaan Rekening CIF - Dimas Pratama',
                'nomor_dokumen' => 'CIF00482610', 'nomor_cif' => '00482610', 'nomor_rekening' => '7201186009',
                'nama' => 'Dimas Pratama', 'tanggal' => '2026-08-25',
                'fields' => [
                    'no_cif' => '00482610', 'no_rekening' => '7201186009', 'nik' => '3578021205910007',
                    'nama_nasabah' => 'Dimas Pratama', 'jenis_produk' => 'Tabungan Easy Mudharabah',
                    'alamat' => 'Jl Ahmad Yani No 9 Surabaya', 'tanggal_dokumen' => '2026-08-25',
                ],
                'raw_ocr' => "FORMULIR PEMBUKAAN REKENING\nNo. CIF: 00482610   Tanggal: 25/08/2026\nNo. Rekening: 7201186009\nNIK: 3578021205910007\nNama Nasabah: Dimas Pratama\nJenis Produk: Tabungan Easy Mudharabah\nAlamat: Jl Ahmad Yani No 9 Surabaya",
            ],

            // contoh pembiayaan: akad murabahah
            [
                'cat' => $catAkad, 'bagian_id' => $bagPby, 'boks_id' => $boksPby, 'status' => ArsipEnums::ARSIP_PENDING,
                'judul' => 'Akad Pembiayaan Murabahah - Dewi Lestari',
                'nomor_dokumen' => 'AKD2026090305', 'nomor_cif' => '00519204', 'nomor_rekening' => null,
                'nama' => 'Dewi Lestari', 'tanggal' => '2026-09-03',
                'fields' => [
                    'no_akad' => 'AKD2026090305', 'jenis_akad' => 'Murabahah', 'no_cif' => '00519204',
                    'nama_nasabah' => 'Dewi Lestari', 'plafon_pembiayaan' => 'Rp 150.000.000',
                    'no_agunan' => 'SHM 04829 Bandung', 'tanggal_dokumen' => '2026-09-03',
                ],
                'raw_ocr' => "AKAD PEMBIAYAAN MURABAHAH\nNo. Akad: AKD2026090305   Tanggal: 03/09/2026\nSkema Akad: Murabahah\nNo. CIF: 00519204\nNama Nasabah: Dewi Lestari\nPlafon Pembiayaan: Rp 150.000.000\nNo. Sertifikat: SHM 04829 Bandung",
            ],
            [
                'cat' => $catAkad, 'bagian_id' => $bagPby, 'boks_id' => $boksPby, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Akad Pembiayaan Murabahah - Agus Setiawan',
                'nomor_dokumen' => 'AKD2026082011', 'nomor_cif' => '00518801', 'nomor_rekening' => null,
                'nama' => 'Agus Setiawan', 'tanggal' => '2026-08-20',
                'fields' => [
                    'no_akad' => 'AKD2026082011', 'jenis_akad' => 'Murabahah', 'no_cif' => '00518801',
                    'nama_nasabah' => 'Agus Setiawan', 'plafon_pembiayaan' => 'Rp 275.000.000',
                    'no_agunan' => 'SHM 09112 Depok', 'tanggal_dokumen' => '2026-08-20',
                ],
                'raw_ocr' => "AKAD PEMBIAYAAN MURABAHAH\nNo. Akad: AKD2026082011   Tanggal: 20/08/2026\nSkema Akad: Murabahah\nNo. CIF: 00518801\nNama Nasabah: Agus Setiawan\nPlafon Pembiayaan: Rp 275.000.000\nNo. Agunan: SHM 09112 Depok",
            ],
            [
                'cat' => $catAkad, 'bagian_id' => $bagPby, 'boks_id' => $boksPby, 'status' => ArsipEnums::ARSIP_APPROVED,
                'judul' => 'Akad Pembiayaan Murabahah - Farida Hanum',
                'nomor_dokumen' => 'AKD2026081502', 'nomor_cif' => '00517440', 'nomor_rekening' => null,
                'nama' => 'Farida Hanum', 'tanggal' => '2026-08-15',
                'fields' => [
                    'no_akad' => 'AKD2026081502', 'jenis_akad' => 'Murabahah', 'no_cif' => '00517440',
                    'nama_nasabah' => 'Farida Hanum', 'plafon_pembiayaan' => 'Rp 85.000.000',
                    'no_agunan' => 'BPKB M9928174', 'tanggal_dokumen' => '2026-08-15',
                ],
                'raw_ocr' => "AKAD PEMBIAYAAN MURABAHAH\nNo. Akad: AKD2026081502   Tanggal: 15/08/2026\nSkema Akad: Murabahah\nNo. CIF: 00517440\nNama Nasabah: Farida Hanum\nPlafon Pembiayaan: Rp 85.000.000\nNo. BPKB: BPKB M9928174",
            ],
        ];

        $now = now()->toDateTimeString();
        foreach ($samples as $s) {
            if (DB::table('arsip_dokumen')->where('judul_dokumen', $s['judul'])->whereNull('deleted_at')->exists()) {
                continue;
            }
            $isApproved = $s['status'] === ArsipEnums::ARSIP_APPROVED;
            $arsipId = DB::table('arsip_dokumen')->insertGetId([
                'perangkat_id' => null,
                'boks_id' => $s['boks_id'],
                'bagian_id' => $s['bagian_id'],
                'jenis_berkas_id' => $s['cat']['id'],
                'verified_by_admin_id' => $isApproved ? $adminId : null,
                'nomor_dokumen' => $s['nomor_dokumen'],
                'nomor_cif' => $s['nomor_cif'],
                'nomor_rekening' => $s['nomor_rekening'],
                'judul_dokumen' => $s['judul'],
                'nama_nasabah_pihak' => $s['nama'],
                'tanggal_dokumen' => $s['tanggal'],
                'data_field_json' => json_encode($s['fields'], JSON_UNESCAPED_UNICODE),
                'raw_ocr_text' => $s['raw_ocr'],
                'is_koreksi_petugas' => 0,
                'status' => $s['status'],
                'catatan_verifikasi' => $isApproved ? 'Data contoh terverifikasi' : null,
                'scanned_at' => $now,
                'verified_at' => $isApproved ? $now : null,
                'updated_at' => $now,
            ]);

            $dyn->syncRow(
                $s['cat']['table'],
                $arsipId,
                null,
                $s['boks_id'],
                $s['status'],
                $s['fields'],
                $isApproved ? $now : null,
            );

            if ($isApproved) {
                DB::table('log_verifikasi_arsip')->insert([
                    'arsip_id' => $arsipId,
                    'admin_id' => $adminId,
                    'aksi' => 'APPROVE',
                    'data_sebelum' => null,
                    'data_sesudah' => json_encode(['status' => ArsipEnums::ARSIP_APPROVED, 'judul_dokumen' => $s['judul']], JSON_UNESCAPED_UNICODE),
                    'catatan' => 'Seed data contoh',
                    'created_at' => $now,
                ]);
            }
        }
    }

    /** @param array<string, mixed> $unique @param array<string, mixed> $attrs */
    private function upsertBy(string $table, array $unique, array $attrs): int
    {
        $existing = DB::table($table)->where($unique)->first();
        if ($existing) {
            return (int) $existing->id;
        }

        return (int) DB::table($table)->insertGetId(array_merge($unique, $attrs, ['created_at' => now()]));
    }

    /**
     * @param list<string> $presetFieldNames
     * @return array{id: int, table: string}
     */
    private function ensureCategory(
        DynamicTableService $dyn,
        int $bagianId,
        string $kodeBagian,
        string $kodeBerkas,
        string $namaBerkas,
        array $presetFieldNames,
    ): array {
        $existing = DB::table('jenis_berkas')
            ->where('bagian_id', $bagianId)
            ->where('kode_berkas', $kodeBerkas)
            ->first();

        $presets = DB::table('master_field_preset')
            ->whereIn('nama_field', $presetFieldNames)
            ->get()
            ->keyBy('nama_field');

        $orderedFields = [];
        foreach ($presetFieldNames as $fn) {
            if ($p = $presets->get($fn)) {
                $orderedFields[] = [
                    'nama_field' => $p->nama_field,
                    'label_field' => $p->label_field,
                    'tipe_data' => $p->tipe_data,
                    'regex_pattern' => $p->regex_pattern,
                    'kata_kunci_label' => $p->kata_kunci_label,
                ];
            }
        }

        if ($existing) {
            $dyn->ensureColumnsExist($existing->nama_tabel_fisik, $orderedFields);

            return ['id' => (int) $existing->id, 'table' => (string) $existing->nama_tabel_fisik];
        }

        $tableName = $dyn->buildUniqueTableName($kodeBagian, $kodeBerkas);
        $id = DB::table('jenis_berkas')->insertGetId([
            'bagian_id' => $bagianId,
            'kode_berkas' => $kodeBerkas,
            'nama_berkas' => $namaBerkas,
            'nama_tabel_fisik' => $tableName,
            'is_active' => 1,
            'created_at' => now(),
        ]);

        foreach ($orderedFields as $idx => $f) {
            DB::table('template_field_berkas')->insert([
                'jenis_berkas_id' => $id,
                'nama_field' => $f['nama_field'],
                'label_field' => $f['label_field'],
                'tipe_data' => $f['tipe_data'],
                'regex_pattern' => $f['regex_pattern'],
                'kata_kunci_label' => $f['kata_kunci_label'],
                'is_required' => 0,
                'urutan' => $idx + 1,
            ]);
        }

        $dyn->createCategoryTable($tableName, $orderedFields);

        return ['id' => (int) $id, 'table' => $tableName];
    }
}
