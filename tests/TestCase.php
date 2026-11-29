<?php

namespace Tests;

use Database\Seeders\PromptSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * The prompts the app sends to its agents live in the database, so the test
     * database is seeded with them — a service that builds a prompt cannot work
     * without its row, exactly as in production.
     *
     * @var bool
     */
    protected $seed = true;

    /** @var class-string */
    protected $seeder = PromptSeeder::class;

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
