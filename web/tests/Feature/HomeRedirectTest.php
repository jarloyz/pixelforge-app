<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_to_the_generate_page()
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('generations.create'));
    }

    public function test_a_guest_following_the_redirect_lands_on_login()
    {
        $response = $this->followingRedirects()->get(route('home'));

        $response->assertOk();
        $this->assertSame(route('login', absolute: false), parse_url(url()->current(), PHP_URL_PATH));
    }

    public function test_an_authenticated_user_following_the_redirect_lands_on_generate()
    {
        $this->actingAs(User::factory()->create());

        $response = $this->followingRedirects()->get(route('home'));

        $response->assertOk();
        $this->assertSame(route('generations.create', absolute: false), parse_url(url()->current(), PHP_URL_PATH));
    }

    public function test_the_starter_kit_dashboard_no_longer_exists()
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertNotFound();
    }
}
