<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    public function test_meta_can_verify_the_whatsapp_callback_url(): void
    {
        config(['services.whatsapp.verify_token' => 'test-verify-token']);

        $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=challenge-123');

        $response->assertOk();
        $response->assertSeeText('challenge-123');
    }

    public function test_meta_cannot_verify_with_an_incorrect_token(): void
    {
        config(['services.whatsapp.verify_token' => 'test-verify-token']);

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge-123')
            ->assertForbidden();
    }

    public function test_signed_whatsapp_notification_is_accepted(): void
    {
        $secret = 'test-app-secret';
        config(['services.whatsapp.app_secret' => $secret]);
        $payload = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['messages' => [['id' => 'wamid.test']]],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $payload, $secret);

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $payload)->assertOk()->assertJson(['received' => true]);
    }

    public function test_unsigned_whatsapp_notification_is_rejected(): void
    {
        config(['services.whatsapp.app_secret' => 'test-app-secret']);

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{"object":"whatsapp_business_account","entry":[]}')->assertUnauthorized();
    }
}
