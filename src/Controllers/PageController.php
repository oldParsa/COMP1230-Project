<?php

namespace App\Controllers;

use App\View;

class PageController
{
    public function team(): void
    {
        View::render('team', ['title' => 'Team']);
    }
}
