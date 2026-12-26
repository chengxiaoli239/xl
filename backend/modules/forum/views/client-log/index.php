<?php
use backend\service\clients\ClientLogService;
use yii\helpers\Html;

$this->title = '客户端日志';
$this->params['breadcrumbs'][] = $this->title;
$route = ['/forum/client-log/index'];
$zone = new DateTimeZone('Asia/Shanghai');
?>
<style>
.clog .panel-heading {display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
.clog .panel-heading h1 {font-size:18px;margin:0;font-weight:600;color:#253849}
.clog .panel-heading small {font-size:12px;color:#55697a}
.clog form,.clog .cl-meta,.clog footer {display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.clog form {align-items:flex-end;padding-bottom:14px}
.clog form label {margin:0;flex:1 1 105px;font-weight:500;color:#40566b;min-width:0}
.clog form .cl-key {flex:3 1 200px}
.clog .form-control {margin-top:4px;width:100%;min-width:0;color:#243b51}
.clog article {border-top:1px solid #dde5ec;padding:13px 0;color:#253849;overflow-wrap:anywhere;word-break:break-word}
.clog .cl-meta {font-size:13px;color:#526676;font-variant-numeric:tabular-nums}
.clog .cl-level {padding:2px 8px;border-radius:4px;font-weight:600}
.clog .cl-error {background:#ffe9e6;color:#a12d23}.clog .cl-warning {background:#fff1cf;color:#794600}
.clog .cl-info {background:#ddf4ec;color:#14614c}.clog .cl-debug {background:#e7edf7;color:#365684}
.clog summary {cursor:pointer;display:list-item;margin-top:6px;line-height:1.6;font-size:14px}
.clog pre {margin:8px 0 0;white-space:pre-wrap;word-break:break-all;color:#24384a;background:#f5f8fb;border:0;max-height:340px}
.clog footer {border-top:1px solid #dde5ec;padding-top:12px;justify-content:space-between}
@media(max-width:600px){.clog .panel-body {padding:12px}.clog form label,.clog form .cl-key {flex:1 1 46%}.clog .cl-meta {gap:5px 8px}.clog .btn {min-height:36px}}
</style>
<section class="wrapper site-min-height clog">
    <section class="panel">
        <header class="panel-heading">
            <h1>客户端日志</h1>
            <small>北京时间 · 最近 7 天，最多 10,000 条</small>
        </header>
        <div class="panel-body">
            <?= Html::beginForm($route, 'get') ?>
            <label>用户 UID<?= Html::textInput('uid', $filters['uid'], ['class'=>'form-control', 'inputmode'=>'numeric', 'placeholder'=>'全部用户']) ?></label>
            <label>日志级别<?= Html::dropDownList('level', $filters['level'], ClientLogService::LEVELS, ['prompt'=>'全部级别', 'class'=>'form-control']) ?></label>
            <label>接收日期<?= Html::input('date', 'date', $filters['date'], ['class'=>'form-control']) ?></label>
            <label class="cl-key">关键词<?= Html::textInput('q', $filters['q'], ['class'=>'form-control', 'maxlength'=>80, 'placeholder'=>'期号、内容或版本']) ?></label>
            <?= Html::submitButton('查询', ['class'=>'btn btn-primary']) ?>
            <?= Html::a('重置', $route, ['class'=>'btn btn-default']) ?>
            <?= Html::endForm() ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-warning" role="alert"><?= Html::encode($error) ?></div>
            <?php elseif (!$rows): ?>
                <p class="text-muted">暂无匹配的日志。这里只展示功能上线后客户端新上报的记录。</p>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <article>
                    <div class="cl-meta">
                        <span class="cl-level cl-<?= Html::encode($row['level']) ?>"><?= Html::encode(ClientLogService::LEVELS[$row['level']]) ?></span>
                        <strong>UID <?= (int)$row['uid'] ?></strong>
                        <time><?= (new DateTimeImmutable('@' . $row['created_at']))->setTimezone($zone)->format('Y-m-d H:i:s') ?></time>
                        <span>账号 ID <?= (int)$row['account_id'] ?></span>
                        <span>彩种 <?= (int)$row['lottery_type'] ?></span>
                        <?php if ($row['version'] !== ''): ?><span>版本 <?= Html::encode($row['version']) ?></span><?php endif; ?>
                        <span>#<?= (int)$row['id'] ?></span>
                    </div>
                    <details>
                        <summary><?= Html::encode($row['context'] !== '' ? $row['context'] : mb_strimwidth($row['message'], 0, 110, '…', 'UTF-8')) ?></summary>
                        <pre><?= Html::encode($row['message'] !== '' ? $row['message'] : '无附加内容') ?></pre>
                    </details>
                </article>
            <?php endforeach; ?>
            <footer>
                <?= Html::a('查看最新', $route + array_diff_key($filters, ['before'=>true]), ['class'=>'btn btn-default btn-sm']) ?>
                <?php if ($more): ?>
                    <?= Html::a('更早的日志 →', $route + ['before'=>end($rows)['id']] + $filters, ['class'=>'btn btn-default btn-sm']) ?>
                <?php endif; ?>
            </footer>
        </div>
    </section>
</section>
