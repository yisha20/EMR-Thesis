<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class ClinicalAttachments
{
    public function download(?string $reference, string $directory)
    {
        abort_unless($reference, 404);
        $legacy = $this->legacyPath($reference);
        $path = $legacy ? 'legacy-clinical/'.$legacy : $reference;
        $private = Storage::disk('local');

        if (($legacy || $this->isFileIn($path, $directory)) && $private->exists($path)) {
            return $private->download($path, null, ['Cache-Control' => 'private, no-store']);
        }

        $public = Storage::disk('public');
        abort_unless($legacy && $public->exists($legacy), 404);

        return $public->download($legacy, null, ['Cache-Control' => 'private, no-store']);
    }

    public function legacyPath(string $reference): ?string
    {
        $path = parse_url($reference, PHP_URL_PATH);
        if (!is_string($path) || strpos($path, '/storage/') !== 0) {
            return null;
        }

        $path = substr($path, strlen('/storage/'));

        return $this->isFileIn($path, 'files') || $this->isFileIn($path, 'student-intake')
            || $this->isFileIn($path, 'consultations') || $this->isFileIn($path, 'patient-intake')
            ? $path : null;
    }

    public function isPrivateReference(string $reference): bool
    {
        return $this->isFileIn($reference, 'clinical-records') || $this->isFileIn($reference, 'patient-intake');
    }

    private function isFileIn(string $path, string $directory): bool
    {
        return preg_match('~^'.preg_quote($directory, '~').'/[A-Za-z0-9_-][A-Za-z0-9_.-]*$~D', $path) === 1;
    }
}
