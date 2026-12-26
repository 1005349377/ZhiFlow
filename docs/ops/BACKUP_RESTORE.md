# ZhiFlow 数据备份与恢复

## 1. 备份策略

- **备份对象**：
  - MySQL 业务库 `zhiflow`（全部表结构与数据）；
  - 私有附件目录 `backend/storage/app/private`（合同附件、案件附件等）。
- **备份方式**：`deploy/scripts/backup.sh` 使用 `mysqldump --single-transaction` 生成一致性逻辑备份并 gzip 压缩，同时将私有附件打包为 `tar.gz`。
- **建议频率**：每日至少一次全量备份；发布、迁移、批量操作前额外备份。
- **保留周期**：脚本默认保留 30 天（`RETENTION_DAYS` 可覆盖）；建议定期同步到异地或对象存储。
- **不备份内容**：`.env`（密钥单独安全保管）、日志、缓存、会话、前端构建产物（可由代码重建）。
- **文件权限**：备份目录 `700`、备份文件 `600`（脚本使用 `umask 077`）；数据库密码通过 `MYSQL_PWD` 环境变量传递，不出现在命令行参数或日志中。

## 2. 备份命令

```bash
# 默认备份到 /var/backups/zhiflow，保留 30 天
cd /var/www/zhiflow
sudo -u www-data ENV_FILE=/var/www/zhiflow/backend/.env \
  deploy/scripts/backup.sh /var/backups/zhiflow
```

生成文件：

```text
/var/backups/zhiflow/zhiflow-db-YYYYMMDD-HHMMSS.sql.gz
/var/backups/zhiflow/zhiflow-storage-YYYYMMDD-HHMMSS.tar.gz
```

可通过环境变量覆盖：`ENV_FILE`、`BACKUP_DIR`、`RETENTION_DAYS`、`DB_HOST`、`DB_PORT`、`DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD`。

定时任务示例（每日 02:15）：

```cron
15 2 * * * cd /var/www/zhiflow && ENV_FILE=/var/www/zhiflow/backend/.env /var/www/zhiflow/deploy/scripts/backup.sh /var/backups/zhiflow >> /var/log/zhiflow-backup.log 2>&1
```

## 3. 恢复命令

> 恢复会覆盖目标数据库数据。务必先在临时库验证备份可用，再按需恢复生产库；恢复前建议开启维护模式并停止队列 worker。

```bash
# 1) 恢复到临时库并校验（推荐）
cd /var/www/zhiflow
deploy/scripts/restore.sh \
  /var/backups/zhiflow/zhiflow-db-YYYYMMDD-HHMMSS.sql.gz \
  zhiflow_restore_test \
  --storage-archive /var/backups/zhiflow/zhiflow-storage-YYYYMMDD-HHMMSS.tar.gz \
  --yes

# 2) 恢复生产库（需显式允许覆盖并交互确认）
php artisan down
deploy/scripts/restore.sh \
  /var/backups/zhiflow/zhiflow-db-YYYYMMDD-HHMMSS.sql.gz \
  zhiflow \
  --storage-archive /var/backups/zhiflow/zhiflow-storage-YYYYMMDD-HHMMSS.tar.gz \
  --allow-overwrite
php artisan up
```

脚本安全约束：

- 目标库不存在时自动创建（要求数据库账号具备 `CREATE DATABASE` 权限；若权限受限，由 DBA 预建空库并授权）；
- 目标库已存在必须显式传 `--allow-overwrite`；
- 目标库与 `.env` 中业务库同名时必须传 `--allow-overwrite`，且默认需要手动输入库名确认；
- 目标库名仅允许字母、数字和下划线；
- 附件归档校验压缩完整性，并拒绝包含 `private/` 之外路径的归档；
- 不自动删除或重建数据库，不执行 `DROP DATABASE`。

恢复后检查：

1. 校正私有附件目录权限：`sudo chown -R www-data:www-data backend/storage/app/private && sudo chmod -R 750 backend/storage/app/private`。
2. 确认 `migrations` 表最新迁移与代码版本一致，必要时执行 `php artisan migrate --force`。
3. 执行 `php artisan optimize`（或 `config:clear` 后按需重建缓存）。
4. 启动队列 worker 与定时任务，访问 `/up` 并登录做冒烟验证（客户、合同、订单、案件、收款、附件下载、报表）。

## 4. 恢复演练记录

### 演练 1：本地开发环境（2026-12-26）

- **目的**：验证备份脚本、恢复脚本、数据一致性与附件归档可用性，不触碰开发主库数据。
- **环境**：Ubuntu 22.04、MySQL 8.0.46；本地开发库 `zhiflow` 仅作为只读备份源；使用 `/tmp` 下临时初始化的独立 MySQL 实例（端口 3307）作为恢复目标，演练后停止并清理。
- **备份结果**：
  - `zhiflow-db-20261226-161808.sql.gz`（15K）
  - `zhiflow-storage-20261226-161808.tar.gz`（4.0K）
- **恢复结果**：`restore.sh` 成功恢复数据库到临时库 `zhiflow_restore_drill`，并恢复私有附件到临时目录。
- **一致性校验**：
  - 逐表对比源库与恢复库的行数与 `CHECKSUM TABLE`：共 44 张表、564 行，`DIFF_COUNT=0`；
  - 私有附件文件数 `2/2`，文件内容 SHA-256 汇总一致；
  - 恢复库 `migrations` 表 19 条，最新为 `2026_12_26_000014_add_query_performance_indexes`。
- **清理**：临时库删除、临时 MySQL 实例停止、临时目录移除；本地开发库数据未被修改。
- **备注**：本地开发账号 `zhiflow` 仅拥有 `zhiflow.*` 权限，无 `CREATE DATABASE` 权限，因此演练使用独立临时实例；生产恢复账号需由 DBA 授予目标库创建/恢复权限，或预先创建目标库后授权。
