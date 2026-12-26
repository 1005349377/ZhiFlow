<?php

/**
 * 反向代理信任配置：TRUSTED_PROXIES 为逗号分隔的代理 IP 或网段。
 * 未配置时不信任任何代理，避免伪造 X-Forwarded-* 头。
 */
$proxies = env('TRUSTED_PROXIES');

return [
    'proxies' => is_string($proxies) && trim($proxies) !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $proxies))))
        : null,
];
