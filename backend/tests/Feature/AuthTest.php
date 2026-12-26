<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token_user_permissions_and_menus(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUser($tenant, ['email' => 'a@example.test']);
        $this->makeRole($tenant, '销售经理', ['dashboard.view']);
        $this->grantRole($user, '销售经理');

        $response = $this->postJson('/api/v1/auth/login', [
            'account' => 'a@example.test',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'a@example.test')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.roles.0', '销售经理');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertContains('dashboard.view', $response->json('data.permissions'));

        $menuKeys = collect($response->json('data.menus'))->pluck('key')->all();
        $this->assertContains('dashboard', $menuKeys);
        // 没有 users.view 权限，不应出现系统设置菜单
        $this->assertNotContains('system', $menuKeys);
    }

    public function test_login_with_phone_account(): void
    {
        $tenant = $this->makeTenant('t1');
        $this->makeUser($tenant, ['phone' => '13800000001']);

        $this->postJson('/api/v1/auth/login', [
            'account' => '13800000001',
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('data.user.phone', '13800000001');
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $tenant = $this->makeTenant('t1');
        $this->makeUser($tenant, ['email' => 'a@example.test']);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'a@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(401)->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_login_rejects_disabled_user(): void
    {
        $tenant = $this->makeTenant('t1');
        $this->makeUser($tenant, ['email' => 'a@example.test', 'status' => 'disabled']);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'a@example.test',
            'password' => 'password123',
        ])->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_DISABLED');
    }

    public function test_login_supports_tenant_code_when_same_account_exists_in_multiple_tenants(): void
    {
        $tenantA = $this->makeTenant('tenant-a');
        $tenantB = $this->makeTenant('tenant-b');
        $this->makeUser($tenantA, ['email' => 'same@example.test', 'password' => 'passwordA1']);
        $userB = $this->makeUser($tenantB, ['email' => 'same@example.test', 'password' => 'passwordB1']);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'same@example.test',
            'password' => 'passwordB1',
            'tenant_code' => 'tenant-b',
        ])->assertOk()->assertJsonPath('data.user.id', $userB->id);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_me_returns_current_user_menus_and_permissions(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, ['dashboard.view', 'users.view']);

        $this->actingAsUser($user);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertContains('users.view', $response->json('data.permissions'));

        $menuKeys = collect($response->json('data.menus'))->pluck('key')->all();
        $this->assertContains('system', $menuKeys);
        $childPaths = collect($response->json('data.menus'))
            ->flatMap(fn ($menu) => collect($menu['children'] ?? [])->pluck('path'))
            ->all();
        $this->assertContains('/system/users', $childPaths);
    }

    public function test_logout_revokes_current_token(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUser($tenant, ['email' => 'a@example.test']);

        $token = $this->postJson('/api/v1/auth/login', [
            'account' => 'a@example.test',
            'password' => 'password123',
        ])->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // 同一测试进程内重置认证守卫，模拟下一次独立请求
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_is_rate_limited(): void
    {
        $tenant = $this->makeTenant('t1');
        $this->makeUser($tenant, ['email' => 'a@example.test']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'account' => 'a@example.test',
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'account' => 'a@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }
}
