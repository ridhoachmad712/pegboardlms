<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Grades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'appName' => Setting::get('app_name', config('app.name')),
            'headerTitle' => Setting::get('header_title', config('app.name')),
            'hideHeaderTitle' => Setting::bool('hide_header_title', false),
            'themeColor' => Setting::get('theme_color', '#206bc4'),
            'institutionCity' => Setting::get('institution_city', 'Makassar'),
            'emailEnabled' => Setting::bool('email_enabled', true),
            'aiConfigured' => app(\App\Services\AiService::class)->isConfigured(),
            'hasLogo' => (bool) Setting::get('logo_path'),
            'hasLogoDark' => (bool) Setting::get('logo_dark_path'),
            'logoHeight' => (int) (Setting::get('logo_height') ?: 32),
            'hasFavicon' => (bool) Setting::get('favicon_path'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:100'],
            'header_title' => ['required', 'string', 'max:100'],
            'theme_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer_text' => ['required', 'string', 'max:200'],
            'institution_city' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'logo_dark' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'logo_height' => ['required', 'integer', 'min:16', 'max:96'],
            'favicon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,ico', 'max:512'],
        ]);

        Setting::put('app_name', $data['app_name']);
        Setting::put('header_title', $data['header_title']);
        Setting::put('hide_header_title', $request->boolean('hide_header_title') ? '1' : '0');
        Setting::put('theme_color', strtolower($data['theme_color']));
        Setting::put('footer_text', $data['footer_text']);
        Setting::put('institution_city', trim((string) ($data['institution_city'] ?? '')));
        Setting::put('email_enabled', $request->boolean('email_enabled') ? '1' : '0');
        Setting::put('logo_height', (string) $data['logo_height']);

        $this->handleImage($request, 'logo', 'logo_path');
        $this->handleImage($request, 'logo_dark', 'logo_dark_path');
        $this->handleImage($request, 'favicon', 'favicon_path');

        return back()->with('status', 'Pengaturan tersimpan.');
    }

    /**
     * Simpan berkas baru, atau hapus jika tombol "hapus" ditandai.
     */
    public function editGradeScale(): View
    {
        return view('admin.grade-scale', [
            'scale' => Grades::scale(),
        ]);
    }

    public function updateGradeScale(Request $request): RedirectResponse
    {
        $letters = (array) $request->input('letter', []);
        $mins = (array) $request->input('min', []);

        $rows = [];
        foreach ($letters as $i => $letter) {
            $letter = trim((string) $letter);
            $min = $mins[$i] ?? null;
            if ($letter === '' || $min === null || $min === '') {
                continue;
            }
            $rows[] = ['letter' => mb_substr($letter, 0, 5), 'min' => max(0, min(100, (float) $min))];
        }

        if (empty($rows)) {
            return back()->with('error', 'Isi minimal satu baris skala nilai.');
        }

        usort($rows, fn ($a, $b) => $b['min'] <=> $a['min']);

        Setting::put('grade_scale', json_encode(array_values($rows)));
        Grades::flush();

        return back()->with('status', 'Skala nilai tersimpan.');
    }

    public function editAi(): View
    {
        $models = \App\Services\Ai\AiProviderFactory::models();
        $cfgKey = ['anthropic' => 'services.anthropic.key', 'openai' => 'services.openai.key', 'gemini' => 'services.gemini.key'];

        $providers = [];
        foreach (\App\Services\Ai\AiProviderFactory::labels() as $key => $label) {
            $dbKey = Setting::secret('ai_key_'.$key);
            $envKey = config($cfgKey[$key]);
            $savedModel = Setting::get('ai_model_'.$key);
            $providers[$key] = [
                'label' => $label,
                'models' => $models[$key],
                'current_model' => ($savedModel && array_key_exists($savedModel, $models[$key]))
                    ? $savedModel
                    : ($key === 'anthropic' ? config('services.anthropic.model') : array_key_first($models[$key])),
                'has_key' => ! empty($dbKey) || ! empty($envKey),
                'key_from_env' => empty($dbKey) && ! empty($envKey),
            ];
        }

        return view('admin.ai', [
            'active' => \App\Services\Ai\AiProviderFactory::active(),
            'providers' => $providers,
            'aiEnabled' => Setting::bool('ai_enabled', true),
        ]);
    }

    public function updateAi(Request $request): RedirectResponse
    {
        $models = \App\Services\Ai\AiProviderFactory::models();

        $request->validate([
            'ai_provider' => ['required', 'in:anthropic,openai,gemini'],
            'model_anthropic' => ['required', 'in:'.implode(',', array_keys($models['anthropic']))],
            'model_openai' => ['required', 'in:'.implode(',', array_keys($models['openai']))],
            'model_gemini' => ['required', 'in:'.implode(',', array_keys($models['gemini']))],
            'key_anthropic' => ['nullable', 'string', 'max:255'],
            'key_openai' => ['nullable', 'string', 'max:255'],
            'key_gemini' => ['nullable', 'string', 'max:255'],
        ]);

        Setting::put('ai_enabled', $request->boolean('ai_enabled') ? '1' : '0');
        $chosenProvider = (string) $request->input('ai_provider');
        $justFilledProvider = null;

        foreach (['anthropic', 'openai', 'gemini'] as $p) {
            Setting::put('ai_model_'.$p, $request->input('model_'.$p));

            if ($request->boolean('remove_key_'.$p)) {
                Setting::put('ai_key_'.$p, '');
            } elseif (! empty(trim((string) $request->input('key_'.$p, '')))) {
                Setting::putSecret('ai_key_'.$p, trim($request->input('key_'.$p)));
                $justFilledProvider ??= $p;
            }
        }

        // Bila admin mengisi API key pada provider lain dan lupa mengganti dropdown Provider Aktif yang masih kosong, sesuaikan otomatis.
        if (! \App\Services\Ai\AiProviderFactory::hasKey($chosenProvider)) {
            if ($justFilledProvider) {
                $chosenProvider = $justFilledProvider;
            } else {
                foreach (['gemini', 'openai', 'anthropic'] as $candidate) {
                    if (\App\Services\Ai\AiProviderFactory::hasKey($candidate)) {
                        $chosenProvider = $candidate;
                        break;
                    }
                }
            }
        }
        Setting::put('ai_provider', $chosenProvider);

        if ($request->input('action') === 'test') {
            $result = app(\App\Services\AiService::class)->testConnection();
            if ($result['ok'] && ! $request->boolean('ai_enabled')) {
                return back()->with('error', $result['message'].' Namun sakelar "Aktifkan Integrasi AI" masih mati — nyalakan agar tombol AI aktif untuk dosen.');
            }

            return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
        }

        return back()->with('status', 'Pengaturan AI tersimpan.');
    }

    private function handleImage(Request $request, string $field, string $key): void
    {
        if ($request->hasFile($field)) {
            if ($old = Setting::get($key)) {
                Storage::disk('public')->delete($old);
            }
            Setting::put($key, $request->file($field)->store('branding', 'public'));
        } elseif ($request->boolean('remove_'.$field)) {
            if ($old = Setting::get($key)) {
                Storage::disk('public')->delete($old);
            }
            Setting::put($key, '');
        }
    }
}
