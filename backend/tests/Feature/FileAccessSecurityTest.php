<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\IpCaseAttachment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 合同与案件附件访问安全：认证、租户、数据范围、归属、文件校验
 */
class FileAccessSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view',
        'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
        'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status', 'ip-cases.attachments',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        Storage::fake('local');

        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');

        $salesA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $viewer = $this->makeUserWithPermissions($tenant, ['contracts.view', 'ip-cases.view'], [
            'name' => '只读审计', 'department_id' => $sales->id, 'data_scope' => DataScope::Company,
        ]);

        $customerA = $this->makeCustomer($tenant, '客户A', $salesA->id, $sales->id);
        $customerB = $this->makeCustomer($tenant, '客户B', $salesA->id, $sales->id);

        $contractA = $this->makeContract($tenant, $customerA, $salesA->id, $sales->id, 'HT-A-1');
        $contractB = $this->makeContract($tenant, $customerB, $salesA->id, $sales->id, 'HT-B-1');
        $caseA = $this->makeCase($tenant, $customerA, $salesA->id, $sales->id, 'AJ-A-1');
        $caseB = $this->makeCase($tenant, $customerB, $salesA->id, $sales->id, 'AJ-B-1');

        // 其他租户数据
        $otherTenant = $this->makeTenant('t2');
        $otherOwner = $this->makeUser($otherTenant, ['name' => '其他租户员工']);
        $otherCustomer = $this->makeCustomer($otherTenant, '其他租户客户', $otherOwner->id, null);
        $otherContract = $this->makeContract($otherTenant, $otherCustomer, $otherOwner->id, null, 'HT-OTHER-1');
        $otherCase = $this->makeCase($otherTenant, $otherCustomer, $otherOwner->id, null, 'AJ-OTHER-1');

        $otherContractPath = "contracts/{$otherTenant->id}/{$otherContract->id}/other.pdf";
        Storage::disk('local')->put($otherContractPath, 'other-contract');
        $otherContractAttachment = ContractAttachment::query()->forceCreate([
            'tenant_id' => $otherTenant->id,
            'contract_id' => $otherContract->id,
            'file_name' => 'other.pdf',
            'file_path' => $otherContractPath,
            'file_size' => 14,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $otherOwner->id,
        ]);

        $otherCasePath = "cases/{$otherTenant->id}/{$otherCase->id}/other.pdf";
        Storage::disk('local')->put($otherCasePath, 'other-case');
        $otherCaseAttachment = IpCaseAttachment::query()->forceCreate([
            'tenant_id' => $otherTenant->id,
            'ip_case_id' => $otherCase->id,
            'file_name' => 'other.pdf',
            'file_path' => $otherCasePath,
            'file_size' => 10,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $otherOwner->id,
        ]);

        return compact(
            'tenant', 'sales', 'salesA', 'salesB', 'viewer',
            'contractA', 'contractB', 'caseA', 'caseB',
            'otherTenant', 'otherOwner', 'otherContract', 'otherContractAttachment',
            'otherCase', 'otherCaseAttachment'
        );
    }

    private function makeCustomer(Tenant $tenant, string $name, int $ownerId, ?int $departmentId): Customer
    {
        return Customer::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'customer_no' => 'KH-'.uniqid(),
            'name' => $name,
            'customer_type' => 'company',
            'status' => 'active',
            'level' => 'normal',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);
    }

    private function makeContract(Tenant $tenant, Customer $customer, int $ownerId, ?int $departmentId, string $no): Contract
    {
        return Contract::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'contract_no' => $no,
            'customer_id' => $customer->id,
            'name' => '合同-'.$no,
            'total_amount' => 1000,
            'status' => 'draft',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);
    }

    private function makeCase(Tenant $tenant, Customer $customer, int $ownerId, ?int $departmentId, string $no): IpCase
    {
        return IpCase::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'case_no' => $no,
            'case_type' => 'trademark',
            'customer_id' => $customer->id,
            'case_name' => '案件-'.$no,
            'status' => 'draft',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);
    }

    public function test_attachment_endpoints_require_authentication(): void
    {
        $f = $this->makeFixture();
        $file = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');

        $this->post(
            "/api/v1/contracts/{$f['contractA']->id}/attachments",
            ['file' => $file],
            ['Accept' => 'application/json']
        )->assertStatus(401);
        $this->get("/api/v1/contracts/{$f['contractA']->id}/attachments/1/download")->assertStatus(401);
        $this->deleteJson("/api/v1/contracts/{$f['contractA']->id}/attachments/1")->assertStatus(401);

        $this->post(
            "/api/v1/ip-cases/{$f['caseA']->id}/attachments",
            ['file' => $file],
            ['Accept' => 'application/json']
        )->assertStatus(401);
        $this->get("/api/v1/ip-cases/{$f['caseA']->id}/attachments/1/download")->assertStatus(401);
        $this->deleteJson("/api/v1/ip-cases/{$f['caseA']->id}/attachments/1")->assertStatus(401);
    }

    public function test_contract_attachment_security_validation_and_idor(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['salesA']);

        $uploaded = $this->post(
            "/api/v1/contracts/{$f['contractA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('contract.pdf', 120, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(201)
            ->assertJsonMissingPath('data.file_path');

        $attachmentId = $uploaded->json('data.id');
        $attachment = ContractAttachment::query()->findOrFail($attachmentId);
        $this->assertStringStartsWith("contracts/{$f['tenant']->id}/{$f['contractA']->id}/", $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);

        // 详情不暴露存储路径
        $this->getJson("/api/v1/contracts/{$f['contractA']->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.attachments.0.file_path');

        // 正常下载
        $this->get("/api/v1/contracts/{$f['contractA']->id}/attachments/{$attachmentId}/download")
            ->assertOk();

        // IDOR：用其他合同路径访问该附件应 404，且附件不被删除
        $this->get("/api/v1/contracts/{$f['contractB']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/contracts/{$f['contractB']->id}/attachments/{$attachmentId}")
            ->assertStatus(404);
        $this->assertDatabaseHas('contract_attachments', ['id' => $attachmentId]);

        // 跨租户下载/删除/上传均 404
        $otherAttId = $f['otherContractAttachment']->id;
        $this->get("/api/v1/contracts/{$f['otherContract']->id}/attachments/{$otherAttId}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/contracts/{$f['otherContract']->id}/attachments/{$otherAttId}")
            ->assertStatus(404);
        $this->post(
            "/api/v1/contracts/{$f['otherContract']->id}/attachments",
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(404);
        $this->assertDatabaseHas('contract_attachments', ['id' => $otherAttId]);

        // 数据范围：同部门其他销售人员无权访问
        $this->actingAsUser($f['salesB']);
        $this->getJson("/api/v1/contracts/{$f['contractA']->id}")->assertStatus(403);
        $this->get("/api/v1/contracts/{$f['contractA']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(403);

        // 只读全公司用户可下载但不能上传/删除
        $this->actingAsUser($f['viewer']);
        $this->get("/api/v1/contracts/{$f['contractA']->id}/attachments/{$attachmentId}/download")
            ->assertOk();
        $this->post(
            "/api/v1/contracts/{$f['contractA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('viewer.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(403);
        $this->deleteJson("/api/v1/contracts/{$f['contractA']->id}/attachments/{$attachmentId}")
            ->assertStatus(403);

        // 文件类型与大小校验
        $this->actingAsUser($f['salesA']);
        $this->post(
            "/api/v1/contracts/{$f['contractA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')],
            ['Accept' => 'application/json']
        )->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->post(
            "/api/v1/contracts/{$f['contractA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 物理文件缺失返回 404
        Storage::disk('local')->delete($attachment->file_path);
        $this->get("/api/v1/contracts/{$f['contractA']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(404);
    }

    public function test_case_attachment_security_validation_and_idor(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['salesA']);

        $uploaded = $this->post(
            "/api/v1/ip-cases/{$f['caseA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('evidence.pdf', 80, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(201)
            ->assertJsonMissingPath('data.file_path');

        $attachmentId = $uploaded->json('data.id');
        $attachment = IpCaseAttachment::query()->findOrFail($attachmentId);
        $this->assertStringStartsWith("cases/{$f['tenant']->id}/{$f['caseA']->id}/", $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);

        $this->getJson("/api/v1/ip-cases/{$f['caseA']->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.attachments.0.file_path');

        $this->get("/api/v1/ip-cases/{$f['caseA']->id}/attachments/{$attachmentId}/download")
            ->assertOk();

        // IDOR：其他案件路径不能访问/删除该附件
        $this->get("/api/v1/ip-cases/{$f['caseB']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/ip-cases/{$f['caseB']->id}/attachments/{$attachmentId}")
            ->assertStatus(404);
        $this->assertDatabaseHas('ip_case_attachments', ['id' => $attachmentId]);

        // 跨租户下载/删除/上传均 404
        $otherAttId = $f['otherCaseAttachment']->id;
        $this->get("/api/v1/ip-cases/{$f['otherCase']->id}/attachments/{$otherAttId}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/ip-cases/{$f['otherCase']->id}/attachments/{$otherAttId}")
            ->assertStatus(404);
        $this->post(
            "/api/v1/ip-cases/{$f['otherCase']->id}/attachments",
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(404);
        $this->assertDatabaseHas('ip_case_attachments', ['id' => $otherAttId]);

        // 数据范围：同部门其他销售人员无权访问
        $this->actingAsUser($f['salesB']);
        $this->getJson("/api/v1/ip-cases/{$f['caseA']->id}")->assertStatus(403);
        $this->get("/api/v1/ip-cases/{$f['caseA']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(403);

        // 只读全公司用户可下载但不能上传/删除
        $this->actingAsUser($f['viewer']);
        $this->get("/api/v1/ip-cases/{$f['caseA']->id}/attachments/{$attachmentId}/download")
            ->assertOk();
        $this->post(
            "/api/v1/ip-cases/{$f['caseA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('viewer.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(403);
        $this->deleteJson("/api/v1/ip-cases/{$f['caseA']->id}/attachments/{$attachmentId}")
            ->assertStatus(403);

        // 文件类型与大小校验
        $this->actingAsUser($f['salesA']);
        $this->post(
            "/api/v1/ip-cases/{$f['caseA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')],
            ['Accept' => 'application/json']
        )->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->post(
            "/api/v1/ip-cases/{$f['caseA']->id}/attachments",
            ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 物理文件缺失返回 404
        Storage::disk('local')->delete($attachment->file_path);
        $this->get("/api/v1/ip-cases/{$f['caseA']->id}/attachments/{$attachmentId}/download")
            ->assertStatus(404);
    }
}
