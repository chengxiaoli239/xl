<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/backend/service/AdminAccessLogService.php';

use backend\service\AdminAccessLogService;

$cutoff = 1000;
$logs = [
    ['id' => 12, 'admin_id' => 2, 'route' => 'forum/user/view', 'created_at' => 1010],
    ['id' => 11, 'admin_id' => 3, 'route' => 'site/logout', 'created_at' => 1008],
    ['id' => 10, 'admin_id' => 3, 'route' => 'forum/user/view', 'created_at' => 1004],
    ['id' => 9, 'admin_id' => 4, 'route' => 'admin/log/index', 'created_at' => 1000],
    ['id' => 8, 'admin_id' => 5, 'route' => 'forum/user/view', 'created_at' => 999],
    ['id' => 7, 'admin_id' => 0, 'route' => 'site/login', 'created_at' => 1010],
];

$logs[] = ['id' => 6, 'admin_id' => 2, 'route' => 'forum/user/view', 'created_at' => 1001];
$active = AdminAccessLogService::activeAdminMapFromLogs($logs, $cutoff, 1);
ksort($active);
if ($active !== [1 => true, 2 => true, 4 => true]) {
    throw new RuntimeException('Active UID map must respect logout, duplicate rows and the five-minute boundary.');
}
$count = AdminAccessLogService::countRecentActiveAdminIds($logs, $cutoff, 1);
if ($count !== 3) {
    throw new RuntimeException('Expected active admins 1, 2 and 4; got ' . $count);
}

echo "Admin active-user estimate regression passed.\n";
