<?php
// 实际渲染动态过滤表单，不使用登录态、生产配置或数据库。
use backend\service\numbers\DynamicFilterService as Filters;

define('YII_ENABLE_ERROR_HANDLER', false);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
Yii::setAlias('@backend', dirname(__DIR__).'/backend');
Yii::setAlias('@common', dirname(__DIR__).'/common');
new yii\web\Application([
    'id' => 'trigger-form', 'basePath' => dirname(__DIR__).'/backend',
    'components' => ['request' => ['scriptFile' => __FILE__, 'scriptUrl' => '/index.php', 'url' => '/test', 'hostInfo' => 'http://localhost']],
]);
$active = ($argv[1] ?? 'active') === 'active';
$model = new class extends yii\base\Model {
    public $filter_dynamic_types = [];
    public $filter_dynamic_types2 = [];
    public function formName() { return 'UserSysPlans'; }
};
$filter_dynamic_typesArr = [];
foreach ([[3, []], [3, [['type' => 52]]], [3, [['type' => 53, 'params' => ['x' => 0, 'y' => 6]]]], [2, []]] as [$playway, $saved]) {
    $model->filter_dynamic_types2 = Filters::getDynamicTypesForForm($saved);
    $filter_dynamic_types2 = array_replace(Filters::DYNAMIC_FILTER_TYPES, $model->filter_dynamic_types2);
    ob_start();
    $form = new yii\widgets\ActiveForm(['enableClientScript' => false, 'enableClientValidation' => false]);
    include dirname(__DIR__).'/backend/modules/forum/views/user-sys-plans/filter_dynamic.php';
    $html = ob_get_clean();
    $expected = $active && $playway === 3;
    if ((str_contains($html, '三不定合排名遗漏单期入选') !== $expected)
        || (str_contains($html, '剔除上期对数及同码三重') !== ($playway === 3))) {
        throw new RuntimeException('动态过滤选项可见性不符合预期');
    }
    if ($expected) {
        preg_match('/<input[^>]+type="checkbox"[^>]+value="53"[^>]*>/', $html, $input);
        $selected = ($saved[0]['type'] ?? null) === 53;
        if (!$input || str_contains($input[0], 'checked') !== $selected) {
            throw new RuntimeException('旧选项与新选项串选');
        }
        foreach ($selected ? ['x' => 0, 'y' => 6] : ['x' => 1, 'y' => 5] as $name => $value) {
            if (!preg_match('/<input[^>]+value="'.$value.'"[^>]*data-filter-type="53"[^>]*data-filter-param="'.$name.'"/', $html)) {
                throw new RuntimeException('表单参数回显异常：'.$name);
            }
        }
    }
}
echo 'trigger view OK: '.($active ? 'active' : 'hidden').PHP_EOL;
