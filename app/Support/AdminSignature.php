<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class AdminSignature
{
    public static function dataUri(?string $signatory): ?string
    {
        $admin = auth()->user();
        if (! $admin?->isAdmin() || $admin->name !== $signatory) {
            return null;
        }

        $image = Storage::disk('local')->get('admin-signatures/'.$admin->getKey().'.png');
        if (! is_string($image) || ! str_starts_with($image, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($image);
    }
}
