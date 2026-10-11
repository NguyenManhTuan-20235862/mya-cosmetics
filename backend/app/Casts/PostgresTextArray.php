<?php
namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

// PostgreSQL TEXT[] is not JSON. Preserve quoted commas, quotes and backslashes.
class PostgresTextArray implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '{}') { return []; }
        $result = []; $token = ''; $quoted = false; $escaped = false;
        foreach (str_split(substr($value, 1, -1)) as $character) {
            if ($escaped) { $token .= $character; $escaped = false; continue; }
            if ($character === '\\') { $escaped = true; continue; }
            if ($character === '"') { $quoted = !$quoted; continue; }
            if ($character === ',' && !$quoted) { $result[] = $token; $token = ''; continue; }
            $token .= $character;
        }
        $result[] = $token;
        return $result;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException("$key must be a list of strings.");
        }
        $limit = in_array($key, ['skin_types', 'skin_concerns'], true) ? 80 : 1024;
        $items = array_map(function ($item) use ($key, $limit) {
            if (!is_string($item) || trim($item) === '' || mb_strlen($item) > $limit) {
                throw new InvalidArgumentException("$key must contain non-empty strings of at most $limit characters.");
            }
            return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $item) . '"';
        }, array_values(array_unique($value)));
        return '{' . implode(',', $items) . '}';
    }
}

