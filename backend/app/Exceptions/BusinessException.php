<?php

namespace App\Exceptions;

use Exception;

/**
 * 业务规则校验失败异常（由统一异常处理器转为 API 错误响应）
 */
class BusinessException extends Exception
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422
    ) {
        parent::__construct($message);
    }
}
