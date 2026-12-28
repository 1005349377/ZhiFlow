<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function amapPayload(): array
    {
        return [
            'status' => '1',
            'info' => 'OK',
            'infocode' => '10000',
            'districts' => [
                [
                    'level' => 'country',
                    'name' => '中华人民共和国',
                    'adcode' => '100000',
                    'districts' => [
                        [
                            'level' => 'province',
                            'name' => '广东省',
                            'adcode' => '440000',
                            'center' => '113.280637,23.125178',
                            'districts' => [
                                [
                                    'level' => 'city',
                                    'name' => '深圳市',
                                    'adcode' => '440300',
                                    'center' => '114.085947,22.547',
                                    'districts' => [
                                        [
                                            'level' => 'district',
                                            'name' => '南山区',
                                            'adcode' => '440305',
                                            'center' => '113.930476,22.533013',
                                            'districts' => [],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'level' => 'province',
                            'name' => '北京市',
                            'adcode' => '110000',
                            'center' => '116.407526,39.90403',
                            'districts' => [
                                [
                                    'level' => 'city',
                                    'name' => '北京市',
                                    'adcode' => '110100',
                                    'center' => '116.407526,39.90403',
                                    'districts' => [
                                        [
                                            'level' => 'district',
                                            'name' => '朝阳区',
                                            'adcode' => '110105',
                                            'center' => '116.443108,39.92147',
                                            'districts' => [],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_sync_command_pulls_amap_districts_and_stores_hierarchy(): void
    {
        config([
            'services.amap.key' => 'test-amap-key',
            'services.amap.district_url' => 'https://restapi.amap.com/v3/config/district',
        ]);

        Http::fake([
            'restapi.amap.com/*' => Http::response($this->amapPayload()),
        ]);

        $this->artisan('regions:sync')->assertSuccessful();

        $this->assertDatabaseHas('regions', [
            'code' => '440000',
            'name' => '广东省',
            'parent_code' => null,
            'level' => 'province',
        ]);
        $this->assertDatabaseHas('regions', [
            'code' => '440300',
            'name' => '深圳市',
            'parent_code' => '440000',
            'level' => 'city',
        ]);
        $this->assertDatabaseHas('regions', [
            'code' => '440305',
            'name' => '南山区',
            'parent_code' => '440300',
            'level' => 'district',
            'center_lng' => '113.930476',
            'center_lat' => '22.533013',
        ]);
        $this->assertDatabaseCount('regions', 6);
    }

    public function test_sync_command_fails_without_amap_key(): void
    {
        config(['services.amap.key' => '']);

        $this->artisan('regions:sync')->assertFailed();
        $this->assertDatabaseCount('regions', 0);
    }

    public function test_regions_endpoint_returns_provinces_and_children(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, [], ['data_scope' => DataScope::Company]);

        Region::query()->insert([
            [
                'code' => '440000',
                'name' => '广东省',
                'parent_code' => null,
                'level' => 'province',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => '440300',
                'name' => '深圳市',
                'parent_code' => '440000',
                'level' => 'city',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => '440305',
                'name' => '南山区',
                'parent_code' => '440300',
                'level' => 'district',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->getJson('/api/v1/regions')->assertStatus(401);

        $this->actingAsUser($user);

        $this->getJson('/api/v1/regions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '440000')
            ->assertJsonPath('data.0.level', 'province');

        $this->getJson('/api/v1/regions?parent_code=440000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '440300')
            ->assertJsonPath('data.0.level', 'city');

        $this->getJson('/api/v1/regions?parent_code=440300')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '440305')
            ->assertJsonPath('data.0.level', 'district');
    }

    public function test_customer_saves_region_codes_and_resolved_names(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, [
            'customers.view', 'customers.create', 'customers.update',
        ], ['data_scope' => DataScope::Company]);

        Region::query()->insert([
            ['code' => '440000', 'name' => '广东省', 'parent_code' => null, 'level' => 'province', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '440300', 'name' => '深圳市', 'parent_code' => '440000', 'level' => 'city', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '440305', 'name' => '南山区', 'parent_code' => '440300', 'level' => 'district', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsUser($user);

        $response = $this->postJson('/api/v1/customers', [
            'name' => '区域测试客户',
            'customer_type' => 'company',
            'province' => '前端传入错误名称',
            'city' => '前端传入错误名称',
            'district' => '前端传入错误名称',
            'province_code' => '440000',
            'city_code' => '440300',
            'district_code' => '440305',
        ])->assertStatus(201);

        $customerId = $response->json('data.id');
        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'province' => '广东省',
            'city' => '深圳市',
            'district' => '南山区',
            'province_code' => '440000',
            'city_code' => '440300',
            'district_code' => '440305',
        ]);

        $response->assertJsonPath('data.province_code', '440000')
            ->assertJsonPath('data.city_code', '440300')
            ->assertJsonPath('data.district_code', '440305');

        $this->putJson("/api/v1/customers/{$customerId}", [
            'name' => '区域测试客户',
            'customer_type' => 'company',
            'owner_user_id' => $user->id,
            'province_code' => '440000',
            'city_code' => '440300',
            'district_code' => null,
        ])->assertOk()
            ->assertJsonPath('data.province', '广东省')
            ->assertJsonPath('data.city', '深圳市')
            ->assertJsonPath('data.district', null)
            ->assertJsonPath('data.district_code', null);
    }

    public function test_customer_rejects_region_code_outside_parent_hierarchy(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, [
            'customers.view', 'customers.create',
        ], ['data_scope' => DataScope::Company]);

        Region::query()->insert([
            ['code' => '440000', 'name' => '广东省', 'parent_code' => null, 'level' => 'province', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '110000', 'name' => '北京市', 'parent_code' => null, 'level' => 'province', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '440300', 'name' => '深圳市', 'parent_code' => '440000', 'level' => 'city', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsUser($user);

        $this->postJson('/api/v1/customers', [
            'name' => '非法区域客户',
            'customer_type' => 'company',
            'province_code' => '110000',
            'city_code' => '440300',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.city_code.0', '所选城市不属于该省份');
    }

    public function test_customer_saves_special_region_without_city_level(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, [
            'customers.view', 'customers.create',
        ], ['data_scope' => DataScope::Company]);

        Region::query()->insert([
            ['code' => '820000', 'name' => '澳门特别行政区', 'parent_code' => null, 'level' => 'province', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '820002', 'name' => '花王堂区', 'parent_code' => '820000', 'level' => 'district', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsUser($user);

        $this->postJson('/api/v1/customers', [
            'name' => '澳门客户',
            'customer_type' => 'company',
            'province_code' => '820000',
            'city_code' => null,
            'district_code' => '820002',
        ])->assertStatus(201)
            ->assertJsonPath('data.province', '澳门特别行政区')
            ->assertJsonPath('data.city', null)
            ->assertJsonPath('data.district', '花王堂区')
            ->assertJsonPath('data.province_code', '820000')
            ->assertJsonPath('data.city_code', null)
            ->assertJsonPath('data.district_code', '820002');
    }

    public function test_customer_saves_city_without_district_level(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUserWithPermissions($tenant, [
            'customers.view', 'customers.create',
        ], ['data_scope' => DataScope::Company]);

        Region::query()->insert([
            ['code' => '440000', 'name' => '广东省', 'parent_code' => null, 'level' => 'province', 'created_at' => now(), 'updated_at' => now()],
            ['code' => '441900', 'name' => '东莞市', 'parent_code' => '440000', 'level' => 'city', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsUser($user);

        $this->postJson('/api/v1/customers', [
            'name' => '东莞客户',
            'customer_type' => 'company',
            'province_code' => '440000',
            'city_code' => '441900',
            'district_code' => null,
        ])->assertStatus(201)
            ->assertJsonPath('data.province', '广东省')
            ->assertJsonPath('data.city', '东莞市')
            ->assertJsonPath('data.district', null)
            ->assertJsonPath('data.province_code', '440000')
            ->assertJsonPath('data.city_code', '441900')
            ->assertJsonPath('data.district_code', null);
    }
}
