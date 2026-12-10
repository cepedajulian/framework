<?php

namespace App\Controllers;

use Dasintranet\Framework\View;

class HomeController
{
    public function index(): string
    {
        return View::extend('home', ['title' => 'Mi primera aplicación']);
    }
}
