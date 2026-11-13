<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class Inspector
{
    private const SECRET_FIELD = '/password|passwd|token|secret|card|cvv|iban/i';

    private const MAX_VALUES = 200;

    private const MAX_LENGTH = 8192;

    public function __construct(private readonly Rules $rules, private readonly UploadCheck $uploads) {}

    /** @return list<array<string, mixed>> */
    public function inspect(Request $request): array
    {
        $signatures = [];

        foreach ($this->rules->signatures() as $signature) {
            $signatures[$signature['target']][] = $signature;
        }

        $hits = [];
        $targets = [
            'input' => $this->inputs($request),
            'path' => [[null, '/'.ltrim($request->path(), '/')]],
            'user_agent' => [[null, (string) $request->userAgent()]],
        ];

        foreach ($targets as $target => $values) {
            foreach ($values as [$field, $value]) {
                $this->match($hits, $signatures[$target] ?? [], $field, $value);
            }
        }

        $upload = $this->uploads->check($request, $signatures['upload_name'] ?? []);

        if ($upload !== null) {
            $hits['upload'] = $upload;
        }

        return array_values($hits);
    }

    /**
     * @param  array<string, array<string, mixed>>  $hits
     * @param  list<array<string, string>>  $signatures
     */
    private function match(array &$hits, array $signatures, ?string $field, string $value): void
    {
        if ($value === '') {
            return;
        }

        $lower = mb_strtolower(mb_substr($value, 0, self::MAX_LENGTH));

        foreach ($signatures as $signature) {
            if (isset($hits[$signature['category']])) {
                continue;
            }

            $offset = $this->offset($signature, $lower);

            if ($offset !== null) {
                $hits[$signature['category']] = [
                    'kind' => 'signature',
                    'category' => $signature['category'],
                    'rule' => mb_substr($signature['code'], 0, 64),
                    'severity' => $signature['severity'],
                    'field' => $field !== null ? mb_substr($field, 0, 128) : null,
                    'excerpt' => $field !== null && preg_match(self::SECRET_FIELD, $field) ? null : mb_strcut($value, max(0, $offset - 40), 200),
                ];
            }
        }
    }

    /** @param  array<string, string>  $signature */
    public static function offset(array $signature, string $lower): ?int
    {
        if ($signature['match'] === 'word') {
            $position = strpos($lower, mb_strtolower($signature['pattern']));

            return $position === false ? null : $position;
        }

        return @preg_match(Rules::compile($signature['pattern']), $lower, $found, PREG_OFFSET_CAPTURE) === 1 ? $found[0][1] : null;
    }

    /** @return list<array{0: string, 1: string}> */
    private function inputs(Request $request): array
    {
        $values = [];

        foreach ([$request->query->all(), $request->request->all()] as $bag) {
            foreach (Arr::dot($bag) as $field => $value) {
                if (is_scalar($value)) {
                    $values[] = [(string) $field, (string) $value];
                }
            }
        }

        foreach (array_keys($request->cookies->all()) as $name) {
            $values[] = ['cookie', (string) $name];
        }

        return array_slice($values, 0, self::MAX_VALUES);
    }
}
