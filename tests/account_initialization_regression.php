<?php

/**
 * Guard against treating the cleanup closure as an undefined global function.
 * This regression runs only against an in-memory fake DB and never touches data.
 */
class InitializationRegressionSchema
{
    public $exists = true;

    public function getTableSchema($tableName, $refresh = false)
    {
        return $this->exists ? (object)['name' => $tableName] : null;
    }
}

class InitializationRegressionCommand
{
    public $deleteCalls = [];

    public function delete($tableName, $condition)
    {
        $this->deleteCalls[] = [$tableName, $condition];
        return $this;
    }

    public function execute()
    {
        return 3;
    }
}

class InitializationRegressionDb
{
    public $schema;
    public $command;

    public function __construct()
    {
        $this->schema = new InitializationRegressionSchema();
        $this->command = new InitializationRegressionCommand();
    }

    public function createCommand()
    {
        return $this->command;
    }
}

class InitializationRegressionYii
{
    public static $app;
}

class InitializationRegressionTable
{
    public static function tableName()
    {
        return 'lt_initialization_regression';
    }
}

class Yii
{
    public static $app;
}

function assertInitializationRegression($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$controllerSource = file_get_contents(__DIR__ . '/../backend/modules/forum/controllers/UserController.php');
assertInitializationRegression(is_string($controllerSource), 'Unable to read account initializer source');
assertInitializationRegression(
    preg_match('/\$physicalDeleteIfAvailable\s*=\s*static function/', $controllerSource) === 1,
    'Physical deletion helper must remain a closure variable'
);
assertInitializationRegression(
    preg_match('/(?<![\$\w])physicalDeleteIfAvailable\s*\(/', $controllerSource) === 0,
    'Physical deletion helper must not be invoked as an undefined global function'
);
assertInitializationRegression(
    preg_match_all('/\$physicalDeleteIfAvailable\s*\(/', $controllerSource) >= 8,
    'Expected cleanup paths must invoke the closure variable'
);

$helperStart = strpos($controllerSource, '$physicalDeleteIfAvailable = static function');
$helperEnd = strpos($controllerSource, '};', $helperStart);
assertInitializationRegression($helperStart !== false && $helperEnd !== false, 'Unable to isolate cleanup helper');
$helperSource = substr($controllerSource, $helperStart, $helperEnd - $helperStart + 2);

$db = new InitializationRegressionDb();
Yii::$app = (object)['db' => $db];
eval($helperSource);
$deleted = $physicalDeleteIfAvailable(InitializationRegressionTable::class, ['uid' => 999]);
assertInitializationRegression($deleted === 3, 'Available cleanup table should be deleted through the helper');
assertInitializationRegression(
    $db->command->deleteCalls === [['lt_initialization_regression', ['uid' => 999]]],
    'Cleanup must use the expected table and scoped condition'
);

$db->schema->exists = false;
$skipped = $physicalDeleteIfAvailable(InitializationRegressionTable::class, ['uid' => 999]);
assertInitializationRegression($skipped === 0, 'Missing optional tables should be skipped safely');

$resetStart = strpos($controllerSource, '$resetAttributes = [');
$resetEnd = strpos($controllerSource, '];', $resetStart);
assertInitializationRegression($resetStart !== false && $resetEnd !== false, 'Unable to isolate reset fields');
eval(substr($controllerSource, $resetStart, $resetEnd - $resetStart + 2));
foreach (['balance', 'current_profits', 'take_profits', 'stop_loss'] as $field) {
    assertInitializationRegression(
        ($resetAttributes[$field] ?? null) === '0.00',
        'Account initialization must reset '.$field
    );
}
assertInitializationRegression(
    strpos($controllerSource, '$account->save(false, array_keys($resetAttributes))') !== false,
    'All reset fields must be included in the save'
);

echo "account_initialization_regression: OK\n";
