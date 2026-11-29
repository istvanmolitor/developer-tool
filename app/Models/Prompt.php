<?php

namespace App\Models;

use Database\Factories\PromptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An editable prompt the application hands to an agent — the texts that used to
 * be hard-coded in the services that build them (see the `PromptSeeder` for the
 * ones shipped with the app).
 *
 * A prompt is looked up by its slug, never by id, so a call site reads as
 * `bySlugOrFail('task-assignment')` and the text behind it stays editable.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property string $prompt
 */
class Prompt extends Model
{
    /** @use HasFactory<PromptFactory> */
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'description',
        'prompt',
    ];

    /**
     * The slug is the identifier everything refers to, the URL included.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The prompt text with its `{{ placeholder }}` slots filled in.
     *
     * Two rules make the optional parts of a prompt work without the caller
     * stitching strings together:
     *
     * - A placeholder with no value given is left in place, so a typo in a
     *   placeholder name shows up in the prompt instead of silently vanishing.
     * - A line whose placeholders all resolve to an empty string is dropped
     *   whole, so an optional header (`Másolat: {{ cc }}`) or an optional block
     *   (`{{ attachments }}`) leaves no blank line behind. A multi-line value
     *   keeps its own line breaks, so a block can lead with an empty line to
     *   separate itself from what comes before it.
     *
     * @param  array<string, string|int|null>  $replacements
     */
    public function render(array $replacements = []): string
    {
        $lines = [];

        foreach (explode("\n", (string) $this->prompt) as $line) {
            $filled = 0;
            $blank = 0;

            $rendered = preg_replace_callback(
                '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/',
                function (array $matches) use ($replacements, &$filled, &$blank): string {
                    if (! array_key_exists($matches[1], $replacements)) {
                        return $matches[0];
                    }

                    $value = (string) $replacements[$matches[1]];

                    $filled++;
                    $blank += $value === '' ? 1 : 0;

                    return $value;
                },
                $line,
            ) ?? $line;

            if ($filled > 0 && $filled === $blank) {
                continue;
            }

            $lines[] = $rendered;
        }

        return implode("\n", $lines);
    }
}
