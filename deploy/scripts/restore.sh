#!/usr/bin/env bash
# ZhiFlow 数据恢复脚本：将数据库备份恢复到指定数据库，可选恢复私有附件
# 用法：deploy/scripts/restore.sh <db_backup.sql.gz> <target_database> [--yes] [--storage-archive <file>] [--allow-overwrite]
# 安全约束：
#   - 目标库不存在时自动创建；目标库已存在必须显式传 --allow-overwrite
#   - 目标库与 .env 中的业务库同名时必须传 --allow-overwrite 且需交互确认（或 --yes 明确授权）
#   - 恢复会覆盖目标库数据，请先在测试库演练
# 可通过环境变量覆盖：ENV_FILE、STORAGE_RESTORE_ROOT、DB_HOST、DB_PORT、DB_USERNAME、DB_PASSWORD

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
ENV_FILE="${ENV_FILE:-${ROOT_DIR}/backend/.env}"
STORAGE_RESTORE_ROOT="${STORAGE_RESTORE_ROOT:-${ROOT_DIR}/backend/storage/app}"

usage() {
    echo "用法：$0 <db_backup.sql.gz> <target_database> [--yes] [--storage-archive <file>] [--allow-overwrite]" >&2
    exit 1
}

if [[ $# -lt 2 ]]; then
    usage
fi

BACKUP_FILE="$1"
TARGET_DB="$2"
shift 2

ASSUME_YES=0
ALLOW_OVERWRITE=0
STORAGE_ARCHIVE=""

while [[ $# -gt 0 ]]; do
    case "$1" in
        --yes)
            ASSUME_YES=1
            shift
            ;;
        --allow-overwrite)
            ALLOW_OVERWRITE=1
            shift
            ;;
        --storage-archive)
            [[ $# -ge 2 ]] || usage
            STORAGE_ARCHIVE="$2"
            shift 2
            ;;
        *)
            usage
            ;;
    esac
done

if [[ ! -f "${BACKUP_FILE}" ]]; then
    echo "备份文件不存在：${BACKUP_FILE}" >&2
    exit 1
fi

if [[ ! "${TARGET_DB}" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "目标数据库名仅允许字母、数字和下划线：${TARGET_DB}" >&2
    exit 1
fi

read_env() {
    local key="$1"
    if [[ ! -f "${ENV_FILE}" ]]; then
        return 0
    fi
    grep -E "^${key}=" "${ENV_FILE}" | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_HOST="${DB_HOST:-$(read_env DB_HOST)}"
DB_PORT="${DB_PORT:-$(read_env DB_PORT)}"
DB_USERNAME="${DB_USERNAME:-$(read_env DB_USERNAME)}"
DB_PASSWORD="${DB_PASSWORD:-$(read_env DB_PASSWORD)}"
SOURCE_DB="${DB_DATABASE:-$(read_env DB_DATABASE)}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USERNAME="${DB_USERNAME:-zhiflow}"
SOURCE_DB="${SOURCE_DB:-zhiflow}"

for bin in mysql gzip; do
    if ! command -v "${bin}" >/dev/null 2>&1; then
        echo "缺少必要命令：${bin}" >&2
        exit 1
    fi
done

if [[ "${TARGET_DB}" == "${SOURCE_DB}" ]] && [[ "${ALLOW_OVERWRITE}" -ne 1 ]]; then
    echo "拒绝恢复到当前业务库 ${SOURCE_DB}：如确认覆盖，请显式追加 --allow-overwrite" >&2
    exit 1
fi

if ! gzip -t "${BACKUP_FILE}"; then
    echo "备份文件压缩校验失败：${BACKUP_FILE}" >&2
    exit 1
fi

MYSQL=(mysql -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USERNAME}")
export MYSQL_PWD="${DB_PASSWORD}"

DB_EXISTS="$("${MYSQL[@]}" -Nse "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='${TARGET_DB}'")"
if [[ -n "${DB_EXISTS}" ]] && [[ "${ALLOW_OVERWRITE}" -ne 1 ]]; then
    echo "目标数据库 ${TARGET_DB} 已存在；如确认覆盖，请追加 --allow-overwrite" >&2
    exit 1
fi

if [[ "${ASSUME_YES}" -ne 1 ]]; then
    if [[ "${TARGET_DB}" == "${SOURCE_DB}" ]]; then
        read -r -p "将覆盖业务库 ${TARGET_DB}，输入数据库名确认： " CONFIRM_DB
        [[ "${CONFIRM_DB}" == "${TARGET_DB}" ]] || { echo "已取消"; exit 1; }
    else
        read -r -p "确认将备份恢复到数据库 ${TARGET_DB}？[y/N] " CONFIRM
        [[ "${CONFIRM}" =~ ^[Yy]$ ]] || { echo "已取消"; exit 1; }
    fi
fi

echo "[$(date '+%F %T')] 创建/准备目标数据库 ${TARGET_DB}"
"${MYSQL[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${TARGET_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

echo "[$(date '+%F %T')] 开始恢复数据库 ${BACKUP_FILE} -> ${TARGET_DB}"
gunzip -c "${BACKUP_FILE}" | "${MYSQL[@]}" "${TARGET_DB}"

if [[ -n "${STORAGE_ARCHIVE}" ]]; then
    if [[ ! -f "${STORAGE_ARCHIVE}" ]]; then
        echo "附件归档不存在：${STORAGE_ARCHIVE}" >&2
        exit 1
    fi
    if tar -tzf "${STORAGE_ARCHIVE}" | grep -vE '^private(/|$)' >/dev/null 2>&1; then
        echo "附件归档包含非法路径，已中止恢复" >&2
        exit 1
    fi
    mkdir -p "${STORAGE_RESTORE_ROOT}"
    echo "[$(date '+%F %T')] 恢复私有附件 -> ${STORAGE_RESTORE_ROOT}/private"
    tar -xzf "${STORAGE_ARCHIVE}" -C "${STORAGE_RESTORE_ROOT}"
fi

echo "[$(date '+%F %T')] 恢复完成：数据库 ${TARGET_DB}"
