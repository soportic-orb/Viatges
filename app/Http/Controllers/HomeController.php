<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;

/**
 * Inici de la família activa. El tauler de propostes arriba a F5.
 */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('home', ['title' => 'Inici', 'family' => FamilyContext::require()]);
    }
}
