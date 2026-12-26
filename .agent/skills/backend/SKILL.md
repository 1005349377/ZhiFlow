# Backend Skill（Laravel 12 + PHP 8.3）

## 分层约定
Controller → FormRequest → Action/Service → Model/Query → API Resource。
Controller 只做请求接入与响应，不堆积业务逻辑。

## 强制规则
- 统一前缀 `/api/v1`，统一响应结构见 `docs/api/API.md`。
- 所有写操作通过 FormRequest 校验；输出通过 API Resource。
- 所有查询强制带 `tenant_id`，租户上下文由后端注入，不信任前端传入。
- 每次按 ID 读写都要校验租户 + 数据范围（Policy），防止越权（IDOR）。
- 金额使用 `DECIMAL(12,2)`，合计由后端计算，不信任前端。
- 数据库变更必须提供 Migration，禁止手改库。
- 关键操作写入 `audit_logs`，禁止记录密码、Token、完整证件号、银行卡号。
- 文件下载必须经鉴权控制器或短时签名 URL，私有存储不可公开访问。
- 不虚构测试结果；未执行的测试明确标注。

## 常用命令
```bash
php artisan migrate
php artisan test
```
