<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    private function registerUser(array $overrides = []): array
    {
        $payload = array_merge([
            'username' => 'sami',
            'first_name' => 'Sami',
            'last_name' => 'Regragui',
            'email' => 'sami@example.com',
            'password' => 'password123',
            'birthdate' => '2000-01-01',
        ], $overrides);

        $response = $this->postJson('/api/auth/register', $payload);
        $response->assertCreated()->assertJsonStructure([
            'data' => ['user' => ['id', 'email'], 'token', 'token_type', 'expires_in'],
        ]);

        return [$response->json('data.user'), $response->json('data.token')];
    }

    private function auth(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function createAccount(string $token, array $payload = ['type' => 'CURRENT']): array
    {
        $response = $this->withHeaders($this->auth($token))->postJson('/api/accounts', $payload);
        $response->assertCreated()->assertJsonPath('data.status', 'ACTIVE');

        return $response->json('data');
    }

    public function test_register_login_profile_and_logout(): void
    {
        [, $token] = $this->registerUser();

        $this->getJson('/api/profile')->assertUnauthorized()
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        $this->withHeaders($this->auth($token))->getJson('/api/profile')
            ->assertOk()->assertJsonPath('data.email', 'sami@example.com');

        $this->postJson('/api/auth/login', [
            'email' => 'sami@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        $login = $this->postJson('/api/auth/login', [
            'email' => 'sami@example.com',
            'password' => 'password123',
        ])->assertOk();

        $this->withHeaders($this->auth($login->json('data.token')))
            ->postJson('/api/auth/logout')->assertOk();

        $this->withHeaders($this->auth($login->json('data.token')))
            ->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_sanctum_token(): void
    {
        [, $token] = $this->registerUser();
        $second = $this->postJson('/api/auth/login', [
            'email' => 'sami@example.com', 'password' => 'password123',
        ])->assertOk()->json('data.token');

        $this->withHeaders($this->auth($token))->postJson('/api/auth/logout')->assertOk();
        $this->withHeaders($this->auth($token))->getJson('/api/profile')->assertUnauthorized();
        // The other session's token is untouched.
        $this->withHeaders($this->auth($second))->getJson('/api/profile')->assertOk();
    }

    public function test_beneficiaries_balance_history_and_insufficient_funds(): void
    {
        [, $token] = $this->registerUser();
        [, $otherToken] = $this->registerUser([
            'username' => 'other2', 'email' => 'other2@example.com',
        ]);
        $source = $this->createAccount($token);
        $destination = $this->createAccount($token, ['type' => 'SAVINGS']);

        $beneficiary = $this->withHeaders($this->auth($token))->postJson('/api/beneficiaries', [
            'name' => 'Savings', 'rib' => $destination['rib'],
        ])->assertCreated()->json('data');

        // Duplicate RIB for the same user, and another user's beneficiary.
        $this->withHeaders($this->auth($token))->postJson('/api/beneficiaries', [
            'name' => 'Again', 'rib' => $destination['rib'],
        ])->assertUnprocessable();
        $this->withHeaders($this->auth($otherToken))
            ->getJson("/api/beneficiaries/{$beneficiary['id']}")->assertNotFound();

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/deposits", ['amount' => 400])
            ->assertCreated();

        // Transfer through the saved beneficiary.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/transfers", [
                'beneficiary_id' => $beneficiary['id'], 'amount' => 150,
            ])->assertCreated()->assertJsonPath('data.receiver_account_id', $destination['id']);

        // Insufficient balance: rejected and nothing moves.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/transfers", [
                'receiver_account_id' => $destination['id'], 'amount' => 6000,
            ])->assertUnprocessable();

        $this->withHeaders($this->auth($token))
            ->getJson("/api/accounts/{$source['id']}/balance")
            ->assertOk()->assertJsonPath('data.balance', '250.00');

        $history = $this->withHeaders($this->auth($token))
            ->getJson("/api/accounts/{$source['id']}/history")
            ->assertOk()->json('data');
        $this->assertCount(2, $history);
        $this->assertSame('TRANSFER', $history[0]['type']);
        $this->assertSame('DEPOSIT', $history[1]['type']);

        $this->withHeaders($this->auth($token))
            ->putJson("/api/beneficiaries/{$beneficiary['id']}", [
                'name' => 'My savings', 'rib' => $destination['rib'],
            ])->assertOk()->assertJsonPath('data.name', 'My savings');
        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/beneficiaries/{$beneficiary['id']}")->assertOk();
    }

    public function test_deposit_withdrawal_and_transfer_flow(): void
    {
        [, $token] = $this->registerUser();
        $source = $this->createAccount($token);
        $destination = $this->createAccount($token, ['type' => 'SAVINGS']);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/deposits", ['amount' => 1000])
            ->assertCreated()->assertJsonPath('data.account.balance', '1000.00');

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/withdrawals", ['amount' => 200])
            ->assertCreated()->assertJsonPath('data.account.balance', '800.00');

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/transfers", [
                'receiver_account_id' => $destination['id'],
                'amount' => 300,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.sender_account.balance', '500.00')
            ->assertJsonPath('data.receiver_account.balance', '300.00');

        // Same-account transfers and non-positive amounts are rejected.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/transfers", [
                'receiver_account_id' => $source['id'],
                'amount' => 10,
            ])->assertUnprocessable()->assertJsonPath('error_code', 'SAME_ACCOUNT_TRANSFER');

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$source['id']}/deposits", ['amount' => -5])
            ->assertUnprocessable();

        $this->withHeaders($this->auth($token))
            ->getJson("/api/accounts/{$source['id']}/transfers")
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_only_members_can_view_account_and_only_owners_manage_co_owners(): void
    {
        [, $ownerToken] = $this->registerUser();
        [$other, $otherToken] = $this->registerUser([
            'username' => 'other',
            'email' => 'other@example.com',
        ]);
        $account = $this->createAccount($ownerToken);

        $this->withHeaders($this->auth($otherToken))
            ->getJson("/api/accounts/{$account['id']}")->assertNotFound();

        $this->withHeaders($this->auth($otherToken))
            ->postJson("/api/accounts/{$account['id']}/co-owners", ['user_id' => $other['id']])
            ->assertForbidden()->assertJsonPath('error_code', 'UNAUTHORIZED_ACCESS');

        $this->withHeaders($this->auth($ownerToken))
            ->postJson("/api/accounts/{$account['id']}/co-owners", ['user_id' => $other['id']])
            ->assertCreated()->assertJsonPath('data.role', 'OWNER');

        $this->withHeaders($this->auth($ownerToken))
            ->deleteJson("/api/accounts/{$account['id']}/co-owners/{$other['id']}")
            ->assertOk();
    }

    public function test_minor_account_guardian_rules_and_conversion(): void
    {
        [, $ownerToken] = $this->registerUser();
        [$guardian, $guardianToken] = $this->registerUser([
            'username' => 'guardian',
            'email' => 'guardian@example.com',
        ]);
        [$minor, $minorToken] = $this->registerUser([
            'username' => 'minor',
            'email' => 'minor@example.com',
            'birthdate' => now()->subYears(16)->toDateString(),
        ]);

        // A minor cannot create an account.
        $this->withHeaders($this->auth($minorToken))
            ->postJson('/api/accounts', ['type' => 'CURRENT'])
            ->assertUnprocessable()->assertJsonPath('error_code', 'MINOR_CANNOT_CREATE');

        $account = $this->createAccount($ownerToken, [
            'type' => 'MINOR',
            'guardian_id' => $guardian['id'],
            'minor_user_id' => $minor['id'],
        ]);

        $this->withHeaders($this->auth($ownerToken))
            ->postJson("/api/accounts/{$account['id']}/deposits", ['amount' => 100])
            ->assertCreated();

        // Only the guardian may withdraw from a minor account.
        $this->withHeaders($this->auth($ownerToken))
            ->postJson("/api/accounts/{$account['id']}/withdrawals", ['amount' => 10])
            ->assertForbidden()->assertJsonPath('error_code', 'GUARDIAN_REQUIRED');

        $this->withHeaders($this->auth($guardianToken))
            ->postJson("/api/accounts/{$account['id']}/withdrawals", ['amount' => 10])
            ->assertCreated();

        // Simulate the minor turning 18, then guardian consent + conversion.
        User::findOrFail($minor['id'])->update([
            'birthdate' => now()->subYears(19)->toDateString(),
        ]);

        $this->withHeaders($this->auth($guardianToken))
            ->postJson("/api/accounts/{$account['id']}/request-closure")->assertOk();

        $this->withHeaders($this->auth($ownerToken))
            ->postJson("/api/accounts/{$account['id']}/convert-minor")
            ->assertOk()->assertJsonPath('data.type.name', 'CURRENT');
    }

    public function test_admin_block_unblock_and_close(): void
    {
        [, $token] = $this->registerUser();
        $account = $this->createAccount($token);

        $admin = User::factory()->create(['is_admin' => true]);
        $adminToken = $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertOk()->json('data.token');

        // Non-admins cannot use the admin endpoints.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/admin/accounts/{$account['id']}/block", ['reason' => 'test'])
            ->assertForbidden();

        $this->withHeaders($this->auth($adminToken))
            ->postJson("/api/admin/accounts/{$account['id']}/block", ['reason' => 'Suspicious activity'])
            ->assertOk()->assertJsonPath('data.account.status', 'BLOCKED');

        // Blocked accounts are not active, so deposits 404 via the active scope.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$account['id']}/deposits", ['amount' => 10])
            ->assertNotFound();

        $this->withHeaders($this->auth($adminToken))
            ->postJson("/api/admin/accounts/{$account['id']}/unblock")
            ->assertOk()->assertJsonPath('data.status', 'ACTIVE');

        // Closure needs owner consent and a zero balance (this account is empty).
        $this->withHeaders($this->auth($adminToken))
            ->postJson("/api/admin/accounts/{$account['id']}/close")
            ->assertUnprocessable()->assertJsonPath('error_code', 'PENDING_CLOSURE_CONSENT');

        $this->withHeaders($this->auth($token))
            ->postJson("/api/accounts/{$account['id']}/request-closure")->assertOk();

        $this->withHeaders($this->auth($adminToken))
            ->postJson("/api/admin/accounts/{$account['id']}/close")
            ->assertOk()->assertJsonPath('data.status', 'CLOSED');

        $this->assertSame('CLOSED', Account::findOrFail($account['id'])->status);
    }
}
