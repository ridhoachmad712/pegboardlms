<?php

namespace App\Services\Ai;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AnthropicProvider implements AiProvider
{
    private ?string $key;
    private string $model;
    private string $baseUrl;
    private string $version;

    public function __construct()
    {
        // ai_key_anthropic baru; ai_api_key lama dipertahankan utk kompatibilitas; lalu .env
        $this->key = Setting::secret('ai_key_anthropic') ?: Setting::secret('ai_api_key') ?: config('services.anthropic.key');
        $this->model = Setting::get('ai_model_anthropic') ?: Setting::get('ai_model') ?: config('services.anthropic.model');
        $this->baseUrl = rtrim(config('services.anthropic.base_url'), '/');
        $this->version = config('services.anthropic.version');
    }

    public function label(): string
    {
        return 'Claude (Anthropic) — '.$this->model;
    }

    public function isConfigured(): bool
    {
        return ! empty($this->key);
    }

    public function complete(string $system, string $prompt, int $maxTokens, array $attachments = []): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('API key Anthropic belum dikonfigurasi.');
        }

        $userContent = $prompt;
        if (! empty($attachments)) {
            $blocks = [];
            foreach ($attachments as $att) {
                $mime = $att['mime_type'] ?? '';
                $b64 = $att['data'] ?? '';
                if (! $mime || ! $b64) {
                    continue;
                }
                if (str_starts_with($mime, 'image/')) {
                    $blocks[] = [
                        'type' => 'image',
                        'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64],
                    ];
                } elseif ($mime === 'application/pdf') {
                    $blocks[] = [
                        'type' => 'document',
                        'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $b64],
                    ];
                }
            }
            $blocks[] = ['type' => 'text', 'text' => $prompt];
            $userContent = $blocks;
        }

        $response = null;
        $lastConnError = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($attempt > 0) {
                sleep((int) config('services.anthropic.retry_sleep_seconds', 2));
            }
            try {
                $response = Http::withHeaders([
                    'x-api-key' => $this->key,
                    'anthropic-version' => $this->version,
                    'content-type' => 'application/json',
                ])->connectTimeout(6)->timeout(20)->post($this->baseUrl.'/v1/messages', [
                    'model' => $this->model,
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $userContent]],
                ]);
                $lastConnError = null;
            } catch (ConnectionException $e) {
                $lastConnError = $e->getMessage();
                Log::warning('Anthropic connection timeout', ['model' => $this->model, 'attempt' => $attempt, 'error' => $lastConnError]);

                continue;
            }

            if (! in_array($response->status(), [429, 503, 529], true)) {
                break;
            }
        }

        if (! $response) {
            throw new RuntimeException('Koneksi ke Anthropic gagal/timeout: '.($lastConnError ?: 'unknown error'));
        }

        if ($response->failed()) {
            $msg = $response->json('error.message') ?? $response->body();
            Log::warning('Anthropic API failure', ['model' => $this->model, 'status' => $response->status(), 'message' => $msg]);
            throw new RuntimeException('Anthropic error ('.$response->status().'): '.$msg);
        }

        return collect($response->json('content', []))
            ->where('type', 'text')->pluck('text')->implode("\n");
    }

    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'API key Anthropic belum diisi.'];
        }
        try {
            $this->complete('Anda asisten.', 'ping', 8);

            return ['ok' => true, 'message' => 'Koneksi Claude berhasil — model "'.$this->model.'" aktif.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
