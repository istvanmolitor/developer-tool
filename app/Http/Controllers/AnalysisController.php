<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class AnalysisController extends Controller
{
    /**
     * The analysis hub: a tiled landing page that gathers the read-only
     * insight surfaces (prompt runs, MCP calls, contexts) in one place,
     * kept out of the plain settings form.
     */
    public function __invoke(): Response
    {
        return Inertia::render('Analysis/Index');
    }
}
