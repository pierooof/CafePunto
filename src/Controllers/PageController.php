<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/** Páginas estáticas públicas. */
final class PageController
{
    public function privacy(Request $request, array $params): Response
    {
        return View::page('privacy', ['title' => 'Política de privacidad']);
    }
}
