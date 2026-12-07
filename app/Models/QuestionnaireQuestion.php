<?php

namespace App\Models;

use App\Enums\QuestionType;
use Carbon\CarbonImmutable;
use Database\Factories\QuestionnaireQuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single question in a {@see Questionnaire}, with the recipient's saved answer.
 *
 * @property int $id
 * @property int $questionnaire_id
 * @property string $label
 * @property QuestionType $type
 * @property list<string>|null $options
 * @property bool $required
 * @property string|null $answer
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Questionnaire $questionnaire
 */
class QuestionnaireQuestion extends Model
{
    /** @use HasFactory<QuestionnaireQuestionFactory> */
    use HasFactory;

    protected $fillable = [
        'label',
        'type',
        'options',
        'required',
        'answer',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'options' => 'array',
            'required' => 'boolean',
        ];
    }

    /**
     * The questionnaire this question belongs to.
     *
     * @return BelongsTo<Questionnaire, $this>
     */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class);
    }

    /**
     * Display-ready shape for the frontend and MCP responses.
     *
     * @return array<string, mixed>
     */
    public function toDisplayArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'options' => $this->options,
            'required' => $this->required,
            'answer' => $this->answer,
            'position' => $this->position,
        ];
    }
}
