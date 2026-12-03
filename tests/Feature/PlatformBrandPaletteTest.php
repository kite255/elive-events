<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformBrandPaletteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_and_admin_login_render_the_configured_palette(): void
    {
        config([
            'brand.colors.primary' => '#112233',
            'brand.colors.secondary' => '#224466',
            'brand.colors.accent' => '#F0A123',
        ]);

        foreach ([route('home'), route('filament.admin.auth.login')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('--elive-brand-primary: #112233', false)
                ->assertSee('--elive-brand-secondary: #224466', false)
                ->assertSee('--elive-brand-accent: #F0A123', false);
        }
    }
}
