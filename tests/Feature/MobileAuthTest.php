<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_token_authenticates_and_can_be_revoked(): void
    {
        $profile = [
            'name' => 'Demo Reader',
            'email' => 'reader@example.test',
            'password' => 'book-hive-test-password',
            'password_confirmation' => 'book-hive-test-password',
            'phonenumber' => '0770000000',
            'location' => 'Colombo',
            'device_name' => 'test-device',
        ];

        $registered = $this->postJson('/api/register', $profile)->assertCreated();
        $token = $registered->json('token');
        $user = User::where('email', $profile['email'])->firstOrFail();
        $this->assertNotNull($user->tokens()->firstOrFail()->expires_at);

        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('email', $profile['email'])
            ->assertJsonMissingPath('password');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/logout', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_catalog_and_upload_validate_requests_before_touching_the_catalog(): void
    {
        $this->getJson('/api/books?per_page=2000')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/api/books?min_price=30&max_price=20')->assertUnprocessable()->assertJsonValidationErrors('max_price');
        $this->postJson('/api/books/123/image')->assertUnauthorized();
    }
}
