<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class PanelController extends Controller
{
    /**
     * Inicio del ERP. Los indicadores se incorporarán cuando existan módulos con datos reales.
     */
    public function __invoke(): Response
    {
        return Inertia::render('admin/Panel');
    }
}
