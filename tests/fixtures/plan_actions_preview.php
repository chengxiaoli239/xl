<?php

/** 本地UI验收专用。仅合成数据，不加载项目配置，不连接数据库或盘口。 */
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    return;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/plan-actions-preview' && $path !== '/fixture/delete' && $path !== '/forum/user-sys-plans/batch-switch-status') {
    return false;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'status' => 200, 'msg' => '本地模拟删除成功']);
    return;
}
error_reporting(E_ALL & ~E_DEPRECATED);
require dirname(__DIR__, 2).'/vendor/autoload.php';
require dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';
use yii\helpers\Html;
$source = file_get_contents(dirname(__DIR__, 2).'/backend/modules/forum/views/user-sys-plans/index.php');
$toolbarStart = strpos($source, '                <div class="operation-row"');
$toolbarEnd = strpos($source, '                <div style="clear:both;">', $toolbarStart);
$toolbar = substr($source, $toolbarStart, $toolbarEnd - $toolbarStart);
preg_match('/registerCss\(<<<\x27CSS\x27\R(.*?)\RCSS/s', $source, $styles);
$single = substr($source, strpos($source, "    $(document).off('click.planDelete'"));
$single = substr($single, 0, strpos($single, '    // 修改拖拽功能的实现'));
$batch = substr($source, strpos($source, '        var batchDeleteBusy'));
$batch = substr($batch, 0, strpos($batch, "        $('#batchTrue').click"));
$update = substr($source, strpos($source, '        function batchUpdate('));
$update = substr($update, 0, strpos($update, '        $(".set_remark_pop").click'));
$isSuperAdmin = true;
$canUseProfitStatGroups = true;
$tipTxt = '本地合成数据';
$all_profits = 0;
?>
<!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-param" content="_csrf"><meta name="csrf-token" content="synthetic-only">
<title>计划操作本地验收</title>
<link rel="stylesheet" href="/statics/css/bootstrap.min.css">
<style>body{background:#f5f6f8;padding:16px}.panel{padding:16px;background:white}.btn{border-radius:4px}<?= $styles[1] ?? '' ?></style>
<script src="/statics/js/jquery-2.0.3.js"></script></head>
<body><main class="user-sys-plans-index"><h2>计划任务</h2><p>本地合成数据预览。操作不会访问生产系统。</p><div class="panel">
<?php eval('use yii\helpers\Html; ?>'.$toolbar); ?>
<table class="table table-bordered"><thead><tr><th>选择</th><th>计划</th><th>操作</th></tr></thead><tbody>
<?php foreach ([11, 12] as $id): ?>
<tr><td><input type="checkbox" name="selection[]" value="<?= $id ?>" aria-label="勾选计划 <?= $id ?>"></td><td>合成计划 <?= $id ?></td><td>
<?= Html::button('<span aria-hidden="true">删除</span>', ['type' => 'button', 'class' => 'btn btn-link plan-delete-button', 'data-url' => '/fixture/delete?id='.$id, 'data-plan-id' => $id, 'aria-label' => '删除计划 '.$id]) ?>
</td></tr>
<?php endforeach; ?>
</tbody></table>
<p>三不定合遗漏显示 <strong class="miss-history__purple" style="color:#7e22ce">5</strong>，低于阈值的4保持原色。</p>
</div></main><script>
window.layer = {alert: function(message, callback) { window.alert(message); if (callback) callback(1); }, close: function() {}};
<?= $single ?>
<?= $update ?>
<?= $batch ?>
</script></body></html>
