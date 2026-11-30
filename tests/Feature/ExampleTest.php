<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_is_the_public_research_portal(): void
    {
        $this->get('/')->assertOk()->assertSee('Portal')->assertSee('Masuk SIMHIT');
    }

    public function test_the_home_page_redirects_to_login_when_the_portal_is_closed(): void
    {
        Setting::put(['public_portal_enabled' => '0']);

        $this->get('/')->assertRedirect(route('login'));
    }
}
