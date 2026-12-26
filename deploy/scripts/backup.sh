#!/usr/bin/env bash
# ZhiFlow 数据备份脚本：MySQL 逻辑备份 + 私有附件归档
# 用法：deploy/scripts/backup.sh [备份目录]
# 可通过环境变量覆盖：ENV_FILE、BACKUP_DIR、RETENTION_DAYS、DB_HOST、DB_PORT、DB_DATABASE、DB_USERNAME、DB_PASSWORD

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
ENV_FILE="${ENV_FILE:-${ROOT_DIR}/backend/.env}"
BACKUP_DIR="${1:-${BACKUP_DIR:-/var/backups/zhiflow}}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
STORAGE_DIR="${ROOT_DIR}/backend/storage/app/private"

read_env() {
    local key="$1"
    if [[ ! -f "${ENV_FILE}" ]]; then
        return 0
    fi
    grep -E "^${key}=" "${ENV_FILE}" | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_HOST="${DB_HOST:-$(read_env DB_HOST)}"
DB_PORT="${DB_PORT:-$(read_env DB_PORT)}"
DB_DATABASE="${DB_DATABASE:-$(read_env DB_DATABASE)}"
DB_USERNAME="${DB_USERNAME:-$(read_env DB_USERNAME)}"
DB_PASSWORD="${DB_PASSWORD:-$(read_env DB_PASSWORD)}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-zhiflow}"
DB_USERNAME="${DB_USERNAME:-zhiflow}"

for bin in mysqldump gzip tar; do
    if ! command -v "${bin}" >/dev/null 2>&1; then
        echo "缺少必要命令：${bin}" >&2
        exit 1
    fi
done

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"
umask 077

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
DB_FILE="${BACKUP_DIR}/zhiflow-db-${TIMESTAMP}.sql.gz"
STORAGE_FILE="${BACKUP_DIR}/zhiflow-storage-${TIMESTAMP}.tar.gz"

TMP_DB="$(mktemp "${BACKUP_DIR}/.db-XXXXXX")"
TMP_STORAGE="$(mktemp "${BACKUP_DIR}/.storage-XXXXXX")"
cleanup() {
    rm -f "${TMP_DB}" "${TMP_STORAGE}"
}
trap cleanup EXIT

echo "[$(date '+%F %T')] 开始备份数据库 ${DB_DATABASE} -> ${DB_FILE}"

if ! MYSQL_PWD="${DB_PASSWORD}" mysqldump \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    --no-tablespaces \
    --set-gtid-purged=OFF \
    --default-character-set=utf8mb4 \
    -h "${DB_HOST}" \
    -P "${DB_PORT}" \
    -u "${DB_USERNAME}" \
    "${DB_DATABASE}" | gzip -9 > "${TMP_DB}"; then
    echo "数据库备份失败" >&2
    exit 1
fi

if ! gzip -t "${TMP_DB}"; then
    echo "数据库备份文件校验失败" >&2
    exit 1
fi
mv "${TMP_DB}" "${DB_FILE}"

echo "[$(date '+%F %T')] 开始备份私有附件 -> ${STORAGE_FILE}"
if [[ -d "${STORAGE_DIR}" ]]; then
    tar -C "$(dirname "${STORAGE_DIR}")" -czf "${TMP_STORAGE}" "private"
    mv "${TMP_STORAGE}" "${STORAGE_FILE}"
else
    echo "私有附件目录不存在，跳过：${STORAGE_DIR}" >&2
fi

# 清理超过保留天数的历史备份
if [[ "${RETENTION_DAYS}" =~ ^[0-9]+$ ]] && [[ "${RETENTION_DAYS}" -gt 0 ]]; then
    find "${BACKUP_DIR}" -maxdepth 1 -type f \
        \( -name 'zhiflow-db-*.sql.gz' -o -name 'zhiflow-storage-*.tar.gz' \) \
        -mtime +"${RETENTION_DAYS}" -delete
fi

echo "[$(date '+%F %T')] 备份完成"
echo "数据库备份：${DB_FILE} ($(du -h "${DB_FILE}" | cut -f1))"
if [[ -f "${STORAGE_FILE}" ]]; then
    echo "附件备份：${STORAGE_FILE} ($(du -h "${STORAGE_FILE}" | cut -f1))"
fi
