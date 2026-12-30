<?php

use Illuminate\Support\Facades\Route;

// The staff app handles its own pages. Unknown files and API paths still return 404.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|storage/|build/).*$');
