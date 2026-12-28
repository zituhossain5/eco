<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;

class OverviewController extends Controller
{
    public function __invoke()
    {
        return view('platform.overview');
    }
}
