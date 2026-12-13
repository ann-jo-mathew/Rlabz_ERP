<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CorsAndAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    public function test_cors_allows_configured_origins_and_blocks_disallowed_or_empty_origins(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.test', 'https://admin.example.test']]);

        $allowed = $this->withHeaders([
            'Origin' => 'https://app.example.test',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/health');
        $allowed->assertHeader('Access-Control-Allow-Origin', 'https://app.example.test');

        $secondAllowed = $this->withHeaders([
            'Origin' => 'https://admin.example.test',
        ])->getJson('/api/health');
        $secondAllowed->assertHeader('Access-Control-Allow-Origin', 'https://admin.example.test');

        $disallowed = $this->withHeaders([
            'Origin' => 'https://evil.example.test',
        ])->getJson('/api/health');
        $this->assertNull($disallowed->headers->get('Access-Control-Allow-Origin'));

        config(['cors.allowed_origins' => []]);
        $emptyConfig = $this->withHeaders([
            'Origin' => 'https://app.example.test',
        ])->getJson('/api/health');
        $this->assertNull($emptyConfig->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_bearer_jwt_authenticates_and_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/auth/profile')->assertStatus(401);

        $email = 'cors_auth_' . uniqid('', true) . '@rajagiri.edu';
        $userId = DB::table('users')->insertGetId([
            'name' => 'Cors Auth User',
            'email' => $email,
            'password' => Hash::make('Secret123!'),
            'role' => 'student',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $token = $this->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'Secret123!',
            ])->assertStatus(200)->json('access_token');

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->getJson('/api/auth/profile')
                ->assertStatus(200);
        } finally {
            DB::table('audit_logs')->where('user_id', $userId)->delete();
            DB::table('notifications')->where('user_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->delete();
        }
    }
}
