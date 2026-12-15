<?php

namespace App\Services\Ai;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class OpenAiProvider implements AiProvider
{
    private ?string $key;
    private string $model;
    private string $baseUrl;

    public function __construct()
    {
        $this->key = Setting::secret('ai_key_openai') ?: config('services.openai.key');
        $this->model = Setting::get('ai_model_openai') ?: config('services.openai.model', 'gpt-4o-mini');
        $this->baseUrl = rtrim(config('services.openai.base_url', 'https://api.openai.com'), '/');
    }

    public function label(): string
    {
        return 'OpenAI (ChatGPT) — '.$this->model;
    }

    public function isConfigured(): bool
    {
        return ! empty($this->key);
    }

    public function complete(string $system, string $prompt, int $maxTokens, array $attachments = []): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('API key OpenAI belum dikonfigurasi.');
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
                        'type' => 'image_url',
                        'image_url' => ['url' => "data:{$mime};base64,{$b64}"],
                    ];
                } elseif ($mime === 'application/pdf') {
                    $blocks[] = [
                        'type' => 'file',
                        'file' => [
                            'filename' => $att['filename'] ?? 'submission.pdf',
                            'file_data' => "data:application/pdf;base64,{$b64}",
                        ],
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
                sleep((int) config('services.openai.retry_sleep_seconds', 2));
            }
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer '.$this->key,
                    'content-type' => 'application/json',
                ])->connectTimeout(6)->timeout(20)->post($this->baseUrl.'/v1/chat/completions', [
                    'model' => $this->model,
                    'max_tokens' => $maxTokens,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                ]);
                $lastConnError = null;
            } catch (ConnectionException $e) {
                $lastConnError = $e->getMessage();
                Log::warning('OpenAI connection timeout', ['model' => $this->model, 'attempt' => $attempt, 'error' => $lastConnError]);

                continue;
            }

            if (! in_array($response->status(), [429, 503], true)) {
                break;
            }
        }

        if (! $response) {
            throw new RuntimeException('Koneksi ke OpenAI gagal/timeout: '.($lastConnError ?: 'unknown error'));
        }

        if ($response->failed()) {
            $msg = $response->json('error.message') ?? $response->body();
            Log::warning('OpenAI API failure', ['model' => $this->model, 'status' => $response->status(), 'message' => $msg]);
            throw new RuntimeException('OpenAI error ('.$response->status().'): '.$msg);
        }

        return (string) $response->json('choices.0.message.content', '');
    }

    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'API key OpenAI belum diisi.'];
        }
        try {
            $this->complete('You are an assistant.', 'ping', 8);

            return ['ok' => true, 'message' => 'Koneksi OpenAI berhasil — model "'.$this->model.'" aktif.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
