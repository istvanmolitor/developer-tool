<?php

use App\Models\Prompt;
use App\Repositories\Contracts\PromptRepository;
use Database\Seeders\PromptSeeder;

test('rendering fills the placeholders of the prompt', function () {
    $prompt = new Prompt(['prompt' => 'Feladat #{{ task_id }} a(z) „{{ project_name }}” projektben.']);

    expect($prompt->render(['task_id' => 7, 'project_name' => 'webshop']))
        ->toBe('Feladat #7 a(z) „webshop” projektben.');
});

test('a line whose placeholders are all empty is left out', function () {
    $prompt = new Prompt(['prompt' => "Feladó: {{ from }}\nMásolat: {{ cc }}\nTárgy: {{ subject }}"]);

    expect($prompt->render(['from' => 'anna@example.test', 'cc' => '', 'subject' => 'Hiba']))
        ->toBe("Feladó: anna@example.test\nTárgy: Hiba");
});

test('a multi-line value keeps its own line breaks', function () {
    $prompt = new Prompt(['prompt' => "Fejléc\n{{ block }}\nLábléc"]);

    expect($prompt->render(['block' => "egy\nkettő"]))
        ->toBe("Fejléc\negy\nkettő\nLábléc");
});

test('a placeholder with no value given stays in the text', function () {
    $prompt = new Prompt(['prompt' => 'Szia {{ name }}!']);

    expect($prompt->render())->toBe('Szia {{ name }}!');
});

test('the seeder loads the prompts the services look up by slug', function () {
    $prompts = app(PromptRepository::class);

    expect($prompts->bySlug('task-assignment'))->not->toBeNull()
        ->and($prompts->bySlug('task-assignment-mail-closing'))->not->toBeNull()
        ->and($prompts->bySlug('incoming-email'))->not->toBeNull()
        ->and($prompts->bySlug('incoming-email-attachments'))->not->toBeNull()
        ->and($prompts->bySlug('agent-kickoff'))->not->toBeNull()
        ->and($prompts->bySlug('agent-kickoff')->name)->not->toBe('');
});

test('re-seeding keeps an edited prompt text but refreshes its name', function () {
    $prompts = app(PromptRepository::class);

    $prompts->upsertBySlug('agent-kickoff', ['name' => 'Régi név', 'prompt' => 'Saját szöveg.']);

    app(PromptSeeder::class)->run($prompts);

    $prompt = $prompts->bySlugOrFail('agent-kickoff');

    expect($prompt->prompt)->toBe('Saját szöveg.')
        ->and($prompt->name)->not->toBe('Régi név');
});
