<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public function index()
    {
        $settings = Setting::where('group', 'general')->pluck('value', 'key');
        return view('admin.settings.index', compact('settings'));
    }

    public function group(string $group)
    {
        if ($group == 'sponsor') return redirect()->route('admin.sponsors.index');
        if ($group == 'infographics') return redirect()->route('admin.infographics.index');
        
        $settings = Setting::where('group', $group)->pluck('value', 'key');
        return view('admin.settings.group', compact('settings', 'group'));
    }

    public function update(Request $request)
    {
        $group = $request->input('group', 'general');

        $request->validate([
            'cert_other_file.*' => 'nullable|file|mimes:jpg,jpeg,png,gif,webp,pdf|max:10240',
        ]);

        // Handle dynamic Sertifikasi Lainnya (array of name + file)
        if ($request->has('cert_other_name')) {
            $names = $request->input('cert_other_name', []);
            $files = $request->file('cert_other_file', []);
            $keepPaths = $request->input('cert_other_existing', []);

            // Load existing stored certs to preserve unchanged file paths
            $existing = json_decode(Setting::get('cert_others', '[]'), true) ?? [];

            $certs = [];
            foreach ($names as $i => $name) {
                if (empty(trim($name)))
                    continue;

                // New file uploaded for this index?
                if (!empty($files[$i]) && $files[$i]->isValid()) {
                    $path = $files[$i]->store('settings/certs', 'public');
                }
                else {
                    // Keep existing path only if it is a valid path inside settings/certs/
                    $candidate = $keepPaths[$i] ?? ($existing[$i]['file'] ?? null);
                    if (is_string($candidate) && str_starts_with($candidate, 'settings/certs/') && !str_contains($candidate, '..')) {
                        $path = $candidate;
                    } else {
                        $path = $existing[$i]['file'] ?? null;
                    }
                }

                $certs[] = ['name' => trim($name), 'file' => $path];
            }

            Setting::set('cert_others', json_encode($certs));
            Setting::where('key', 'cert_others')->update(['group' => $group]);
        }

        // Process all other regular settings (skip cert_other_* arrays)
        $skip = ['_token', 'group', 'cert_other_name', 'cert_other_file', 'cert_other_existing'];
        
        // Protected prefixes managed exclusively by Super Admin controllers (SecurityGuard & Backup)
        $isProtectedKey = static function (string $key): bool {
            return str_starts_with($key, 'yspg_') || str_starts_with($key, 'backup_');
        };

        // Handle specific file deletions
        foreach ($request->all() as $reqKey => $reqValue) {
            if (str_starts_with($reqKey, 'delete_') && $reqValue == '1') {
                $settingKey = substr($reqKey, strlen('delete_'));
                if (!preg_match('/^[a-z0-9_]+$/i', $settingKey) || $isProtectedKey($settingKey)) {
                    $skip[] = $reqKey;
                    continue;
                }
                $oldPath = Setting::get($settingKey);
                if (is_string($oldPath) && str_starts_with($oldPath, 'settings/') && !str_contains($oldPath, '..') && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
                Setting::set($settingKey, null);
                $skip[] = $reqKey; // Skip this from the main loop
                $skip[] = $settingKey; // Also skip the original key if it's in the request (it shouldn't be for files, but just in case)
            }
        }

        foreach ($request->except($skip) as $key => $value) {
            if (!preg_match('/^[a-z0-9_]+$/i', (string) $key) || $isProtectedKey((string) $key)) {
                continue;
            }
            if ($request->hasFile($key)) {
                $request->validate([
                    $key => 'file|mimes:jpg,jpeg,png,gif,webp,ico,pdf|max:10240',
                ]);
                $uploadedFile = $request->file($key);
                if (str_starts_with((string) $uploadedFile->getMimeType(), 'image/') && $uploadedFile->getClientOriginalExtension() !== 'ico') {
                    if (@getimagesize($uploadedFile->getRealPath()) === false) {
                        return back()->withErrors([$key => 'File gambar tidak valid.']);
                    }
                }
                // Delete old file if exists
                $oldPath = Setting::get($key);
                if ($oldPath && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
                
                $path = $uploadedFile->store('settings', 'public');
                Setting::set($key, $path);
            }
            else {
                Setting::set($key, $value);
            }
            Setting::where('key', $key)->update(['group' => $group]);
        }

        Cache::forget('site_settings');

        return back()->with('success', 'Pengaturan berhasil disimpan!');
    }
}
