<?php
$params = array_merge(
    require(__DIR__ . '/../../common/config/params.php'),
    require(__DIR__ . '/../../common/config/params-local.php'),
    require(__DIR__ . '/params.php'),
    require(__DIR__ . '/params-local.php')
);

return [
    'id' => 'app-console',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log', 'queue', 'queue_monitor', 'queue_batch_export'],
    'controllerNamespace' => 'console\controllers',
    'modules' => [
        'wechat' => [
            'class' => 'console\modules\wechat\Module',
        ],
        'data' => [
            'class' => 'console\modules\data\Module',
        ],
        'user' => [
            'class' => 'console\modules\user\Module',
        ],
        'test' => [
            'class' => 'console\modules\test\Module',
        ],
    ],
    'components' => [
        'log' => [
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                    'logVars' => ['_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_SERVER',
                        '!_SERVER.LUCKY5_AI_ENCRYPTION_KEY'],
                ],
            ],
        ],
        'authManager' => [
            'class' => 'yii\rbac\DbManager', // 使用数据库管理配置文件
        ],
    ],
    'params' => $params,
];
