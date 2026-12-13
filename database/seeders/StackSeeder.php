<?php

namespace Database\Seeders;

use App\Models\Stack;
use Illuminate\Database\Seeder;

class StackSeeder extends Seeder
{
    /**
     * Seed the default technology-stack presets. "Laravel + Vue" matches the
     * stack the specialist agents historically assumed, so it stays available
     * as a ready-to-assign preset now that the stack lives on the project
     * instead of being baked into the agent prompts. "Laravel + Flutter" is the
     * default for projects with a Flutter (Dart) client talking to a Laravel
     * REST API backend.
     */
    public function run(): void
    {
        Stack::query()->updateOrCreate(
            ['name' => 'Laravel + Vue'],
            [
                'backend' => 'Laravel / PHP',
                'frontend' => 'Inertia 3 + Vue',
                'database' => 'MySQL + Eloquent',
                'testing' => 'Pest / PHPUnit',
                'infra' => 'Docker (Sail), Vite, Laravel Cloud',
                'guidelines' => 'Használd a Wayfinder típusos route-függvényeit a hardcode-olt URL-ek helyett. '
                    .'Az adathozzáférés a repository mintán keresztül történik (app/Repositories). '
                    .'Kövesd a projekt meglévő konvencióit, és futtasd a Pint/PHPStan ellenőrzést.',
            ],
        );

        Stack::query()->updateOrCreate(
            ['name' => 'Laravel + Flutter'],
            [
                'backend' => 'Laravel / PHP (REST API)',
                'frontend' => 'Flutter (Dart)',
                'database' => 'MySQL + Eloquent',
                'testing' => 'Pest / PHPUnit (backend), flutter test (kliens)',
                'infra' => 'Docker (Sail), Laravel Cloud, Flutter SDK',
                'guidelines' => 'A kliens Flutter/Dart: kövesd a hivatalos Flutter és Dart konvenciókat '
                    .'(widget-összetétel, a projektben használt állapotkezelés pl. Riverpod/Bloc). A backend '
                    .'Laravel REST API — a kliens a JSON végpontokat a projekt API-szerződése szerint hívja, '
                    .'nincs Inertia/Blade nézet. Backenden: vékony controller, service-réteg, repository minta '
                    .'(app/Repositories), Pint/PHPStan/Pest. Kliensen: `flutter analyze` és `flutter test`.',
            ],
        );
    }
}
