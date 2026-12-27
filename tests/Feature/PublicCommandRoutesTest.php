<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicCommandRoutesTest extends TestCase
{
    public function test_public_code_generator_url_is_gone(): void
    {
        // Checked first, so a failing run never opens the URL and runs the generator.
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri());
        $this->assertFalse($uris->contains('controller'), '/controller must not be a route.');

        $this->get('/controller')->assertNotFound();
    }
}
