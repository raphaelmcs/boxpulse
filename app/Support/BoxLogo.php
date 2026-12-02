<?php

namespace App\Support;

use App\Models\Box;
use ErrorException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BoxLogo
{
    /** @return list<string> */
    public static function rules(): array
    {
        return ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=8192,max_height=8192'];
    }

    public static function store(int $boxId, UploadedFile $logo): string
    {
        $directory = "boxes/{$boxId}";
        $name = $logo->hashName();
        try {
            $path = Storage::disk('public')->putFileAs($directory, $logo, $name);
            if ($path !== false) {
                return $path;
            }
        } catch (FilesystemException|ErrorException $error) {
            report($error);
        }

        self::delete($boxId, "{$directory}/{$name}");

        throw ValidationException::withMessages(['logo' => 'Não foi possível gravar a logo. Tente novamente.']);
    }

    public static function delete(int $boxId, ?string $path): void
    {
        if (! self::belongsToBox($boxId, $path)) {
            return;
        }

        try {
            if (! Storage::disk('public')->delete($path)) {
                report(new \RuntimeException('Não foi possível remover um arquivo de logo da box.'));
            }
        } catch (FilesystemException $error) {
            report($error);
        }
    }

    public static function response(Box $box): BinaryFileResponse
    {
        $path = $box->logo_path;
        abort_unless(self::belongsToBox($box->id, $path), 404);
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private static function belongsToBox(int $boxId, ?string $path): bool
    {
        return $path !== null && str_starts_with($path, "boxes/{$boxId}/") && ! str_contains($path, '..')
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'webp'], true);
    }
}
