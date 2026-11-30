<?php

namespace App\Services\Ai;

use App\Models\Setting;

class AiProviderFactory
{
    /** Daftar model per provider (id => label) untuk dropdown & validasi. */
    public static function models(): array
    {
        return [
            'anthropic' => [
                'claude-haiku-4-5' => 'Haiku 4.5 — hemat & cepat',
                'claude-sonnet-4-6' => 'Sonnet 4.6 — seimbang',
                'claude-opus-4-8' => 'Opus 4.8 — paling cerdas',
            ],
            'openai' => [
                'gpt-4o-mini' => 'GPT-4o mini — hemat',
                'gpt-4o' => 'GPT-4o',
                'gpt-4.1-mini' => 'GPT-4.1 mini',
                'gpt-4.1' => 'GPT-4.1',
            ],
            'gemini' => [
                'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite — cepat, stabil & gratis',
                'gemini-3-flash-preview' => 'Gemini 3 Flash — cerdas & cepat',
                'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite — super ringan',
                'gemini-3.8-flash' => 'Gemini 3.8 Flash — terbaru',
            ],
        ];
    }

    public static function labels(): array
    {
        return [
            'anthropic' => 'Claude (Anthropic)',
            'openai' => 'OpenAI (ChatGPT)',
            'gemini' => 'Google Gemini',
        ];
    }

    /** Provider yang sedang aktif (otomatis beralih ke provider yang punya API key bila pilihan belum terisi). */
    public static function active(): string
    {
        $saved = Setting::get('ai_provider');
        if ($saved && array_key_exists($saved, self::labels()) && self::hasKey($saved)) {
            return $saved;
        }

        foreach (['gemini', 'openai', 'anthropic'] as $candidate) {
            if (self::hasKey($candidate)) {
                return $candidate;
            }
        }

        return array_key_exists((string) $saved, self::labels()) ? (string) $saved : 'anthropic';
    }

    public static function hasKey(string $provider): bool
    {
        return match ($provider) {
            'gemini' => ! empty(Setting::secret('ai_key_gemini')) || ! empty(config('services.gemini.key')),
            'openai' => ! empty(Setting::secret('ai_key_openai')) || ! empty(config('services.openai.key')),
            'anthropic' => ! empty(Setting::secret('ai_key_anthropic'))
                || ! empty(Setting::secret('ai_api_key'))
                || ! empty(config('services.anthropic.key')),
            default => false,
        };
    }

    public static function make(?string $name = null): AiProvider
    {
        return match ($name ?? self::active()) {
            'openai' => new OpenAiProvider(),
            'gemini' => new GeminiProvider(),
            default => new AnthropicProvider(),
        };
    }
}
