<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\User;
use App\Services\DataScopeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use RefreshDatabase;

    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $hq = $this->makeDepartment($tenant, 'HQ');
        $sales = $this->makeDepartment($tenant, 'SALES', $hq);
        $salesEast = $this->makeDepartment($tenant, 'SALES_EAST', $sales);
        $cases = $this->makeDepartment($tenant, 'CASES', $hq);

        $manager = $this->makeUser($tenant, ['department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates]);
        $sales1 = $this->makeUser($tenant, ['department_id' => $sales->id, 'data_scope' => DataScope::Department]);
        $sales2 = $this->makeUser($tenant, ['department_id' => $salesEast->id, 'data_scope' => DataScope::SelfOnly]);
        $caseUser = $this->makeUser($tenant, ['department_id' => $cases->id, 'data_scope' => DataScope::Company]);
        $hqUser = $this->makeUser($tenant, ['department_id' => $hq->id, 'data_scope' => DataScope::SelfOnly]);

        return compact('tenant', 'hq', 'sales', 'salesEast', 'cases', 'manager', 'sales1', 'sales2', 'caseUser', 'hqUser');
    }

    public function test_self_scope_only_sees_self(): void
    {
        $f = $this->makeFixture();
        $service = app(DataScopeService::class);

        $this->assertSame([$f['sales2']->id], $service->visibleUserIds($f['sales2']));
        $this->assertSame([], $service->visibleDepartmentIds($f['sales2']));
    }

    public function test_department_scope_sees_same_department_only(): void
    {
        $f = $this->makeFixture();
        $service = app(DataScopeService::class);

        $visibleIds = $service->visibleUserIds($f['sales1']);
        sort($visibleIds);

        $expected = [$f['manager']->id, $f['sales1']->id];
        sort($expected);

        $this->assertSame($expected, $visibleIds);
        $this->assertSame([$f['sales']->id], $service->visibleDepartmentIds($f['sales1']));
    }

    public function test_self_and_subordinates_scope_sees_department_subtree(): void
    {
        $f = $this->makeFixture();
        $service = app(DataScopeService::class);

        $visibleIds = $service->visibleUserIds($f['manager']);
        sort($visibleIds);

        $expected = [$f['manager']->id, $f['sales1']->id, $f['sales2']->id];
        sort($expected);

        $this->assertSame($expected, $visibleIds);

        $deptIds = $service->visibleDepartmentIds($f['manager']);
        sort($deptIds);
        $expectedDepts = [$f['sales']->id, $f['salesEast']->id];
        sort($expectedDepts);
        $this->assertSame($expectedDepts, $deptIds);
    }

    public function test_company_scope_sees_all_without_filter(): void
    {
        $f = $this->makeFixture();
        $service = app(DataScopeService::class);

        $this->assertNull($service->visibleUserIds($f['caseUser']));
        $this->assertNull($service->visibleDepartmentIds($f['caseUser']));
    }

    public function test_visible_to_scope_applies_to_query_builder(): void
    {
        $f = $this->makeFixture();

        // 以 ScopedUser（复用 users 表）验证 ScopesByDataScope 查询作用域
        $managerVisible = ScopedUser::query()
            ->visibleTo($f['manager'], 'id', 'department_id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $expected = [$f['manager']->id, $f['sales1']->id, $f['sales2']->id];
        sort($expected);
        $this->assertSame($expected, $managerVisible);

        $companyVisible = ScopedUser::query()
            ->visibleTo($f['caseUser'], 'id', 'department_id')
            ->count();
        $this->assertSame(5, $companyVisible);
    }
}

/**
 * 仅用于测试数据范围查询作用域的模型（复用 users 表）
 */
class ScopedUser extends User
{
    use \App\Models\Concerns\ScopesByDataScope;

    protected $table = 'users';
}
