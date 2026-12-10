<?php

use App\Controllers\HomeController;
use Dasintranet\Framework\App;
use Dasintranet\Framework\Response;

App::get('/', [HomeController::class, 'index'])->name('home');
App::get('/api/hello/{name}', static fn (string $name) => Response::json(['hello' => $name]));
