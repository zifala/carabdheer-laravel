<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

final class UploadCheck
{
    /**
     * @param  list<array<string, string>>  $signatures
     * @return array<string, mixed>|null
     */
    public function check(Request $request, array $signatures): ?array
    {
        foreach (Arr::dot($request->allFiles()) as $field => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $name = $file->getClientOriginalName();
            [$rule, $severity] = $this->byName(mb_strtolower($name), $signatures) ?? $this->byContent($file) ?? [null, null];

            if ($rule !== null) {
                return [
                    'kind' => 'upload',
                    'category' => 'upload',
                    'rule' => $rule,
                    'severity' => $severity,
                    'field' => mb_substr((string) $field, 0, 128),
                    'excerpt' => mb_strcut($name, 0, 200),
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, string>>  $signatures
     * @return array{0: string, 1: string}|null
     */
    private function byName(string $name, array $signatures): ?array
    {
        $extensions = array_slice(explode('.', $name), 1);
        $last = array_pop($extensions);

        foreach ($signatures as $signature) {
            if ($signature['match'] === 'regex') {
                if (Inspector::offset($signature, $name) !== null) {
                    return [mb_substr($signature['code'], 0, 64), $signature['severity']];
                }

                continue;
            }

            $word = ltrim(mb_strtolower($signature['pattern']), '.');

            if ($word === $last) {
                return [mb_substr($signature['code'], 0, 64), $signature['severity']];
            }

            if (in_array($word, $extensions, true)) {
                return ['upload-double-extension', 'high'];
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string}|null */
    private function byContent(UploadedFile $file): ?array
    {
        $path = $file->getRealPath();
        $head = $path !== false && is_readable($path) ? (string) file_get_contents($path, false, null, 0, 1024) : '';

        if (str_starts_with($head, '#!') || str_contains(strtolower($head), '<?php') || str_contains($head, '<?=')) {
            return ['upload-embedded-code', 'high'];
        }

        $claimed = strtolower((string) $file->getClientMimeType());
        $detected = strtolower((string) $file->getMimeType());

        if ($head === '' || in_array($claimed, ['', 'application/octet-stream'], true) || in_array($detected, ['', 'application/octet-stream', 'application/x-empty'], true)) {
            return null;
        }

        return explode('/', $claimed)[0] !== explode('/', $detected)[0] ? ['upload-mime-mismatch', 'medium'] : null;
    }
}
