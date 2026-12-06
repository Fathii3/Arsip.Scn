<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Kirim gambar base64 langsung di RAM ke service OCR lokal (127.0.0.1:8001/ocr), tanpa simpan file foto. */
class OcrProxyService
{
    /**
     * @param array<int, array<string, mixed>> $fields
     * @return array<string, mixed>
     */
    public function extract(string $imageBase64, array $fields, bool $isCustom): array
    {
        $url = rtrim((string) config('services.ocr.url', 'http://127.0.0.1:8001'), '/').'/ocr';
        $key = (string) config('services.ocr.key', '');

        $response = Http::timeout(30)
            ->withHeaders(['X-OCR-Internal-Key' => $key])
            ->post($url, [
                'image_base64' => $imageBase64,
                'fields' => $fields,
                'is_custom' => $isCustom,
            ]);

        if (! $response->successful()) {
            $detail = $response->json('detail') ?: 'Layanan OCR lokal tidak merespons dengan benar.';
            throw new RuntimeException((string) $detail, $response->status() ?: 502);
        }

        $data = $response->json();
        if (! is_array($data) || empty($data['ok'])) {
            throw new RuntimeException('Respons mesin OCR tidak valid.', 502);
        }

        return $data;
    }

    public function isHealthy(): bool
    {
        try {
            $url = rtrim((string) config('services.ocr.url', 'http://127.0.0.1:8001'), '/').'/health';

            return Http::connectTimeout(0.4)->timeout(0.8)->get($url)->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
