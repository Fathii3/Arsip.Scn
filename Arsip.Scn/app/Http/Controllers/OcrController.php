<?php

namespace App\Http\Controllers;

use App\Services\OcrProxyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OcrController extends Controller
{
    public function extract(Request $request, OcrProxyService $ocrProxy): JsonResponse
    {
        // tolak upload multipart biar php gak sempat bikin file foto sementara di disk
        if (str_contains((string) $request->header('Content-Type', ''), 'multipart/form-data')) {
            return response()->json([
                'ok' => false,
                'message' => 'Pengiriman foto wajib dalam JSON base64 (RAM), bukan multipart file.',
                'code' => 'ZERO_STORAGE_VIOLATION',
            ], 400);
        }

        $data = $request->validate([
            'image_base64' => ['required', 'string', 'min:30', 'max:7000000'],
            'jenis_berkas_id' => ['nullable', 'integer', 'exists:jenis_berkas,id'],
            'is_custom' => ['nullable', 'boolean'],
        ]);

        $imageBase64 = $data['image_base64'];
        $isCustom = (bool) ($data['is_custom'] ?? empty($data['jenis_berkas_id']));
        $fields = [];

        if (! $isCustom && ! empty($data['jenis_berkas_id'])) {
            $fields = DB::table('template_field_berkas')
                ->select('nama_field', 'label_field', 'tipe_data', 'regex_pattern', 'kata_kunci_label', 'is_required')
                ->where('jenis_berkas_id', (int) $data['jenis_berkas_id'])
                ->orderBy('urutan')
                ->get()
                ->map(fn (object $f): array => [
                    'nama_field' => $f->nama_field,
                    'label_field' => $f->label_field,
                    'tipe_data' => $f->tipe_data,
                    'regex_pattern' => $f->regex_pattern,
                    'kata_kunci_label' => $f->kata_kunci_label,
                    'is_required' => (bool) $f->is_required,
                ])
                ->all();
        }

        try {
            $result = $ocrProxy->extract($imageBase64, $fields, $isCustom);

            return response()->json($result);
        } catch (\Throwable $e) {
            $code = (int) $e->getCode();
            $status = ($code >= 400 && $code < 600) ? $code : 503;

            return response()->json([
                'ok' => false,
                'message' => $status === 503
                    ? 'Layanan OCR lokal (port 8001) belum aktif atau tidak merespons.'
                    : $e->getMessage(),
                'code' => 'OCR_SERVICE_ERROR',
            ], $status);
        } finally {
            // langsung buang gambar dari memori begitu teks ocr selesai dibaca
            unset($imageBase64, $data['image_base64']);
        }
    }
}
