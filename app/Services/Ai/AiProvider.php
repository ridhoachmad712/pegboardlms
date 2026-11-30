<?php

namespace App\Services\Ai;

interface AiProvider
{
    /** Apakah API key provider ini sudah terisi. */
    public function isConfigured(): bool;

    /**
     * Kirim satu permintaan (system + prompt + opsional lampiran visual/PDF base64), kembalikan teks jawaban.
     *
     * @param  list<array{mime_type: string, data: string, filename?: string, label?: string}>  $attachments
     */
    public function complete(string $system, string $prompt, int $maxTokens, array $attachments = []): string;

    /** Uji koneksi & validitas key. @return array{ok:bool,message:string} */
    public function testConnection(): array;

    /** Nama tampilan provider. */
    public function label(): string;
}
