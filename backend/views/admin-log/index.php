<?php

use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\GridView;

$this->title = Yii::t('app', 'Admin Log');
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="wrapper site-min-height admin-log-page">
    <section class="panel">
        <header class="panel-heading"><?= Html::encode($this->title) ?></header>
        <div class="panel-body">
            <div class="admin-log-table-wrap">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'filterModel' => $searchModel,
                    'tableOptions' => [
                        'class' => 'table table-striped table-hover table-bordered admin-log-table',
                    ],
                    'pager' => [
                        'prevPageLabel' => Yii::t('rbac-admin', 'Prev'),
                        'nextPageLabel' => Yii::t('rbac-admin', 'Next'),
                    ],
                    'layout' => '{items}<div class="row"><div class="col-lg-6">{summary}</div><div class="col-lg-6"><div class="dataTables_paginate paging_bootstrap pagination">{pager}</div></div></div>',
                    'columns' => [
                        ['class' => 'yii\grid\SerialColumn'],
                        [
                            'label' => '行为',
                            'format' => 'raw',
                            'value' => static function ($model) {
                                $event = json_decode((string)$model->posts, true);
                                $result = is_array($event) ? ($event['result'] ?? '') : '';
                                if ($model->route === 'site/login' && $result === 'success') {
                                    return Html::tag('span', '登录成功', ['class' => 'label label-success']);
                                }
                                if ($model->route === 'site/login' && $result === 'failure') {
                                    return Html::tag('span', '登录失败', ['class' => 'label label-danger']);
                                }
                                if ($model->route === 'site/logout') {
                                    return Html::tag('span', '退出登录', ['class' => 'label label-default']);
                                }

                                return Html::tag('span', '操作', ['class' => 'label label-info']);
                            },
                        ],
                        [
                            'attribute' => 'route',
                            'label' => '操作路由',
                            'contentOptions' => ['class' => 'admin-log-route'],
                        ],
                        [
                            'attribute' => 'url',
                            'format' => 'raw',
                            'value' => static function ($model) {
                                return Html::tag('span', Html::encode((string)$model->url), [
                                    'class' => 'admin-log-url',
                                    'title' => (string)$model->url,
                                ]);
                            },
                        ],
                        [
                            'attribute' => 'admin.username',
                            'label' => '账号',
                            'value' => static function ($model) {
                                if ($model->admin && $model->admin->username !== '') {
                                    return (string)$model->admin->username;
                                }

                                $event = json_decode((string)$model->posts, true);
                                $username = is_array($event) ? (string)($event['username'] ?? '') : '';
                                return $username !== '' ? $username : '—';
                            },
                            'filter' => Html::activeTextInput($searchModel, 'admin', [
                                'class' => 'form-control',
                                'id' => null,
                            ]),
                        ],
                        'admin_email',
                        [
                            'attribute' => 'gets',
                            'label' => 'GET 参数',
                            'format' => 'raw',
                            'value' => static function ($model) {
                                return Html::button('查看', [
                                    'type' => 'button',
                                    'class' => 'btn btn-default btn-xs js-admin-log-params',
                                    'data-title' => 'GET 参数',
                                    'data-url' => Url::to(['/admin/log/params', 'id' => $model->id, 'type' => 'gets']),
                                ]);
                            },
                        ],
                        [
                            'attribute' => 'posts',
                            'label' => 'POST 参数',
                            'format' => 'raw',
                            'value' => static function ($model) {
                                return Html::button('查看', [
                                    'type' => 'button',
                                    'class' => 'btn btn-default btn-xs js-admin-log-params',
                                    'data-title' => 'POST 参数',
                                    'data-url' => Url::to(['/admin/log/params', 'id' => $model->id, 'type' => 'posts']),
                                ]);
                            },
                        ],
                        'created_at:datetime',
                        'ip',
                        [
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{view}',
                        ],
                    ],
                ]) ?>
            </div>
        </div>
    </section>
</section>

<div class="admin-log-modal" id="admin-log-params-modal" hidden aria-hidden="true">
    <div class="admin-log-modal-backdrop" data-admin-log-close></div>
    <section class="admin-log-modal-panel" role="dialog" aria-modal="true" aria-labelledby="admin-log-modal-title">
        <header class="admin-log-modal-header">
            <h2 id="admin-log-modal-title">请求参数</h2>
            <button type="button" class="admin-log-modal-close" aria-label="关闭" data-admin-log-close>&times;</button>
        </header>
        <pre id="admin-log-modal-content"></pre>
    </section>
</div>

<style>
.admin-log-page .admin-log-table-wrap{width:100%;overflow-x:auto}
.admin-log-page .admin-log-table{min-width:1120px;table-layout:fixed}
.admin-log-page .admin-log-table th,.admin-log-page .admin-log-table td{vertical-align:middle}
.admin-log-page .admin-log-table th:nth-child(2),.admin-log-page .admin-log-route{width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.admin-log-page .admin-log-table th:nth-child(3){width:310px}
.admin-log-url{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.admin-log-page .admin-log-table th:nth-child(6),.admin-log-page .admin-log-table th:nth-child(7){width:95px}
.admin-log-modal[hidden]{display:none}
.admin-log-modal{position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;padding:20px}
.admin-log-modal-backdrop{position:absolute;inset:0;background:rgba(13,25,38,.52)}
.admin-log-modal-panel{position:relative;display:flex;flex-direction:column;width:min(720px,100%);max-height:min(78vh,760px);background:#fff;border-radius:8px;box-shadow:0 18px 55px rgba(0,0,0,.24);overflow:hidden}
.admin-log-modal-header{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:15px 18px;border-bottom:1px solid #e3e8ed}
.admin-log-modal-header h2{margin:0;font-size:16px;font-weight:600;color:#253449}
.admin-log-modal-close{width:32px;height:32px;border:0;border-radius:5px;background:#f1f4f7;color:#536477;font-size:22px;line-height:1;cursor:pointer}
.admin-log-modal-panel pre{margin:0;padding:16px 18px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;background:#f7f9fb;color:#243346;font:13px/1.6 Menlo,Consolas,monospace}
@media(max-width:760px){.admin-log-page .admin-log-table{min-width:980px}.admin-log-page .admin-log-table th:nth-child(3){width:230px}.admin-log-modal{padding:12px}.admin-log-modal-panel{max-height:86vh}.admin-log-modal-panel pre{padding:13px;font-size:12px}}
</style>

<script>
(function () {
    var modal = document.getElementById('admin-log-params-modal');
    var title = document.getElementById('admin-log-modal-title');
    var content = document.getElementById('admin-log-modal-content');
    var returnFocus = null;

    function closeModal() {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        if (returnFocus) returnFocus.focus();
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.js-admin-log-params');
        if (button) {
            title.textContent = button.getAttribute('data-title') || '请求参数';
            content.textContent = '加载中…';
            returnFocus = button;
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            modal.querySelector('.admin-log-modal-close').focus();
            fetch(button.getAttribute('data-url'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (response) {
                    return response.json().then(function (result) {
                        if (!response.ok || !result.success) throw new Error(result.message || '读取参数失败');
                        return result.content || '';
                    });
                })
                .then(function (value) {
                    if (modal.hidden) return;
                    try {
                        content.textContent = JSON.stringify(JSON.parse(value), null, 2);
                    } catch (error) {
                        content.textContent = value;
                    }
                })
                .catch(function (error) {
                    if (!modal.hidden) content.textContent = error.message || '读取参数失败';
                });
            return;
        }
        if (event.target.closest('[data-admin-log-close]')) closeModal();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });
})();
</script>
