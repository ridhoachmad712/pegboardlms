<?php

namespace App\Services\Ai;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiProvider implements AiProvider
{
    /** Model lawas yang sudah dipensiunkan Google untuk API key baru otomatis dialihkan. */
    private const RETIRED_MODELS = [
        'gemini-2.5-flash',
        'gemini-2.0-flash',
        'gemini-2.5-pro',
        'gemini-1.5-flash',
        'gemini-1.5-pro',
    ];

    private const FALLBACK_MODELS = [
        'gemini-3.5-flash-lite',
        'gemini-3-flash-preview',
        'gemini-3.1-flash-lite',
    ];

    private ?string $key;

    private string $model;

    private string $baseUrl;

    public function __construct()
    {
        $this->key = Setting::secret('ai_key_gemini') ?: config('services.gemini.key');
        $rawModel = Setting::get('ai_model_gemini') ?: config('services.gemini.model', 'gemini-3.5-flash-lite');
        $this->model = in_array($rawModel, self::RETIRED_MODELS, true) ? 'gemini-3.5-flash-lite' : $rawModel;
        $this->baseUrl = rtrim(config('services.gemini.base_url', 'https://generativelanguage.googleapis.com'), '/');
    }

    public function label(): string
    {
        return 'Google Gemini — '.$this->model;
    }

    public function isConfigured(): bool
    {
        return ! empty($this->key);
    }

    public function complete(string $system, string $prompt, int $maxTokens, array $attachments = []): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('API key Gemini belum dikonfigurasi.');
        }

        $userParts = [];
        foreach ($attachments as $att) {
            if (! empty($att['mime_type']) && ! empty($att['data'])) {
                $userParts[] = [
                    'inline_data' => [
                        'mime_type' => $att['mime_type'],
                        'data' => $att['data'],
                    ],
                ];
            }
        }
        $userParts[] = ['text' => $prompt];

        $candidates = array_values(array_unique(array_merge([$this->model], self::FALLBACK_MODELS)));
        $retrySleep = (int) config('services.gemini.retry_sleep_seconds', 3);
        $deadline = microtime(true) + 36.0;
        $lastError = null;

        // Maksimal 2 putaran dengan batas waktu keras <= 36 dtk agar tidak pernah memicu 504 Gateway Time-out.
        for ($pass = 0; $pass < 2; $pass++) {
            if ($pass > 0 && $retrySleep > 0) {
                if (($deadline - microtime(true)) < ($retrySleep + 6.0)) {
                    break;
                }
                sleep($retrySleep);
            }

            $allRateLimited = true;

            foreach ($candidates as $idx => $model) {
                $left = $deadline - microtime(true);
                if ($left < 4.0) {
                    break 2;
                }

                $url = $this->baseUrl.'/v1beta/models/'.$model.':generateContent';
                $reqTimeout = max(8, min(22, (int) floor($left)));

                try {
                    $response = Http::withHeaders([
                        'content-type' => 'application/json',
                        'x-goog-api-key' => $this->key,
                    ])
                        ->connectTimeout(8)
                        ->timeout($reqTimeout)
                        ->post($url, [
                            'systemInstruction' => ['parts' => [['text' => $system]]],
                            'contents' => [['role' => 'user', 'parts' => $userParts]],
                            'generationConfig' => $this->buildGenerationConfig($model, $maxTokens),
                        ]);
                } catch (ConnectionException $e) {
                    $allRateLimited = false;
                    $lastError = 'Koneksi ke Gemini timeout ('.$model.').';
                    Log::warning('Gemini connection timeout', ['model' => $model, 'error' => $e->getMessage()]);
                    if ($idx < count($candidates) - 1 && ($deadline - microtime(true)) >= 6.0) {
                        continue;
                    }
                    throw new RuntimeException($lastError);
                }

                if ($response->failed()) {
                    $status = $response->status();
                    $msg = $response->json('error.message') ?? $response->body();
                    $lastError = 'Gemini error ('.$status.'): '.$msg;
                    Log::warning('Gemini API failure', ['model' => $model, 'status' => $status, 'message' => $msg]);

                    if ($status !== 429) {
                        $allRateLimited = false;
                    }

                    // Bila model kena limit per menit (429), sedang sibuk (503), atau pensiun (404), coba model berikutnya.
                    if (in_array($status, [404, 429, 503], true) && ($idx < count($candidates) - 1 || ($status === 429 && $pass === 0))) {
                        continue;
                    }

                    throw new RuntimeException($lastError);
                }

                $allRateLimited = false;

                $text = collect($response->json('candidates.0.content.parts', []))
                    ->reject(fn ($part) => is_array($part) && ! empty($part['thought']))
                    ->pluck('text')
                    ->filter(fn ($t) => is_string($t) && $t !== '')
                    ->implode("\n");

                if (trim($text) === '') {
                    $reason = $response->json('candidates.0.finishReason')
                        ?? $response->json('promptFeedback.blockReason')
                        ?? 'respons kosong';
                    $lastError = 'Gemini tidak mengembalikan teks ('.$reason.').';
                    if ($idx < count($candidates) - 1) {
                        continue;
                    }
                    throw new RuntimeException($lastError);
                }

                return $text;
            }

            if (! $allRateLimited) {
                break;
            }
        }

        throw new RuntimeException($lastError ?? 'Gagal menghubungi layanan Gemini.');
    }

    /** @return array<string, mixed> */
    private function buildGenerationConfig(string $model, int $maxTokens): array
    {
        if (preg_match('/^gemini-(3\.[5-9]|[4-9])/', $model)) {
            return [
                'maxOutputTokens' => max($maxTokens + 1024, 2048),
                'thinkingConfig' => ['thinkingLevel' => 'LOW'],
            ];
        }

        if (preg_match('/^gemini-(3-|3\.[0-4]|2\.5-flash|flash)/', $model)) {
            return [
                'maxOutputTokens' => max($maxTokens + 1024, 2048),
                'thinkingConfig' => ['thinkingBudget' => 0],
            ];
        }

        return ['maxOutputTokens' => $maxTokens];
    }

    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'API key Gemini belum diisi.'];
        }
        try {
            $this->complete('You are an assistant.', 'Balas dengan satu kata: OK', 64);

            return ['ok' => true, 'message' => 'Koneksi Gemini berhasil — model "'.$this->model.'" siap digunakan.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
