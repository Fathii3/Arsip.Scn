<?php

namespace Tests\Feature;

use App\Services\DatabasePortableService;
use App\Services\DynamicTableService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class ArsipFlowTest extends TestCase
{
    /** @var list<string> */
    private array $createdTables = [];

    /** @var list<int> */
    private array $createdPresetIds = [];

    private ?int $createdBagianId = null;

    private ?int $createdJenisId = null;

    private ?int $createdDeviceId = null;

    /** @var list<int> */
    private array $createdQrIds = [];

    private ?int $createdArsipId = null;

    private ?int $createdAdminArsipId = null;

    protected function tearDown(): void
    {
        foreach (array_filter([$this->createdArsipId, $this->createdAdminArsipId]) as $aid) {
            DB::table('log_verifikasi_arsip')->where('arsip_id', $aid)->delete();
            DB::table('arsip_dokumen')->where('id', $aid)->delete();
        }
        foreach ($this->createdTables as $tbl) {
            if (preg_match('/^arsip_cat_[a-z0-9_]+$/', $tbl)) {
                DB::statement("DROP TABLE IF EXISTS `{$tbl}`");
            }
        }
        if ($this->createdJenisId) {
            DB::table('jenis_berkas')->where('id', $this->createdJenisId)->delete();
        }
        if ($this->createdBagianId) {
            DB::table('bagian')->where('id', $this->createdBagianId)->delete();
        }
        if ($this->createdPresetIds) {
            DB::table('master_field_preset')->whereIn('id', $this->createdPresetIds)->delete();
        }
        if ($this->createdQrIds) {
            DB::table('qr_pairing_token')->whereIn('id', $this->createdQrIds)->delete();
        }
        if ($this->createdDeviceId) {
            DB::table('log_perangkat_hp')->where('perangkat_id', $this->createdDeviceId)->delete();
            DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->delete();
        }

        parent::tearDown();
    }

    public function test_dynamic_table_rejects_sql_injection_identifiers(): void
    {
        $svc = app(DynamicTableService::class);

        $this->expectException(InvalidArgumentException::class);
        $svc->assertValidTableName('arsip_cat_x; DROP TABLE admin;--');
    }

    public function test_admin_routes_are_blocked_via_public_https_tunnel(): void
    {
        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->get('/admin/login')
            ->assertStatus(403);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->postJson('/api/admin/login', ['username' => 'admin', 'password' => 'Binjai12#'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_LOCAL_ONLY');

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->get('/scanner/pairing?code=uji')
            ->assertOk();

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->get('/')
            ->assertRedirect('/scanner');
    }

    public function test_full_end_to_end_dynamic_table_pairing_and_verification_flow(): void
    {
        // 1. cek halaman bisa dibuka & API admin tanpa login ketolak 401
        $this->get('/admin/login')->assertOk();
        $this->get('/scanner/pairing?code=uji')->assertOk();
        $this->get('/scanner')->assertOk();
        $this->getJson('/api/admin/me')->assertStatus(401);

        // 2. login admin & buka dashboard
        $this->postJson('/api/admin/login', [
            'username' => 'admin',
            'password' => 'Binjai12#',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->get('/admin')->assertOk();

        // 3. bikin 6 preset kolom dengan 6 tipe data berbeda
        $p1 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'No Rekening Uji',
            'tipe_data' => 'NUMBER',
            'kata_kunci_label' => 'No. Rek',
        ])->assertStatus(201)->json('preset.id');
        $p2 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'Nama Nasabah Uji',
            'tipe_data' => 'TEXT',
            'kata_kunci_label' => 'Nama',
        ])->assertStatus(201)->json('preset.id');
        $p3 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'Nominal Uji',
            'tipe_data' => 'CURRENCY',
            'kata_kunci_label' => 'Jumlah',
        ])->assertStatus(201)->json('preset.id');
        $p4 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'Tanggal Uji',
            'tipe_data' => 'DATE',
            'kata_kunci_label' => 'Tanggal',
        ])->assertStatus(201)->json('preset.id');
        $p5 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'Nama Kapital Uji',
            'tipe_data' => 'TEXT_UPPER',
            'kata_kunci_label' => 'Nama Kapital',
        ])->assertStatus(201)->json('preset.id');
        $p6 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'No Referensi Uji',
            'tipe_data' => 'ALPHANUMERIC',
            'kata_kunci_label' => 'Ref',
        ])->assertStatus(201)->json('preset.id');
        $p7 = $this->postJson('/api/admin/master/field-presets', [
            'label_field' => 'Status Uji',
            'tipe_data' => 'STATUS',
            'kata_kunci_label' => 'Status',
        ])->assertStatus(201)->json('preset.id');
        $this->createdPresetIds = [$p1, $p2, $p3, $p4, $p5, $p6, $p7];

        // 4. bikin bagian & jenis dokumen baru -> tabel fisiknya harus kebentuk otomatis
        $bagRes = $this->postJson('/api/admin/master/bagian', [
            'nama_bagian' => 'CS Pengujian',
            'kode_bagian' => 'CSUJI',
            'ikon_nama' => 'headset',
        ])->assertStatus(201);
        $this->createdBagianId = $bagRes->json('bagian.id');

        $catRes = $this->postJson('/api/admin/master/jenis-berkas', [
            'bagian_id' => $this->createdBagianId,
            'nama_berkas' => 'Buka Rekening Uji',
            'field_preset_ids' => [$p1, $p2],
        ])->assertStatus(201);

        $this->createdJenisId = $catRes->json('id');
        $tableName = $catRes->json('nama_tabel_fisik');
        $this->createdTables[] = $tableName;

        $svc = app(DynamicTableService::class);
        $this->assertTrue($svc->tableExists($tableName), "Tabel fisik {$tableName} harus benar-benar dibuat di MySQL.");
        $this->assertContains('no_rekening_uji', $svc->getExistingColumns($tableName));
        $this->assertContains('nama_nasabah_uji', $svc->getExistingColumns($tableName));

        // 5. ubah judul dokumen, tambah ceklis kolom, & atur mana yang tampil di luar
        $this->putJson("/api/admin/master/jenis-berkas/{$this->createdJenisId}/fields", [
            'nama_berkas' => 'Buka Rekening Uji Diedit',
            'field_preset_ids' => [$p1, $p2, $p3, $p4, $p5, $p6, $p7],
            'summary_preset_ids' => [$p1, $p2, $p3],
        ])->assertOk()->assertJsonPath('nama_berkas', 'Buka Rekening Uji Diedit');
        $this->assertSame(
            'Buka Rekening Uji Diedit',
            DB::table('jenis_berkas')->where('id', $this->createdJenisId)->value('nama_berkas')
        );
        $this->assertContains('nominal_uji', $svc->getExistingColumns($tableName));
        $this->assertContains('tanggal_uji', $svc->getExistingColumns($tableName));
        $this->assertContains('nama_kapital_uji', $svc->getExistingColumns($tableName));
        $this->assertContains('no_referensi_uji', $svc->getExistingColumns($tableName));
        $summaryMap = DB::table('template_field_berkas')
            ->where('jenis_berkas_id', $this->createdJenisId)
            ->pluck('show_in_summary', 'nama_field')
            ->all();
        $this->assertSame(1, (int) $summaryMap['no_rekening_uji']);
        $this->assertSame(1, (int) $summaryMap['nominal_uji']);
        $this->assertSame(0, (int) $summaryMap['tanggal_uji']);
        $this->assertSame(0, (int) $summaryMap['no_referensi_uji']);

        // preset yang masih dipakai gak boleh dihapus (409), tapi bisa diedit & tersinkron ke template dokumen
        $this->deleteJson("/api/admin/master/field-presets/{$p1}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'IN_USE');

        $this->putJson("/api/admin/master/field-presets/{$p1}", [
            'label_field' => 'Nomor Rekening Uji',
            'tipe_data' => 'NUMBER',
            'kata_kunci_label' => 'No. Rek|Rekening',
        ])->assertOk()->assertJsonPath('preset.label_field', 'Nomor Rekening Uji');
        $this->assertSame(
            'Nomor Rekening Uji',
            DB::table('template_field_berkas')
                ->where('jenis_berkas_id', $this->createdJenisId)
                ->where('nama_field', 'no_rekening_uji')
                ->value('label_field')
        );

        // cek endpoint status penyimpanan mysql/sqlite & export .sql siap XAMPP
        $this->getJson('/api/admin/storage')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['sqlite_path']);

        $exportRes = $this->get('/api/admin/storage/export-mysql-sql')->assertOk();
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS = 0;', $exportRes->getContent());
        $this->assertStringContainsString('INSERT INTO `admin`', $exportRes->getContent());
        $this->assertStringContainsString("CREATE TABLE `{$tableName}`", $exportRes->getContent());

        // 6. tes qr pairing, approval, & kontrol hp
        $qrRes = $this->postJson('/api/admin/qr-pairing')->assertOk();
        $this->createdQrIds[] = $qrRes->json('qr_id');
        $qrCode = $qrRes->json('code');

        $pairRes = $this->postJson('/api/pairing/request', [
            'code' => $qrCode,
            'nama_perangkat' => 'HP Uji CS 1',
            'tipe_os' => 'ANDROID',
            'device_identifier' => 'dev-uji-0001',
        ])->assertStatus(201);
        $this->createdDeviceId = $pairRes->json('device_id');

        // cegah pairing dobel kalau hp masih nunggu persetujuan
        $qr2 = $this->postJson('/api/admin/qr-pairing')->assertOk();
        $this->createdQrIds[] = $qr2->json('qr_id');
        $this->postJson('/api/pairing/request', [
            'code' => $qr2->json('code'),
            'nama_perangkat' => 'HP Uji Lain',
            'tipe_os' => 'ANDROID',
            'device_identifier' => 'dev-uji-0001',
        ])->assertStatus(409)->assertJsonPath('code', 'DEVICE_ALREADY_WAITING');

        // hp tanpa token gak boleh buka scanner
        $this->getJson('/api/scanner/master-data')->assertStatus(401);

        // admin setujui hp -> token cuma bisa diambil sekali waktu polling pertama
        $this->postJson("/api/admin/devices/{$this->createdDeviceId}/approve")->assertOk();
        $poll1 = $this->getJson("/api/pairing/status/{$qrCode}")->assertOk();
        $deviceToken = $poll1->json('auth_token');
        $this->assertNotEmpty($deviceToken);

        $poll2 = $this->getJson("/api/pairing/status/{$qrCode}")->assertOk();
        $this->assertNull($poll2->json('auth_token'));

        // token asli gak boleh tersimpan mentah di db, harus di-hash
        $dbDevice = DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->first();
        $this->assertNotEquals($deviceToken, $dbDevice->auth_token_hash);
        $this->assertSame(hash('sha256', $deviceToken), $dbDevice->auth_token_hash);

        // cegah hp/nama kembar kalau udah ada yang aktif terhubung
        $this->postJson('/api/pairing/request', [
            'code' => $qr2->json('code'),
            'nama_perangkat' => 'HP Uji Baru',
            'tipe_os' => 'ANDROID',
            'device_identifier' => 'dev-uji-0001',
        ])->assertStatus(409)->assertJsonPath('code', 'DEVICE_ALREADY_CONNECTED');

        $this->postJson('/api/pairing/request', [
            'code' => $qr2->json('code'),
            'nama_perangkat' => 'hp uji cs 1',
            'tipe_os' => 'IOS',
            'device_identifier' => 'dev-uji-berbeda-9999',
        ])->assertStatus(409)->assertJsonPath('code', 'DEVICE_NAME_DUPLICATE');

        // 7. hp aktif bisa ambil master data, tapi gak boleh kirim foto ke endpoint arsip
        $this->withHeader('X-Device-Token', $deviceToken)
            ->getJson('/api/scanner/master-data')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('X-Device-Token', $deviceToken)
            ->postJson('/api/scanner/arsip', ['image_base64' => 'fake', 'boks_id' => 1, 'judul_dokumen' => 'X'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'ZERO_PHOTO_ONLY');

        // endpoint ocr harus nolak upload multipart biar gak simpan file foto ke disk
        $this->withHeaders([
            'X-Device-Token' => $deviceToken,
            'Content-Type' => 'multipart/form-data; boundary=---test',
        ])->post('/api/ocr/extract')
            ->assertStatus(400)
            ->assertJsonPath('code', 'ZERO_STORAGE_VIOLATION');

        // 8a. tes validasi ketat 6 tipe kolom (salah format wajib ketolak 422)
        $this->withHeader('X-Device-Token', $deviceToken)
            ->postJson('/api/scanner/arsip', [
                'boks_id' => 1,
                'bagian_id' => $this->createdBagianId,
                'jenis_berkas_id' => $this->createdJenisId,
                'judul_dokumen' => 'Uji Tipe Salah',
                'data_field_json' => [
                    'no_rekening_uji' => 'ABC-123',
                    'nama_nasabah_uji' => 'Ahmad 123',
                    'nama_kapital_uji' => 'Budi@1',
                    'no_referensi_uji' => 'REF-001/BSI',
                    'nominal_uji' => 'seribu rupiah',
                    'tanggal_uji' => '31/02/2026',
                ],
            ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'data_field_json.no_rekening_uji',
                'data_field_json.nama_nasabah_uji',
                'data_field_json.nama_kapital_uji',
                'data_field_json.no_referensi_uji',
                'data_field_json.nominal_uji',
                'data_field_json.tanggal_uji',
            ]);

        // 8b. kirim data valid -> format otomatis rapi & langsung masuk tabel fisik
        $arsipRes = $this->withHeader('X-Device-Token', $deviceToken)
            ->postJson('/api/scanner/arsip', [
                'boks_id' => 1,
                'bagian_id' => $this->createdBagianId,
                'jenis_berkas_id' => $this->createdJenisId,
                'judul_dokumen' => 'Pembukaan Rekening Ahmad Fauzi',
                'nama_nasabah_pihak' => 'Ahmad Fauzi',
                'nomor_rekening' => '7190283910',
                'data_field_json' => [
                    'no_rekening_uji' => '7190283910',
                    'nama_nasabah_uji' => 'Ahmad Fauzi',
                    'nama_kapital_uji' => 'Budi Santoso',
                    'no_referensi_uji' => 'REF 2026 001',
                    'nominal_uji' => '2500000',
                    'tanggal_uji' => '12/04/2026',
                    'status_uji' => 'Berhasil',
                ],
                'raw_ocr_text' => 'No. Rek: 7190283910 Nama: Ahmad Fauzi Jumlah: Rp 2.500.000 Tanggal: 12/04/2026',
            ])->assertStatus(201);
        $this->createdArsipId = $arsipRes->json('id');

        $physRow = DB::table($tableName)->where('arsip_id', $this->createdArsipId)->first();
        $this->assertNotNull($physRow);
        $this->assertSame('7190283910', $physRow->no_rekening_uji);
        $this->assertSame('Ahmad Fauzi', $physRow->nama_nasabah_uji);
        $this->assertSame('BUDI SANTOSO', $physRow->nama_kapital_uji);
        $this->assertSame('REF 2026 001', $physRow->no_referensi_uji);
        $this->assertSame('Rp 2.500.000', $physRow->nominal_uji);
        $this->assertSame('2026-04-12', $physRow->tanggal_uji);
        $this->assertSame('Berhasil', $physRow->status_uji);
        $this->assertSame('PENDING', $physRow->status);

        // 9. admin setujui arsip -> status jadi APPROVED & ketemu waktu dicari
        $this->postJson("/api/admin/arsip/{$this->createdArsipId}/approve")->assertOk();
        $this->assertSame('APPROVED', DB::table($tableName)->where('arsip_id', $this->createdArsipId)->value('status'));

        $this->getJson('/api/admin/arsip/search?q=Ahmad+Fauzi')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->createdArsipId]);

        $this->getJson("/api/admin/arsip/table/{$this->createdJenisId}")
            ->assertOk()
            ->assertJsonFragment(['no_rekening_uji' => '7190283910']);

        // 9b. tes tambah, baca, edit, & soft delete arsip langsung dari admin
        $adminCreate = $this->postJson('/api/admin/arsip', [
            'boks_id' => 1,
            'bagian_id' => $this->createdBagianId,
            'jenis_berkas_id' => $this->createdJenisId,
            'judul_dokumen' => 'Input Manual Admin',
            'nama_nasabah_pihak' => 'Siti Aminah',
            'data_field_json' => ['no_rekening_uji' => '8800112233', 'nama_nasabah_uji' => 'Siti Aminah'],
        ])->assertStatus(201);
        $this->createdAdminArsipId = $adminCreate->json('id');

        $this->getJson("/api/admin/arsip/{$this->createdAdminArsipId}")
            ->assertOk()
            ->assertJsonPath('item.status', 'APPROVED');

        $this->putJson("/api/admin/arsip/{$this->createdAdminArsipId}", [
            'judul_dokumen' => 'Input Manual Admin Revisi',
            'data_field_json' => ['no_rekening_uji' => '8800999999', 'nama_nasabah_uji' => 'Siti Aminah'],
        ])->assertOk();
        $this->assertSame('8800999999', DB::table($tableName)->where('arsip_id', $this->createdAdminArsipId)->value('no_rekening_uji'));

        $this->deleteJson("/api/admin/arsip/{$this->createdAdminArsipId}")->assertOk();
        $this->assertSame('DELETED', DB::table($tableName)->where('arsip_id', $this->createdAdminArsipId)->value('status'));

        // 10. hp diblokir langsung ketolak & gak bisa pairing ulang buat ngakalin blokir
        $this->patchJson("/api/admin/devices/{$this->createdDeviceId}/status", [
            'status' => 'BLOCKED',
        ])->assertOk();

        $this->withHeader('X-Device-Token', $deviceToken)
            ->getJson('/api/scanner/master-data')
            ->assertStatus(403)
            ->assertJsonPath('code', 'DEVICE_NOT_CONNECTED');

        $this->postJson('/api/pairing/request', [
            'code' => $qr2->json('code'),
            'nama_perangkat' => 'Coba Bypass Blokir',
            'tipe_os' => 'ANDROID',
            'device_identifier' => 'dev-uji-0001',
        ])->assertStatus(403)->assertJsonPath('code', 'DEVICE_BLOCKED');

        // 11. tanpa batas 3 jam: meski sudah terhubung >10 jam, HP tetap aktif sampai server dimatikan/diputus admin
        $this->patchJson("/api/admin/devices/{$this->createdDeviceId}/status", [
            'status' => 'CONNECTED',
        ])->assertOk();
        DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->update([
            'approved_at' => now()->subHours(10),
        ]);
        $this->withHeader('X-Device-Token', $deviceToken)
            ->getJson('/api/scanner/master-data')
            ->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertSame('CONNECTED', DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->value('status'));

        // 12. putus HP manual lalu scan QR lagi -> pakai ulang datanya tanpa bikin baris duplikat
        $this->patchJson("/api/admin/devices/{$this->createdDeviceId}/status", [
            'status' => 'DISCONNECTED',
        ])->assertOk();
        $rePair = $this->postJson('/api/pairing/request', [
            'code' => $qr2->json('code'),
            'nama_perangkat' => 'HP Uji CS 1 Reconnect',
            'tipe_os' => 'ANDROID',
            'device_identifier' => 'dev-uji-0001',
        ])->assertStatus(201);
        $this->assertSame($this->createdDeviceId, $rePair->json('device_id'));

        // 13. tes command putus semua hp (dipakai waktu server mati/restart)
        $this->postJson("/api/admin/devices/{$this->createdDeviceId}/approve")->assertOk();
        $this->artisan('devices:disconnect-all')->assertExitCode(0);
        $this->assertSame('DISCONNECTED', DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->value('status'));
        $this->assertNull(DB::table('perangkat_hp')->where('id', $this->createdDeviceId)->value('auth_token_hash'));
    }

    public function test_mysql_sql_dump_imports_cleanly_into_sqlite(): void
    {
        $origSqlitePath = config('database.connections.sqlite.database');
        $tmpSqlite = storage_path('framework/testing_import_' . uniqid() . '.sqlite');
        config(['database.connections.sqlite.database' => $tmpSqlite]);
        DB::purge('sqlite');

        try {
            $samplePhpMyAdminSql = <<<'SQL'
-- phpMyAdmin SQL Dump
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;

CREATE TABLE `admin` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `nama_lengkap` varchar(150) NOT NULL,
  `role` enum('SUPER_ADMIN','ADMIN','VIEWER') NOT NULL DEFAULT 'ADMIN',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `admin` (`id`, `username`, `password_hash`, `nama_lengkap`, `role`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'admin', '$2y$12$My8KDxS9wmAESOFlOtU.AOlmSpD9nRjS7YKPXbDkyvHVT/1isN0tW', 'Admin Uji O\'Connor', 'SUPER_ADMIN', 1, '2026-12-06 08:30:00', '2026-12-06 08:30:00');

INSERT INTO `lemari` VALUES (1,'L-01','Lemari 1','Lt 1',NULL,'2026-12-06 08:30:00');
INSERT INTO `rak` VALUES (1,1,'R-01','Rak 1',NULL,'2026-12-06 08:30:00');
INSERT INTO `boks` VALUES (1,1,'B-01','Boks 1',100,NULL,'2026-12-06 08:30:00');
INSERT INTO `bagian` VALUES (1,'TLR','Teller','banknote',1,'2026-12-06 08:30:00');
INSERT INTO `jenis_berkas` VALUES (1,1,'SLIP','Slip Setoran','arsip_cat_tlr_slip',NULL,1,'2026-12-06 08:30:00');

CREATE TABLE `arsip_cat_tlr_slip` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `arsip_id` bigint(20) unsigned NOT NULL,
  `perangkat_id` bigint(20) unsigned DEFAULT NULL,
  `boks_id` bigint(20) unsigned NOT NULL,
  `status` enum('PENDING','APPROVED','DELETED') NOT NULL DEFAULT 'PENDING',
  `nama_nasabah` varchar(255) DEFAULT NULL,
  `nominal` varchar(120) DEFAULT NULL,
  `catatan_custom` longtext DEFAULT NULL,
  `scanned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `arsip_dokumen` (`id`, `boks_id`, `bagian_id`, `jenis_berkas_id`, `judul_dokumen`, `data_field_json`, `raw_ocr_text`, `status`, `scanned_at`, `updated_at`) VALUES
(10, 1, 1, 1, 'Slip Setoran - Budi', '{\"nama_nasabah\":\"Budi Santoso\",\"nominal\":\"Rp 2.500.000\"}', 'Baris 1\nBaris 2', 'APPROVED', '2026-12-06 08:30:00', '2026-12-06 08:30:00');

INSERT INTO `arsip_cat_tlr_slip` VALUES (1,10,NULL,1,'APPROVED','Budi Santoso','Rp 2.500.000',NULL,'2026-12-06 08:30:00','2026-12-06 08:30:00',NULL);
COMMIT;
SQL;

            $svc = app(DatabasePortableService::class);
            $summary = $svc->importMysqlDumpToSqlite($samplePhpMyAdminSql);

            $this->assertSame(1, $summary['admin']);
            $this->assertSame(1, $summary['arsip_dokumen']);
            $this->assertSame(1, $summary['arsip_cat_tlr_slip']);

            $db = DB::connection('sqlite');
            $this->assertSame("Admin Uji O'Connor", $db->table('admin')->where('id', 1)->value('nama_lengkap'));
            $arsip = $db->table('arsip_dokumen')->where('id', 10)->first();
            $this->assertSame(['nama_nasabah' => 'Budi Santoso', 'nominal' => 'Rp 2.500.000'], json_decode((string) $arsip->data_field_json, true));
            $this->assertSame("Baris 1\nBaris 2", $arsip->raw_ocr_text);
            $this->assertSame('Rp 2.500.000', $db->table('arsip_cat_tlr_slip')->where('arsip_id', 10)->value('nominal'));
        } finally {
            DB::purge('sqlite');
            config(['database.connections.sqlite.database' => $origSqlitePath]);
            if (is_file($tmpSqlite)) {
                @unlink($tmpSqlite);
                @unlink($tmpSqlite . '-wal');
                @unlink($tmpSqlite . '-shm');
            }
        }
    }
}
