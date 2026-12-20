<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = 'Lucky5 AI模拟实验';
$this->params['breadcrumbs'][] = ['label' => '用户管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
$run = $overview['run'] ?? null;
$targetUid = (int)($targetUid ?? 0);
$otherRun = $targetUid > 0 && $run && (int)$run['uid'] !== $targetUid;
$request = Yii::$app->request;
$sources = [
    'model' => '模型',
    'statistical_fallback' => '统计基线',
    'statistical_fallback_after_error' => '模型失败，使用基线',
    'skipped' => '已跳过',
];
$renderHit = static function ($hit): string {
    if ($hit === null) {
        return '<span style="color:#667085">-</span>';
    }
    return (int)$hit ? '<strong style="color:#137344">是</strong>' : '<strong style="color:#b42318">否</strong>';
};
?>
<section class="wrapper site-min-height">
    <div class="panel">
        <header class="panel-heading"><?= Html::encode($this->title) ?></header>
        <div class="panel-body">
            <div class="alert alert-info">
                AI 授权只开放使用权限，不会自动生成模拟记录。需在下方选择已授权账号并启动 24 小时实验；实验逐期记录候选号码和开奖命中，不会下注或创建可执行计划。
                当前页面展示命中对照，不代表盈利测算。
            </div>
            <?php if (!$overview['ready']): ?>
                <div class="alert alert-warning">模拟实验表尚未完成迁移，暂不能启动。</div>
            <?php else: ?>
                <?php if ($otherRun): ?>
                    <div class="alert alert-info">UID <?= $targetUid ?> 暂无当前实验记录。<?= $overview['active'] ? '另一个账号正在模拟，请等待该实验结束。' : '' ?></div>
                <?php elseif ($run): ?>
                    <div class="well"><strong><?= $overview['active'] ? '当前实验' : '上次实验' ?>：</strong>UID <?= (int)$run['uid'] ?>，开始 <?= date('Y-m-d H:i:s', (int)$run['started_at']) ?>，结束 <?= date('Y-m-d H:i:s', (int)$run['ends_at']) ?></div>
                <?php endif; ?>
                <?php if (empty($overview['active'])): ?>
                    <?php $form = ActiveForm::begin(['action' => ['start-ai-simulation'], 'method' => 'post', 'options' => ['class' => 'form-inline']]); ?>
                        <?= Html::hiddenInput($request->csrfParam, $request->getCsrfToken()) ?>
                        <label for="ai-simulation-uid">授权账号 UID</label>
                        <input id="ai-simulation-uid" class="form-control" type="number" name="uid" min="1" required placeholder="例如 82" value="<?= $targetUid > 0 ? (int)$targetUid : '' ?>" style="margin:0 8px;width:140px">
                        <?= Html::submitButton('启动 24 小时模拟', ['class' => 'btn btn-primary']) ?>
                    <?php ActiveForm::end(); ?>
                <?php endif; ?>
                <?php if (!$otherRun): ?>
                <?php if (!empty($overview['comparisons'])): ?>
                    <h4 style="margin-top:28px">命中对照</h4>
                    <div class="table-responsive"><table class="table table-striped">
                        <thead><tr><th>模型</th><th>每位覆盖</th><th>已结算期数</th><th>模型命中</th><th>统计基线命中</th></tr></thead>
                        <tbody><?php foreach ($overview['comparisons'] as $row): ?><tr>
                            <td><?= Html::encode($row['model'] ?: '统计回退') ?></td><td><?= (int)$row['coverage_size'] ?></td>
                            <td><?= (int)$row['sample_count'] ?></td><td><?= (int)$row['hits'] ?></td><td><?= (int)$row['baseline_hits'] ?></td>
                        </tr><?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
                <h4 style="margin-top:28px">最近实验期 · AI 模拟候选方案（按千/百/十/个位置）</h4>
                <div class="table-responsive"><table class="table table-hover">
                    <thead><tr><th>期号</th><th>来源</th><th>覆盖组数</th><th>四位候选</th><th>状态</th><th>开奖后命中</th><th>基线命中</th></tr></thead>
                    <tbody><?php foreach (($overview['periods'] ?? []) as $row): ?><tr>
                        <?php $positions = json_decode((string)$row['positions'], true) ?: []; ?>
                        <td><?= Html::encode($row['qihao']) ?></td><td><?= Html::encode($sources[$row['source']] ?? '待生成') ?></td>
                        <td><?= $row['coverage_size'] ? number_format((int)$row['coverage_size'] ** 4) : '—' ?></td>
                        <td><?= $positions ? Html::encode(implode(' / ', array_map(static function (array $digits): string { return implode('', $digits); }, $positions))) : '—' ?></td>
                        <td><?= $row['settled_at'] ? '已结算' : ($row['positions'] ? '待开奖' : '—') ?></td>
                        <td><?= $renderHit($row['hit']) ?></td>
                        <td><?= $renderHit($row['baseline_hit']) ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
                <?php endif; ?>
            <?php endif; ?>
            <?= Html::a('返回 AI 设置', ['ai-settings'], ['class' => 'btn btn-default']) ?>
        </div>
    </div>
</section>
