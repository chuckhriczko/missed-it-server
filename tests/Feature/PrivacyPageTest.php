<?php

namespace Tests\Feature;

use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    public function test_privacy_page_is_public(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Nearly Home privacy policy')->assertSee('Send error reports and play stats')->assertSee('Play stats')->assertSee('Firebase Crashlytics')->assertSee('Send feedback')
            ->assertSee('use the contact email on the game');
    }

    public function test_privacy_page_shows_configured_contact(): void
    {
        config(['privacy.contact' => 'privacy@example.test']);
        $this->get('/privacy')->assertOk()->assertSee('mailto:privacy@example.test', false);
    }
}
