<?php

use Illuminate\Support\Facades\Route;

// Module routes are registered by each module provider (config/modules.php).
Route::redirect('/', '/dashboard');
