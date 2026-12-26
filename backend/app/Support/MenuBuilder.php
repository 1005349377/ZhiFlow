<?php

namespace App\Support;

use App\Models\User;

/**
 * 按用户权限过滤后台菜单（菜单定义见 config/menus.php）
 */
class MenuBuilder
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        return $this->filter(config('menus', []), $user);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function filter(array $items, User $user): array
    {
        $result = [];

        foreach ($items as $item) {
            $permission = $item['permission'] ?? null;
            if ($permission && ! $user->can($permission)) {
                continue;
            }

            if (! empty($item['children'])) {
                $children = $this->filter($item['children'], $user);
                if ($children === []) {
                    continue;
                }
                $item['children'] = $children;
            }

            $result[] = $item;
        }

        return $result;
    }
}
