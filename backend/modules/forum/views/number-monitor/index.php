<?php

use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $lotteryType int */
/* @var $lotteryTypes array */
/* @var $dashboard array */
/* @var $isSuperAdmin bool */
/* @var $historyRetentionDays int */
/* @var $realPeriodCap int */
/* @var $ownerUid int */
/* @var $ownUid int */
/* @var $csrfToken string */

$this->title = '号码监控';
$stateJson = Json::htmlEncode($dashboard);
?>
<section class="number-monitor wrapper site-min-height"
         id="number-monitor"
         data-lottery-type="<?= (int)$lotteryType ?>"
         data-bet-enabled="<?= (int)$lotteryType === 8 ? '1' : '0' ?>"
         data-owner-uid="<?= (int)$ownerUid ?>"
         data-own-uid="<?= (int)$ownUid ?>"
         data-admin-view="<?= $isSuperAdmin ? '1' : '0' ?>"
         data-data-url="<?= Html::encode(Url::to(['/forum/number-monitor/data'])) ?>"
         data-heartbeat-url="<?= Html::encode(Url::to(['/forum/number-monitor/heartbeat'])) ?>"
         data-scheme-url="<?= Html::encode(Url::to(['/forum/number-monitor/scheme'])) ?>"
         data-history-url="<?= Html::encode(Url::to(['/forum/number-monitor/history'])) ?>"
         data-bet-settings-url="<?= Html::encode(Url::to(['/forum/number-monitor/bet-settings'])) ?>"
         data-update-bet-settings-url="<?= Html::encode(Url::to(['/forum/number-monitor/update-bet-settings'])) ?>"
         data-save-history-retention-url="<?= Html::encode(Url::to(['/forum/number-monitor/save-history-retention'])) ?>"
         data-create-url="<?= Html::encode(Url::to(['/forum/number-monitor/create'])) ?>"
         data-create-folder-url="<?= Html::encode(Url::to(['/forum/number-monitor/create-folder-scheme'])) ?>"
         data-toggle-url="<?= Html::encode(Url::to(['/forum/number-monitor/toggle'])) ?>"
         data-clear-url="<?= Html::encode(Url::to(['/forum/number-monitor/clear'])) ?>"
         data-delete-scheme-url="<?= Html::encode(Url::to(['/forum/number-monitor/delete-scheme'])) ?>"
         data-batch-export-url="<?= Html::encode(Url::to(['/forum/number-monitor/batch-export', 'embedded' => 1])) ?>"
         data-csrf="<?= Html::encode($csrfToken) ?>">
    <header class="nm-heading">
        <div>
            <h1>号码监控</h1>
            <div class="nm-live-line"><span class="nm-live-dot"></span><span id="nm-refresh-label">同步最新开奖</span><span class="nm-separator">·</span><span id="nm-current-issue">等待开奖</span></div>
        </div>
        <?php if ($isSuperAdmin): ?>
            <button type="button" class="nm-button nm-button-secondary nm-admin-batch-export" id="nm-open-batch-export"><i class="fa fa-magic" aria-hidden="true"></i> 批量过滤导出</button>
        <?php endif; ?>
        <?php if ($isSuperAdmin): ?>
            <label class="nm-owner-select">
                <span>监控账号</span>
                <select id="nm-owner" aria-label="查看监控账号">
                    <option value="0" <?= $ownerUid === 0 ? 'selected' : '' ?>>全部用户</option>
                    <option value="<?= (int)$ownUid ?>" <?= $ownerUid === $ownUid ? 'selected' : '' ?>>我的监控</option>
                    <?php foreach ($dashboard['owners'] as $owner): ?>
                        <?php if ((int)$owner['uid'] === $ownUid) continue; ?>
                        <option value="<?= (int)$owner['uid'] ?>" <?= $ownerUid === (int)$owner['uid'] ? 'selected' : '' ?>><?= Html::encode(($owner['username'] ?: 'UID ' . $owner['uid']) . ' · ' . $owner['scheme_count'] . ' 套') ?></option>
                    <?php endforeach; ?>
                    <?php if ($ownerUid > 0 && $ownerUid !== $ownUid && !in_array($ownerUid, array_map('intval', array_column($dashboard['owners'], 'uid')), true)): ?>
                        <option value="<?= (int)$ownerUid ?>" selected>UID <?= (int)$ownerUid ?></option>
                    <?php endif; ?>
                </select>
            </label>
        <?php endif; ?>
        <label class="nm-lottery-select">
            <span>彩种</span>
            <select id="nm-lottery-type" aria-label="选择彩种">
                <?php foreach ($lotteryTypes as $type => $label): ?>
                    <option value="<?= (int)$type ?>" <?= (int)$type === (int)$lotteryType ? 'selected' : '' ?>><?= Html::encode($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </header>

    <div class="nm-workspace">
        <main class="nm-main">
            <section class="nm-import-panel" aria-label="导入号码方案" <?= $ownerUid !== $ownUid ? 'hidden' : '' ?>>
                <div class="nm-import-head">
                    <div>
                        <h2>添加号码文件</h2>
                        <span class="nm-muted"><span id="nm-account-scheme-capacity"></span>每个 TXT 最多 25 套，每套最多 10,000 组（保留重复号码）</span>
                    </div>
                    <div class="nm-mobile-draws-action">
                        <button type="button" id="nm-mobile-draws-toggle" aria-label="查看最近开奖号" aria-controls="nm-draws-panel" aria-expanded="false">
                            <strong id="nm-floating-draw-code">----</strong><small>开奖</small>
                        </button>
                    </div>
                    <div class="nm-import-actions">
                        <button type="button" id="nm-pick-folder" class="nm-button nm-button-secondary"><i class="fa fa-folder-open-o" aria-hidden="true"></i> 添加文件夹</button>
                        <button type="button" id="nm-preview" class="nm-button nm-button-secondary" disabled>预览号码</button>
                        <button type="button" id="nm-create" class="nm-button nm-button-primary" disabled>开始监控</button>
                    </div>
                </div>
                <button type="button" class="nm-dropzone" id="nm-dropzone" aria-label="选择或拖入 TXT 文件">
                    <span class="nm-drop-icon"><i class="fa fa-file-text-o" aria-hidden="true"></i></span>
                    <span class="nm-drop-copy"><strong id="nm-file-name">拖入 TXT 文件或文件夹</strong><small id="nm-file-meta">单个 TXT 最多 2 MB</small></span>
                    <span class="nm-drop-browse">选择文件</span>
                </button>
                <input id="nm-file-input" type="file" accept=".txt,text/plain" hidden>
                <input id="nm-folder-input" type="file" webkitdirectory directory multiple hidden>
                <div class="nm-preview" id="nm-preview-list" hidden></div>
                <div id="nm-feedback" class="nm-feedback" role="status" aria-live="polite"></div>
            </section>

            <div class="nm-board-heading">
                <div><h2 id="nm-board-title">监控方案</h2><span id="nm-scheme-count" class="nm-count">0 套</span><span id="nm-monitor-period" class="nm-monitor-period">最新期号 --</span></div>
                <div class="nm-board-controls">
                    <div class="nm-color-switch" role="group" aria-label="中错颜色">
                        <button type="button" id="nm-color-red-black" aria-pressed="false" title="中红，错黑">红/黑</button>
                        <button type="button" id="nm-color-green-red" aria-pressed="true" title="中绿，错红">绿/红</button>
                    </div>
                    <div class="nm-view-switch" role="group" aria-label="监控方案显示模式">
                        <button type="button" id="nm-mode-compact" aria-pressed="true">紧凑</button>
                        <button type="button" id="nm-mode-detail" aria-pressed="false">详细</button>
                    </div>
                    <?php if ($ownerUid === $ownUid): ?>
                        <button type="button" id="nm-alert-settings" class="nm-alert-settings-button" aria-pressed="false" aria-label="提醒设置" title="设置颜色和声音提醒"><i class="fa fa-bell-o" aria-hidden="true"></i><span>提醒设置</span></button>
                        <span id="nm-alert-status" class="nm-alert-status" role="status" aria-live="polite">声音提醒关闭</span>
                    <?php endif; ?>
                    <button type="button" id="nm-wall-draws" class="nm-button nm-button-secondary" aria-controls="nm-draws-panel" aria-expanded="false">最近开奖</button>
                    <button type="button" id="nm-wall" class="nm-button nm-button-primary" aria-pressed="false" title="仅显示监控方案和最近开奖">大屏监控</button>
                    <button type="button" id="nm-fullscreen" class="nm-fullscreen-button" aria-label="全屏查看号码监控" title="全屏查看"><i class="fa fa-expand" aria-hidden="true"></i></button>
                    <span id="nm-sync-state" class="nm-sync-state">实时同步中</span>
                </div>
            </div>
            <?php if ($isSuperAdmin): ?>
                <div class="nm-retention-setting">
                    <label for="nm-history-retention-days">历史可查看</label>
                    <input type="number" id="nm-history-retention-days" min="1" max="3650" step="1" value="<?= (int)$historyRetentionDays ?>">
                    <span>天</span>
                    <button type="button" id="nm-save-history-retention">保存</button>
                    <small>超出范围的号码监控历史不再显示</small>
                    <span id="nm-retention-feedback" role="status" aria-live="polite"></span>
                </div>
                <details class="nm-admin-queue-guide">
                    <summary><i class="fa fa-tasks" aria-hidden="true"></i> 号码监控处理链路与队列</summary>
                    <div class="nm-admin-queue-guide-grid">
                        <div><strong>开奖状态计算</strong><code>common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob</code><span>queue_monitor · 共用命中查询、逐账号状态计算、批量写入</span></div>
                        <div><strong>投注状态推进</strong><code>common\service\jobs\number_monitor\ProcessNumberMonitorBetDrawJob</code><span>queue_monitor · 按 UID 汇总梯度状态耗时</span></div>
                        <div><strong>投注任务生成</strong><code>common\service\jobs\number_monitor\PlaceNumberMonitorBetJob</code><span>queue_monitor · 生成游戏记录和异常监控任务</span></div>
                        <div><strong>云端真实下注</strong><code>common\service\jobs\plan\UserTaskBetDispatchJob</code><span>queue_fast · 同一 UID FIFO 串行，其他 UID 并行</span></div>
                        <div><strong>本地电脑下注</strong><code>Lucky5 客户端</code><span>不在云端下注队列；由客户电脑拉取并执行</span></div>
                    </div>
                    <p class="nm-admin-queue-guide-note">账号毫秒数只统计该账号逐方案状态计算；整期耗时包含共用命中查询和批量写入，两者都不含排队等待。</p>
                </details>
                <div id="nm-account-performance" class="nm-account-performance" hidden></div>
            <?php endif; ?>
            <div class="nm-board-viewport">
                <div class="nm-board" id="nm-board" aria-live="polite"></div>
            </div>
            <div class="nm-scheme-menu" id="nm-scheme-menu" role="menu" hidden>
                <button type="button" id="nm-edit-scheme-settings" role="menuitem">修改投注设置</button>
                <button type="button" id="nm-delete-scheme" role="menuitem">删除</button>
            </div>
        </main>

        <aside class="nm-draws" id="nm-draws-panel" aria-label="最近开奖号码">
            <div class="nm-draws-heading"><div><h2>最近开奖</h2><span>近 30 期</span></div><i class="fa fa-history" aria-hidden="true"></i><button type="button" id="nm-mobile-draws-close" aria-label="关闭最近开奖"><i class="fa fa-times" aria-hidden="true"></i></button></div>
            <div id="nm-draw-list" class="nm-draw-list"></div>
        </aside>
    </div>
    <div class="nm-draws-backdrop" id="nm-draws-backdrop" hidden></div>
    <div class="nm-scheme-dialog" id="nm-scheme-dialog" hidden>
        <div class="nm-scheme-backdrop" data-close-scheme="1"></div>
        <section class="nm-scheme-panel" role="dialog" aria-modal="true" aria-labelledby="nm-scheme-title" tabindex="-1">
            <header class="nm-scheme-dialog-head">
                <div><h2 id="nm-scheme-title">方案号码</h2><p id="nm-scheme-summary"></p></div>
                <button type="button" id="nm-scheme-close" aria-label="关闭号码列表"><i class="fa fa-times" aria-hidden="true"></i></button>
            </header>
            <div class="nm-scheme-patterns" id="nm-scheme-patterns" aria-live="polite"></div>
            <footer class="nm-scheme-dialog-foot">
                <button type="button" id="nm-scheme-prev">上一页</button>
                <span id="nm-scheme-page"></span>
                <button type="button" id="nm-scheme-next">下一页</button>
                <button type="button" id="nm-scheme-last">尾页</button>
                <label id="nm-pattern-page-controls">每页 <select id="nm-scheme-page-size" aria-label="每页号码数量"><option value="100">100</option><option value="200">200</option><option value="400" selected>400</option><option value="1000">1000</option></select> 个</label>
            </footer>
        </section>
    </div>
    <div class="nm-import-config-dialog" id="nm-import-config-dialog" hidden>
        <div class="nm-import-config-backdrop" data-close-import-config="1"></div>
        <section class="nm-import-config-panel" role="dialog" aria-modal="true" aria-labelledby="nm-import-config-title" tabindex="-1">
            <header class="nm-import-config-header">
                <div class="nm-import-config-icon"><i class="fa fa-sliders" aria-hidden="true"></i></div>
                <div class="nm-import-config-heading">
                    <p id="nm-import-config-eyebrow" class="nm-import-config-eyebrow">监控方案设置</p>
                    <h2 id="nm-import-config-title">导入配置</h2>
                    <p id="nm-import-config-summary">确认识别结果，并设置监控方式</p>
                </div>
                <button type="button" id="nm-import-config-close" class="nm-import-config-close" aria-label="关闭设置">关闭</button>
            </header>
            <div class="nm-import-config-content">
                <section class="nm-config-section nm-bet-history-section" id="nm-bet-history-section" hidden aria-labelledby="nm-bet-history-title">
                    <div class="nm-config-section-heading">
                        <span class="nm-config-step">账</span>
                        <div><h3 id="nm-bet-history-title">逐期投注进度</h3><p>按期保存梯度、金额与盘口执行结果</p></div>
                    </div>
                    <div class="nm-bet-history-list" id="nm-bet-history-list"></div>
                </section>
                <section class="nm-config-section nm-config-mode-section" aria-labelledby="nm-config-mode-title">
                    <div class="nm-config-section-heading">
                        <span class="nm-config-step">01</span>
                        <div><h3 id="nm-config-mode-title">运行方式</h3><p>先选择本次导入的用途</p></div>
                    </div>
                    <div class="nm-config-mode-cards" role="radiogroup" aria-label="运行方式">
                        <label class="nm-config-mode-card selected" data-mode-card="monitor">
                            <input type="radio" name="nm-import-mode" value="monitor" checked>
                            <span class="nm-config-mode-symbol"><i class="fa fa-eye" aria-hidden="true"></i></span>
                            <span class="nm-config-mode-copy"><strong>仅监控</strong><small>逐期开奖，查看连中与连错</small></span>
                            <i class="fa fa-check-circle nm-config-mode-check" aria-hidden="true"></i>
                        </label>
                        <label class="nm-config-mode-card" data-mode-card="bet">
                            <input type="radio" name="nm-import-mode" value="bet">
                            <span class="nm-config-mode-symbol bet"><i class="fa fa-bolt" aria-hidden="true"></i></span>
                            <span class="nm-config-mode-copy"><strong>遗漏投注</strong><small>达到遗漏期数后按梯度执行</small></span>
                            <i class="fa fa-check-circle nm-config-mode-check" aria-hidden="true"></i>
                        </label>
                    </div>
                    <div id="nm-monitor-sound-fields" class="nm-monitor-sound-fields">
                        <label class="nm-monitor-sound-enable"><input id="nm-monitor-alert-enabled" type="checkbox"><span>仅监控声音提醒</span></label>
                        <label class="nm-monitor-sound-threshold"><span>连续错达到</span><input id="nm-monitor-alert-misses" type="number" min="1" max="10000" step="1" value="3"><b>期后提示</b></label>
                        <button type="button" id="nm-monitor-alert-test" class="nm-sound-test-button"><i class="fa fa-volume-up" aria-hidden="true"></i>试听</button>
                        <small id="nm-monitor-alert-feedback" role="status" aria-live="polite">仅监控和遗漏投注分别按各自条件提醒，不会改变投注设置。</small>
                    </div>
                </section>

                <div id="nm-bet-config-fields" class="nm-bet-config-fields" hidden>
                    <section class="nm-config-section" aria-labelledby="nm-config-trigger-title">
                        <div class="nm-config-section-heading">
                            <span class="nm-config-step">02</span>
                            <div><h3 id="nm-config-trigger-title">投注节奏</h3><p>每套号码独立跟踪遗漏与梯度</p></div>
                        </div>
                        <div class="nm-config-trigger-controls">
                            <label class="nm-config-check nm-config-continue"><input id="nm-bet-continue-after-ladder" type="checkbox"><span><strong>梯度走完仍未中时继续投注</strong><small>默认关闭，走完后暂停投注，监控继续</small></span></label>
                            <label class="nm-config-field nm-config-misses-field"><span>连续错满</span><span class="nm-config-input-wrap"><input id="nm-bet-trigger-misses" type="number" min="1" max="10000" step="1" value="1" inputmode="numeric"><b>期后启投</b></span></label>
                        </div>
                        <div class="nm-bet-sound-controls">
                            <label class="nm-bet-sound-follow"><input id="nm-bet-sound-follow-trigger" type="checkbox" checked><span>声音提醒跟随启投遗漏</span></label>
                            <label class="nm-bet-sound-threshold"><span>独立提醒</span><input id="nm-bet-sound-misses" type="number" min="1" max="10000" step="1" value="1" inputmode="numeric" disabled><b>期</b></label>
                            <button type="button" id="nm-bet-alert-test" class="nm-sound-test-button"><i class="fa fa-volume-up" aria-hidden="true"></i>试听</button>
                            <small id="nm-bet-alert-feedback" role="status" aria-live="polite">默认遗漏投注与启投期数相同；可取消勾选，单独设置声音提示期数。</small>
                        </div>
                        <label class="nm-config-field nm-config-ladder-field"><span>每期金额梯度</span><input id="nm-bet-ladder" type="text" inputmode="decimal" value="0.1-0.2-0.3" autocomplete="off" aria-describedby="nm-bet-ladder-help"><small id="nm-bet-ladder-help">用英文横杠分隔，每个号码每期金额</small></label>
                        <div id="nm-bet-ladder-preview" class="nm-bet-ladder-preview" aria-live="polite"></div>
                    </section>

                    <section class="nm-config-section" aria-labelledby="nm-config-execution-title">
                        <div class="nm-config-section-heading">
                            <span class="nm-config-step">03</span>
                            <div><h3 id="nm-config-execution-title">执行与方向</h3><p>真实投注按个人信息中的下注位置执行</p></div>
                        </div>
                        <div class="nm-config-grid nm-config-grid-two">
                            <fieldset class="nm-config-fieldset"><legend>执行模式</legend><div class="nm-execution-choice-grid" role="radiogroup" aria-label="执行模式"><label class="nm-execution-choice nm-execution-sim"><input type="radio" name="nm-bet-is-test" value="1" checked><span><strong><i class="fa fa-flask" aria-hidden="true"></i>模拟运行</strong><small>只写模拟记录，不提交盘口</small></span></label><label class="nm-execution-choice nm-execution-real"><input type="radio" name="nm-bet-is-test" value="0"><span><strong><i class="fa fa-bolt" aria-hidden="true"></i>真实下注</strong><small>满足触发条件后自动提交盘口</small></span></label></div></fieldset>
                            <fieldset class="nm-config-fieldset"><legend>投注方向</legend><div class="nm-config-segment" role="radiogroup" aria-label="投注方向"><label><input type="radio" name="nm-bet-direct" value="1" checked><span>正投</span></label><label><input type="radio" name="nm-bet-direct" value="2"><span>反投</span></label></div></fieldset>
                        </div>
                        <div id="nm-real-bet-window" class="nm-config-real-window" hidden>
                            <div class="nm-config-real-badge"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><span>已选择真实下注：达到遗漏条件后会自动提交实际注单。仅在设定时间窗内真实下单，时间窗外按模拟记录。</span></div>
                            <div class="nm-config-grid nm-config-grid-two">
                                <label class="nm-config-field"><span>真实投注开始</span><input id="nm-real-bet-start" type="time" value="00:00"></label>
                                <label class="nm-config-field"><span>真实投注结束</span><input id="nm-real-bet-end" type="time" value="23:59"></label>
                            </div>
                        </div>
                        <div class="nm-config-account-note"><i class="fa fa-link" aria-hidden="true"></i><span>盘口账号与客户端/云端执行方式沿用“个人信息”设置</span></div>
                    </section>

                    <section class="nm-config-section nm-config-filter-section">
                        <details class="nm-config-filter-details">
                            <summary class="nm-config-filter-summary">
                                <span class="nm-config-step">04</span>
                                <span class="nm-config-filter-heading-copy"><strong>号码筛选</strong><small>基于导入号码过滤，重复号码次数保持不变</small></span>
                                <span class="nm-config-filter-toggle"><i class="fa fa-filter" aria-hidden="true"></i>展开筛选条件<i class="fa fa-chevron-down nm-config-filter-chevron" aria-hidden="true"></i></span>
                            </summary>
                            <div class="nm-config-filter-content">
                            <div class="nm-config-filter-grid">
                                <label class="nm-config-field"><span>位置数字限制</span><input id="nm-filter-positions" type="text" placeholder="例：千位 012，百位 35" autocomplete="off"><small>按“千:012 百:35”填写，空白位置不筛选</small></label>
                                <label class="nm-config-field"><span>包含数字</span><input id="nm-filter-include-digits" type="text" maxlength="10" placeholder="例：135"><small>要求号码中包含这些数字</small></label>
                                <label class="nm-config-field"><span>排除数字</span><input id="nm-filter-exclude-digits" type="text" maxlength="10" placeholder="例：024"><small>号码中出现这些数字时排除</small></label>
                                <label class="nm-config-field"><span>和值范围</span><span class="nm-config-range"><input id="nm-filter-sum-min" type="number" min="0" max="36" placeholder="最小"><b>至</b><input id="nm-filter-sum-max" type="number" min="0" max="36" placeholder="最大"></span></label>
                                <?php foreach ([
                                    ['odd', '单数', '取单', '除单'],
                                    ['even', '双数', '取双', '除双'],
                                    ['big', '大数', '取大', '除大'],
                                    ['small', '小数', '取小', '除小'],
                                ] as [$filterKey, $filterLabel, $obtainLabel, $excludeLabel]): ?>
                                    <div class="nm-config-filter-mode" role="group" aria-label="<?= Html::encode($filterLabel) ?>">
                                        <span class="nm-config-filter-label"><?= Html::encode($filterLabel) ?></span>
                                        <div class="nm-config-filter-actions" role="group" aria-label="<?= Html::encode($filterLabel) ?>方式">
                                            <label class="nm-config-checkbox-option"><input type="checkbox" name="nm-filter-<?= Html::encode($filterKey) ?>-mode" value="2"><span><?= Html::encode($obtainLabel) ?></span></label>
                                            <label class="nm-config-checkbox-option"><input type="checkbox" name="nm-filter-<?= Html::encode($filterKey) ?>-mode" value="1"><span><?= Html::encode($excludeLabel) ?></span></label>
                                        </div>
                                        <div class="nm-config-filter-positions" role="group" aria-label="<?= Html::encode($filterLabel) ?>位置">
                                            <span>位置</span>
                                            <?php foreach ([1, 2, 3, 4] as $position): ?>
                                                <label class="nm-config-checkbox-option"><input type="checkbox" name="nm-filter-<?= Html::encode($filterKey) ?>-position" value="<?= $position ?>" checked><span><?= $position ?></span></label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <div class="nm-config-recent-draws" role="group" aria-label="最近开奖过滤">
                                    <span class="nm-config-filter-label">排除最近开奖</span>
                                    <div class="nm-config-segment nm-config-filter-segment" role="group" aria-label="排除期数">
                                        <?php foreach ([1, 2, 3] as $drawCount): ?>
                                            <label><input type="checkbox" name="nm-filter-recent-draws" value="<?= $drawCount ?>"><span><?= $drawCount ?>期</span></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="nm-config-type-grid" role="group" aria-label="号码类型筛选">
                                <?php foreach ([
                                    ['2', '双重'], ['3', '三重'], ['4', '四重'], ['22', '双双重'],
                                    ['2b', '两兄弟'], ['22b', '双两兄弟'], ['3b', '三兄弟'], ['4b', '四兄弟'],
                                    ['3n-2b', '三现'], ['4s', '四双'],
                                ] as [$typeKey, $typeLabel]): ?>
                                    <div class="nm-config-type-field" role="group" aria-label="<?= Html::encode($typeLabel) ?>">
                                        <span class="nm-config-type-label"><?= Html::encode($typeLabel) ?></span>
                                        <div class="nm-config-type-options" role="group" aria-label="<?= Html::encode($typeLabel) ?>筛选">
                                            <label><input type="checkbox" name="nm-filter-type-<?= Html::encode($typeKey) ?>" value="1"><span>取</span></label>
                                            <label><input type="checkbox" name="nm-filter-type-<?= Html::encode($typeKey) ?>" value="0"><span>除</span></label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="nm-config-filter-note"><i class="fa fa-info-circle" aria-hidden="true"></i>位置编号：1千、2百、3十、4个。大数为5–9，小数为0–4。筛选会减少投注组数，重复号码仍按原次数投注。</p>
                            </div>
                        </details>
                    </section>

                    <section class="nm-config-section" aria-labelledby="nm-config-risk-title">
                        <div class="nm-config-section-heading">
                            <span class="nm-config-step">05</span>
                            <div><h3 id="nm-config-risk-title">止盈止损与限额</h3><p>触发后只暂停投注，号码监控继续运行</p></div>
                        </div>
                        <div class="nm-config-single-risk-row">
                            <label class="nm-config-inline-limit"><span>单套止盈</span><span class="nm-config-input-wrap"><input id="nm-stop-profit" type="number" min="0" step="0.01" value="100000"><b>元</b></span></label>
                            <label class="nm-config-inline-limit"><span>单套止损</span><span class="nm-config-input-wrap"><input id="nm-stop-loss" type="number" min="0" step="0.01" value="100000"><b>元</b></span></label>
                        </div>
                        <details class="nm-config-group-risk"><summary>设置整体止盈止损</summary><div class="nm-config-single-risk-row nm-config-group-risk-row"><label class="nm-config-inline-limit"><span>整体止盈</span><span class="nm-config-input-wrap"><input id="nm-group-stop-profit" type="number" min="0" step="0.01" placeholder="不设置"><b>元</b></span></label><label class="nm-config-inline-limit"><span>整体止损</span><span class="nm-config-input-wrap"><input id="nm-group-stop-loss" type="number" min="0" step="0.01" placeholder="不设置"><b>元</b></span></label></div></details>
                        <label class="nm-config-cap"><span><i class="fa fa-lock" aria-hidden="true"></i>真实投注每期上限</span><span class="nm-config-cap-input"><b>¥</b><input id="nm-real-period-cap" type="number" min="1" max="1000000000" step="1" value="<?= (int)$realPeriodCap ?>" inputmode="numeric"></span><small>账号级总额；保存此项会同步调整该账号号码监控的每期上限，超限将跳过当期</small></label>
                    </section>
                </div>
            </div>
            <footer class="nm-import-config-footer">
                <span id="nm-import-config-feedback" role="status" aria-live="polite"></span>
                <button type="button" id="nm-import-config-cancel" class="nm-button nm-button-secondary">返回</button>
                <button type="button" id="nm-import-config-submit" class="nm-button nm-button-primary"><i class="fa fa-check" aria-hidden="true"></i>开始监控</button>
            </footer>
        </section>
    </div>
    <div class="nm-batch-export-dialog" id="nm-batch-export-dialog" hidden>
        <div class="nm-batch-export-backdrop" data-close-batch-export="1"></div>
        <section class="nm-batch-export-panel" role="dialog" aria-modal="true" aria-label="号码批量过滤与导出">
            <header class="nm-batch-export-modal-head"><div><span>ADMIN TOOL · LUCKY 5</span><strong>号码批量过滤与导出</strong></div><button type="button" id="nm-close-batch-export" aria-label="关闭"><i class="fa fa-times" aria-hidden="true"></i></button></header>
            <iframe id="nm-batch-export-frame" title="号码批量过滤与导出"></iframe>
        </section>
    </div>
    <?php if ($ownerUid === $ownUid): ?>
        <div class="nm-alert-dialog" id="nm-alert-dialog" hidden>
            <div class="nm-alert-backdrop" data-close-alert="1"></div>
            <section class="nm-alert-panel" role="dialog" aria-modal="true" aria-labelledby="nm-alert-title" tabindex="-1">
                <header class="nm-alert-header">
                    <div class="nm-alert-icon"><i class="fa fa-bell" aria-hidden="true"></i></div>
                    <div><h2 id="nm-alert-title">提醒设置</h2><p>仅保存在本浏览器，按账号和彩种区分。不会修改投注设置。</p></div>
                    <button type="button" id="nm-alert-close" aria-label="关闭提醒设置"><i class="fa fa-times" aria-hidden="true"></i></button>
                </header>
                <div class="nm-alert-content">
                    <label class="nm-alert-enable"><input type="checkbox" id="nm-alert-enabled"><span><strong>声音总开关</strong><small>关闭后仍会标色。响铃受下方套数和文件开关控制。</small></span></label>
                    <div id="nm-turn-settings" hidden>
                        <strong>中错转换提醒</strong>
                        <p>只在后一段刚达到指定期数时标色。点击色块可换色，当期是否响铃以该行设置为准。</p>
                        <?php foreach ([1 => ['错', '中'], 2 => ['中', '错']] as $target => [$before, $after]): ?>
                            <div class="nm-turn-rule" data-target="<?= $target ?>" role="group" aria-label="<?= $before ?>转<?= $after ?>">
                                <label><input type="checkbox" class="nm-turn-on" aria-label="开启<?= $before ?>转<?= $after ?>">连<?= $before ?>至少</label>
                                <label><input type="number" class="nm-turn-before" min="1" max="10000" step="1" inputmode="numeric" aria-label="连<?= $before ?>至少期数">期</label>
                                <label>再<?= $after ?><input type="number" class="nm-turn-after" min="1" max="10000" step="1" inputmode="numeric" aria-label="再<?= $after ?>期数">期</label>
                                <div class="nm-turn-options">
                                    <input type="color" class="nm-turn-color" aria-label="<?= $before ?>转<?= $after ?>颜色">
                                    <label><input type="checkbox" class="nm-turn-sound">响铃</label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <label class="nm-turn-legacy"><input type="checkbox" id="nm-alert-legacy" checked>同时保留原有遗漏响铃</label>
                    </div>
                    <div class="nm-alert-thresholds">
                        <label><span>仅监控错达到</span><span><input type="number" id="nm-alert-monitor-misses" min="1" max="10000" step="1" value="3"><b>期</b></span></label>
                        <label><span>同时至少</span><span><input type="number" id="nm-alert-min-count" min="1" max="10000" step="1" value="1"><b>套</b></span></label>
                    </div>
                    <p class="nm-alert-bet-note">遗漏投注的提示期数在每套投注设置中单独配置；转换提醒按上方设置。</p>
                    <div class="nm-alert-file-heading"><strong>参与响铃的文件</strong><small>静音不影响标色，暂停监控则不提醒</small></div>
                    <div class="nm-alert-file-list" id="nm-alert-file-list"></div>
                    <div id="nm-alert-notification-status" class="nm-alert-feedback" role="status" aria-live="polite"></div>
                </div>
                <div id="nm-alert-feedback" class="nm-alert-feedback" role="status" aria-live="polite"></div>
                <footer class="nm-alert-footer">
                    <button type="button" id="nm-alert-test" class="nm-button nm-button-secondary"><i class="fa fa-volume-up" aria-hidden="true"></i> 试听并启用声音</button>
                    <button type="button" id="nm-alert-notification" class="nm-button nm-button-secondary"><i class="fa fa-desktop" aria-hidden="true"></i> 开启桌面通知</button>
                    <span></span>
                    <button type="button" id="nm-alert-cancel" class="nm-button nm-button-secondary">取消</button>
                    <button type="button" id="nm-alert-save" class="nm-button nm-button-primary">保存设置</button>
                </footer>
            </section>
        </div>
    <?php endif; ?>
</section>

<style>
.number-monitor{--nm-ink:#192b37;--nm-muted:#73838a;--nm-line:#dce4e6;--nm-paper:#fff;--nm-ground:#f2f6f5;--nm-teal:#168982;--nm-hit:#17835b;--nm-miss:#bb3838;color:var(--nm-ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;padding:22px 20px 36px;background:var(--nm-ground);min-height:calc(100vh - 74px)}
.number-monitor *{box-sizing:border-box;letter-spacing:0}
.nm-heading,.nm-heading>div,.nm-live-line,.nm-lottery-select,.nm-import-head,.nm-import-actions,.nm-dropzone,.nm-board-heading,.nm-board-heading>div,.nm-draws-heading,.nm-draws-heading>div,.nm-file-actions,.nm-file-title,.nm-scheme-head{display:flex;align-items:center}
.nm-heading{justify-content:space-between;gap:20px;margin:0 0 18px}.nm-heading>div{display:block}.nm-eyebrow{margin:0 0 5px;color:var(--nm-teal);font-size:11px;font-weight:700;text-transform:uppercase}.nm-heading h1{margin:0;color:var(--nm-ink);font-size:25px;font-weight:700;line-height:1.25}.nm-live-line{gap:8px;margin-top:8px;color:var(--nm-muted);font-size:12px}.nm-live-dot{width:8px;height:8px;border-radius:50%;background:#2c9b76;box-shadow:0 0 0 3px rgba(44,155,118,.12)}.nm-separator{color:#a5b0b4}.nm-lottery-select{gap:10px;color:var(--nm-muted);font-size:12px}.nm-lottery-select select{min-width:136px;height:36px;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);color:var(--nm-ink);padding:0 30px 0 10px;font-size:13px}
.nm-workspace{display:grid;grid-template-columns:minmax(0,1fr) 270px;align-items:start;gap:16px}.nm-main{min-width:0}.nm-import-panel,.nm-draws{border:1px solid var(--nm-line);border-radius:8px;background:var(--nm-paper)}.nm-import-panel{padding:16px}.nm-import-head{justify-content:space-between;gap:16px;margin-bottom:12px}.nm-import-head h2,.nm-board-heading h2,.nm-draws-heading h2{margin:0;font-size:15px;font-weight:700;color:var(--nm-ink)}.nm-muted,.nm-draws-heading span{color:var(--nm-muted);font-size:11px}.nm-import-head .nm-muted{display:block;margin-top:4px}.nm-import-actions{gap:8px}.nm-button{height:34px;border:1px solid transparent;border-radius:5px;padding:0 13px;font-size:12px;font-weight:650;cursor:pointer;transition:background .15s,border-color .15s}.nm-button:disabled{cursor:not-allowed;opacity:.45}.nm-admin-batch-export{display:inline-flex;align-items:center;gap:6px;text-decoration:none;white-space:nowrap}.nm-button-primary{background:var(--nm-teal);color:#fff}.nm-button-primary:hover:not(:disabled){background:#11736e}.nm-button-secondary{border-color:var(--nm-line);background:#fff;color:var(--nm-ink)}.nm-button-secondary:hover:not(:disabled){background:#f5f8f8}
.nm-dropzone{width:100%;min-height:62px;gap:12px;border:1px dashed #b9cbca;border-radius:6px;background:#f8fbfa;padding:9px 12px;text-align:left;cursor:pointer}.nm-dropzone.dragging{border-color:var(--nm-teal);background:#edf8f6}.nm-drop-icon{display:grid;flex:0 0 38px;width:38px;height:38px;place-items:center;border-radius:6px;background:#e7f3f1;color:var(--nm-teal);font-size:16px}.nm-drop-copy{display:block;min-width:0;flex:1}.nm-drop-copy strong,.nm-drop-copy small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.nm-drop-copy strong{font-size:12px;color:var(--nm-ink)}.nm-drop-copy small{margin-top:4px;color:var(--nm-muted);font-size:11px}.nm-drop-browse{border-left:1px solid var(--nm-line);padding:5px 3px 5px 12px;color:var(--nm-teal);font-size:12px;font-weight:650;white-space:nowrap}.nm-preview{max-height:180px;overflow:auto;margin-top:10px;border-top:1px solid var(--nm-line);padding-top:8px}.nm-preview-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:7px 2px;border-bottom:1px solid #edf1f2;font-size:11px}.nm-preview-row strong{font-weight:650}.nm-preview-row span{overflow:hidden;color:var(--nm-muted);text-overflow:ellipsis;white-space:nowrap}.nm-preview-row em{color:var(--nm-teal);font-style:normal;white-space:nowrap}.nm-feedback{min-height:0;color:var(--nm-muted);font-size:11px}.nm-feedback:not(:empty){padding-top:8px}.nm-feedback.error{color:#b43636}.nm-feedback.success{color:#167a61}
.nm-board-heading{justify-content:space-between;margin:20px 2px 10px}.nm-board-heading>div{gap:9px}.nm-count{color:var(--nm-muted);font-size:11px}.nm-sync-state{color:var(--nm-muted);font-size:11px}.nm-sync-state.error{color:#b43636}.nm-board-viewport{overflow-x:auto;padding-bottom:10px;scrollbar-color:#bdcbcd transparent;scrollbar-width:thin}.nm-board{display:flex;align-items:stretch;gap:12px;min-height:300px}.nm-empty{display:grid;width:100%;min-height:240px;place-items:center;border:1px dashed #cbd6d7;border-radius:8px;color:var(--nm-muted);font-size:12px}.nm-empty strong{display:block;margin-bottom:6px;color:#50616a;font-size:13px}.nm-file-column{flex:0 0 252px;width:252px;min-height:292px;overflow:hidden;border:1px solid var(--nm-line);border-radius:8px;background:var(--nm-paper)}.nm-file-top{display:flex;align-items:flex-start;justify-content:space-between;gap:9px;padding:12px;border-bottom:1px solid var(--nm-line);background:#fafcfc}.nm-file-title{min-width:0;gap:8px}.nm-file-mark{display:grid;flex:0 0 28px;width:28px;height:28px;place-items:center;border-radius:5px;background:#e8f3f1;color:var(--nm-teal);font-size:12px}.nm-file-title strong{display:block;max-width:138px;overflow:hidden;color:var(--nm-ink);font-size:12px;text-overflow:ellipsis;white-space:nowrap}.nm-file-title small{display:block;margin-top:3px;color:var(--nm-muted);font-size:10px}.nm-file-actions{gap:5px}.nm-file-actions button{height:27px;border:1px solid var(--nm-line);border-radius:4px;background:white;color:#45555d;padding:0 7px;font-size:10px;cursor:pointer}.nm-file-actions button:hover{border-color:#9eaeaf;background:#f5f8f8}.nm-file-actions button[data-action="clear"]{color:#a43434}.nm-file-paused{padding:5px 12px;border-bottom:1px solid var(--nm-line);background:#f5f6f6;color:var(--nm-muted);font-size:10px}.nm-scheme-list{display:grid;align-content:start;gap:8px;padding:9px}.nm-scheme{border:1px solid #e6ebec;border-radius:6px;background:#fff;padding:9px}.nm-scheme-head{justify-content:space-between;gap:7px}.nm-scheme-head strong{overflow:hidden;color:var(--nm-ink);font-size:11px;font-weight:650;text-overflow:ellipsis;white-space:nowrap}.nm-streak{flex:0 0 auto;min-width:66px;padding:5px 7px;border-radius:4px;color:#fff;text-align:center;font-size:11px;font-weight:700;line-height:1.1}.nm-streak.hit{background:var(--nm-hit)}.nm-streak.miss{background:var(--nm-miss)}.nm-streak.none{background:#e9eff0;color:#617179}.nm-scheme-sample{overflow:hidden;margin-top:7px;color:var(--nm-muted);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:10px;text-overflow:ellipsis;white-space:nowrap}.nm-scheme-meta{margin-top:5px;color:#89969a;font-size:10px}.nm-file-column.paused .nm-scheme{opacity:.66}
.nm-color-switch{display:inline-flex;overflow:hidden;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper)}.nm-color-switch button{height:28px;border:0;background:transparent;color:var(--nm-muted);padding:0 7px;font-size:10px;cursor:pointer;white-space:nowrap}.nm-color-switch button[aria-pressed="true"]{background:#e8f0ff;color:#2455c9;font-weight:700}.number-monitor.nm-color-red-black{--nm-hit:#c62828;--nm-miss:#171717}
.nm-draws{position:sticky;top:10px;overflow:hidden}.nm-draws-heading{justify-content:space-between;padding:14px;border-bottom:1px solid var(--nm-line)}.nm-draws-heading span{display:block;margin-top:4px}.nm-draws-heading>i{color:#829297;font-size:15px}.nm-draw-list{max-height:calc(100vh - 240px);overflow-y:auto}.nm-draw-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:center;padding:9px 14px;border-bottom:1px solid #edf1f2}.nm-draw-row:last-child{border-bottom:0}.nm-draw-row.latest{background:#f0f7f6}.nm-draw-issue{display:block;color:var(--nm-ink);font-size:11px;font-weight:650}.nm-draw-time{display:block;margin-top:3px;color:#91a0a3;font-size:10px}.nm-draw-code{color:#8f3434;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:15px;font-weight:750;letter-spacing:1px!important}.nm-draw-empty{padding:28px 12px;color:var(--nm-muted);font-size:11px;text-align:center}
@media(max-width:1050px){.nm-workspace{grid-template-columns:minmax(0,1fr) 230px;gap:12px}.nm-file-column{flex-basis:230px;width:230px}}
@media(max-width:760px){.number-monitor{padding:16px 12px 28px}.nm-heading{align-items:flex-start}.nm-heading h1{font-size:21px}.nm-lottery-select{align-items:flex-start;flex-direction:column;gap:4px}.nm-lottery-select select{min-width:116px}.nm-workspace{grid-template-columns:minmax(0,1fr)}.nm-import-panel{padding:12px}.nm-import-head{align-items:flex-start;flex-direction:column}.nm-import-actions{width:100%}.nm-import-actions .nm-button{flex:1}.nm-draws{position:static}.nm-draw-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));max-height:270px}.nm-draw-row{padding:8px 10px}.nm-file-column{flex-basis:232px;width:232px}.nm-board{min-height:250px}}
.nm-sync-state.pending{color:#a77a1e}
.number-monitor{--nm-ink:#142038;--nm-muted:#728198;--nm-line:#dce7f0;--nm-teal:#315efb;background:radial-gradient(ellipse at 4% 0%,#dceef8 0,transparent 44%),radial-gradient(ellipse at 95% 8%,#e9eaf8 0,transparent 42%),#f2f7fb;border-radius:18px}
.nm-heading{padding:20px 22px;border:1px solid var(--nm-line);border-radius:16px;background:linear-gradient(120deg,#fff,#f4f8fc);box-shadow:0 12px 32px rgba(54,91,128,.06)}
.nm-import-panel,.nm-draws,.nm-file-column{border-radius:14px;box-shadow:0 10px 28px rgba(54,91,128,.05)}
.nm-file-top{display:grid;grid-template-columns:minmax(0,1fr);gap:10px}.nm-file-title strong{max-width:185px}.nm-file-actions{justify-content:flex-end}.nm-file-actions button{min-width:55px;border-radius:7px}
.nm-dropzone{border-radius:10px;background:#f8fbff}.nm-button{border-radius:8px}.nm-scheme{border-radius:9px}.nm-streak{border-radius:7px}
.number-monitor button:focus-visible,.number-monitor select:focus-visible{outline:2px solid var(--nm-teal);outline-offset:2px}
@media(max-width:760px){.number-monitor{border-radius:0}.nm-heading{padding:16px}.nm-file-title strong{max-width:170px}}
@media(prefers-reduced-motion:reduce){.nm-button{transition:none}}
#nm-file-input,#nm-folder-input{display:none!important}
.nm-draw-row{gap:6px;padding:9px 12px}
.nm-draw-issue{overflow:hidden;font-size:13px;text-overflow:ellipsis;white-space:nowrap}
.nm-draw-code{font-size:17px;letter-spacing:.14em!important;padding-left:.14em}
@media(max-width:760px){.nm-draw-row{gap:5px;padding:8px}.nm-draw-issue{font-size:12px}.nm-draw-code{font-size:16px;letter-spacing:.1em!important;padding-left:.1em}}
@media(max-width:760px){.nm-live-line{flex-wrap:wrap;gap:4px 6px}.nm-live-line>span{flex:0 0 auto;white-space:nowrap}}
.nm-scheme{display:block;width:100%;text-align:left;font:inherit;cursor:pointer}.nm-scheme:hover{border-color:var(--nm-teal);box-shadow:0 4px 12px rgba(54,91,128,.1)}.nm-scheme:focus-visible{outline:2px solid var(--nm-teal);outline-offset:2px}.nm-scheme-meta{display:flex;justify-content:space-between;gap:6px}.nm-scheme-open-hint{flex:none;color:var(--nm-teal)}
.nm-scheme-dialog{position:fixed;inset:0;z-index:2000;display:flex;align-items:center;justify-content:center;padding:16px}.nm-scheme-dialog[hidden]{display:none}.nm-scheme-backdrop{position:absolute;inset:0;background:rgba(12,28,45,.62)}.nm-scheme-panel{position:relative;display:flex;flex-direction:column;width:min(680px,100%);max-height:min(80vh,760px);overflow:hidden;border:1px solid var(--nm-line);border-radius:16px;background:var(--nm-paper);color:var(--nm-ink);box-shadow:0 22px 64px rgba(12,28,45,.2)}.nm-scheme-dialog-head,.nm-scheme-dialog-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 18px}.nm-scheme-dialog-head{border-bottom:1px solid var(--nm-line)}.nm-scheme-dialog-head h2{margin:0;font-size:18px;color:var(--nm-ink)}.nm-scheme-dialog-head p{margin:5px 0 0;color:var(--nm-muted);font-size:12px}.nm-scheme-dialog-head button,.nm-scheme-dialog-foot button{border:1px solid var(--nm-line);border-radius:8px;background:var(--nm-paper);color:var(--nm-ink);cursor:pointer}.nm-scheme-dialog-head button{width:34px;height:34px}.nm-scheme-dialog-foot{border-top:1px solid var(--nm-line);font-size:12px;color:var(--nm-muted)}.nm-scheme-dialog-foot button{min-height:36px;padding:0 12px}.nm-scheme-dialog-foot button:disabled{opacity:.45;cursor:not-allowed}.nm-scheme-patterns{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));align-content:start;gap:8px;min-height:120px;overflow-y:auto;padding:16px 18px}.nm-scheme-patterns .nm-pattern{display:flex;justify-content:space-between;gap:5px;border:1px solid var(--nm-line);border-radius:7px;background:var(--nm-ground);padding:7px 9px;font:600 13px ui-monospace,SFMono-Regular,Menlo,monospace}.nm-pattern-count{color:var(--nm-muted);font-size:11px}.nm-scheme-patterns .nm-scheme-message{grid-column:1/-1;color:var(--nm-muted);font-size:13px}
@media(max-width:760px){.nm-scheme-panel{max-height:85vh}.nm-scheme-patterns{grid-template-columns:repeat(auto-fill,minmax(86px,1fr));padding:12px}.nm-scheme-dialog-head,.nm-scheme-dialog-foot{padding:12px}}
.nm-dialog-open{overflow:hidden}
.number-monitor{box-sizing:border-box}
@media(max-width:760px){.nm-heading{flex-direction:column;align-items:stretch}.nm-lottery-select{flex-direction:row;align-items:center}.nm-import-head{align-items:stretch}}
.nm-preview-row{width:100%;border:0;border-bottom:1px solid var(--nm-line);background:transparent;color:var(--nm-ink);text-align:left;cursor:pointer}
.nm-preview-row:hover,.nm-preview-row:focus-visible{background:var(--nm-ground)}
.nm-preview-row em{align-self:center}
.nm-scheme-panel{width:min(800px,100%);max-height:min(84vh,800px)}
.nm-scheme-patterns{grid-template-columns:repeat(auto-fill,minmax(78px,1fr));gap:6px;padding:12px 14px}
.nm-scheme-patterns .nm-pattern{min-width:0;padding:6px 7px;font-size:12px}
.nm-scheme-head strong{min-width:0;flex:1}
.nm-scheme-sample{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;max-height:3em;line-height:1.5;overflow:hidden;white-space:normal;overflow-wrap:anywhere;text-overflow:ellipsis}
.nm-scheme-meta>span:first-child{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nm-import-head>.nm-mobile-draws-action,#nm-mobile-draws-close{display:none}
@media(max-width:760px){
    .nm-import-head{display:grid;grid-template-columns:minmax(0,1fr) 62px;align-items:start;gap:10px}
    .nm-import-head>.nm-mobile-draws-action{display:block;grid-column:2;grid-row:1;justify-self:end}
    .nm-import-actions{grid-column:1/-1}
    .nm-mobile-draws-action button,#nm-mobile-draws-close{display:grid;place-content:center;gap:2px;width:62px;height:62px;border:1px solid #cbd9ef;border-radius:50%;background:#fff;color:#315efb;box-shadow:0 8px 24px rgba(32,61,105,.2);cursor:pointer}
    .nm-mobile-draws-action button strong{font:700 14px ui-monospace,SFMono-Regular,Menlo,monospace;line-height:1}
    .nm-mobile-draws-action button small{font-size:9px;line-height:1}
    .nm-file-column{flex:0 0 min(300px,calc(100vw - 40px));width:min(300px,calc(100vw - 40px))}
    .nm-scheme-list{grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;padding:7px}
    .nm-scheme{min-width:0;padding:7px}
    .nm-scheme-head{gap:4px;align-items:flex-start}
    .nm-scheme-title{min-width:0;font-size:10px}
    .nm-streak-button{min-width:0;padding:4px 5px;font-size:10px}
    .nm-scheme-sample{font-size:9px}
    .nm-scheme-meta{font-size:9px}
    .nm-scheme-patterns{grid-template-columns:repeat(auto-fill,minmax(68px,1fr));gap:5px;padding:10px}
    .nm-scheme-patterns .nm-pattern{padding:6px;font-size:11px}
    .nm-draws{display:none}
    .number-monitor.nm-mobile-draws-open .nm-draws{position:fixed;top:50%;left:50%;z-index:2001;display:block;width:min(420px,calc(100vw - 28px));max-height:85vh;max-height:85dvh;transform:translate(-50%,-50%);box-shadow:0 22px 64px rgba(12,28,45,.22)}
    .nm-draws-heading>i{display:none}
    .nm-draws-backdrop:not([hidden]){position:fixed;inset:0;z-index:2000;background:rgba(12,28,45,.62)}
    .nm-draw-list{display:block;max-height:70vh;max-height:70dvh;overflow-y:auto}
    .nm-draw-row{padding:10px 14px}
}
.nm-scheme-panel{display:grid;grid-template-rows:auto minmax(0,1fr) auto;height:min(84vh,800px);max-height:calc(100vh - 32px)}
.nm-scheme-patterns{min-height:0}
.nm-scheme-patterns.nm-history-list{display:block}
.nm-scheme-panel.nm-history-mode{width:min(540px,100%);height:min(74vh,700px)}
.nm-retention-setting{display:flex;align-items:center;flex-wrap:wrap;gap:7px;margin:0 1px 8px;padding:7px 10px;border:1px solid var(--nm-line);border-radius:7px;background:var(--nm-paper);color:var(--nm-ink);font-size:11px}
.nm-retention-setting input{width:72px;height:28px;border:1px solid var(--nm-line);border-radius:5px;background:var(--nm-paper);color:var(--nm-ink);padding:0 7px;font:inherit}
.nm-retention-setting button{height:28px;border:1px solid var(--nm-line);border-radius:5px;background:var(--nm-ground);color:var(--nm-ink);padding:0 10px;font:inherit;cursor:pointer}
.nm-retention-setting button:disabled{opacity:.55;cursor:wait}
.nm-retention-setting small{color:var(--nm-muted)}
.nm-retention-feedback.success{color:#15774e}
.nm-retention-feedback.error{color:#ad3434}
.nm-history-row{display:grid;grid-template-columns:minmax(0,1fr) 80px 62px;align-items:center;gap:12px;width:min(100%,440px);min-height:48px;margin-inline:auto;border-bottom:1px solid var(--nm-line);padding:8px 3px}
.nm-history-issue{display:grid;gap:2px;min-width:0;overflow:hidden;color:var(--nm-ink);font-size:15px;font-weight:600;text-overflow:ellipsis;white-space:nowrap}
.nm-history-time{color:var(--nm-muted);font-size:11px;font-weight:500;line-height:1.2}
.nm-history-code{color:var(--nm-muted);font:600 16px ui-monospace,SFMono-Regular,Menlo,monospace;text-align:center;letter-spacing:.08em!important}
.nm-history-status{min-width:54px;justify-self:end;border-radius:5px;padding:5px 7px;text-align:center;font-size:14px;font-weight:700}
.nm-history-status.hit{background:#e5f5ee;color:#15774e}
.nm-history-status.miss{background:#fdecec;color:#ad3434}
.nm-history-status.none{background:#eef1f4;color:#687581}
.nm-scheme-panel .nm-scheme-dialog-foot{min-height:62px}
.nm-scheme-title,.nm-scheme-view,.nm-streak-button{border:0;background:transparent;color:inherit;cursor:pointer;font:inherit}
.nm-scheme-title{min-width:0;flex:1;padding:0;text-align:left;color:var(--nm-ink);font-size:11px;font-weight:650}
.nm-streak-button{flex:none;padding:0}
.nm-streak-button .nm-streak{display:block;min-width:62px}
.nm-scheme-view{display:block;width:100%;min-width:0;padding:0;text-align:left}
.nm-scheme-title:focus-visible,.nm-scheme-view:focus-visible,.nm-streak-button:focus-visible{outline:2px solid var(--nm-teal);outline-offset:2px}
.nm-history-row:last-child{border-bottom:0}
@media(max-width:760px){
    .nm-file-column{flex-basis:150px;width:150px;min-height:0}
    .nm-file-top{gap:7px;padding:8px}
    .nm-file-title{gap:6px}
    .nm-file-title strong{max-width:100px}
    .nm-file-actions{gap:4px}
    .nm-file-actions button{min-width:0;height:25px;padding:0 6px;font-size:9px}
    .nm-scheme-list{grid-template-columns:minmax(0,1fr);gap:5px;padding:6px}
    .nm-scheme{padding:6px}
    .nm-scheme-head{gap:3px}
    .nm-scheme-title{font-size:10px}
    .nm-streak-button .nm-streak{min-width:50px;font-size:10px}
    .nm-scheme-sample{margin-top:5px;font-size:9px}
    .nm-scheme-meta{margin-top:4px;font-size:9px}
}
@media(max-width:760px){.nm-scheme-panel{height:min(84dvh,800px);max-height:calc(100dvh - 32px)}.nm-scheme-panel.nm-history-mode{height:min(78dvh,680px)}.nm-history-row{grid-template-columns:minmax(0,1fr) 70px 54px;gap:8px}.nm-history-time{font-size:10px}.nm-retention-setting small{flex-basis:100%}}
.number-monitor{padding:10px 12px 18px}
.nm-heading{gap:8px;margin-bottom:8px;padding:8px 12px;border-radius:8px}
.nm-heading{position:sticky;top:56px;z-index:30;background:linear-gradient(120deg,rgba(255,255,255,.98),rgba(244,248,252,.98));box-shadow:0 6px 16px rgba(54,91,128,.08);backdrop-filter:blur(8px)}
.nm-heading h1{font-size:20px}
.nm-live-line{gap:5px;margin-top:2px;font-size:11px}
.nm-lottery-select select{min-width:110px;height:30px}
.nm-workspace{gap:10px}
.nm-import-panel{padding:8px 10px;border-radius:8px}
.nm-import-head{gap:8px;margin-bottom:5px}
.nm-import-head .nm-muted{margin-top:2px;font-size:10px}
.nm-import-actions{gap:6px}
.nm-import-actions .fa{margin-right:4px}
.nm-button{height:30px;padding:0 9px}
.nm-dropzone{min-height:38px;gap:8px;padding:4px 8px}
.nm-drop-icon{flex-basis:25px;width:25px;height:25px;font-size:12px}
.nm-drop-copy small{margin-top:1px;font-size:10px}
.nm-drop-browse{font-size:11px}
.nm-preview{max-height:160px;margin-top:6px;padding-top:4px}
.nm-preview-row{padding:5px 2px;font-size:12px}
.nm-board-heading{margin:9px 1px 5px}
.nm-board-viewport{padding-bottom:4px}
.nm-board{width:100%;gap:5px;min-height:0}
.nm-file-column{flex:0 0 max(98px,calc(10% - 4.5px));width:max(98px,calc(10% - 4.5px));min-height:0;border-radius:6px}
.nm-file-top{display:grid;grid-template-columns:minmax(0,1fr);gap:2px;padding:4px}
.nm-file-title{min-width:0;gap:0}
.nm-file-mark{display:none}
.nm-file-title>div{display:flex;align-items:center;gap:3px;min-width:0;width:100%}
.nm-file-title strong{flex:1;min-width:0;max-width:none;font-size:12px}
.nm-file-title small{flex:none;margin:0;font-size:9px;white-space:nowrap}
.nm-file-actions{justify-content:flex-end;gap:3px}
.nm-file-actions button{display:grid;place-items:center;min-width:24px;width:24px;height:22px;padding:0;border-radius:4px;font-size:11px}
.nm-file-action-label{display:none}
.nm-file-paused{padding:3px 4px;font-size:10px}
.nm-scheme-list{display:block;padding:2px 3px}
.nm-scheme{display:flex;align-items:center;justify-content:space-between;gap:1px;min-width:0;min-height:clamp(30px,calc((100dvh - 330px)/15),46px);padding:3px 0;border:0;border-bottom:1px solid var(--nm-line);border-radius:0;box-shadow:none}
.nm-scheme:last-child{border-bottom:0}
.nm-scheme:hover{border-color:var(--nm-line);background:var(--nm-ground);box-shadow:none}
.nm-scheme-view{flex:1;width:auto;min-width:0;overflow:hidden;margin:0;padding:2px 0;text-overflow:clip;white-space:nowrap;font-size:12px;font-weight:650;font-variant-numeric:tabular-nums;line-height:18px}
.nm-streak-button{flex:none;padding:0}
.nm-streak-button .nm-streak{display:inline-flex;align-items:center;justify-content:center;gap:1px;min-width:25px;padding:2px 1px;border-radius:4px;font-size:11px;line-height:1.1;white-space:nowrap}
.nm-streak .fa{font-size:10px}
.nm-file-column.paused .nm-scheme{opacity:.72}
.nm-monitor-period{color:var(--nm-muted);font-size:10px;white-space:nowrap}
.nm-board-controls{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:6px;margin-left:auto}
.nm-view-switch{display:inline-flex;overflow:hidden;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper)}
.nm-view-switch button{height:28px;border:0;background:transparent;color:var(--nm-muted);padding:0 9px;font-size:11px;cursor:pointer}
.nm-view-switch button[aria-pressed="true"]{background:#e8f0ff;color:#2455c9;font-weight:700}
.nm-fullscreen-button{display:grid;width:29px;height:29px;place-items:center;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);color:var(--nm-ink);cursor:pointer}
.nm-file-top{grid-template-columns:minmax(0,1fr);grid-template-areas:"title" "meta" "actions";align-items:center;gap:2px}
.nm-file-title{grid-area:title}
.nm-file-meta{grid-area:meta;display:flex;align-items:center;justify-content:space-between;gap:2px;min-width:0}
.nm-file-meta small{flex:none;color:var(--nm-muted);font-size:9px;white-space:nowrap}
.nm-file-period{flex:none;color:var(--nm-muted);font:600 10px ui-monospace,SFMono-Regular,Menlo,monospace;white-space:nowrap}
.nm-file-actions{grid-area:actions}
.nm-scheme-detail,.nm-streak-text{display:none}
.nm-mode-detail .nm-file-column{flex:0 0 240px;width:240px}
.nm-mode-detail .nm-scheme-list{display:grid;gap:6px;padding:6px}
.nm-mode-detail .nm-scheme{display:grid;grid-template-columns:minmax(0,1fr) auto auto;align-items:start;gap:5px;min-height:78px;border:1px solid var(--nm-line);border-radius:6px;padding:7px 8px}
.nm-mode-detail .nm-scheme-view{white-space:normal;overflow:visible;font-size:13px}
.nm-mode-detail .nm-scheme-detail{display:grid;gap:2px;margin-top:4px;color:var(--nm-muted);font-size:11px;line-height:1.35}
.nm-mode-detail .nm-scheme-detail strong{overflow:hidden;color:var(--nm-ink);font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.nm-mode-detail .nm-scheme-detail span{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere}
.nm-mode-detail .nm-scheme-detail small{font-size:10px}
.nm-mode-detail .nm-streak-button{padding-top:2px}
.nm-mode-detail .nm-streak .fa{display:none}
.nm-mode-detail .nm-streak-text{display:inline}
.nm-mode-detail .nm-streak-button .nm-streak{gap:3px;min-width:48px;padding:5px 6px;font-size:11px}
.number-monitor:fullscreen,.number-monitor.nm-focus-mode{position:fixed!important;inset:0!important;z-index:3000;width:100vw!important;height:100dvh!important;max-width:none!important;margin:0!important;overflow:auto!important;border-radius:0!important}
body.nm-page-focus-open{overflow:hidden}
#nm-wall-draws{display:none}
@media(min-width:1601px){
    .number-monitor .nm-workspace{grid-template-columns:minmax(0,1fr) 172px}
    .number-monitor .nm-draw-row{padding:8px;gap:4px;white-space:nowrap;font-variant-numeric:tabular-nums}
    .number-monitor .nm-draw-issue{font:600 13px Arial,sans-serif}
    .number-monitor .nm-draw-code{letter-spacing:.04em!important;padding:0;font-size:15px}
}
.number-monitor.nm-wall{padding:5px!important;min-height:0!important;overflow:hidden!important}
.nm-wall .nm-heading,.nm-wall .nm-import-panel,.nm-wall .nm-retention-setting,.nm-wall .nm-admin-queue-guide,
.nm-wall .nm-account-performance,.nm-wall .nm-view-switch,.nm-wall #nm-fullscreen{display:none!important}
.nm-wall .nm-workspace{height:100%;min-height:0;gap:6px}
.nm-wall .nm-main{display:flex;flex-direction:column;height:100%;min-height:0}
.nm-wall .nm-board-heading{flex:none;margin:0 0 5px;flex-wrap:wrap;gap:4px}
.nm-wall .nm-board-viewport{flex:1;min-height:0;overflow:auto;padding:0}
.nm-wall .nm-board{gap:4px;min-height:100%}
.nm-wall .nm-file-column{container-type:inline-size;display:flex;flex-direction:column;flex:0 0 max(106px,calc(10% - 3.6px));width:auto}
.nm-wall .nm-file-top{flex:none;padding:3px;line-height:16px}
.nm-wall .nm-scheme-list{flex:1;display:grid;grid-auto-rows:max(28px,calc((100dvh - 120px)/20));gap:0;padding:0 2px}
.nm-wall .nm-scheme{min-height:0;padding:0;line-height:1}
.nm-wall .nm-scheme-view{font-size:clamp(11px,.62vw,16px);padding:0}
.nm-wall .nm-scheme-order{padding-right:2px;margin-right:2px}
.nm-wall .nm-streak-button .nm-streak{font-size:clamp(11px,.62vw,16px);padding:3px 1px}
.nm-wall .nm-scheme-menu-trigger{padding:3px 1px}
@container (max-width:155px){
    .nm-wall .nm-scheme-primary{display:grid;grid-template-columns:auto 1fr;align-items:center;gap:0 3px;line-height:13px;font:600 11px/13px Arial,sans-serif}
    .nm-wall .nm-scheme-order{border:0;margin:0;padding:0}
    .nm-wall .nm-scheme-quantity{grid-column:1/-1;grid-row:2}
    .nm-wall .nm-bet-mode-mini{grid-column:2;grid-row:1;height:12px}
    .nm-wall .nm-streak-button .nm-streak{font:700 12px/1.1 Arial,sans-serif}
    .nm-wall .nm-scheme{min-height:27px}
}
@media(min-width:1800px){
    .nm-wall .nm-file-column{flex-basis:calc(6.25% - 3.75px)}
    .nm-wall .nm-scheme-list{grid-template-rows:repeat(25,minmax(27px,1fr))}
}
@media(min-width:1250px){
    .number-monitor.nm-wall .nm-workspace{display:grid;grid-template-columns:minmax(0,1fr) clamp(164px,8.6vw,220px);grid-template-rows:minmax(0,1fr)}
    .nm-wall .nm-draws{display:flex;position:static;flex-direction:column;height:100%;min-height:0}
    .nm-wall #nm-mobile-draws-close{display:none}
    .nm-wall .nm-draws-heading{padding:8px}
    .nm-wall .nm-draws-heading>div{display:flex;align-items:center;gap:6px}
    .nm-wall .nm-draw-list{display:grid;grid-auto-rows:minmax(21px,1fr);flex:1;max-height:none;min-height:0}
    .nm-wall .nm-draw-row{padding:0 6px;gap:4px;white-space:nowrap;font-variant-numeric:tabular-nums}
    .nm-wall .nm-draw-issue{font:600 clamp(12px,.66vw,16px) Arial,sans-serif}
    .nm-wall .nm-draw-code{font-size:clamp(14px,.8vw,19px);letter-spacing:.04em!important;padding:0}
}
@media(max-width:1249px){.nm-wall #nm-wall-draws{display:block}}
@media(min-height:850px){.nm-scheme{min-height:clamp(30px,calc((100dvh - 300px)/15),46px)}}
@media(max-width:1600px){
    .nm-workspace{display:block}
    .nm-import-head>.nm-mobile-draws-action{display:block;margin-left:auto}
    .nm-mobile-draws-action button{display:grid;place-content:center;gap:1px;width:42px;height:42px;border:1px solid #cbd9ef;border-radius:50%;background:#fff;color:#315efb;box-shadow:0 4px 12px rgba(32,61,105,.14);cursor:pointer}
    .nm-mobile-draws-action button strong{font:700 12px ui-monospace,SFMono-Regular,Menlo,monospace;line-height:1}
    .nm-mobile-draws-action button small{font-size:9px;line-height:1}
    .nm-draws{display:none}
    .number-monitor.nm-mobile-draws-open .nm-draws{position:fixed;top:50%;left:50%;z-index:2001;display:block;width:min(420px,calc(100vw - 28px));max-height:85dvh;transform:translate(-50%,-50%);box-shadow:0 22px 64px rgba(12,28,45,.22)}
    .nm-draws-heading>i{display:none}
    #nm-mobile-draws-close{display:grid;place-items:center;width:30px;height:30px;border:1px solid var(--nm-line);border-radius:5px;background:#fff;color:var(--nm-ink);cursor:pointer}
    .nm-draws-backdrop:not([hidden]){position:fixed;inset:0;z-index:2000;background:rgba(12,28,45,.62)}
    .nm-draw-list{display:block;max-height:70dvh;overflow-y:auto}
}
@media(max-width:760px){
    .number-monitor{padding:8px 8px 16px;border-radius:0}
    .nm-heading{flex-direction:row;align-items:center;padding:8px}
    .nm-heading{top:64px}
    .nm-heading h1{font-size:18px}
    .nm-live-line{flex-wrap:wrap;font-size:10px}
    .nm-lottery-select{flex-direction:row;align-items:center}
    .nm-lottery-select span{display:none}
    .nm-lottery-select select{min-width:92px;max-width:100px;height:30px;font-size:11px}
    .nm-import-panel{padding:7px}
    .nm-import-head{display:grid;grid-template-columns:minmax(0,1fr) 46px;gap:5px;align-items:start}
    .nm-import-head>.nm-mobile-draws-action{grid-column:2;grid-row:1}
    .nm-import-actions{grid-column:1/-1;width:100%}
    .nm-board-heading,.nm-board-heading>div{flex-wrap:wrap;gap:5px}
    .nm-file-column{flex:0 0 106px;width:106px}
    .nm-file-title strong{font-size:11px}
    .nm-scheme-view{font-size:11px}
    .nm-file-period{font-size:9px}
    .nm-file-actions button{min-width:22px;width:22px}
    .nm-scheme{min-height:30px}
    .nm-mode-detail .nm-file-column{flex:0 0 min(240px,calc(100vw - 30px));width:min(240px,calc(100vw - 30px))}
}
@media(min-width:1800px){
    .nm-file-title strong,.nm-scheme-view{font-size:13px}
    .nm-streak-button .nm-streak{font-size:12px}
    .nm-scheme{min-height:clamp(32px,calc((100dvh - 330px)/15),52px)}
}
@media(min-width:1800px) and (min-height:850px){.nm-scheme{min-height:clamp(32px,calc((100dvh - 300px)/15),52px)}}
.nm-preview-file{padding:7px 2px 3px;color:var(--nm-ink);font-size:12px;font-weight:700}
.nm-preview-row{padding-left:12px}
.nm-scheme-order{display:inline-block;margin-right:4px;border-right:1px solid var(--nm-line);padding-right:4px;color:var(--nm-teal);font-weight:800}
.nm-scheme-quantity{color:var(--nm-ink)}
.nm-scheme-unit{display:none;color:var(--nm-muted);font-size:10px}
.nm-mode-detail .nm-scheme-unit{display:inline}
.nm-scheme-menu-trigger{flex:none;border:0;background:transparent;color:var(--nm-muted);padding:2px 1px;cursor:pointer}
.nm-scheme-menu-trigger:hover,.nm-scheme-menu-trigger:focus-visible{color:var(--nm-teal)}
.nm-scheme-menu{position:fixed;z-index:2100;min-width:150px;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);box-shadow:0 10px 30px rgba(14,35,54,.18);padding:4px}
.nm-scheme-menu[hidden]{display:none}
.nm-scheme-menu button{width:100%;border:0;border-radius:4px;background:transparent;color:#ad3434;padding:9px;text-align:left;cursor:pointer}
.nm-scheme-menu button:hover,.nm-scheme-menu button:focus-visible{background:var(--nm-ground)}
.nm-scheme-menu button{padding:8px 10px;font-size:11px}
.nm-scheme-dialog-foot{justify-content:center;flex-wrap:wrap;gap:7px}
.nm-scheme-dialog-foot label{display:flex;align-items:center;gap:4px;white-space:nowrap}
.nm-scheme-dialog-foot select{height:34px;border:1px solid var(--nm-line);border-radius:5px;background:var(--nm-paper);color:var(--nm-ink)}
.nm-scheme-dialog-foot [hidden]{display:none}
@media(max-width:760px){.nm-scheme-menu-trigger{padding:1px 0}.nm-scheme-dialog-foot{padding:8px;gap:4px}.nm-scheme-dialog-foot button{min-height:32px;padding:0 7px;font-size:11px}.nm-scheme-dialog-foot label{font-size:11px}}
html[data-xl-theme="dark"] body.xl-admin-shell .number-monitor.nm-color-red-black{--nm-hit:#d94b55;--nm-miss:#18212a}
.number-monitor.nm-color-red-black .nm-history-status.hit,
html[data-xl-theme="dark"] body.xl-admin-shell .number-monitor.nm-color-red-black .nm-history-status.hit{background:var(--nm-hit);color:#fff}
.number-monitor.nm-color-red-black .nm-history-status.miss,
html[data-xl-theme="dark"] body.xl-admin-shell .number-monitor.nm-color-red-black .nm-history-status.miss{background:var(--nm-miss);color:#fff}
.nm-owner-select{display:flex;align-items:center;gap:8px;margin-left:auto;color:var(--nm-muted);font-size:12px}
.nm-owner-select select{width:min(230px,26vw);height:30px;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);color:var(--nm-ink);padding:0 8px;font-size:12px}
.nm-import-panel[hidden]{display:none}
.nm-board.nm-owner-overview{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));align-content:start;gap:8px}
.nm-owner-card{display:grid;gap:7px;min-height:76px;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);color:var(--nm-ink);padding:12px;text-align:left;cursor:pointer}
.nm-owner-card:hover{border-color:var(--nm-teal);background:var(--nm-ground)}
.nm-owner-card strong{overflow:hidden;font-size:14px;text-overflow:ellipsis;white-space:nowrap}
.nm-owner-card span{color:var(--nm-muted);font-size:11px}
.nm-owner-card b{color:var(--nm-teal);font-weight:600}
.nm-owner-card .nm-owner-metric{font-size:10px;line-height:1.45;overflow-wrap:anywhere}
.nm-duration{white-space:nowrap;text-decoration:underline dotted currentColor;text-underline-offset:2px;cursor:help}
.nm-admin-queue-guide{margin:10px 0 12px;border:1px solid var(--nm-line);border-radius:8px;background:var(--nm-paper);color:var(--nm-ink)}
.nm-admin-queue-guide>summary{display:flex;align-items:center;gap:8px;padding:9px 12px;cursor:pointer;font-size:12px;font-weight:700;list-style:none}
.nm-admin-queue-guide>summary::-webkit-details-marker{display:none}
.nm-admin-queue-guide-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px;padding:0 10px 10px}
.nm-admin-queue-guide-grid>div{display:grid;gap:4px;min-width:0;padding:9px;border-radius:7px;background:var(--nm-ground);font-size:10px}
.nm-admin-queue-guide-grid code{color:var(--nm-teal);white-space:normal;overflow-wrap:anywhere;font-size:10px}
.nm-admin-queue-guide-grid span{color:var(--nm-muted);line-height:1.4}
.nm-account-performance{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:7px;margin:0 0 10px}
.nm-account-performance-card{display:grid;gap:4px;min-width:0;padding:9px 11px;border:1px solid var(--nm-line);border-radius:7px;background:var(--nm-paper);font-size:11px}
.nm-account-performance-card small{color:var(--nm-muted);overflow-wrap:anywhere}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-admin-queue-guide,html[data-xl-theme="dark"] body.xl-admin-shell .nm-account-performance-card{border-color:#34445b;background:#172231;color:#dbe5f2}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-admin-queue-guide-grid>div{background:#202d3e}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-admin-queue-guide-grid span,html[data-xl-theme="dark"] body.xl-admin-shell .nm-account-performance-card small{color:#9eacc0}
@media(max-width:760px){.nm-heading{flex-wrap:wrap}.nm-owner-select{order:3;flex:0 0 100%;margin-left:0}.nm-owner-select select{width:100%}.nm-board.nm-owner-overview{grid-template-columns:repeat(2,minmax(0,1fr))}}
.nm-readonly .nm-scheme-menu-trigger{display:none}
/* Align the monitor workspace with the shared admin shell. */
body.xl-admin-shell.nm-page-shell #main-content{padding-top:0}
body.xl-admin-shell .number-monitor,
html[data-xl-theme="dark"] body.xl-admin-shell .number-monitor{
    --nm-ink:var(--xl-text);--nm-muted:var(--xl-muted);--nm-line:var(--xl-border);
    --nm-paper:var(--xl-surface);--nm-ground:var(--xl-page);--nm-teal:var(--xl-accent);
    min-height:100%;padding:0 8px 18px;background:var(--xl-page);border-radius:0;
}
body.xl-admin-shell .nm-heading,
html[data-xl-theme="dark"] body.xl-admin-shell .nm-heading{
    top:0;min-height:64px;margin-bottom:8px;padding:10px 220px 10px 12px;
    border-color:var(--xl-border);border-top:0;border-radius:0 0 12px 12px;
    background:var(--xl-header);box-shadow:0 3px 12px var(--xl-shadow);
}
body.xl-admin-shell .nm-import-panel,
body.xl-admin-shell .nm-draws,
body.xl-admin-shell .nm-file-column{
    border-color:var(--xl-border);background:var(--xl-surface);
    box-shadow:0 3px 12px var(--xl-shadow);
}
.nm-batch-export-dialog[hidden]{display:none!important}.nm-batch-export-dialog{position:fixed;inset:0;z-index:12000;display:grid;place-items:center;padding:22px}.nm-batch-export-backdrop{position:absolute;inset:0;background:rgba(9,20,35,.68);backdrop-filter:blur(6px)}.nm-batch-export-panel{position:relative;display:grid;grid-template-rows:58px minmax(0,1fr);width:min(1220px,100%);height:min(900px,calc(100vh - 44px));height:min(900px,calc(100dvh - 44px));overflow:hidden;border:1px solid rgba(203,217,232,.85);border-radius:18px;background:var(--xl-surface,#fff);box-shadow:0 32px 100px rgba(5,18,42,.4)}.nm-batch-export-panel iframe{display:block;width:100%;height:100%;min-height:0;border:0;background:var(--xl-page,#f2f6fa)}.nm-batch-export-modal-head{display:flex;align-items:center;justify-content:space-between;padding:0 17px;border-bottom:1px solid var(--xl-border,#dce4ee);background:var(--xl-header,#fff)}.nm-batch-export-modal-head>div{display:grid;gap:2px}.nm-batch-export-modal-head span{color:var(--xl-accent,#315efb);font-size:9px;font-weight:800;letter-spacing:.09em}.nm-batch-export-modal-head strong{color:var(--xl-text,#17243a);font-size:13px}.nm-batch-export-modal-head button{display:grid;width:32px;height:32px;place-items:center;border:1px solid var(--xl-border,#dce4ee);border-radius:9px;background:var(--xl-surface,#fff);color:var(--xl-muted,#71809a);cursor:pointer}
body.xl-admin-shell .nm-file-top{background:var(--xl-header)}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-export-panel{border-color:#34445b;background:#151f2e}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-export-modal-head{border-color:#34445b;background:#1b2737}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-export-modal-head strong{color:#e4ebf5}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-export-modal-head button{border-color:#43536a;background:#202d3e;color:#dbe5f2}
@media(max-width:1100px){body.xl-admin-shell .nm-heading{flex-wrap:wrap}}
@media(max-width:760px){
    body.xl-admin-shell .number-monitor{padding:0 8px 16px}
    body.xl-admin-shell .nm-heading,
    html[data-xl-theme="dark"] body.xl-admin-shell .nm-heading{
        min-height:118px;padding:62px 8px 8px;border-radius:0 0 10px 10px;
    }
    .nm-batch-export-dialog{align-items:end;padding:0}.nm-batch-export-panel{width:100%;height:96dvh;border-radius:18px 18px 0 0}.nm-batch-export-modal-head{min-height:56px;padding:0 12px}
}
</style>

<style>
.nm-import-config-dialog{position:fixed;inset:0;z-index:2200;display:grid;place-items:center;padding:20px;color:#17243a}
.nm-import-config-dialog[hidden]{display:none}
.nm-import-config-backdrop{position:absolute;inset:0;background:rgba(12,24,44,.66);backdrop-filter:blur(5px)}
.nm-import-config-panel{--cfg-ink:#17243a;--cfg-muted:#71809a;--cfg-line:#e2e8f1;--cfg-blue:#315efb;--cfg-cyan:#16a7a1;display:grid;position:relative;grid-template-rows:auto minmax(0,1fr) auto;width:min(880px,100%);height:min(860px,calc(100vh - 40px));height:min(860px,calc(100dvh - 40px));overflow:hidden;border:1px solid rgba(255,255,255,.8);border-radius:22px;background:#f7f9fd;box-shadow:0 28px 90px rgba(5,18,42,.36)}
.nm-import-config-header{display:flex;align-items:center;gap:14px;padding:20px 24px;border-bottom:1px solid var(--cfg-line);background:linear-gradient(115deg,#fff 0%,#f5f8ff 65%,#edf8f8 100%)}
.nm-import-config-icon{display:grid;flex:none;width:46px;height:46px;place-items:center;border-radius:15px;background:linear-gradient(145deg,#315efb,#6687ff);color:#fff;font-size:19px;box-shadow:0 8px 18px rgba(49,94,251,.25)}
.nm-import-config-heading{min-width:0;flex:1}.nm-import-config-eyebrow{margin:0 0 3px;color:var(--cfg-blue);font-size:10px;font-weight:800;letter-spacing:.12em!important}.nm-import-config-heading h2{margin:0;color:var(--cfg-ink);font-size:21px;font-weight:750;line-height:1.2}.nm-import-config-heading>p:last-child{margin:5px 0 0;color:var(--cfg-muted);font-size:12px}.nm-import-config-close{display:grid;flex:none;width:36px;height:36px;place-items:center;border:1px solid var(--cfg-line);border-radius:11px;background:#fff;color:#6f7d91;cursor:pointer}
.nm-import-config-content{min-height:0;overflow-y:auto;padding:16px 24px 22px;overscroll-behavior:contain}.nm-config-section{margin:0 0 12px;padding:16px;border:1px solid var(--cfg-line);border-radius:16px;background:#fff;box-shadow:0 5px 18px rgba(27,49,84,.035)}.nm-config-section-heading{display:flex;align-items:center;gap:11px;margin-bottom:14px}.nm-config-step{display:grid;flex:none;width:29px;height:29px;place-items:center;border-radius:10px;background:#edf2ff;color:var(--cfg-blue);font:800 10px/1 ui-monospace,SFMono-Regular,Menlo,monospace}.nm-config-section-heading h3{margin:0;color:var(--cfg-ink);font-size:14px;font-weight:750}.nm-config-section-heading p{margin:3px 0 0;color:var(--cfg-muted);font-size:11px}
.nm-config-mode-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.nm-config-mode-card{position:relative;display:flex;align-items:center;gap:11px;min-width:0;min-height:70px;border:1px solid var(--cfg-line);border-radius:13px;background:#fbfcfe;padding:11px 14px;cursor:pointer;transition:border-color .16s,background .16s,box-shadow .16s}.nm-config-mode-card input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer}.nm-config-mode-card.selected{border-color:#91a9ff;background:#f1f4ff;box-shadow:inset 0 0 0 1px #b9c8ff}.nm-config-mode-symbol{display:grid;flex:none;width:38px;height:38px;place-items:center;border-radius:12px;background:#e8efff;color:var(--cfg-blue);font-size:15px}.nm-config-mode-symbol.bet{background:#fff3dc;color:#d18a12}.nm-config-mode-copy{display:grid;gap:4px;min-width:0}.nm-config-mode-copy strong{color:var(--cfg-ink);font-size:13px}.nm-config-mode-copy small{color:var(--cfg-muted);font-size:11px;line-height:1.35}.nm-config-mode-check{margin-left:auto;color:var(--cfg-blue);font-size:16px;opacity:0}.nm-config-mode-card.selected .nm-config-mode-check{opacity:1}
.nm-config-grid{display:grid;gap:12px}.nm-config-grid-two{grid-template-columns:repeat(2,minmax(0,1fr))}.nm-config-field{display:grid;align-content:start;gap:7px;min-width:0;color:var(--cfg-ink);font-size:11px;font-weight:700}.nm-config-field>span:first-child,.nm-config-fieldset legend{color:#43536c;font-size:11px;font-weight:750}.nm-config-field input,.nm-config-field select{width:100%;height:40px;min-width:0;border:1px solid #dce4ef;border-radius:10px;background:#fff;color:var(--cfg-ink);padding:0 11px;font:500 13px -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;outline:none;transition:border-color .15s,box-shadow .15s}.nm-config-field input:focus,.nm-config-field select:focus{border-color:#7d9aff;box-shadow:0 0 0 3px rgba(49,94,251,.1)}.nm-config-field small{color:#8591a5;font-size:10px;font-weight:450;line-height:1.4}.nm-config-input-wrap{display:flex;align-items:center;min-width:0;height:40px;border:1px solid #dce4ef;border-radius:10px;background:#fff;padding-right:11px}.nm-config-input-wrap:focus-within{border-color:#7d9aff;box-shadow:0 0 0 3px rgba(49,94,251,.1)}.nm-config-input-wrap input{height:38px;border:0;box-shadow:none!important}.nm-config-input-wrap b{flex:none;color:#8390a3;font-size:10px;font-weight:600}.nm-bet-ladder-preview{display:flex;align-items:center;gap:6px;min-height:28px;margin-top:8px;flex-wrap:wrap}.nm-bet-ladder-chip{display:inline-flex;align-items:center;min-height:24px;border:1px solid #d9e4ff;border-radius:99px;background:#f2f6ff;color:#3154c7;padding:0 9px;font:700 10px ui-monospace,SFMono-Regular,Menlo,monospace}.nm-bet-ladder-chip:first-child{border-color:#f4dca8;background:#fff8e8;color:#af7410}.nm-bet-ladder-error{color:#b93636;font-size:10px}.nm-config-check{display:flex;align-items:flex-start;gap:9px;cursor:pointer}.nm-config-continue{margin-top:12px;padding:11px;border:1px solid #e8ecf3;border-radius:11px;background:#fafbfe}.nm-config-check input{width:16px;height:16px;flex:none;margin:1px 0 0;accent-color:var(--cfg-blue)}.nm-config-check span{display:grid;gap:4px}.nm-config-check strong{color:var(--cfg-ink);font-size:11px}.nm-config-check small{color:var(--cfg-muted);font-size:10px;line-height:1.45}
.nm-config-fieldset{min-width:0;margin:0;border:0;padding:0}.nm-config-fieldset legend{margin-bottom:7px;padding:0}.nm-config-segment{display:flex;gap:5px;padding:4px;border:1px solid #e2e8f1;border-radius:11px;background:#f5f7fb}.nm-config-segment label{position:relative;flex:1;cursor:pointer}.nm-config-segment input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0}.nm-config-segment span{display:grid;min-height:32px;place-items:center;border-radius:8px;color:#738198;font-size:11px;font-weight:650}.nm-config-segment input:checked+span{background:#fff;color:var(--cfg-blue);box-shadow:0 2px 7px rgba(23,40,72,.12)}.nm-config-segment input:focus-visible+span{outline:2px solid var(--cfg-blue);outline-offset:2px}.nm-config-real-window{margin-top:13px;padding:12px;border:1px solid #f0dfb8;border-radius:12px;background:#fffbf0}.nm-config-real-badge{display:flex;align-items:center;gap:7px;margin-bottom:11px;color:#9d6b16;font-size:10px;font-weight:650}.nm-config-account-note{display:flex;align-items:center;gap:8px;margin-top:13px;color:#667791;font-size:10px}.nm-config-account-note i{color:var(--cfg-cyan)}
.nm-config-filter-details,.nm-config-group-risk{overflow:hidden;border:1px solid #e4eaf2;border-radius:12px;background:#fbfcfe}.nm-config-filter-details>summary,.nm-config-group-risk>summary{display:flex;align-items:center;justify-content:space-between;gap:10px;min-height:44px;padding:0 12px;color:#34455e;font-size:11px;font-weight:700;cursor:pointer;list-style:none}.nm-config-filter-details>summary::-webkit-details-marker,.nm-config-group-risk>summary::-webkit-details-marker{display:none}.nm-config-filter-details>summary span{display:flex;align-items:center;gap:8px}.nm-config-filter-details>summary i{color:var(--cfg-blue)}.nm-config-filter-details>summary small{color:#8390a3;font-size:10px;font-weight:450}.nm-config-filter-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px;padding:13px;border-top:1px solid #e7ecf3}.nm-config-range{display:flex;align-items:center;gap:7px}.nm-config-range input{min-width:0}.nm-config-range b{flex:none;color:var(--cfg-muted);font-size:10px}.nm-config-chip-group{display:flex;flex-wrap:wrap;gap:6px}.nm-config-chip-group label{position:relative;cursor:pointer}.nm-config-chip-group input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0}.nm-config-chip-group span{display:grid;min-height:32px;place-items:center;border:1px solid #dfe6f0;border-radius:9px;background:#fff;color:#66758b;padding:0 12px;font-size:10px;font-weight:600}.nm-config-chip-group input:checked+span{border-color:#9db1ff;background:#eef2ff;color:#3154c7}.nm-config-chip-group input:focus-visible+span{outline:2px solid var(--cfg-blue);outline-offset:2px}.nm-config-filter-note{display:flex;align-items:flex-start;gap:7px;margin:10px 13px 12px;color:#7b8798;font-size:10px;line-height:1.5}.nm-config-filter-note i{margin-top:2px;color:var(--cfg-blue)}.nm-config-group-risk{margin-top:10px}.nm-config-group-risk>summary{justify-content:flex-start;color:#52617a}.nm-config-group-risk[open]>summary{border-bottom:1px solid #e7ecf3}.nm-config-group-risk .nm-config-grid{padding:12px}.nm-config-cap{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:4px 10px;align-items:center;margin-top:10px;padding:11px 13px;border:1px solid #dce7fb;border-radius:12px;background:linear-gradient(110deg,#f0f5ff,#f4fbfb)}.nm-config-cap>span{display:flex;align-items:center;gap:7px;color:#4d6079;font-size:10px;font-weight:700}.nm-config-cap>span i{color:var(--cfg-blue)}.nm-config-cap strong{color:#3154c7;font:800 14px ui-monospace,SFMono-Regular,Menlo,monospace}.nm-config-cap small{grid-column:1/-1;color:#8390a3;font-size:10px}
.nm-import-config-footer{display:flex;align-items:center;justify-content:flex-end;gap:9px;min-height:68px;padding:12px 24px;border-top:1px solid #e2e8f1;background:#fff}.nm-import-config-footer>span{flex:1;color:#ad3434;font-size:11px}.nm-import-config-footer .nm-button{height:40px;min-width:105px;border-radius:10px;font-size:12px}.nm-import-config-footer #nm-import-config-submit{display:inline-flex;align-items:center;justify-content:center;gap:7px;background:linear-gradient(120deg,#315efb,#4674ff);box-shadow:0 6px 14px rgba(49,94,251,.2)}.nm-import-config-footer button:disabled{opacity:.55;cursor:wait}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-import-config-panel{--cfg-ink:#e4ebf5;--cfg-muted:#9aa9bd;--cfg-line:#34445b;color:var(--cfg-ink);background:#151f2e;border-color:#43536a}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-import-config-header,html[data-xl-theme="dark"] body.xl-admin-shell .nm-import-config-footer{border-color:#34445b;background:linear-gradient(115deg,#1b2737,#202c3c)}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-section,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-mode-card,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-input-wrap,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-field input,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-field select,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-segment,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-details,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-group-risk,html[data-xl-theme="dark"] body.xl-admin-shell .nm-import-config-close{border-color:#34445b;background:#1c2939;color:#e4ebf5}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-mode-card.selected,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-chip-group input:checked+span{border-color:#647ce0;background:#26345a}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-step{background:#26345a;color:#9fb3ff}html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-mode-copy strong,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-section-heading h3,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-field>span:first-child,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-fieldset legend{color:#e4ebf5}
@media(max-width:760px){.nm-import-config-dialog{align-items:end;padding:0}.nm-import-config-panel{width:100%;height:min(94vh,94dvh);max-height:100dvh;border-radius:20px 20px 0 0;border-bottom:0}.nm-import-config-header{gap:11px;padding:14px 16px}.nm-import-config-icon{width:40px;height:40px;border-radius:13px;font-size:16px}.nm-import-config-heading h2{font-size:18px}.nm-import-config-heading>p:last-child{font-size:11px}.nm-import-config-content{padding:12px 12px 16px}.nm-config-section{padding:12px;margin-bottom:9px;border-radius:13px}.nm-config-mode-cards{grid-template-columns:1fr;gap:7px}.nm-config-mode-card{min-height:61px;padding:9px 11px}.nm-config-mode-symbol{width:34px;height:34px;border-radius:10px}.nm-config-grid-two,.nm-config-filter-grid{grid-template-columns:1fr;gap:11px}.nm-config-section-heading{gap:9px;margin-bottom:11px}.nm-config-step{width:26px;height:26px;border-radius:9px}.nm-config-field input,.nm-config-field select{height:42px}.nm-config-input-wrap{height:42px}.nm-config-input-wrap input{height:40px}.nm-config-filter-details>summary{align-items:flex-start;justify-content:center;flex-direction:column;gap:3px;padding:8px 11px}.nm-import-config-footer{position:sticky;bottom:0;min-height:64px;justify-content:stretch;gap:7px;padding:10px 12px calc(10px + env(safe-area-inset-bottom));box-shadow:0 -5px 18px rgba(18,36,64,.06)}.nm-import-config-footer>span{font-size:10px}.nm-import-config-footer .nm-button{height:40px;min-width:84px;padding:0 10px}.nm-config-cap strong{font-size:12px}}
@media(prefers-reduced-motion:reduce){.nm-config-mode-card,.nm-config-field input,.nm-config-field select{transition:none}}
.nm-config-cap-input{display:flex;align-items:center;gap:4px;color:#3154c7!important;font:800 13px ui-monospace,SFMono-Regular,Menlo,monospace}.nm-config-cap-input input{width:105px;height:32px;border:1px solid #d4dff1;border-radius:8px;background:#fff;color:#3154c7;padding:0 7px;font:800 13px ui-monospace,SFMono-Regular,Menlo,monospace;text-align:right}
.nm-config-mode-cards.nm-single-mode{grid-template-columns:minmax(0,1fr)}.nm-config-mode-card[hidden]{display:none!important}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-cap-input input{border-color:#43536a;background:#111a27;color:#b6c7ff}
.nm-bet-pause-reason{color:#b45242!important;font-weight:650}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-pause-reason{color:#ff9a83!important}
.nm-import-config-dialog{position:fixed!important;inset:0!important;z-index:10000!important;display:grid;align-items:center;justify-items:center}
.nm-import-config-panel{height:calc(100vh - 40px)!important;height:calc(100dvh - 40px)!important;max-height:calc(100vh - 40px)!important;max-height:calc(100dvh - 40px)!important;min-height:0!important}
.nm-import-config-content{height:100%;min-height:0}
.nm-import-config-footer{grid-row:3;position:relative;z-index:1;flex:none}
@media(max-width:760px){.nm-import-config-dialog{align-items:end}.nm-import-config-panel{height:94vh!important;height:94dvh!important;max-height:94vh!important;max-height:94dvh!important}}
.nm-config-type-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px 12px;margin-top:12px}
.nm-config-type-field{min-width:0;margin:0;border:0;padding:0}
.nm-config-type-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3px;padding:3px;border:1px solid #e2e8f1;border-radius:9px;background:#f5f7fb}
.nm-config-type-options label{position:relative;min-width:0;margin:0;cursor:pointer}
.nm-config-type-options input{position:absolute;width:1px;height:1px;opacity:0}
.nm-config-type-options span{display:flex;align-items:center;justify-content:center;gap:3px;min-height:27px;border-radius:6px;color:#728097;font-size:9px;font-weight:650;white-space:nowrap}
.nm-config-type-options span:before{content:'';width:10px;height:10px;flex:none;border:1px solid #b7c1d0;border-radius:3px;background:#fff}
.nm-config-type-options input:checked+span{background:#fff;color:#3154c7;box-shadow:0 1px 5px rgba(23,40,72,.12)}
.nm-bet-history-section{padding-bottom:12px}.nm-bet-history-list{display:grid;gap:6px}.nm-bet-history-row{display:grid;grid-template-columns:minmax(110px,1fr) minmax(140px,1fr) minmax(180px,1.4fr);align-items:center;gap:10px;padding:8px 10px;border:1px solid #e6ebf3;border-radius:10px;background:#fbfcff;color:#34435a;font-size:11px}.nm-bet-history-row>span{min-width:0}.nm-bet-history-row small{display:block;margin-top:3px;color:#7d8aa0;font-size:10px;overflow-wrap:anywhere}.nm-bet-history-period{font:700 11px ui-monospace,SFMono-Regular,Menlo,monospace}.nm-bet-history-status{font-weight:750}.nm-bet-history-status.status-4,.nm-bet-history-status.status-7{color:#c04438}.nm-bet-history-status.status-6,.nm-bet-history-status.status-5{color:#187a55}.nm-bet-history-empty{padding:10px;color:#75839a;font-size:11px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-history-row{border-color:#34445b;background:#172231;color:#dbe5f2}html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-history-row small,html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-history-empty{color:#9eacc0}
@media(max-width:760px){.nm-bet-history-row{grid-template-columns:1fr 1fr;gap:5px 9px}.nm-bet-history-status{grid-column:1/-1}}
.nm-config-type-options input:checked+span:before{content:'✓';display:grid;place-items:center;border-color:#5274ee;background:#5274ee;color:#fff;font-size:8px;line-height:1}
.nm-config-type-options input:focus-visible+span{outline:2px solid var(--cfg-blue);outline-offset:1px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-options{border-color:#34445b;background:#172333}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-options span:before{border-color:#58677b;background:#202d3e}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-options input:checked+span{background:#26345a;color:#c4d1ff}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-options input:checked+span:before{border-color:#647ce0;background:#647ce0;color:#101a2c}
@media(max-width:760px){.nm-config-type-grid{gap:8px 9px}.nm-config-type-options{gap:2px;padding:2px}.nm-config-type-options span{min-height:28px;font-size:10px}}
.nm-config-filter-mode,.nm-config-recent-draws{display:grid;min-width:0;margin:0;border:0;padding:0}
.nm-config-filter-mode{grid-template-columns:auto minmax(72px,1fr);align-items:center;gap:5px 8px}
.nm-config-filter-label{min-width:0;color:#43536c;font-size:10px;font-weight:750;white-space:nowrap}
.nm-config-filter-mode .nm-config-filter-segment,.nm-config-recent-draws .nm-config-filter-segment{min-width:0;padding:2px;border-radius:8px}
.nm-config-filter-mode .nm-config-filter-segment span,.nm-config-recent-draws .nm-config-filter-segment span{min-height:25px;font-size:10px}
.nm-config-filter-mode small{grid-column:1/-1;display:flex;align-items:center;gap:6px;color:#8591a5;font-size:10px;font-weight:450}
.nm-config-filter-mode small input{width:min(100%,110px);height:27px;border:1px solid #dce4ef;border-radius:7px;background:#fff;color:var(--cfg-ink);padding:0 7px;font:500 11px -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
.nm-config-recent-draws{grid-template-columns:auto minmax(0,1fr);align-items:center;gap:8px}
.nm-config-type-field{display:grid;grid-template-columns:auto minmax(0,1fr);align-items:center;gap:8px}
.nm-config-type-label{flex:0 0 4em;width:4em;color:#43536c;font-size:10px;font-weight:750;white-space:nowrap}
.nm-config-type-options{width:max-content;max-width:100%;justify-self:end;grid-template-columns:repeat(2,minmax(38px,1fr));gap:2px;padding:2px}
.nm-config-type-options span{min-height:25px;font-size:10px}
.nm-config-single-risk-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.nm-config-inline-limit{display:flex;align-items:center;gap:7px;min-width:0;color:var(--cfg-ink);font-size:10px;font-weight:750;white-space:nowrap}
.nm-config-inline-limit .nm-config-input-wrap{flex:1;min-width:0;height:34px;padding-right:6px}
.nm-config-inline-limit .nm-config-input-wrap input{flex:1;width:0;min-width:0;height:32px;box-sizing:border-box;padding:0 6px;font-size:12px}
.nm-config-inline-limit .nm-config-input-wrap b{font-size:9px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-label,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-label{color:#e4ebf5}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-mode small input{border-color:#34445b;background:#111a27;color:#e4ebf5}
@media(max-width:760px){.nm-config-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:10px}.nm-config-type-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 9px}.nm-config-type-field{gap:5px}.nm-config-type-label{font-size:10px}.nm-config-type-options{min-width:76px}.nm-config-type-options span{min-height:27px;font-size:10px}.nm-config-single-risk-row{gap:6px}.nm-config-inline-limit{gap:5px;font-size:10px}.nm-config-inline-limit .nm-config-input-wrap{height:34px}.nm-config-inline-limit .nm-config-input-wrap input{height:32px;padding:0 4px}}
.nm-config-filter-details{overflow:visible;border:0;border-radius:0;background:transparent}
.nm-config-filter-summary{display:grid!important;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:11px;min-height:0!important;margin:0;padding:0!important;color:var(--cfg-ink)!important}
.nm-config-filter-summary>.nm-config-step{display:grid;gap:0}
.nm-config-filter-summary>.nm-config-filter-heading-copy{display:grid;gap:3px;min-width:0}
.nm-config-filter-heading-copy strong{overflow:hidden;color:var(--cfg-ink);font-size:14px;font-weight:750;text-overflow:ellipsis;white-space:nowrap}
.nm-config-filter-heading-copy small{overflow:hidden;color:var(--cfg-muted);font-size:11px;font-weight:450;text-overflow:ellipsis;white-space:nowrap}
.nm-config-filter-summary>.nm-config-filter-toggle{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:36px;border:1px solid #dce5f2;border-radius:10px;background:#f7f9fd;color:#52647e;padding:0 11px;font-size:10px;font-weight:700;white-space:nowrap}
.nm-config-filter-toggle>i:first-child{color:var(--cfg-blue)}
.nm-config-filter-chevron{color:#8290a4;font-size:9px;transition:transform .16s ease}
.nm-config-filter-details[open]>.nm-config-filter-summary{margin-bottom:12px;padding-bottom:12px!important;border-bottom:1px solid #e7ecf3}
.nm-config-filter-details[open] .nm-config-filter-chevron{transform:rotate(180deg)}
.nm-config-filter-content{display:grid;gap:0}
.nm-config-filter-grid{border-top:0;padding-top:0}
.nm-config-filter-mode{width:max-content;max-width:100%;grid-template-columns:max-content 92px;justify-content:start;column-gap:8px}
.nm-config-recent-draws{grid-template-columns:max-content minmax(120px,160px);justify-content:start}
.nm-config-filter-mode small{grid-column:2;min-width:0}
.nm-config-filter-mode small input{width:60px;max-width:calc(100% - 28px)}
.nm-config-type-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:8px 12px}
.nm-config-type-field{display:flex;align-items:center;justify-content:flex-start;gap:8px}
.nm-config-type-options{width:max-content;min-width:88px;max-width:100%;justify-self:start;grid-template-columns:repeat(2,minmax(40px,1fr))}
.nm-config-segment label+label:before,.nm-config-type-options label+label:before{content:'';position:absolute;top:6px;bottom:6px;left:-3px;width:1px;background:linear-gradient(180deg,transparent,#d6deeb 24%,#fff 50%,#d6deeb 76%,transparent);box-shadow:1px 0 2px rgba(42,61,91,.12);pointer-events:none;z-index:1}
.nm-config-type-options label+label:before{top:5px;bottom:5px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-details{border:0;background:transparent}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-summary,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-summary>.nm-config-filter-heading-copy strong{color:#e4ebf5!important}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-toggle{border-color:#34445b;background:#172333;color:#c5d1e2}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-details[open]>.nm-config-filter-summary{border-bottom-color:#34445b}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-segment label+label:before,html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-type-options label+label:before{background:linear-gradient(180deg,transparent,#4a5a70 24%,#253246 50%,#4a5a70 76%,transparent);box-shadow:1px 0 2px rgba(0,0,0,.28)}
.nm-config-group-risk-row{padding:11px 12px}
@media(max-width:760px){.nm-config-filter-summary{grid-template-columns:auto minmax(0,1fr) auto;gap:7px}.nm-config-filter-summary>.nm-config-step{width:26px;height:26px}.nm-config-filter-heading-copy strong{font-size:13px}.nm-config-filter-heading-copy small{display:none}.nm-config-filter-summary>.nm-config-filter-toggle{min-height:32px;gap:5px;padding:0 8px;font-size:9px}.nm-config-type-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 9px}.nm-config-type-field{gap:6px}.nm-config-type-options{min-width:80px}.nm-config-group-risk-row{padding:10px 9px}.nm-config-filter-mode{grid-template-columns:max-content 92px}.nm-config-filter-mode small input{width:60px}}
.nm-config-trigger-controls{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;gap:10px}
.nm-config-trigger-controls .nm-config-continue{min-width:0;min-height:56px;margin:0;padding:9px;align-items:center}
.nm-config-trigger-controls .nm-config-continue span{min-width:0;gap:3px}
.nm-config-trigger-controls .nm-config-continue strong{font-size:10px;line-height:1.35}
.nm-config-trigger-controls .nm-config-continue small{font-size:9px;line-height:1.35}
.nm-config-misses-field{align-content:center}
.nm-config-ladder-field{margin-top:10px}
.nm-import-config-dialog[hidden],.nm-bet-config-fields[hidden]{display:none!important}
.nm-import-config-close{width:44px;font-size:11px;font-weight:650;line-height:1}
.nm-config-inline-limit .nm-config-input-wrap b{padding-left:4px;line-height:1;white-space:nowrap}
@media(max-width:760px){.nm-config-trigger-controls{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:7px}.nm-config-trigger-controls .nm-config-continue{min-height:0;padding:8px 7px;gap:6px}.nm-config-trigger-controls .nm-config-continue input{width:15px;height:15px}.nm-config-trigger-controls .nm-config-continue strong{font-size:10px}.nm-config-trigger-controls .nm-config-continue small{font-size:10px}.nm-config-misses-field{gap:5px}.nm-config-ladder-field{margin-top:9px}}
.nm-config-filter-mode{display:grid;grid-template-columns:max-content max-content max-content;align-items:center;gap:5px;width:max-content;max-width:100%;justify-content:start}
.nm-config-filter-actions,.nm-config-filter-positions{display:flex;align-items:center;gap:7px;min-width:0}
.nm-config-filter-positions{justify-content:flex-start}
.nm-config-filter-positions>span{color:#8591a5;font-size:10px;font-weight:450}
.nm-config-checkbox-option{display:inline-flex;align-items:center;gap:4px;margin:0;color:#66758b;font-size:10px;font-weight:600;white-space:nowrap;cursor:pointer}
.nm-config-checkbox-option input{appearance:none;display:grid;flex:none;width:14px;height:14px;place-items:center;margin:0;border:1px solid #bcc8da;border-radius:4px;background:#fff;cursor:pointer}
.nm-config-checkbox-option input:checked{border-color:#315efb;background:#315efb}
.nm-config-checkbox-option input:checked:after{content:'✓';color:#fff;font-size:10px;font-weight:800;line-height:1}
.nm-config-checkbox-option input:focus-visible{outline:2px solid #315efb;outline-offset:2px}
.nm-config-filter-positions .nm-config-checkbox-option{gap:3px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-checkbox-option{color:#d0d9e7}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-checkbox-option input{border-color:#58677b;background:#202d3e}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-checkbox-option input:checked{border-color:#647ce0;background:#647ce0}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-filter-positions>span{color:#9aa9bd}
.nm-execution-choice-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.nm-execution-choice{position:relative;display:flex;min-width:0;min-height:74px;align-items:center;border:1px solid #dce4ef;border-radius:13px;background:#fafcff;padding:10px 12px;cursor:pointer;transition:border-color .15s,background .15s,box-shadow .15s}
.nm-execution-choice input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer}
.nm-execution-choice>span{display:grid;gap:5px;min-width:0}
.nm-execution-choice strong{display:flex;align-items:center;gap:7px;color:#34435a;font-size:13px;font-weight:800}
.nm-execution-choice small{color:#76849a;font-size:10px;line-height:1.35}
.nm-execution-sim strong .fa{color:#5274d9}.nm-execution-real strong .fa{color:#c4473b}
.nm-execution-sim.selected{border-color:#4770ed;background:#edf3ff;box-shadow:0 0 0 2px rgba(71,112,237,.12)}
.nm-execution-real.selected{border-color:#d4483f;background:#fff0ee;box-shadow:0 0 0 2px rgba(212,72,63,.14)}
.nm-execution-choice input:focus-visible+span{outline:2px solid #315efb;outline-offset:5px;border-radius:5px}
.nm-config-real-window{border:1px solid #f0b6ae;border-radius:12px;background:linear-gradient(120deg,#fff1ef,#fff8f5);padding:12px}
.nm-config-real-badge{margin-bottom:11px;color:#a62e28;font-size:11px;line-height:1.5}
.nm-bet-mode-badge{display:inline-flex;align-items:center;gap:3px;border-radius:999px;padding:2px 6px;font-size:9px;font-weight:800;line-height:1.2}
.nm-bet-mode-badge.sim{background:#eaf0ff;color:#3658af}.nm-bet-mode-badge.real{background:#ffebe8;color:#ad3329}
.nm-bet-mode-mini{display:inline-grid;flex:none;width:15px;height:15px;place-items:center;border-radius:5px;font-size:8px;font-weight:900;line-height:1}
.nm-bet-mode-mini.sim{background:#eaf0ff;color:#3658af}.nm-bet-mode-mini.real{background:#ffebe8;color:#ad3329}
.nm-scheme-menu button#nm-edit-scheme-settings{color:var(--nm-teal)}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-execution-choice{border-color:#40516a;background:#1c2939}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-execution-choice strong{color:#e4ebf5}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-execution-choice small{color:#a8b6c9}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-execution-sim.selected{border-color:#647ce0;background:#26345a}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-execution-real.selected{border-color:#bc625d;background:#452d34}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-real-window{border-color:#86554f;background:#38282e}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-config-real-badge{color:#ffb8ae}
@media(max-width:760px){.nm-execution-choice-grid{grid-template-columns:1fr}.nm-execution-choice{min-height:58px;padding:9px 11px}.nm-execution-choice>span{grid-template-columns:1fr;gap:3px}.nm-execution-choice small{font-size:10px}}
@media(max-width:760px){.nm-config-filter-grid{grid-template-columns:minmax(0,1fr)}.nm-config-filter-mode{grid-template-columns:max-content max-content max-content;gap:5px}.nm-config-filter-actions,.nm-config-filter-positions{gap:5px}.nm-config-checkbox-option{gap:3px;font-size:10px}}
.nm-alert-settings-button{display:inline-flex;align-items:center;gap:5px;height:29px;padding:0 9px;border:1px solid var(--xl-border,var(--nm-line));border-radius:6px;background:var(--xl-surface,var(--nm-paper));color:var(--xl-muted,var(--nm-muted));font-size:11px;cursor:pointer}
.nm-alert-settings-button[aria-pressed="true"]{border-color:#e2ad57;background:#fff7e7;color:#98620c}
.nm-alert-settings-button[aria-pressed="true"] .fa{color:#d49522}
.nm-alert-status{max-width:220px;overflow:hidden;color:var(--xl-muted,var(--nm-muted));font-size:10px;text-overflow:ellipsis;white-space:nowrap}
.nm-alert-status.active{color:#98620c;font-weight:650}
.nm-file-actions button[data-action="alert-toggle"]{color:#87949b}
.nm-file-actions button[data-action="alert-toggle"][aria-pressed="true"]{border-color:#e5c27c;background:#fff7e7;color:#a66b09}
.nm-alert-dialog[hidden]{display:none!important}.nm-alert-dialog{position:fixed;inset:0;z-index:12010;display:grid;place-items:center;padding:18px}
.nm-alert-backdrop{position:absolute;inset:0;background:rgba(11,22,37,.52);backdrop-filter:blur(4px)}
.nm-alert-panel{position:relative;display:grid;grid-template-rows:auto minmax(0,1fr) auto;width:min(480px,100%);max-height:min(680px,calc(100dvh - 36px));overflow:hidden;border:1px solid var(--xl-border,var(--nm-line));border-radius:16px;background:var(--xl-surface,var(--nm-paper));box-shadow:0 24px 80px rgba(8,22,42,.28);color:var(--xl-text,var(--nm-ink));outline:none}
.nm-alert-header{display:flex;align-items:center;gap:11px;padding:16px 18px;border-bottom:1px solid var(--xl-border,var(--nm-line));background:var(--xl-header,var(--nm-paper))}
.nm-alert-icon{display:grid;flex:none;width:38px;height:38px;place-items:center;border-radius:12px;background:#fff4dc;color:#c08116;font-size:16px}
.nm-alert-header>div:nth-child(2){flex:1;min-width:0}.nm-alert-header h2{margin:0;font-size:16px}.nm-alert-header p{margin:4px 0 0;color:var(--xl-muted,var(--nm-muted));font-size:10px;line-height:1.45}
.nm-alert-header>button{display:grid;flex:none;width:30px;height:30px;place-items:center;border:1px solid var(--xl-border,var(--nm-line));border-radius:8px;background:var(--xl-surface,var(--nm-paper));color:var(--xl-muted,var(--nm-muted));cursor:pointer}
.nm-alert-content{overflow:auto;padding:15px 18px}.nm-alert-enable{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid var(--xl-border,var(--nm-line));border-radius:11px;background:var(--xl-page,var(--nm-ground));cursor:pointer}
.nm-alert-enable input,.nm-alert-file-row input{width:17px;height:17px;accent-color:#d49522;cursor:pointer}.nm-alert-enable span{display:grid;gap:3px}.nm-alert-enable strong{font-size:12px}.nm-alert-enable small,.nm-alert-file-heading small{color:var(--xl-muted,var(--nm-muted));font-size:10px}
.nm-alert-thresholds{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:12px}.nm-alert-thresholds label{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 10px;border:1px solid var(--xl-border,var(--nm-line));border-radius:9px;font-size:11px}
.nm-alert-bet-note{margin:8px 0 0;color:var(--xl-muted,var(--nm-muted));font-size:10px;line-height:1.45}
.nm-alert-thresholds label>span:last-child{display:flex;align-items:center;gap:4px;color:var(--xl-muted,var(--nm-muted))}.nm-alert-thresholds input{width:66px;height:30px;border:1px solid var(--xl-border,var(--nm-line));border-radius:6px;background:var(--xl-surface,var(--nm-paper));color:var(--xl-text,var(--nm-ink));text-align:center;font-size:13px}
.nm-alert-file-heading{display:flex;justify-content:space-between;gap:9px;margin:17px 0 7px}.nm-alert-file-heading strong{font-size:11px}.nm-alert-file-list{display:grid;gap:5px}
.nm-alert-file-row{display:flex;align-items:center;gap:8px;min-width:0;padding:7px 9px;border:1px solid var(--xl-border,var(--nm-line));border-radius:8px;color:var(--xl-text,var(--nm-ink));font-size:11px;cursor:pointer}
.nm-alert-file-row span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.nm-alert-file-empty{padding:12px;border:1px dashed var(--xl-border,var(--nm-line));border-radius:8px;color:var(--xl-muted,var(--nm-muted));font-size:11px;text-align:center}
.nm-alert-feedback{min-height:16px;margin-top:8px;color:var(--xl-muted,var(--nm-muted));font-size:10px}.nm-alert-feedback.error{color:#b43636}.nm-alert-feedback.success{color:#167a61}
.nm-alert-footer{display:flex;align-items:center;gap:7px;padding:11px 14px;border-top:1px solid var(--xl-border,var(--nm-line));background:var(--xl-header,var(--nm-paper))}.nm-alert-footer>span{flex:1}.nm-alert-footer .nm-button{height:34px;padding:0 10px;font-size:10px}.nm-alert-footer #nm-alert-test{display:inline-flex;align-items:center;gap:5px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-alert-settings-button[aria-pressed="true"],html[data-xl-theme="dark"] body.xl-admin-shell .nm-file-actions button[data-action="alert-toggle"][aria-pressed="true"]{border-color:#80663a;background:#3a3021;color:#f0c56e}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-alert-icon{background:#3a3021;color:#f0c56e}
@media(max-width:760px){.nm-alert-settings-button{width:29px;justify-content:center;padding:0}.nm-alert-settings-button span{display:none}.nm-alert-status{max-width:110px;font-size:9px}.nm-alert-dialog{align-items:end;padding:0}.nm-alert-panel{width:100%;max-height:min(82dvh,680px);border-radius:18px 18px 0 0;border-bottom:0}.nm-alert-header{padding:12px 14px}.nm-alert-content{padding:12px}.nm-alert-footer{padding:9px 10px calc(9px + env(safe-area-inset-bottom))}.nm-alert-footer #nm-alert-test,.nm-alert-footer #nm-alert-notification{flex:1}.nm-alert-footer>span{display:none}.nm-alert-footer .nm-button{white-space:nowrap}}
.nm-monitor-sound-fields{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:10px;padding:9px 11px;border:1px solid var(--cfg-line);border-radius:11px;background:#f7f9fd}
.nm-monitor-sound-fields[hidden]{display:none!important}.nm-monitor-sound-enable,.nm-bet-sound-follow{display:inline-flex;align-items:center;gap:6px;color:var(--cfg-ink);font-size:11px;font-weight:650;cursor:pointer}
.nm-monitor-sound-enable input,.nm-bet-sound-follow input{width:15px;height:15px;accent-color:#315efb}
.nm-monitor-sound-threshold,.nm-bet-sound-threshold{display:inline-flex;align-items:center;gap:5px;color:var(--cfg-muted);font-size:11px}
.nm-monitor-sound-threshold input,.nm-bet-sound-threshold input{width:58px;height:31px;padding:0 5px;border:1px solid var(--cfg-line);border-radius:8px;background:#fff;color:var(--cfg-ink);text-align:center}
.nm-monitor-sound-fields>small,.nm-bet-sound-controls>small{flex-basis:100%;color:var(--cfg-muted);font-size:10px;line-height:1.4}
.nm-sound-test-button{display:inline-flex;align-items:center;gap:5px;min-height:31px;padding:0 9px;border:1px solid #d5e1fa;border-radius:8px;background:#fff;color:#315efb;font-size:10px;font-weight:700;cursor:pointer}
.nm-sound-test-button:hover{background:#edf3ff}.nm-bet-sound-controls{display:flex;align-items:center;flex-wrap:wrap;gap:9px;margin:11px 0;padding:9px 11px;border:1px solid var(--cfg-line);border-radius:11px;background:#f7f9fd}
.nm-bet-sound-threshold input:disabled{opacity:.5;background:#edf0f5}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-monitor-sound-fields,html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-sound-controls{border-color:#34445b;background:#1c2939}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-monitor-sound-threshold input,html[data-xl-theme="dark"] body.xl-admin-shell .nm-bet-sound-threshold input,html[data-xl-theme="dark"] body.xl-admin-shell .nm-sound-test-button{border-color:#43536a;background:#202e40;color:#aac1ff}
@media(max-width:760px){.nm-monitor-sound-fields,.nm-bet-sound-controls{gap:8px;padding:8px}.nm-monitor-sound-fields>small,.nm-bet-sound-controls>small{font-size:9px}}
.nm-alert-panel{grid-template-rows:auto minmax(0,1fr) auto auto;width:min(520px,100%);max-width:100%;min-width:0}
.nm-alert-panel #nm-alert-feedback{margin:0;padding:6px 16px;font-size:12px}
.nm-alert-panel .nm-alert-content{min-width:0}
#nm-turn-settings{margin-top:16px;font-size:13px}
#nm-turn-settings p{font-size:12px;margin:4px 0 8px;line-height:1.5}
.nm-turn-rule,.nm-turn-rule label,.nm-turn-options,.nm-turn-legacy{display:flex;align-items:center;gap:6px;margin:0;white-space:nowrap}
.nm-turn-rule{flex-wrap:wrap;gap:6px 10px;padding:8px 0;border-bottom:1px solid var(--xl-border,var(--nm-line))}
.nm-turn-rule label,.nm-turn-legacy{font-weight:500;cursor:pointer;min-height:34px}
.nm-turn-rule input[type=number],.nm-turn-color{width:64px;height:34px;box-sizing:border-box;padding:2px;border:1px solid var(--xl-border,var(--nm-line));border-radius:6px;background:var(--xl-surface,var(--nm-paper));color:inherit;text-align:center;font-variant-numeric:tabular-nums}
.nm-turn-options{margin-left:auto;gap:12px}.nm-turn-color{width:44px;cursor:pointer}
#nm-turn-settings input[type=checkbox]{width:17px;height:17px;margin:0;accent-color:var(--nm-teal);cursor:pointer}
.nm-turn-legacy{margin-top:10px}.nm-alert-panel :focus-visible{outline:2px solid var(--nm-teal);outline-offset:2px}
.number-monitor .nm-streak-button .nm-streak.nm-turn{padding:0;background:transparent;font-variant-numeric:tabular-nums}
.nm-streak.nm-turn .fa,.nm-streak.nm-turn .nm-streak-text,.nm-turn-arrow{display:none}
.nm-turn-mark{display:grid;min-width:29px;padding:2px 3px;border-radius:4px;line-height:1.1;white-space:nowrap;font-size:11px;outline:1px solid var(--nm-line)}
.nm-mode-detail .nm-turn-mark{display:inline-flex;gap:3px;padding:5px}
.nm-mode-detail .nm-turn-arrow{display:inline}
@media(max-width:520px){
    .nm-alert-dialog{grid-template-columns:minmax(0,1fr)}
    .nm-alert-panel .nm-alert-footer{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
    .nm-alert-footer .nm-button{justify-content:center;height:40px;font-size:12px}
    .nm-alert-thresholds label{flex-direction:column;gap:4px}
    .nm-turn-rule{font-size:12px;column-gap:6px}.nm-turn-rule input[type=number]{width:54px;height:38px}
    .nm-turn-options{width:100%;justify-content:flex-end;gap:16px}.nm-turn-options label,.nm-turn-color{height:40px}
}
</style>

<script>
// SOUND_ALERT_HELPERS_START
function numberMonitorTurnRules(saved) {
    var rules = {};
    [1, 2].forEach(function (target) {
        var item = saved && saved[target] || {};
        var valid = [item.before, item.after].every(function (value) {
            return Number.isInteger(value) && value >= 1 && value <= 10000;
        });
        rules[target] = {
            enabled:valid && item.enabled === true,
            before:valid ? item.before : 3,
            after:valid ? item.after : 1,
            color:typeof item.color === 'string' && /^#[0-9a-f]{6}$/i.test(item.color) ? item.color : (target === 1 ? '#155bc2' : '#f5b52b'),
            sound:item.sound === true
        };
    });
    return rules;
}

function numberMonitorTurnMatch(scheme, rules, qihao) {
    var target = Number(scheme.current_status);
    var rule = rules && rules[target];
    if (!rule || !rule.enabled || !qihao || String(scheme.last_qihao || '') !== String(qihao)
        || !(Number(scheme.previous_streak_count) >= rule.before) || Number(scheme.streak_count) !== rule.after) return null;
    return rule;
}

function numberMonitorTurnInk(color) {
    var channels = color.slice(1).match(/../g).map(function (part) {
        var c = parseInt(part, 16) / 255;
        return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722 > 0.179 ? '#000' : '#fff';
}

function numberMonitorSoundAlertMatches(files, monitorMisses, fileEnabled, rules, qihao, legacy) {
    var matches = [];
    (files || []).forEach(function (file) {
        var fileId = String(file.id);
        if (Number(file.status) !== 1
            || (Object.prototype.hasOwnProperty.call(fileEnabled || {}, fileId) && fileEnabled[fileId] === false)) return;
        var monitorCount = 0;
        var betCount = 0;
        (file.schemes || []).forEach(function (scheme) {
            var turn = numberMonitorTurnMatch(scheme, rules, qihao);
            var threshold = Number(scheme.bet_mode) === 1
                ? Number(scheme.bet_sound_misses || scheme.bet_trigger_misses || monitorMisses)
                : Number(monitorMisses);
            // 命中转换时以该规则的响铃选择为准，避免静音标色被原遗漏规则覆盖。
            if (turn ? !turn.sound : (legacy === false || Number(scheme.current_status) !== 2
                || !(Number(scheme.streak_count || 0) >= threshold))) return;
            if (Number(scheme.bet_mode) === 1) betCount++;
            else monitorCount++;
        });
        var count = monitorCount + betCount;
        if (count) matches.push({name:file.name, count:count, monitor_count:monitorCount, bet_count:betCount});
    });
    return {
        count:matches.reduce(function (total, item) { return total + item.count; }, 0),
        monitor_count:matches.reduce(function (total, item) { return total + item.monitor_count; }, 0),
        bet_count:matches.reduce(function (total, item) { return total + item.bet_count; }, 0),
        files:matches
    };
}

function numberMonitorSoundAlertReady(state, enabled, ownerCanEdit, lastAlertedQihao) {
    var latest = state && state.draws && state.draws[0];
    var qihao = latest ? String(latest.qihao || '') : '';
    return !!ownerCanEdit && !!enabled && !!qihao
        && Number(state.latest_draw_id || 0) > 0
        && Number(state.processed_draw_id || 0) >= Number(state.latest_draw_id || 0)
        && String(lastAlertedQihao || '') !== qihao;
}

function numberMonitorSoundAlertThresholdReached(matchCount, minimumCount) {
    return Number(minimumCount) > 0 && Number(matchCount) >= Number(minimumCount);
}

function numberMonitorHeartbeatNeedsRefresh(heartbeat, observedDrawId, observedProcessedDrawId) {
    var latestDrawId = Number(heartbeat && heartbeat.latest_draw_id || 0);
    var processedDrawId = Number(heartbeat && heartbeat.processed_draw_id || 0);
    return processedDrawId >= latestDrawId && latestDrawId > 0
        && (latestDrawId > Number(observedDrawId || 0)
            || processedDrawId > Number(observedProcessedDrawId || 0));
}

function numberMonitorRetryDelay(failureCount) {
    return Math.min(60000, 10000 * Math.pow(2, Math.max(0, Number(failureCount) - 1)));
}
// SOUND_ALERT_HELPERS_END
(function () {
    var root = document.getElementById('number-monitor');
    document.documentElement.classList.add('nm-page-shell');
    document.body.classList.add('nm-page-shell');
    var lotteryType = Number(root.dataset.lotteryType);
    var ownerUid = Number(root.dataset.ownerUid);
    var ownUid = Number(root.dataset.ownUid);
    var isSuperAdmin = root.dataset.adminView === '1';
    var canEdit = ownerUid === ownUid;
    root.classList.toggle('nm-readonly', !canEdit);
    var csrf = root.dataset.csrf;
    var state = <?= $stateJson ?>;
    var selectedFile = null;
    var selectedFolderFiles = [];
    var selectedFolderName = '';
    var selectedImportToken = '';
    var folderPreviewEntries = [];
    var previewed = false;
    var previewSchemes = [];
    var positionLimitsEdited = false;
    var busy = false;
    var loadingData = false;
    var loadingHeartbeat = false;
    var pollTimer = null;
    var pollDenied = false;
    var pollFailureCount = 0;
    var pollRetryDelay = 0;
    var pollCycleMs = 5 * 60 * 1000;
    var hiddenHeartbeatMs = 30 * 1000;
    var pollStartMs = 20 * 1000;
    var pollEndMs = 90 * 1000;
    var clockOffsetMs = Number(state.server_now) ? Number(state.server_now) * 1000 - Date.now() : 0;
    var activeCycle = Math.floor((Date.now() + clockOffsetMs) / pollCycleMs);
    var settledCycle = -1;
    var observedDrawId = Number(state.latest_draw_id || 0);
    var observedProcessedDrawId = Number(state.processed_draw_id || 0);
    var input = document.getElementById('nm-file-input');
    var folderInput = document.getElementById('nm-folder-input');
    var dropzone = document.getElementById('nm-dropzone');
    var previewButton = document.getElementById('nm-preview');
    var createButton = document.getElementById('nm-create');
    var folderButton = document.getElementById('nm-pick-folder');
    var feedback = document.getElementById('nm-feedback');
    var schemeDialog = document.getElementById('nm-scheme-dialog');
    var openedSchemeId = 0;
    var openedPreviewScheme = null;
    var openedPreviewEntries = [];
    var openedSchemePage = 1;
    var schemeTotalPages = 0;
    var schemeRequest = 0;
    var dialogMode = 'patterns';
    var schemeHasMore = false;
    var historyCursors = [0];
    var historyHasMore = false;
    var previousFocus = null;
    var previewPageSize = 400;
    var selectedSchemeForDeletion = null;
    var schemeMenu = document.getElementById('nm-scheme-menu');
    var importConfigDialog = document.getElementById('nm-import-config-dialog');
    document.body.appendChild(importConfigDialog);
    var importConfigPreviousFocus = null;
    var editingBetScheme = null;
    var editingBetOriginalSettings = null;
    var batchExportDialog = document.getElementById('nm-batch-export-dialog');
    var batchExportFrame = document.getElementById('nm-batch-export-frame');
    var batchExportPreviousFocus = null;
    var drawsToggle = document.getElementById('nm-mobile-draws-toggle');
    var drawsBackdrop = document.getElementById('nm-draws-backdrop');
    var drawsPreviousFocus = null;
    var displayMode = 'compact';
    try { displayMode = localStorage.getItem('number-monitor-display-mode') === 'detail' ? 'detail' : 'compact'; } catch (error) {}
    var colorMode = 'green-red';
    try { colorMode = localStorage.getItem('number-monitor-color-mode') === 'red-black' ? 'red-black' : 'green-red'; } catch (error) {}
    var alertStorageKey = 'number-monitor-sound-alert:' + ownUid + ':' + lotteryType;
    var alertSettings = {enabled:false, monitorMisses:3, minCount:1, fileEnabled:{}, lastAlertedQihao:'', turns:numberMonitorTurnRules(), legacy:true};
    try {
        var savedAlertSettings = JSON.parse(localStorage.getItem(alertStorageKey) || 'null');
        if (savedAlertSettings && typeof savedAlertSettings === 'object') {
            alertSettings.enabled = savedAlertSettings.enabled === true;
            alertSettings.turns = numberMonitorTurnRules(savedAlertSettings.turns);
            alertSettings.legacy = savedAlertSettings.legacy !== false;
            alertSettings.monitorMisses = Math.max(1, Math.min(10000,
                parseInt(savedAlertSettings.monitorMisses || savedAlertSettings.misses, 10) || 3));
            alertSettings.minCount = Math.max(1, Math.min(10000, parseInt(savedAlertSettings.minCount, 10) || 1));
            alertSettings.fileEnabled = savedAlertSettings.fileEnabled && typeof savedAlertSettings.fileEnabled === 'object' ? savedAlertSettings.fileEnabled : {};
            alertSettings.lastAlertedQihao = String(savedAlertSettings.lastAlertedQihao || '');
        }
    } catch (error) {}
    var alertAudioContext = null;
    var alertDialogPreviousFocus = null;
    var alertAudioBlockedQihao = '';

    function persistAlertSettings() {
        try { localStorage.setItem(alertStorageKey, JSON.stringify(alertSettings)); } catch (error) {}
    }

    function fileAlertEnabled(fileId) {
        var key = String(fileId);
        return !Object.prototype.hasOwnProperty.call(alertSettings.fileEnabled, key) || alertSettings.fileEnabled[key] !== false;
    }

    function setAlertFeedback(elementId, message, stateName) {
        var feedback = document.getElementById(elementId);
        if (!feedback) return;
        feedback.textContent = message;
        feedback.classList.toggle('error', stateName === 'error');
        feedback.classList.toggle('success', stateName === 'success');
    }

    function playSoundTest(elementId) {
        setAlertFeedback(elementId, '正在播放测试声音…', '');
        return playAlertTone(true).then(function () {
            alertSettings.enabled = true;
            alertAudioBlockedQihao = '';
            persistAlertSettings();
            var monitorEnabledInput = document.getElementById('nm-monitor-alert-enabled');
            if (monitorEnabledInput) monitorEnabledInput.checked = true;
            var modalEnabledInput = document.getElementById('nm-alert-enabled');
            if (modalEnabledInput) modalEnabledInput.checked = true;
            renderAlertSettings();
            setAlertFeedback(elementId, '试听成功，已开启。', 'success');
            evaluateSoundAlert();
            return true;
        }).catch(function (error) {
            setAlertFeedback(elementId, error.message || '未能播放，请检查浏览器声音权限和设备音量。', 'error');
            return false;
        });
    }

    function syncMonitorSoundFields() {
        var enabled = document.getElementById('nm-monitor-alert-enabled');
        var misses = document.getElementById('nm-monitor-alert-misses');
        if (enabled) enabled.checked = alertSettings.enabled;
        if (misses) misses.value = alertSettings.monitorMisses;
    }

    function saveMonitorSoundSettings(settings) {
        var changed = alertSettings.monitorMisses !== Number(settings.monitor_sound_misses)
            || alertSettings.enabled !== (settings.monitor_sound_enabled === true);
        alertSettings.enabled = settings.monitor_sound_enabled === true;
        alertSettings.monitorMisses = Number(settings.monitor_sound_misses);
        if (changed) alertSettings.lastAlertedQihao = '';
        persistAlertSettings();
        renderAlertSettings();
    }

    function syncBetSoundControls() {
        var follow = document.getElementById('nm-bet-sound-follow-trigger');
        var misses = document.getElementById('nm-bet-sound-misses');
        if (!follow || !misses) return;
        misses.disabled = follow.checked;
        if (follow.checked) misses.value = document.getElementById('nm-bet-trigger-misses').value || '1';
    }

    function renderAlertSettings() {
        var toggle = document.getElementById('nm-alert-settings');
        var status = document.getElementById('nm-alert-status');
        if (!toggle || !status) return;
        var turnsOn = state.supports_previous_streak && (alertSettings.turns[1].enabled || alertSettings.turns[2].enabled);
        var active = alertSettings.enabled || turnsOn;
        toggle.setAttribute('aria-pressed', active ? 'true' : 'false');
        toggle.title = '设置颜色和声音提醒';
        status.classList.toggle('active', !!active);
        if (!status.dataset.notice) {
            status.textContent = (turnsOn ? '转换标色 · ' : '') + (alertSettings.enabled
                ? (alertSettings.legacy ? '监控错' + alertSettings.monitorMisses + '期 · 投注按方案' : '仅转换响铃') + ' · 至少' + alertSettings.minCount + '套'
                : '声音关闭');
        }
        var fileList = document.getElementById('nm-alert-file-list');
        if (!fileList) return;
        var alertDialog = document.getElementById('nm-alert-dialog');
        if (alertDialog && !alertDialog.hidden) return;
        var files = (state.files || []).filter(function (file) { return Number(file.uid || ownUid) === ownUid; });
        fileList.innerHTML = files.length ? files.map(function (file) {
            var enabled = fileAlertEnabled(file.id);
            return '<label class="nm-alert-file-row"><input type="checkbox" data-alert-file-id="' + Number(file.id) + '"' + (enabled ? ' checked' : '') + '><span title="' + escapeHtml(file.name) + '">' + escapeHtml(file.name) + (Number(file.status) === 1 ? '' : ' · 已暂停') + '</span></label>';
        }).join('') : '<div class="nm-alert-file-empty">当前没有监控文件</div>';
    }

    function countAlertMatches() {
        var latest = state.draws && state.draws[0];
        return numberMonitorSoundAlertMatches(state.files || [], alertSettings.monitorMisses, alertSettings.fileEnabled,
            state.supports_previous_streak && alertSettings.turns, latest && latest.qihao, alertSettings.legacy);
    }

    function playAlertTone(testTone) {
        var AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return Promise.reject(new Error('当前浏览器不支持声音提醒'));
        try {
            if (!alertAudioContext) alertAudioContext = new AudioContextClass();
        } catch (error) {
            return Promise.reject(new Error('无法启动浏览器声音，请检查设备音频设置'));
        }
        return alertAudioContext.resume().then(function () {
            var startAt = alertAudioContext.currentTime + 0.02;
            var tones = testTone ? [660, 880, 990] : [740, 980];
            tones.forEach(function (frequency, index) {
                var start = startAt + index * (testTone ? 0.13 : 0.18);
                var oscillator = alertAudioContext.createOscillator();
                var gain = alertAudioContext.createGain();
                oscillator.type = 'sine';
                oscillator.frequency.value = frequency;
                gain.gain.setValueAtTime(0.0001, start);
                gain.gain.exponentialRampToValueAtTime(0.32, start + 0.025);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.11);
                oscillator.connect(gain);
                gain.connect(alertAudioContext.destination);
                oscillator.start(start);
                oscillator.stop(start + 0.12);
            });
        });
    }

    function evaluateSoundAlert() {
        var latest = state.draws && state.draws[0];
        var qihao = latest ? String(latest.qihao || '') : '';
        if (!numberMonitorSoundAlertReady(state, alertSettings.enabled, canEdit, alertSettings.lastAlertedQihao)
            || alertSettings.lastAlertedQihao === qihao
            || alertAudioBlockedQihao === qihao) return;
        var match = countAlertMatches();
        if (!numberMonitorSoundAlertThresholdReached(match.count, alertSettings.minCount)) return;
        var fileSummary = match.files.map(function (file) {
            var modes = [];
            if (file.monitor_count) modes.push('监控' + file.monitor_count);
            if (file.bet_count) modes.push('投注' + file.bet_count);
            return file.name + ' ' + modes.join('+') + '套';
        }).join('、');
        var status = document.getElementById('nm-alert-status');
        if (status) {
            status.dataset.notice = '1';
            status.textContent = '提醒：监控' + match.monitor_count + ' · 投注' + match.bet_count + ' · ' + fileSummary;
            status.title = '第' + qihao + '期开奖达到提醒条件：' + fileSummary;
        }
        var notificationSent = showAlertNotification(match, qihao);
        playAlertTone(false).then(function () {
            markAlertDelivered(qihao);
        }).catch(function () {
            if (notificationSent) {
                markAlertDelivered(qihao);
            } else {
                alertAudioBlockedQihao = qihao;
                if (status) status.textContent = '达到提醒条件 · 点击试听启用声音';
            }
        });
    }

    function markAlertDelivered(qihao) {
        alertSettings.lastAlertedQihao = qihao;
        alertAudioBlockedQihao = '';
        persistAlertSettings();
    }

    function showAlertNotification(match, qihao) {
        if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return false;
        var fileSummary = match.files.map(function (file) {
            var modes = [];
            if (file.monitor_count) modes.push('监控' + file.monitor_count);
            if (file.bet_count) modes.push('投注' + file.bet_count);
            return file.name + ' ' + modes.join('+') + '套';
        }).join('、');
        var notification;
        try {
            notification = new Notification('号码监控提醒', {
                body:'第' + qihao + '期 · ' + fileSummary,
                tag:'number-monitor-' + lotteryType + '-' + qihao,
                renotify:false,
            });
        } catch (error) {
            return false;
        }
        notification.onclick = function () {
            window.focus();
            notification.close();
        };
        return true;
    }

    function requestDesktopNotifications() {
        var status = document.getElementById('nm-alert-notification-status');
        if (!('Notification' in window)) {
            status.textContent = '此浏览器不支持桌面通知';
            status.className = 'nm-alert-feedback error';
            return;
        }
        if (Notification.permission === 'granted') {
            status.textContent = '桌面通知已开启';
            status.className = 'nm-alert-feedback success';
            return;
        }
        if (Notification.permission === 'denied') {
            status.textContent = '通知权限已被浏览器拒绝，请在网站设置中允许通知';
            status.className = 'nm-alert-feedback error';
            return;
        }
        Notification.requestPermission().then(function (permission) {
            status.className = permission === 'granted' ? 'nm-alert-feedback success' : 'nm-alert-feedback error';
            status.textContent = permission === 'granted'
                ? '桌面通知已开启'
                : '未获得通知权限，请在浏览器提示中选择允许';
        }).catch(function () {
            status.textContent = '无法请求通知权限，请检查浏览器网站设置';
            status.className = 'nm-alert-feedback error';
        });
    }

    function openAlertSettings() {
        var dialog = document.getElementById('nm-alert-dialog');
        if (!dialog || !canEdit) return;
        alertDialogPreviousFocus = document.activeElement;
        document.getElementById('nm-turn-settings').hidden = !state.supports_previous_streak;
        document.getElementById('nm-alert-legacy').checked = alertSettings.legacy;
        dialog.querySelectorAll('.nm-turn-rule').forEach(function (row) {
            var rule = alertSettings.turns[row.dataset.target];
            row.querySelector('.nm-turn-on').checked = rule.enabled;
            row.querySelector('.nm-turn-before').value = rule.before;
            row.querySelector('.nm-turn-after').value = rule.after;
            row.querySelector('.nm-turn-color').value = rule.color;
            row.querySelector('.nm-turn-sound').checked = rule.sound;
        });
        document.getElementById('nm-alert-enabled').checked = alertSettings.enabled;
        document.getElementById('nm-alert-monitor-misses').value = alertSettings.monitorMisses;
        document.getElementById('nm-alert-min-count').value = alertSettings.minCount;
        setAlertFeedback('nm-alert-feedback', alertSettings.enabled
            ? '仅监控遗漏期数保存在此浏览器；遗漏投注的声音期数保存在每套方案。'
            : '当前声音关闭。可点击试听并启用声音。', '');
        renderAlertSettings();
        dialog.hidden = false;
        dialog.querySelector('.nm-alert-content').scrollTop = 0;
        document.body.classList.add('nm-dialog-open');
        dialog.querySelector('.nm-alert-panel').focus();
    }

    function closeAlertSettings() {
        var dialog = document.getElementById('nm-alert-dialog');
        if (!dialog) return;
        dialog.hidden = true;
        document.body.classList.remove('nm-dialog-open');
        if (alertDialogPreviousFocus && document.contains(alertDialogPreviousFocus)) alertDialogPreviousFocus.focus();
    }

    function saveAlertSettings() {
        var misses = Number(document.getElementById('nm-alert-monitor-misses').value);
        var minCount = Number(document.getElementById('nm-alert-min-count').value);
        var feedbackNode = document.getElementById('nm-alert-feedback');
        if (!Number.isInteger(misses) || misses < 1 || misses > 10000
            || !Number.isInteger(minCount) || minCount < 1 || minCount > 10000) {
            feedbackNode.textContent = '遗漏期数和方案数量请填写 1 到 10,000 的整数';
            feedbackNode.className = 'nm-alert-feedback error';
            return;
        }
        if (state.supports_previous_streak) {
            var rows = document.querySelectorAll('#nm-turn-settings .nm-turn-rule');
            var turns = {};
            for (var i = 0; i < rows.length; i++) {
                var row = rows[i];
                var enabled = row.querySelector('.nm-turn-on').checked;
                var before = row.querySelector('.nm-turn-before');
                var after = row.querySelector('.nm-turn-after');
                var invalid = [before, after].find(function (input) { return !input.value || !input.validity.valid; });
                if (enabled && invalid) {
                    setAlertFeedback('nm-alert-feedback', '连续期数请填写 1 到 10,000 的整数', 'error');
                    invalid.focus();
                    return;
                }
                turns[row.dataset.target] = {enabled:enabled, before:Number(before.value), after:Number(after.value),
                    color:row.querySelector('.nm-turn-color').value, sound:row.querySelector('.nm-turn-sound').checked};
            }
            var legacy = document.getElementById('nm-alert-legacy').checked;
            if (!legacy && !turns[1].enabled && !turns[2].enabled) {
                setAlertFeedback('nm-alert-feedback', '请勾选一种转换提醒，或保留原有遗漏响铃。关闭全部声音请使用总开关。', 'error');
                return;
            }
            alertSettings.turns = numberMonitorTurnRules(turns);
            alertSettings.legacy = legacy;
        }
        alertSettings.enabled = document.getElementById('nm-alert-enabled').checked;
        alertSettings.monitorMisses = misses;
        alertSettings.minCount = minCount;
        alertSettings.fileEnabled = {};
        document.querySelectorAll('#nm-alert-file-list input[data-alert-file-id]').forEach(function (input) {
            alertSettings.fileEnabled[String(input.dataset.alertFileId)] = input.checked;
        });
        persistAlertSettings();
        var status = document.getElementById('nm-alert-status');
        if (status) delete status.dataset.notice;
        syncMonitorSoundFields();
        renderBoard();
        var turnSound = [1, 2].some(function (target) {
            return alertSettings.turns[target].enabled && alertSettings.turns[target].sound;
        });
        setAlertFeedback('nm-alert-feedback', !alertSettings.enabled && turnSound
            ? '已保存。声音总开关已关，目前只标色。' : '提醒设置已保存。', 'success');
        if (alertSettings.enabled) evaluateSoundAlert();
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char];
        });
    }

    function formatCount(value) {
        var number = Number(value || 0);
        return number.toLocaleString('en-US');
    }

    function formatElapsed(value) {
        var milliseconds = Math.max(0, Number(value) || 0);
        var totalMinutes = Math.floor(milliseconds / 60000);
        var hours = Math.floor(totalMinutes / 60);
        var minutes = totalMinutes % 60;
        return String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0');
    }

    function elapsedWithTooltip(value) {
        var milliseconds = Math.max(0, Number(value) || 0);
        var seconds = (milliseconds / 1000).toFixed(3).replace(/\.?0+$/, '');
        var title = '精确处理时间：' + seconds + ' 秒（' + Math.round(milliseconds) + ' 毫秒）';
        return '<span class="nm-duration" title="' + escapeHtml(title) + '" aria-label="' + escapeHtml(title) + '">' +
            escapeHtml(formatElapsed(milliseconds)) + '</span>';
    }

    function request(url, formData) {
        return fetch(url, {method:'POST', body:formData, credentials:'same-origin', headers:{'X-CSRF-Token':csrf}})
            .then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok || !body.success) throw new Error(body.message || '请求未完成');
                    return body;
                });
            });
    }

    function requestGet(url) {
        return fetch(url, {credentials:'same-origin', headers:{'Accept':'application/json'}})
            .then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok || !body.success) throw new Error(body.message || '读取设置失败');
                    return body;
                });
            });
    }

    function closeScheme() {
        schemeRequest++;
        schemeDialog.hidden = true;
        schemeDialog.querySelector('.nm-scheme-panel').classList.remove('loading');
        document.body.classList.remove('nm-dialog-open');
        if (previousFocus && document.contains(previousFocus)) previousFocus.focus();
    }

    function renderSchemePage(scheme) {
        var list = document.getElementById('nm-scheme-patterns');
        dialogMode = 'patterns';
        list.classList.remove('nm-history-list');
        list.setAttribute('aria-busy', 'false');
        schemeDialog.querySelector('.nm-scheme-panel').classList.remove('loading');
        openedSchemePage = Number(scheme.page);
        schemeTotalPages = Number(scheme.total_pages || 1);
        schemeHasMore = Boolean(scheme.has_more);
        document.getElementById('nm-scheme-title').textContent = scheme.title;
        document.getElementById('nm-scheme-summary').textContent = scheme.pattern_count + ' 组号码（' + scheme.total_unique + ' 个不同号码）· 重复以 × 次数展示';
        document.getElementById('nm-scheme-page').textContent = '第 ' + openedSchemePage + '/' + schemeTotalPages + ' 页 · 本页 ' + scheme.patterns.length + ' 个';
        document.getElementById('nm-pattern-page-controls').hidden = false;
        document.getElementById('nm-scheme-last').hidden = false;
        list.innerHTML = scheme.patterns.map(function (entry) {
            return '<span class="nm-pattern"><span>' + escapeHtml(entry.pattern) + '</span>' +
                (Number(entry.occurrence_count) > 1 ? '<span class="nm-pattern-count">×' + Number(entry.occurrence_count) + '</span>' : '') + '</span>';
        }).join('') || '<p class="nm-scheme-message">本页没有号码</p>';
        list.scrollTop = 0;
        document.getElementById('nm-scheme-prev').disabled = openedSchemePage <= 1;
        document.getElementById('nm-scheme-next').disabled = !schemeHasMore;
        document.getElementById('nm-scheme-last').disabled = openedSchemePage >= schemeTotalPages;
    }

    function renderHistoryPage(history, page) {
        var list = document.getElementById('nm-scheme-patterns');
        dialogMode = 'history';
        openedSchemePage = page;
        historyHasMore = Boolean(history.has_more);
        if (historyHasMore) historyCursors[page] = Number(history.next_before_id);
        list.classList.add('nm-history-list');
        list.setAttribute('aria-busy', 'false');
        schemeDialog.querySelector('.nm-scheme-panel').classList.remove('loading');
        document.getElementById('nm-scheme-title').textContent = history.title + ' · 监控历史';
        document.getElementById('nm-scheme-summary').textContent = '本次开始监控后的记录，最新在前 · 近 ' + Number(history.retention_days || 90) + ' 天';
        document.getElementById('nm-scheme-page').textContent = '第 ' + page + ' 页';
        document.getElementById('nm-pattern-page-controls').hidden = true;
        document.getElementById('nm-scheme-last').hidden = true;
        list.innerHTML = history.records.map(function (record) {
            var status = Number(record.status) === 1 ? 'hit' : Number(record.status) === 2 ? 'miss' : 'none';
            var label = status === 'hit' ? '中' : status === 'miss' ? '错' : '无结果';
            return '<div class="nm-history-row"><span class="nm-history-issue"><span>' + escapeHtml(record.qihao) + '</span><small class="nm-history-time">' + escapeHtml(formatFileTime(record.created_at)) + '</small></span>' +
                '<strong class="nm-history-code">' + escapeHtml(record.code || '----') + '</strong>' +
                '<span class="nm-history-status ' + status + '">' + label + '</span></div>';
        }).join('') || '<p class="nm-scheme-message">方案开始监控后暂无开奖记录</p>';
        list.scrollTop = 0;
        document.getElementById('nm-scheme-prev').disabled = page <= 1;
        document.getElementById('nm-scheme-next').disabled = !historyHasMore;
    }

    function loadHistoryPage(page) {
        if (page < 1 || page > historyCursors.length || !openedSchemeId || typeof historyCursors[page - 1] === 'undefined') return;
        var requestId = ++schemeRequest;
        var panel = schemeDialog.querySelector('.nm-scheme-panel');
        var list = document.getElementById('nm-scheme-patterns');
        panel.classList.add('loading');
        list.setAttribute('aria-busy', 'true');
        document.getElementById('nm-scheme-summary').textContent = '正在读取第 ' + page + ' 页历史…';
        document.getElementById('nm-scheme-prev').disabled = true;
        document.getElementById('nm-scheme-next').disabled = true;
        var url = root.dataset.historyUrl + '?id=' + openedSchemeId + '&before_id=' + historyCursors[page - 1];
        fetch(url, {credentials:'same-origin', headers:{'Accept':'application/json'}}).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body.success) throw new Error(body.message || '历史记录读取失败');
                return body.history;
            });
        }).then(function (history) {
            if (requestId !== schemeRequest || schemeDialog.hidden) return;
            renderHistoryPage(history, page);
        }).catch(function (error) {
            if (requestId !== schemeRequest || schemeDialog.hidden) return;
            document.getElementById('nm-scheme-summary').textContent = error.message;
            list.setAttribute('aria-busy', 'false');
            panel.classList.remove('loading');
            document.getElementById('nm-scheme-prev').disabled = openedSchemePage <= 1;
            document.getElementById('nm-scheme-next').disabled = !historyHasMore;
        });
    }

    function loadSchemePage(page) {
        if (page < 1 || page > 100 || (schemeTotalPages && page > schemeTotalPages)) return;
        if (openedPreviewScheme) {
            var start = (page - 1) * previewPageSize;
            if (start >= openedPreviewEntries.length) return;
            renderSchemePage({
                title: openedPreviewScheme.title,
                pattern_count: openedPreviewScheme.pattern_count,
                total_unique: openedPreviewEntries.length,
                total_pages: Math.max(1, Math.ceil(openedPreviewEntries.length / previewPageSize)),
                page: page,
                has_more: start + previewPageSize < openedPreviewEntries.length,
                patterns: openedPreviewEntries.slice(start, start + previewPageSize)
            });
            return;
        }
        if (!openedSchemeId) return;
        var requestId = ++schemeRequest;
        var list = document.getElementById('nm-scheme-patterns');
        schemeDialog.querySelector('.nm-scheme-panel').classList.add('loading');
        list.setAttribute('aria-busy', 'true');
        document.getElementById('nm-scheme-summary').textContent = '正在读取第 ' + page + ' 页号码…';
        document.getElementById('nm-scheme-prev').disabled = true;
        document.getElementById('nm-scheme-next').disabled = true;
        var url = root.dataset.schemeUrl + '?id=' + openedSchemeId + '&page=' + page + '&page_size=' + previewPageSize;
        fetch(url, {credentials:'same-origin', headers:{'Accept':'application/json'}}).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body.success) throw new Error(body.message || '号码读取失败');
                return body.scheme;
            });
        }).then(function (scheme) {
            if (requestId !== schemeRequest || schemeDialog.hidden) return;
            renderSchemePage(scheme);
        }).catch(function (error) {
            if (requestId !== schemeRequest || schemeDialog.hidden) return;
            document.getElementById('nm-scheme-summary').textContent = error.message;
            list.setAttribute('aria-busy', 'false');
            schemeDialog.querySelector('.nm-scheme-panel').classList.remove('loading');
            document.getElementById('nm-scheme-prev').disabled = openedSchemePage <= 1;
            document.getElementById('nm-scheme-next').disabled = !schemeHasMore;
        });
    }

    function openScheme(id, trigger) {
        openedPreviewScheme = null;
        openedPreviewEntries = [];
        openedSchemeId = Number(id);
        dialogMode = 'patterns';
        openedSchemePage = 1;
        schemeTotalPages = 0;
        schemeHasMore = false;
        historyCursors = [0];
        previousFocus = trigger;
        schemeDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        schemeDialog.querySelector('.nm-scheme-panel').classList.remove('nm-history-mode');
        document.getElementById('nm-scheme-title').textContent = '方案号码';
        document.getElementById('nm-scheme-patterns').classList.remove('nm-history-list');
        document.getElementById('nm-scheme-patterns').innerHTML = '';
        schemeDialog.querySelector('.nm-scheme-panel').focus();
        loadSchemePage(1);
    }

    function openHistory(id, trigger) {
        openedPreviewScheme = null;
        openedPreviewEntries = [];
        openedSchemeId = Number(id);
        dialogMode = 'history';
        openedSchemePage = 1;
        schemeTotalPages = 0;
        historyCursors = [0];
        historyHasMore = false;
        previousFocus = trigger;
        schemeDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        schemeDialog.querySelector('.nm-scheme-panel').classList.add('nm-history-mode');
        document.getElementById('nm-scheme-title').textContent = '监控历史';
        document.getElementById('nm-scheme-summary').textContent = '正在读取历史记录…';
        document.getElementById('nm-scheme-patterns').classList.add('nm-history-list');
        document.getElementById('nm-scheme-patterns').innerHTML = '';
        schemeDialog.querySelector('.nm-scheme-panel').focus();
        loadHistoryPage(1);
    }

    function openPreviewScheme(index, trigger) {
        var scheme = previewSchemes[index];
        if (!scheme) return;
        openedSchemeId = 0;
        dialogMode = 'patterns';
        openedPreviewScheme = scheme;
        openedPreviewEntries = [];
        var occurrences = Object.create(null);
        scheme.patterns.forEach(function (pattern) {
            if (occurrences[pattern]) {
                occurrences[pattern].occurrence_count++;
            } else {
                var entry = {pattern:pattern, occurrence_count:1};
                occurrences[pattern] = entry;
                openedPreviewEntries.push(entry);
            }
        });
        openedSchemePage = 1;
        schemeTotalPages = 0;
        previousFocus = trigger;
        schemeDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        schemeDialog.querySelector('.nm-scheme-panel').classList.remove('nm-history-mode');
        schemeDialog.querySelector('.nm-scheme-panel').focus();
        loadSchemePage(1);
    }

    function closeDraws() {
        if (!root.classList.contains('nm-mobile-draws-open')) return;
        root.classList.remove('nm-mobile-draws-open');
        drawsBackdrop.hidden = true;
        drawsToggle.setAttribute('aria-expanded', 'false');
        document.getElementById('nm-wall-draws').setAttribute('aria-expanded', 'false');
        document.getElementById('nm-draws-panel').removeAttribute('role');
        document.getElementById('nm-draws-panel').removeAttribute('aria-modal');
        document.body.classList.remove('nm-dialog-open');
        if (drawsPreviousFocus && document.contains(drawsPreviousFocus)) drawsPreviousFocus.focus();
    }

    function openDraws() {
        if (window.innerWidth > 1600) return;
        drawsPreviousFocus = document.activeElement;
        root.classList.add('nm-mobile-draws-open');
        drawsBackdrop.hidden = false;
        drawsToggle.setAttribute('aria-expanded', 'true');
        document.getElementById('nm-wall-draws').setAttribute('aria-expanded', 'true');
        document.getElementById('nm-draws-panel').setAttribute('role', 'dialog');
        document.getElementById('nm-draws-panel').setAttribute('aria-modal', 'true');
        document.body.classList.add('nm-dialog-open');
        document.getElementById('nm-mobile-draws-close').focus();
    }

    function setFeedback(message, kind) {
        feedback.textContent = message || '';
        feedback.className = 'nm-feedback' + (kind ? ' ' + kind : '');
    }

    function hideSchemeMenu() {
        schemeMenu.hidden = true;
        selectedSchemeForDeletion = null;
    }

    function showSchemeMenu(id, x, y) {
        selectedSchemeForDeletion = Number(id);
        var scheme = null;
        (state.files || []).forEach(function (file) {
            (file.schemes || []).forEach(function (item) { if (Number(item.id) === Number(id)) scheme = item; });
        });
        document.getElementById('nm-edit-scheme-settings').hidden = !scheme || Number(scheme.bet_mode) !== 1;
        schemeMenu.hidden = false;
        schemeMenu.style.left = Math.max(4, Math.min(x, window.innerWidth - schemeMenu.offsetWidth - 4)) + 'px';
        schemeMenu.style.top = Math.max(4, Math.min(y, window.innerHeight - schemeMenu.offsetHeight - 4)) + 'px';
        document.getElementById('nm-delete-scheme').focus();
    }

    // LOCAL_PREVIEW_START
    // Mirror NumberSchemeParser for display only. Creation always validates the original TXT on the server.
    function readPreviewText(file) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onerror = reader.onabort = function () { reject(new Error('无法读取 TXT 文件')); };
            reader.onload = function () {
                try {
                    if (typeof reader.result === 'string') resolve(reader.result);
                    else resolve(new TextDecoder('utf-8', {fatal:true}).decode(reader.result));
                } catch (error) {
                    reject(new Error('TXT 文件编码无效，请保存为 UTF-8'));
                }
            };
            if (typeof TextDecoder === 'function') reader.readAsArrayBuffer(file);
            else reader.readAsText(file, 'UTF-8');
        });
    }

    async function previewFile(file, summaryOnly) {
        if (!/\.txt$/i.test(file.name)) throw new Error('请选择有效的 TXT 文件');
        if (file.size > 2097152) throw new Error('TXT 文件不能超过 2 MB');
        if (!file.size) throw new Error('请选择包含号码的 TXT 文件');
        var text = await readPreviewText(file);
        var start = 0, end = text.length;
        while (start < end && /[ \t\n\r\0\v]/.test(text[start])) start++;
        while (end > start && /[ \t\n\r\0\v]/.test(text[end - 1])) end--;
        var groups = text.slice(start, end).replace(/\r\n|[\r\v\f\u0085\u2028\u2029]/g, '\n').split(/\n(?:[ \t]*\n)+/);
        var schemes = [];
        var lastYield = Date.now();
        for (var i = 0; i < groups.length; i++) {
            // Yield between large schemes so polling, sound and button feedback stay responsive.
            if (Date.now() - lastYield >= 12) {
                await new Promise(function (resolve) { setTimeout(resolve, 0); });
                lastYield = Date.now();
            }
            // Only a leading UTF-8 BOM is stripped by the decoder. Embedded BOMs are not separators in PHP.
            var group = groups[i].replace(/[，、；;|]/g, ' ').replace(/x/g, 'X')
                .replace(/[^\S\uFEFF]+/g, ' ').replace(/ ?, ?/g, ',');
            var token = /([0-9X](?:,?[0-9X]){3})(?![0-9X])|[, ]+|./g;
            var count = 0, fixed = 0, mixed = false, patterns = [], match;
            while ((match = token.exec(group)) !== null) {
                if (!match[1]) {
                    if (match[0][0] === ',' || match[0][0] === ' ') continue;
                    throw new Error('每个号码须为四位 0-9 或 X，且仅支持逗号或空格分隔');
                }
                var pattern = match[1].replace(/,/g, '');
                var digits = pattern.replace(/X/g, '').length;
                if (!count) fixed = digits;
                if (digits !== fixed) mixed = true;
                count++;
                if (!summaryOnly && count <= 10000) patterns.push(pattern);
            }
            if (!count) continue;
            if (mixed) throw new Error('每套方案中的号码需要使用相同定数');
            if (fixed < 2) throw new Error('仅支持二定、三定和四定号码');
            if (count > 10000) throw new Error('单套方案不能超过 10,000 组号码');
            if (schemes.length >= 25) throw new Error('单个文件最多支持 25 套方案');
            var scheme = {title:'方案 ' + (schemes.length + 1) + ' · ' + fixed + ' 定', fixed_count:fixed, pattern_count:count};
            if (!summaryOnly) scheme.patterns = patterns;
            schemes.push(scheme);
        }
        if (!schemes.length) throw new Error('没有识别到有效号码，每个号码需要包含 4 位数字或 X');
        return schemes;
    }
    // LOCAL_PREVIEW_END

    function formForFile(file) {
        var form = new FormData();
        var selected = file || selectedFile;
        form.append('file', selected);
        form.append('lottery_type', String(lotteryType));
        form.append('batch_token', selectedImportToken || createImportToken());
        form.append('source_identity', selected.webkitRelativePath || selected.name);
        return form;
    }

    function createImportToken() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        return 'nm-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function importedSchemeCount() {
        if (selectedFolderFiles.length) {
            return folderPreviewEntries.reduce(function (total, schemes) { return total + (schemes || []).length; }, 0);
        }
        return previewSchemes.length;
    }

    function importedPatternCount() {
        if (selectedFolderFiles.length) {
            return folderPreviewEntries.reduce(function (total, schemes) {
                return total + (schemes || []).reduce(function (sum, scheme) { return sum + Number(scheme.pattern_count || 0); }, 0);
            }, 0);
        }
        return previewSchemes.reduce(function (total, scheme) { return total + Number(scheme.pattern_count || 0); }, 0);
    }

    function getImportMode() {
        var selected = document.querySelector('input[name="nm-import-mode"]:checked');
        return selected ? selected.value : 'monitor';
    }

    function updateImportMode() {
        var mode = getImportMode();
        if (root.dataset.betEnabled !== '1' && mode === 'bet') {
            document.querySelector('input[name="nm-import-mode"][value="monitor"]').checked = true;
            mode = 'monitor';
        }
        var betCard = document.querySelector('.nm-config-mode-card[data-mode-card="bet"]');
        betCard.hidden = root.dataset.betEnabled !== '1';
        document.querySelector('.nm-config-mode-cards').classList.toggle('nm-single-mode', root.dataset.betEnabled !== '1');
        document.querySelectorAll('.nm-config-mode-card').forEach(function (card) {
            card.classList.toggle('selected', card.dataset.modeCard === mode);
        });
        document.getElementById('nm-monitor-sound-fields').hidden = mode !== 'monitor';
        document.getElementById('nm-bet-config-fields').hidden = mode !== 'bet';
        syncBetSoundControls();
        document.getElementById('nm-import-config-submit').innerHTML = editingBetScheme
            ? '<i class="fa fa-save" aria-hidden="true"></i>保存修改'
            : (mode === 'bet'
                ? '<i class="fa fa-check" aria-hidden="true"></i>保存设置并监控'
                : '<i class="fa fa-check" aria-hidden="true"></i>开始监控');
    }

    function parseBetLadder() {
        var raw = document.getElementById('nm-bet-ladder').value.trim();
        var parts = raw.split(/[\-‐‑‒–—−]/).map(function (value) { return value.trim(); });
        if (!raw || parts.length > 100 || parts.some(function (value) { return !/^\d+(?:\.\d)?$/.test(value) || Number(value) <= 0; })) {
            return {error:'请用英文横杠填写 1 至 100 个金额，精确到 0.1 元，例如 0.1-0.2-0.3'};
        }
        return {parts:parts, values:parts.map(Number)};
    }

    function updateBetLadderPreview() {
        var preview = document.getElementById('nm-bet-ladder-preview');
        var parsed = parseBetLadder();
        if (parsed.error) {
            preview.innerHTML = '<span class="nm-bet-ladder-error">' + escapeHtml(parsed.error) + '</span>';
            return false;
        }
        preview.innerHTML = parsed.values.map(function (value, index) {
            return '<span class="nm-bet-ladder-chip">第 ' + (index + 1) + ' 期 · ¥' + value.toFixed(2).replace(/\.00$/, '') + '</span>';
        }).join('');
        return true;
    }

    function updateRealWindowVisibility() {
        var isTest = document.querySelector('input[name="nm-bet-is-test"]:checked').value === '1';
        document.getElementById('nm-real-bet-window').hidden = isTest;
        document.querySelectorAll('.nm-execution-choice').forEach(function (choice) {
            var radio = choice.querySelector('input[name="nm-bet-is-test"]');
            choice.classList.toggle('selected', Boolean(radio && radio.checked));
        });
    }

    function openImportConfig() {
        var count = importedSchemeCount();
        if (!previewed || !count) {
            setFeedback('请先预览号码方案', 'error');
            return;
        }
        selectedImportToken = selectedImportToken || createImportToken();
        editingBetScheme = null;
        document.getElementById('nm-bet-history-section').hidden = true;
        document.querySelector('.nm-config-mode-section').hidden = false;
        setSelectedRadio('nm-import-mode', 'monitor');
        document.getElementById('nm-import-config-eyebrow').textContent = '监控方案设置';
        document.getElementById('nm-import-config-title').textContent = '导入配置';
        document.querySelector('input[name="nm-bet-is-test"][value="1"]').checked = true;
        document.getElementById('nm-bet-sound-follow-trigger').checked = true;
        document.getElementById('nm-bet-sound-misses').value = document.getElementById('nm-bet-trigger-misses').value || '1';
        setAlertFeedback('nm-monitor-alert-feedback', '', '');
        setAlertFeedback('nm-bet-alert-feedback', '默认遗漏投注与启投期数相同；可取消勾选，单独设置声音提示期数。', '');
        syncMonitorSoundFields();
        var sourceName = selectedFolderFiles.length ? selectedFolderName + ' · ' + selectedFolderFiles.length + ' 个文件' : selectedFile.name;
        document.getElementById('nm-import-config-summary').textContent = sourceName + ' · ' + count + ' 套方案 · ' + formatCount(importedPatternCount()) + ' 组号码';
        document.getElementById('nm-import-config-feedback').textContent = '';
        importConfigPreviousFocus = createButton;
        importConfigDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        importConfigDialog.querySelector('.nm-import-config-panel').focus();
        updateImportMode();
        updateRealWindowVisibility();
        updateBetLadderPreview();
    }

    function setSelectedRadio(name, value) {
        var radio = document.querySelector('input[name="' + name + '"][value="' + value + '"]');
        if (radio) radio.checked = true;
    }

    function setSelectedChecks(name, values) {
        var selected = (values || []).map(String);
        document.querySelectorAll('input[name="' + name + '"]').forEach(function (input) {
            input.checked = selected.indexOf(input.value) !== -1;
        });
    }

    function populateBetSettings(settings) {
        var filters = settings.filters || {};
        setSelectedRadio('nm-import-mode', 'bet');
        setSelectedRadio('nm-bet-is-test', String(Number(settings.is_test) === 1 ? 1 : 0));
        setSelectedRadio('nm-bet-direct', String(Number(settings.bet_direct) || 1));
        document.getElementById('nm-bet-trigger-misses').value = settings.trigger_misses || 1;
        var soundFollowsTrigger = settings.sound_misses_follow_trigger == null
            ? Number(settings.sound_misses || settings.trigger_misses || 1) === Number(settings.trigger_misses || 1)
            : Number(settings.sound_misses_follow_trigger) === 1;
        document.getElementById('nm-bet-sound-follow-trigger').checked = soundFollowsTrigger;
        document.getElementById('nm-bet-sound-misses').value = settings.sound_misses || settings.trigger_misses || 1;
        syncBetSoundControls();
        document.getElementById('nm-bet-ladder').value = (settings.ladder || []).map(function (amount) {
            var value = Number(amount);
            return Number.isFinite(value) ? value.toFixed(1).replace(/\.0$/, '') : String(amount);
        }).join('-');
        document.getElementById('nm-bet-continue-after-ladder').checked = Number(settings.continue_after_ladder) === 1;
        document.getElementById('nm-real-bet-start').value = settings.real_bet_start_time || '00:00';
        document.getElementById('nm-real-bet-end').value = settings.real_bet_end_time || '23:59';
        var positionNames = {'1':'千', '2':'百', '3':'十', '4':'个'};
        document.getElementById('nm-filter-positions').value = Object.keys(filters.position_limits || {}).map(function (position) {
            return positionNames[position] + ':' + filters.position_limits[position];
        }).join(' ');
        positionLimitsEdited = false;
        document.getElementById('nm-filter-include-digits').value = filters.include_digits || '';
        document.getElementById('nm-filter-exclude-digits').value = filters.exclude_digits || '';
        document.getElementById('nm-filter-sum-min').value = filters.sum_min == null ? '' : filters.sum_min;
        document.getElementById('nm-filter-sum-max').value = filters.sum_max == null ? '' : filters.sum_max;
        [['odd','odd_sel','odd_pos'],['even','even_sel','even_pos'],['big','big_sel','big_pos'],['small','small_sel','small_pos']].forEach(function (keys) {
            var mode = filters[keys[1]];
            setSelectedChecks('nm-filter-' + keys[0] + '-mode', mode == null ? [] : [mode]);
            setSelectedChecks('nm-filter-' + keys[0] + '-position', String(filters[keys[2]] || '').split(',').filter(Boolean));
        });
        ['2','3','4','22','2b','22b','3b','4b','3n-2b','4s'].forEach(function (typeKey) {
            var configKey = 'type_' + typeKey.replace('-', '_');
            var value = filters[configKey];
            setSelectedChecks('nm-filter-type-' + typeKey, value == null ? [] : [value]);
        });
        setSelectedChecks('nm-filter-recent-draws', Number(filters.recent_draws) > 0 ? [filters.recent_draws] : []);
        document.getElementById('nm-stop-profit').value = settings.stop_profit == null ? 100000 : settings.stop_profit;
        document.getElementById('nm-stop-loss').value = settings.stop_loss == null ? 100000 : settings.stop_loss;
        document.getElementById('nm-group-stop-profit').value = settings.group_stop_profit || '';
        document.getElementById('nm-group-stop-loss').value = settings.group_stop_loss || '';
        document.querySelector('.nm-config-group-risk').open = Boolean(settings.group_stop_profit || settings.group_stop_loss);
        if (Number(settings.real_period_cap) > 0) document.getElementById('nm-real-period-cap').value = settings.real_period_cap;
        updateImportMode();
        updateRealWindowVisibility();
        updateBetLadderPreview();
    }

    function renderBetAttemptHistory(attempts) {
        var section = document.getElementById('nm-bet-history-section');
        var list = document.getElementById('nm-bet-history-list');
        attempts = Array.isArray(attempts) ? attempts : [];
        section.hidden = false;
        if (!attempts.length) {
            list.innerHTML = '<div class="nm-bet-history-empty">尚无投注期数记录，达到启投条件后会在这里显示每期金额与执行结果。</div>';
            return;
        }
        var labels = {0:'等待执行',1:'模拟记录',2:'排队执行',3:'超过上限跳过',4:'明确失败',5:'已结算',6:'盘口确认成功',7:'结果不确定'};
        list.innerHTML = attempts.map(function (attempt) {
            var date = Number(attempt.created_at) ? new Date(Number(attempt.created_at) * 1000) : null;
            var time = date ? (String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0') + ' ' + String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0')) : '';
            var amount = Number(attempt.planned_amount || 0).toFixed(2).replace(/\.00$/, '');
            var mode = Number(attempt.is_test) === 1 ? '模拟' : '真实';
            return '<div class="nm-bet-history-row"><span class="nm-bet-history-period">' + escapeHtml(attempt.qihao || '--') + '<small>' + escapeHtml(time) + '</small></span><span>第 ' + (Number(attempt.step || 0) + 1) + ' 档 · ¥' + escapeHtml(amount) + '<small>' + Number(attempt.code_count || 0) + ' 组 · ' + mode + '</small></span><span class="nm-bet-history-status status-' + Number(attempt.status) + '">' + escapeHtml(labels[Number(attempt.status)] || '处理中') + '<small>' + escapeHtml(attempt.message || '') + '</small></span></div>';
        }).join('');
    }

    function openBetSettings(schemeId, button) {
        if (!canEdit) return;
        var scheme = null;
        (state.files || []).forEach(function (file) {
            (file.schemes || []).forEach(function (item) { if (Number(item.id) === Number(schemeId)) scheme = item; });
        });
        if (!scheme || Number(scheme.bet_mode) !== 1) {
            setFeedback('仅支持修改已设置遗漏投注的方案', 'error');
            return;
        }
        hideSchemeMenu();
        editingBetScheme = scheme;
        importConfigPreviousFocus = button || createButton;
        document.getElementById('nm-bet-history-section').hidden = true;
        document.querySelector('.nm-config-mode-section').hidden = true;
        document.getElementById('nm-import-config-eyebrow').textContent = '已导入方案';
        document.getElementById('nm-import-config-title').textContent = '修改投注设置';
        document.getElementById('nm-import-config-feedback').textContent = '加载方案设置…';
        document.getElementById('nm-import-config-submit').disabled = true;
        importConfigDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        importConfigDialog.querySelector('.nm-import-config-panel').focus();
        var url = root.dataset.betSettingsUrl + '?id=' + encodeURIComponent(schemeId);
        requestGet(url).then(function (body) {
            if (editingBetScheme !== scheme || importConfigDialog.hidden) return;
            var details = body.settings;
            editingBetOriginalSettings = details.settings;
            var canSaveSettings = Number(details.bet_state) !== 2;
            document.getElementById('nm-import-config-summary').textContent = '隐藏计划 #' + Number(details.bet_plan_id || 0) + ' · ' + details.title + ' · ' + formatCount(details.pattern_count) + ' 组 · ' +
                (Number(details.bet_state) === 2 ? '当前梯度第 ' + Number(details.bet_step) + ' 期' : '连续错 ' + Number(details.streak_count) + ' 期');
            renderBetAttemptHistory(details.recent_attempts);
            populateBetSettings(details.settings);
            document.getElementById('nm-import-config-feedback').textContent = canSaveSettings
                ? '保存后保留当前遗漏和梯度进度。整体止盈止损与真实投注上限为文件/账号级设置。'
                : '当前梯度投注正在进行。为避免中途改金额或筛选，请等本轮投注完成后再保存修改。';
            document.getElementById('nm-import-config-submit').disabled = !canSaveSettings;
        }).catch(function (error) {
            document.getElementById('nm-import-config-feedback').textContent = error.message;
        });
    }

    function closeImportConfig() {
        importConfigDialog.hidden = true;
        document.body.classList.remove('nm-dialog-open');
        document.getElementById('nm-import-config-feedback').textContent = '';
        editingBetScheme = null;
        editingBetOriginalSettings = null;
        document.getElementById('nm-bet-history-section').hidden = true;
        document.querySelector('.nm-config-mode-section').hidden = false;
        document.getElementById('nm-import-config-submit').disabled = false;
        if (importConfigPreviousFocus && document.contains(importConfigPreviousFocus)) importConfigPreviousFocus.focus();
    }

    function readImportSettings() {
        var mode = getImportMode();
        if (mode === 'monitor') {
            var monitorMisses = Number(document.getElementById('nm-monitor-alert-misses').value);
            if (!Number.isInteger(monitorMisses) || monitorMisses < 1 || monitorMisses > 10000) {
                throw new Error('仅监控声音提示期数须为 1 到 10,000 的整数');
            }
            return {
                mode:'monitor',
                monitor_sound_enabled:document.getElementById('nm-monitor-alert-enabled').checked,
                monitor_sound_misses:monitorMisses
            };
        }
        var ladder = parseBetLadder();
        if (ladder.error) throw new Error(ladder.error);
        var triggerMisses = Number(document.getElementById('nm-bet-trigger-misses').value);
        if (!Number.isInteger(triggerMisses) || triggerMisses < 1 || triggerMisses > 10000) {
            throw new Error('连续错期数须为 1 到 10,000 的整数');
        }
        var soundMissesFollowTrigger = document.getElementById('nm-bet-sound-follow-trigger').checked;
        var soundMisses = soundMissesFollowTrigger
            ? triggerMisses : Number(document.getElementById('nm-bet-sound-misses').value);
        if (!Number.isInteger(soundMisses) || soundMisses < 1 || soundMisses > 10000) {
            throw new Error('遗漏投注声音提示期数须为 1 到 10,000 的整数');
        }
        var hasTwoDigitSchemes = editingBetScheme
            ? Number(editingBetScheme.fixed_count) === 2
            : false;
        if (!editingBetScheme && selectedFolderFiles.length) {
            folderPreviewEntries.forEach(function (schemes) {
                (schemes || []).forEach(function (scheme) { if (Number(scheme.fixed_count) === 2) hasTwoDigitSchemes = true; });
            });
        } else if (!editingBetScheme) {
            previewSchemes.forEach(function (scheme) { if (Number(scheme.fixed_count) === 2) hasTwoDigitSchemes = true; });
        }
        if (hasTwoDigitSchemes && ladder.values.some(function (amount) { return amount < 1 || Math.floor(amount) !== amount; })) {
            throw new Error('本次包含二定方案，梯度金额须为至少 1 元的整数');
        }
        var stopProfit = Number(document.getElementById('nm-stop-profit').value || 0);
        var stopLoss = Number(document.getElementById('nm-stop-loss').value || 0);
        var groupStopProfit = Number(document.getElementById('nm-group-stop-profit').value || 0);
        var groupStopLoss = Number(document.getElementById('nm-group-stop-loss').value || 0);
        var realPeriodCap = Number(document.getElementById('nm-real-period-cap').value);
        if ([stopProfit, stopLoss, groupStopProfit, groupStopLoss].some(function (value) { return !Number.isFinite(value) || value < 0; })) {
            throw new Error('止盈止损金额不能小于 0');
        }
        if (!Number.isInteger(realPeriodCap) || realPeriodCap < 1 || realPeriodCap > 1000000000) {
            throw new Error('每期真实投注上限须为 1 到 1,000,000,000 元的整数');
        }
        var positionsInput = document.getElementById('nm-filter-positions');
        var positions = positionsInput.value.trim();
        if (positions && !/^(?:千|百|十|个)\s*[:：]\s*[0-9]{1,10}(?:\s+(?:千|百|十|个)\s*[:：]\s*[0-9]{1,10})*$/.test(positions)) {
            if (positionLimitsEdited) {
                throw new Error('位置数字请按“千:012 百:35”格式填写');
            }
            positionsInput.value = '';
            positions = '';
        }
        function readFilterMode(name, positionsName, label) {
            var selectedMode = document.querySelector('input[name="' + name + '"]:checked');
            var mode = selectedMode ? selectedMode.value : '';
            var selectedPositions = Array.prototype.map.call(
                document.querySelectorAll('input[name="' + positionsName + '"]:checked'),
                function (input) { return input.value; }
            ).join(',');
            if (mode && !/^[1-4](?:\s*,\s*[1-4])*$/.test(selectedPositions)) {
                throw new Error(label + '位置请填写 1,2,3,4 中的号码');
            }
            return {mode: mode === '' ? null : Number(mode), positions: selectedPositions};
        }
        function readTypeFilter(typeKey) {
            var selected = document.querySelector('input[name="nm-filter-type-' + typeKey + '"]:checked');
            return selected ? Number(selected.value) : null;
        }
        var oddFilter = readFilterMode('nm-filter-odd-mode', 'nm-filter-odd-position', '单双筛选');
        var evenFilter = readFilterMode('nm-filter-even-mode', 'nm-filter-even-position', '单双筛选');
        var bigFilter = readFilterMode('nm-filter-big-mode', 'nm-filter-big-position', '大小筛选');
        var smallFilter = readFilterMode('nm-filter-small-mode', 'nm-filter-small-position', '大小筛选');
        var isTest = document.querySelector('input[name="nm-bet-is-test"]:checked').value === '1';
        var startTime = document.getElementById('nm-real-bet-start').value;
        var endTime = document.getElementById('nm-real-bet-end').value;
        if (!isTest && (!startTime || !endTime)) throw new Error('请完整设置真实投注时间窗');
        return {
            mode:'bet',
            trigger_misses:triggerMisses,
            sound_misses_follow_trigger:soundMissesFollowTrigger ? 1 : 0,
            sound_misses:soundMisses,
            ladder:ladder.parts,
            continue_after_ladder:document.getElementById('nm-bet-continue-after-ladder').checked ? 1 : 0,
            is_test:isTest ? 1 : 0,
            bet_direct:Number(document.querySelector('input[name="nm-bet-direct"]:checked').value),
            real_bet_start_time:startTime,
            real_bet_end_time:endTime,
            filters:{
                position_limits:positions,
                include_digits:document.getElementById('nm-filter-include-digits').value.trim(),
                exclude_digits:document.getElementById('nm-filter-exclude-digits').value.trim(),
                sum_min:document.getElementById('nm-filter-sum-min').value,
                sum_max:document.getElementById('nm-filter-sum-max').value,
                odd_sel:oddFilter.mode,
                odd_pos:oddFilter.positions,
                even_sel:evenFilter.mode,
                even_pos:evenFilter.positions,
                big_sel:bigFilter.mode,
                big_pos:bigFilter.positions,
                small_sel:smallFilter.mode,
                small_pos:smallFilter.positions,
                type_2:readTypeFilter('2'),
                type_3:readTypeFilter('3'),
                type_4:readTypeFilter('4'),
                type_22:readTypeFilter('22'),
                type_2b:readTypeFilter('2b'),
                type_22b:readTypeFilter('22b'),
                type_3b:readTypeFilter('3b'),
                type_4b:readTypeFilter('4b'),
                type_3n_2b:readTypeFilter('3n-2b'),
                type_4s:readTypeFilter('4s'),
                recent_draws:Number((document.querySelector('input[name="nm-filter-recent-draws"]:checked') || {}).value || 0)
            },
            stop_profit:stopProfit,
            stop_loss:stopLoss,
            group_stop_profit:groupStopProfit,
            group_stop_loss:groupStopLoss,
            real_period_cap:realPeriodCap
        };
    }

    function updateFileLabel() {
        var folderMode = selectedFolderFiles.length > 0;
        document.getElementById('nm-file-name').textContent = folderMode ? selectedFolderName :
            (selectedFile ? selectedFile.name : '拖入 TXT 文件或文件夹');
        document.getElementById('nm-file-meta').textContent = folderMode ? selectedFolderFiles.length + ' 个 TXT 文件，按顺序填满监控列' :
            (selectedFile ? Math.ceil(selectedFile.size / 1024) + ' KB' : '单个 TXT 最多 2 MB');
        previewButton.disabled = (!selectedFile && !folderMode) || busy;
        createButton.disabled = busy || !previewed;
        folderButton.disabled = busy;
    }

    function chooseFile(file) {
        if (!file || busy) return;
        selectedFile = file;
        selectedImportToken = createImportToken();
        selectedFolderFiles = [];
        selectedFolderName = '';
        folderPreviewEntries = [];
        folderInput.value = '';
        previewed = false;
        previewSchemes = [];
        document.getElementById('nm-preview-list').hidden = true;
        document.getElementById('nm-preview-list').innerHTML = '';
        setFeedback('', '');
        updateFileLabel();
    }

    function chooseFolder(files, name) {
        if (busy) return;
        var txtFiles = files.filter(function (file) { return /\.txt$/i.test(file.name) && !file.name.startsWith('.'); });
        if (!txtFiles.length) { rejectFolder('文件夹中没有 TXT 文件'); return; }
        if (txtFiles.length > 1500) { rejectFolder('单次最多选择 1,500 个 TXT 文件'); return; }
        var invalid = txtFiles.find(function (file) { return file.size > 2097152; });
        if (invalid) { rejectFolder('TXT 文件「' + invalid.name + '」超过 2 MB'); return; }
        selectedFolderFiles = txtFiles.sort(function (a, b) {
            return (a.webkitRelativePath || a.name).localeCompare(b.webkitRelativePath || b.name, undefined, {numeric:true});
        });
        selectedImportToken = createImportToken();
        selectedFolderName = name || '文件夹导入';
        folderPreviewEntries = [];
        selectedFile = null;
        input.value = '';
        previewed = false;
        previewSchemes = [];
        var preview = document.getElementById('nm-preview-list');
        preview.innerHTML = folderPreviewHtml(selectedFolderFiles);
        preview.hidden = false;
        setFeedback('已选择 ' + selectedFolderFiles.length + ' 个 TXT 文件，请先预览方案', 'success');
        updateFileLabel();
    }

    function rejectFolder(message) {
        selectedFile = null;
        selectedFolderFiles = [];
        selectedFolderName = '';
        selectedImportToken = '';
        folderPreviewEntries = [];
        previewed = false;
        previewSchemes = [];
        document.getElementById('nm-preview-list').hidden = true;
        document.getElementById('nm-preview-list').innerHTML = '';
        updateFileLabel();
        setFeedback(message, 'error');
    }

    function folderPreviewHtml(files, entries) {
        entries = entries || [];
        return files.map(function (file, index) {
            var schemes = entries[index] || [];
            return '<div class="nm-preview-file">' + (index + 1) + '. ' + escapeHtml(file.name) + (entries[index] ? ' · ' + schemes.length + ' 套' : '') + '</div>' +
                schemes.map(function (scheme, schemeIndex) {
                    return '<button type="button" class="nm-preview-row" data-folder-preview-index="' + index + '" data-folder-scheme-index="' + schemeIndex + '" aria-label="查看' + escapeHtml(file.name) + '第' + (schemeIndex + 1) + '套号码"><span>' + escapeHtml(scheme.title) + '</span><em>' + formatCount(scheme.pattern_count) + ' 组 · 查看</em></button>';
                }).join('');
        }).join('');
    }

    function readDirectory(entry) {
        if (entry.isFile) return new Promise(function (resolve, reject) {
            entry.file(function (file) { resolve([file]); }, reject);
        });
        var reader = entry.createReader();
        var entries = [];
        function nextBatch() {
            return new Promise(function (resolve, reject) { reader.readEntries(resolve, reject); }).then(function (batch) {
                if (!batch.length) return entries;
                entries.push.apply(entries, batch);
                return nextBatch();
            });
        }
        return nextBatch().then(function (children) {
            return Promise.all(children.map(readDirectory));
        }).then(function (groups) { return [].concat.apply([], groups); });
    }

    function renderPreview(schemes) {
        var preview = document.getElementById('nm-preview-list');
        previewSchemes = schemes;
        preview.innerHTML = schemes.map(function (scheme, index) {
            return '<button type="button" class="nm-preview-row" data-preview-index="' + index + '" aria-label="查看' + escapeHtml(scheme.title) + '的全部号码"><span><strong>' + escapeHtml(scheme.title) + '</strong></span><em>' + escapeHtml(scheme.pattern_count) + ' 组 · 查看</em></button>';
        }).join('');
        preview.hidden = false;
        previewed = true;
        updateFileLabel();
    }

    function formatFileTime(timestamp) {
        if (!Number(timestamp)) return '--:--';
        var date = new Date(Number(timestamp) * 1000);
        return String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0');
    }

    function filePeriod(schemes) {
        var latest = null;
        schemes.forEach(function (scheme) {
            if (scheme.last_qihao && (!latest || Number(scheme.updated_at) > Number(latest.updated_at))) latest = scheme;
        });
        if (!latest) return {short:'--- --:--', full:'尚未处理开奖'};
        var issue = String(latest.last_qihao);
        var time = formatFileTime(latest.updated_at);
        return {short:issue.slice(-3) + ' ' + time, full:'最近处理 ' + issue + ' ' + time};
    }

    function setDisplayMode(mode) {
        displayMode = mode === 'detail' ? 'detail' : 'compact';
        root.classList.toggle('nm-mode-detail', displayMode === 'detail');
        document.getElementById('nm-mode-compact').setAttribute('aria-pressed', displayMode === 'compact' ? 'true' : 'false');
        document.getElementById('nm-mode-detail').setAttribute('aria-pressed', displayMode === 'detail' ? 'true' : 'false');
        try { localStorage.setItem('number-monitor-display-mode', displayMode); } catch (error) {}
    }

    function setColorMode(mode) {
        colorMode = mode === 'red-black' ? 'red-black' : 'green-red';
        root.classList.toggle('nm-color-red-black', colorMode === 'red-black');
        document.getElementById('nm-color-red-black').setAttribute('aria-pressed', colorMode === 'red-black' ? 'true' : 'false');
        document.getElementById('nm-color-green-red').setAttribute('aria-pressed', colorMode === 'green-red' ? 'true' : 'false');
        try { localStorage.setItem('number-monitor-color-mode', colorMode); } catch (error) {}
    }

    function updateFullscreenButton() {
        var active = document.fullscreenElement === root || root.classList.contains('nm-focus-mode');
        if (!active && root.classList.contains('nm-wall')) {
            root.classList.remove('nm-wall');
            root.classList.toggle('nm-mode-detail', displayMode === 'detail');
            closeDraws();
        }
        var wall = root.classList.contains('nm-wall');
        var wallButton = document.getElementById('nm-wall');
        wallButton.textContent = wall ? '退出大屏' : '大屏监控';
        wallButton.setAttribute('aria-pressed', wall ? 'true' : 'false');
        wallButton.title = wall ? '退出大屏' : '仅显示监控方案和最近开奖';
        var button = document.getElementById('nm-fullscreen');
        button.setAttribute('aria-label', active ? '退出全屏' : '全屏查看号码监控');
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.title = active ? '退出全屏' : '全屏查看';
        button.querySelector('i').className = 'fa ' + (active ? 'fa-compress' : 'fa-expand');
    }

    function exitFocusMode() {
        if (document.fullscreenElement === root && document.exitFullscreen) {
            var result = document.exitFullscreen();
            if (result && result.catch) result.catch(updateFullscreenButton);
            return;
        }
        root.classList.remove('nm-focus-mode');
        document.body.classList.remove('nm-page-focus-open');
        updateFullscreenButton();
    }

    function toggleFullscreen() {
        if (document.fullscreenElement === root || root.classList.contains('nm-focus-mode')) {
            exitFocusMode();
            return;
        }
        function fallback() {
            root.classList.add('nm-focus-mode');
            document.body.classList.add('nm-page-focus-open');
            updateFullscreenButton();
        }
        if (!root.requestFullscreen) {
            fallback();
            return;
        }
        try {
            var result = root.requestFullscreen();
            if (result && result.catch) result.catch(fallback);
        } catch (error) {
            fallback();
        }
    }

    function renderBoard() {
        var board = document.getElementById('nm-board');
        var scrollLeft = board.parentNode.scrollLeft;
        var files = state.files || [];
        var owners = state.owners || [];
        board.classList.toggle('nm-owner-overview', isSuperAdmin && ownerUid === 0);
        document.getElementById('nm-board-title').textContent = isSuperAdmin && ownerUid === 0 ? '监控账号' : '监控方案';
        var schemeTotal = 0;
        files.forEach(function (file) { schemeTotal += (file.schemes || []).length; });
        document.getElementById('nm-scheme-count').textContent = isSuperAdmin && ownerUid === 0 ? owners.length + ' 个账号' : schemeTotal + ' 套';
        var capacityLabel = document.getElementById('nm-account-scheme-capacity');
        if (capacityLabel && canEdit) {
            var accountSchemeCount = Number(state.account_scheme_count || 0);
            var accountSchemeLimit = Number(state.account_scheme_limit || 200);
            capacityLabel.textContent = '当前账号 ' + accountSchemeCount + '/' + accountSchemeLimit + ' 套；';
        }
        var latestIssue = state.draws && state.draws.length ? String(state.draws[0].qihao || '') : '';
        document.getElementById('nm-current-issue').textContent = latestIssue ? '最新 ' + latestIssue : '等待开奖';
        document.getElementById('nm-monitor-period').textContent = latestIssue ? '最新期号 ' + latestIssue : '最新期号 --';
        document.getElementById('nm-refresh-label').textContent = state.updated_at ? '已同步 ' + new Date(state.updated_at * 1000).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'}) :
            (state.draws && state.draws.length ? '最新开奖已同步' : '等待开奖数据');
        var hasActiveFile = files.some(function (file) { return Number(file.status) === 1 && (file.schemes || []).length > 0; }) ||
            (isSuperAdmin && ownerUid === 0 && owners.some(function (owner) { return Number(owner.active_file_count) > 0; }));
        var isProcessed = !hasActiveFile || Number(state.processed_draw_id || 0) >= Number(state.latest_draw_id || 0);
        var syncState = document.getElementById('nm-sync-state');
        syncState.textContent = isProcessed ? (hasActiveFile ? '已处理至最新期' : '实时同步中') : '正在处理开奖';
        syncState.classList.toggle('error', false);
        syncState.classList.toggle('pending', !isProcessed);

        if (isSuperAdmin) {
            var performancePanel = document.getElementById('nm-account-performance');
            var selectedOwner = owners.find(function (owner) { return Number(owner.uid) === ownerUid; });
            if (performancePanel && ownerUid > 0 && selectedOwner) {
                var monitorText = selectedOwner.monitor_qihao
                    ? escapeHtml(selectedOwner.monitor_qihao) + ' · ' + Number(selectedOwner.monitor_scheme_count || 0) + ' 套 · 状态计算 ' + elapsedWithTooltip(selectedOwner.monitor_compute_ms || 0) + '/账号'
                    : '尚无匹配耗时记录';
                var betText = selectedOwner.bet_qihao
                    ? escapeHtml(selectedOwner.bet_qihao) + ' · ' + Number(selectedOwner.bet_scheme_count || 0) + ' 套 · ' + elapsedWithTooltip(selectedOwner.bet_processing_ms || 0) + '/账号'
                    : '尚无投注状态推进记录';
                var serverBetText = selectedOwner.server_bet_qihao
                    ? escapeHtml(selectedOwner.server_bet_qihao) + ' · ' + elapsedWithTooltip(selectedOwner.server_bet_duration_ms || 0)
                    : '尚无云端真实下注耗时';
                performancePanel.hidden = false;
                performancePanel.innerHTML = '<div class="nm-account-performance-card"><strong>逐方案状态计算</strong><span>' + monitorText + '</span><small>整期处理 ' + elapsedWithTooltip(selectedOwner.monitor_total_ms || 0) + ' · ' + escapeHtml(selectedOwner.monitor_queue_name || 'queue_monitor') + '</small><small>' + escapeHtml(selectedOwner.monitor_queue_class || 'ProcessNumberMonitorDrawJob') + '</small></div>' +
                    '<div class="nm-account-performance-card"><strong>投注状态推进</strong><span>' + betText + '</span><small>整期处理 ' + elapsedWithTooltip(selectedOwner.bet_total_ms || 0) + ' · ' + escapeHtml(selectedOwner.bet_queue_name || 'queue_monitor') + '</small><small>' + escapeHtml(selectedOwner.bet_queue_class || 'ProcessNumberMonitorBetDrawJob') + '</small></div>' +
                    '<div class="nm-account-performance-card"><strong>云端真实下注</strong><span>' + serverBetText + '</span><small>' + escapeHtml(selectedOwner.server_bet_queue_name || 'queue_fast') + ' · ' + escapeHtml(selectedOwner.server_bet_job_class || 'UserTaskBetDispatchJob') + '</small></div>';
            } else if (performancePanel) {
                performancePanel.hidden = true;
                performancePanel.innerHTML = '';
            }
        }

        if (isSuperAdmin && ownerUid === 0) {
            board.innerHTML = owners.length ? owners.map(function (owner) {
                var uid = Number(owner.uid);
                var name = owner.username || 'UID ' + uid;
                var monitorMetric = owner.monitor_qihao
                    ? '状态计算 ' + escapeHtml(owner.monitor_qihao) + ' · ' + elapsedWithTooltip(owner.monitor_compute_ms || 0)
                    : '状态计算耗时待开奖';
                var betMetric = owner.bet_qihao
                    ? '投注推进 ' + escapeHtml(owner.bet_qihao) + ' · ' + elapsedWithTooltip(owner.bet_processing_ms || 0)
                    : '投注推进待记录';
                return '<button type="button" class="nm-owner-card" data-owner-uid="' + uid + '" aria-label="查看 ' + escapeHtml(name) + ' 的监控记录">' +
                    '<strong>' + escapeHtml(name) + '</strong><span>' + Number(owner.file_count) + ' 个文件 · ' +
                    Number(owner.account_scheme_count || 0) + '/' + Number(owner.account_scheme_limit || 200) + ' 套方案</span><span><b>' + Number(owner.active_file_count) +
                    ' 个文件运行中</b></span><span class="nm-owner-metric">' + monitorMetric + '</span><span class="nm-owner-metric">' + betMetric + '</span></button>';
            }).join('') : '<div class="nm-empty"><div><strong>暂无监控记录</strong></div></div>';
        } else if (!files.length) {
            board.innerHTML = '<div class="nm-empty"><div><strong>还没有监控文件</strong>导入 TXT 后，方案会显示在这里</div></div>';
        } else {
            board.innerHTML = files.map(function (file) {
                var schemes = file.schemes || [];
                var period = filePeriod(schemes);
                var cards = schemes.map(function (scheme, schemeIndex) {
                    var paused = Number(file.status) !== 1;
                    var status = paused ? 'none' : Number(scheme.current_status) === 1 ? 'hit' : Number(scheme.current_status) === 2 ? 'miss' : 'none';
                    var icon = status === 'hit' ? 'fa-check' : status === 'miss' ? 'fa-times' : paused ? 'fa-pause' : 'fa-minus';
                    var label = paused ? '已暂停' : status === 'hit' ? '连中 ' + scheme.streak_count + ' 期' : status === 'miss' ? '连错 ' + scheme.streak_count + ' 期' : '等待本期开奖';
                    var streak = status === 'hit' || status === 'miss' ? '+' + Number(scheme.streak_count || 0) : '';
                    var number = Number(scheme.line_no || schemeIndex + 1);
                    var statusText = status === 'hit' ? '中' : status === 'miss' ? '错' : paused ? '暂停' : '待开';
                    var turn = canEdit && !paused && isProcessed && state.supports_previous_streak
                        && numberMonitorTurnMatch(scheme, alertSettings.turns, latestIssue);
                    if (turn) {
                        var previousText = status === 'hit' ? '错' : '中';
                        label = '连' + previousText + Number(scheme.previous_streak_count) + '期，再' + statusText + turn.after + '期';
                        streak = '<span class="nm-turn-mark" style="background-color:' + turn.color + ';color:' + numberMonitorTurnInk(turn.color) + '">' +
                            '<span>' + previousText + Number(scheme.previous_streak_count) + '</span><span class="nm-turn-arrow">→</span><span>' + statusText + turn.after + '</span></span>';
                        status += ' nm-turn';
                    }
                    var sample = String(scheme.sample || '');
                    var betModeBadge = Number(scheme.bet_mode) === 1
                        ? '<span class="nm-bet-mode-mini ' + (Number(scheme.bet_is_test) === 1 ? 'sim' : 'real') + '" title="' + (Number(scheme.bet_is_test) === 1 ? '模拟投注，不提交盘口' : '真实下注，自动提交盘口') + '">' + (Number(scheme.bet_is_test) === 1 ? '模' : '真') + '</span>'
                        : '';
                    var betDetail = Number(scheme.bet_mode) === 1
                        ? '<small>计划 #' + Number(scheme.bet_plan_id || 0) + ' · <span class="nm-bet-mode-badge ' + (Number(scheme.bet_is_test) === 1 ? 'sim' : 'real') + '">' + (Number(scheme.bet_is_test) === 1 ? '模拟' : '真实') + '</span> · ' + (Number(scheme.bet_state) === 3 ? '已暂停' : Number(scheme.bet_state) === 2 ? '梯度进行中' : '等待遗漏触发') + (Number(scheme.bet_state) === 2 && scheme.bet_current_amount ? ' · ¥' + escapeHtml(scheme.bet_current_amount) + '/注' : '') + '</small>' + (scheme.bet_pause_reason ? '<small class="nm-bet-pause-reason">' + escapeHtml(scheme.bet_pause_reason) + '</small>' : '')
                        : '';
                    return '<div class="nm-scheme" data-scheme-id="' + Number(scheme.id) + '"><button type="button" class="nm-scheme-view" data-action="view" data-id="' + Number(scheme.id) + '" aria-label="查看第' + number + '套，' + escapeHtml(scheme.title) + '，' + formatCount(scheme.pattern_count || 0) + '组号码" title="' + escapeHtml(scheme.title) + ' · 查看号码；右键可删除"><span class="nm-scheme-primary"><span class="nm-scheme-order">' + number + '.</span><span class="nm-scheme-quantity">' + formatCount(scheme.pattern_count || 0) + '</span>' + betModeBadge + '<span class="nm-scheme-unit">组</span></span><span class="nm-scheme-detail"><strong>' + escapeHtml(scheme.title) + '</strong>' + (sample ? '<span>' + escapeHtml(sample) + '</span>' : '') + '<small>最近期号 ' + escapeHtml(scheme.last_qihao || '--') + '</small>' + betDetail + '</span></button><button type="button" class="nm-streak-button" data-action="history" data-id="' + Number(scheme.id) + '" aria-label="' + escapeHtml(label + '，查看逐期监控历史') + '" title="' + escapeHtml(label) + ' · 查看历史"><span class="nm-streak ' + status + '"><i class="fa ' + icon + '" aria-hidden="true"></i><span class="nm-streak-text">' + statusText + '</span>' + streak + '</span></button><button type="button" class="nm-scheme-menu-trigger" data-action="scheme-menu" data-id="' + Number(scheme.id) + '" aria-label="第' + number + '套更多操作" title="更多操作"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button></div>';
                }).join('');
                return '<section class="nm-file-column ' + (Number(file.status) === 1 ? '' : 'paused') + '" data-file-id="' + Number(file.id) + '">' +
                    '<header class="nm-file-top"><div class="nm-file-title"><span class="nm-file-mark"><i class="fa fa-file-text-o" aria-hidden="true"></i></span><strong title="' + escapeHtml(file.name) + '">' + escapeHtml(file.name) + '</strong></div><div class="nm-file-meta"><small>' + schemes.length + '套</small><span class="nm-file-period" title="' + escapeHtml(period.full) + '">' + escapeHtml(period.short) + '</span></div>' +
                    (canEdit ? '<div class="nm-file-actions"><button type="button" data-action="toggle" data-id="' + Number(file.id) + '" data-active="' + (Number(file.status) === 1 ? '0' : '1') + '" aria-label="' + (Number(file.status) === 1 ? '暂停' : '继续') + '监控文件 ' + escapeHtml(file.name) + '" title="' + (Number(file.status) === 1 ? '暂停' : '继续') + '"><i class="fa ' + (Number(file.status) === 1 ? 'fa-pause' : 'fa-play') + '" aria-hidden="true"></i><span class="nm-file-action-label">' + (Number(file.status) === 1 ? '暂停' : '继续') + '</span></button><button type="button" data-action="alert-toggle" data-id="' + Number(file.id) + '" aria-pressed="' + (fileAlertEnabled(file.id) ? 'true' : 'false') + '" aria-label="' + (fileAlertEnabled(file.id) ? '关闭' : '开启') + '遗漏声音提醒：' + escapeHtml(file.name) + '" title="' + (fileAlertEnabled(file.id) ? '此文件参与声音提醒' : '此文件不参与声音提醒') + '"><i class="fa ' + (fileAlertEnabled(file.id) ? 'fa-bell' : 'fa-bell-o') + '" aria-hidden="true"></i></button><button type="button" data-action="clear" data-id="' + Number(file.id) + '" aria-label="清除监控文件 ' + escapeHtml(file.name) + '" title="清除"><i class="fa fa-trash-o" aria-hidden="true"></i><span class="nm-file-action-label">清除</span></button></div>' : '') + '</header>' +
                    (Number(file.status) === 1 ? '' : '<div class="nm-file-paused">已暂停监控</div>') +
                    '<div class="nm-scheme-list">' + cards + '</div></section>';
            }).join('');
        }
        renderAlertSettings();
        if (!canEdit) {
            board.querySelectorAll('.nm-scheme-view').forEach(function (button) {
                button.title = button.title.replace('；右键可删除', '');
            });
        }
        board.parentNode.scrollLeft = scrollLeft;
        renderDraws();
    }

    function renderDraws() {
        var draws = state.draws || [];
        var list = document.getElementById('nm-draw-list');
        if (!draws.length) {
            list.innerHTML = '<div class="nm-draw-empty">暂无开奖数据</div>';
            document.getElementById('nm-floating-draw-code').textContent = '----';
            return;
        }
        var latestCode = String(draws[0].kj_code || '').replace(/\D/g, '');
        document.getElementById('nm-floating-draw-code').textContent = latestCode || '----';
        drawsToggle.setAttribute('aria-label', '查看最近开奖号，最新期号 ' + String(draws[0].qihao || ''));
        list.innerHTML = draws.map(function (draw, index) {
            var code = String(draw.kj_code || '').replace(/\D/g, '');
            return '<div class="nm-draw-row ' + (index === 0 ? 'latest' : '') + '"><span class="nm-draw-issue">' + escapeHtml(draw.qihao) + '</span><strong class="nm-draw-code">' + escapeHtml(code || '----') + '</strong></div>';
        }).join('');
    }

    function serverNowMs() { return Date.now() + clockOffsetMs; }

    function syncPollCycle() {
        var cycle = Math.floor(serverNowMs() / pollCycleMs);
        if (cycle !== activeCycle) {
            activeCycle = cycle;
            settledCycle = -1;
        }
    }

    function loadData() {
        if (loadingData) return Promise.resolve();
        window.clearTimeout(pollTimer);
        pollTimer = null;
        loadingData = true;
        syncPollCycle();
        var url = root.dataset.dataUrl + '?lottery_type=' + lotteryType + (isSuperAdmin ? '&owner_uid=' + ownerUid : '');
        var controller = window.AbortController ? new AbortController() : null;
        var requestTimeout = controller ? window.setTimeout(function () { controller.abort(); }, 15000) : null;
        var requestOptions = {credentials:'same-origin', headers:{'Accept':'application/json'}};
        if (controller) requestOptions.signal = controller.signal;
        return fetch(url, requestOptions).then(function (response) {
            if (response.status === 401 || response.status === 403) {
                var accessError = new Error('监控数据访问被拒绝');
                accessError.status = response.status;
                throw accessError;
            }
            return response.json().then(function (body) {
                if (!response.ok || !body.success) {
                    var error = new Error(body.message || '同步失败');
                    error.status = response.status;
                    throw error;
                }
                state = body.dashboard;
                pollDenied = false;
                pollFailureCount = 0;
                pollRetryDelay = 0;
                observedDrawId = Number(state.latest_draw_id || observedDrawId);
                observedProcessedDrawId = Number(state.processed_draw_id || observedProcessedDrawId);
                if (Number(state.server_now)) clockOffsetMs = Number(state.server_now) * 1000 - Date.now();
                renderBoard();
                evaluateSoundAlert();
                var files = state.files || [];
                var hasActiveFile = files.some(function (file) { return Number(file.status) === 1; }) ||
                    (isSuperAdmin && ownerUid === 0 && (state.owners || []).some(function (owner) { return Number(owner.active_file_count) > 0; }));
                var latestDraw = state.draws && state.draws[0];
                if (latestDraw && Number(latestDraw.created_at || 0) * 1000 >= activeCycle * pollCycleMs &&
                    (!hasActiveFile || Number(state.processed_draw_id || 0) >= Number(state.latest_draw_id || 0))) {
                    settledCycle = activeCycle;
                }
            });
        }).catch(function (error) {
            var message = error.status === 401 ? '登录状态已失效，请重新登录' :
                (error.status === 403 ? '当前账号没有号码监控数据权限' : '同步暂不可用');
            document.getElementById('nm-sync-state').textContent = message;
            document.getElementById('nm-sync-state').classList.add('error');
            if (error.status === 401 || error.status === 403) {
                pollDenied = true;
            } else {
                pollFailureCount += 1;
                pollRetryDelay = numberMonitorRetryDelay(pollFailureCount);
            }
        }).then(function () {
            if (requestTimeout) window.clearTimeout(requestTimeout);
            loadingData = false;
            scheduleNextPoll(false);
        });
    }

    function scheduleNextPoll(immediate) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
        if (pollDenied) {
            pollTimer = window.setTimeout(function () {
                pollDenied = false;
                loadData();
            }, 60000);
            return;
        }
        if (document.hidden) {
            pollTimer = window.setTimeout(loadHeartbeat, hiddenHeartbeatMs);
            return;
        }
        if (pollRetryDelay > 0) {
            pollTimer = window.setTimeout(loadData, pollRetryDelay);
            return;
        }
        syncPollCycle();
        var phase = serverNowMs() % pollCycleMs;
        var delay;
        if (phase < pollStartMs) {
            delay = pollStartMs - phase;
        } else if (phase < pollEndMs - 1000 && settledCycle !== activeCycle) {
            delay = immediate ? 0 : Math.min(5000, pollEndMs - phase - 1000);
        } else if (settledCycle !== activeCycle) {
            delay = Math.min(30000, pollCycleMs - phase + pollStartMs);
        } else {
            delay = pollCycleMs - phase + pollStartMs;
        }
        pollTimer = window.setTimeout(loadData, Math.max(1000, Math.ceil(delay)));
    }

    function loadHeartbeat() {
        if (loadingHeartbeat || loadingData || pollDenied) {
            scheduleNextPoll(false);
            return Promise.resolve();
        }
        loadingHeartbeat = true;
        var url = root.dataset.heartbeatUrl + '?lottery_type=' + lotteryType;
        var controller = window.AbortController ? new AbortController() : null;
        var requestTimeout = controller ? window.setTimeout(function () { controller.abort(); }, 10000) : null;
        var requestOptions = {credentials:'same-origin', headers:{'Accept':'application/json'}};
        if (controller) requestOptions.signal = controller.signal;
        return fetch(url, requestOptions).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body.success) {
                    var error = new Error(body.message || '监控同步失败');
                    error.status = response.status;
                    throw error;
                }
                var heartbeat = body.heartbeat || {};
                if (Number(heartbeat.server_now)) {
                    clockOffsetMs = Number(heartbeat.server_now) * 1000 - Date.now();
                }
                if (numberMonitorHeartbeatNeedsRefresh(heartbeat, observedDrawId, observedProcessedDrawId)) {
                    return loadData();
                }
            });
        }).catch(function (error) {
            if (error.status === 401 || error.status === 403) {
                pollDenied = true;
                var syncState = document.getElementById('nm-sync-state');
                syncState.textContent = error.status === 401 ? '登录状态已失效，请重新登录' : '当前账号没有号码监控数据权限';
                syncState.classList.add('error');
            }
        }).then(function () {
            if (requestTimeout) window.clearTimeout(requestTimeout);
            loadingHeartbeat = false;
            scheduleNextPoll(false);
        });
    }

    dropzone.addEventListener('click', function () { if (!busy) input.click(); });
    input.addEventListener('change', function () { chooseFile(input.files && input.files[0]); });
    folderButton.addEventListener('click', function () { if (!busy) { folderInput.value = ''; folderInput.click(); } });
    folderInput.addEventListener('change', function () {
        var files = Array.prototype.slice.call(folderInput.files || []);
        var path = files[0] && files[0].webkitRelativePath || '';
        chooseFolder(files, path.split('/')[0]);
    });
    ['dragenter', 'dragover'].forEach(function (eventName) {
        dropzone.addEventListener(eventName, function (event) { event.preventDefault(); dropzone.classList.add('dragging'); });
    });
    dropzone.addEventListener('dragleave', function (event) {
        event.preventDefault();
        dropzone.classList.remove('dragging');
    });
    dropzone.addEventListener('drop', function (event) {
        event.preventDefault();
        dropzone.classList.remove('dragging');
        if (busy) return;
        var items = Array.prototype.slice.call(event.dataTransfer.items || []);
        var entries = items.map(function (item) { return item.webkitGetAsEntry ? item.webkitGetAsEntry() : null; }).filter(Boolean);
        var directories = entries.filter(function (entry) { return entry.isDirectory; });
        if (directories.length) {
            if (entries.length !== 1) { rejectFolder('一次请拖入一个文件夹'); return; }
            readDirectory(directories[0]).then(function (files) { chooseFolder(files, directories[0].name); })
                .catch(function () { rejectFolder('无法读取文件夹，请使用“添加文件夹”选择'); });
            return;
        }
        if (event.dataTransfer.files.length > 1) {
            chooseFolder(Array.prototype.slice.call(event.dataTransfer.files), '拖入的文件');
        } else if (event.dataTransfer.files.length) {
            chooseFile(event.dataTransfer.files[0]);
        }
    });

    previewButton.addEventListener('click', function () {
        if ((!selectedFile && !selectedFolderFiles.length) || busy) return;
        busy = true; updateFileLabel(); setFeedback('', '');
        previewed = false; previewSchemes = [];
        if (selectedFolderFiles.length) {
            folderPreviewEntries = [];
            var files = selectedFolderFiles.slice();
            var total = 0;
            async function previewFolder() {
                for (var index = 0; index < files.length; index++) {
                    if (index % 6 === 0) {
                        setFeedback('正在识别 ' + (index + 1) + '-' + Math.min(index + 6, files.length) + '/' + files.length, '');
                    }
                    try {
                        folderPreviewEntries[index] = await previewFile(files[index], true);
                        total += folderPreviewEntries[index].length;
                    } catch (error) {
                        throw new Error('「' + files[index].name + '」：' + error.message);
                    }
                }
            }
            previewFolder().then(function () {
                previewed = true;
                var preview = document.getElementById('nm-preview-list');
                preview.innerHTML = folderPreviewHtml(files, folderPreviewEntries);
                preview.hidden = false;
                setFeedback('识别到 ' + files.length + ' 个文件、' + total + ' 套方案，请核对后开始监控', 'success');
            }).catch(function (error) { setFeedback('预览失败：' + error.message, 'error'); })
                .finally(function () { busy = false; updateFileLabel(); });
            return;
        }
        document.getElementById('nm-preview-list').hidden = true;
        previewFile(selectedFile).then(function (schemes) {
            renderPreview(schemes);
            setFeedback('识别到 ' + schemes.length + ' 套方案', 'success');
        }).catch(function (error) { previewed = false; setFeedback(error.message, 'error'); })
            .finally(function () { busy = false; updateFileLabel(); });
    });
    document.getElementById('nm-preview-list').addEventListener('click', function (event) {
        var button = event.target.closest('button[data-preview-index]');
        if (button) { openPreviewScheme(Number(button.dataset.previewIndex), button); return; }
        var folderPreview = event.target.closest('button[data-folder-preview-index]');
        if (!folderPreview || busy) return;
        var file = selectedFolderFiles[Number(folderPreview.dataset.folderPreviewIndex)];
        var schemeIndex = Number(folderPreview.dataset.folderSchemeIndex);
        if (!file) return;
        busy = true; updateFileLabel();
        previewFile(file).then(function (schemes) {
            if (!schemes[schemeIndex]) throw new Error('方案不存在，请重新预览');
            previewSchemes = schemes;
            setFeedback('', '');
            openPreviewScheme(schemeIndex, folderPreview);
        }).catch(function (error) { setFeedback('「' + file.name + '」预览失败：' + error.message, 'error'); })
            .finally(function () { busy = false; updateFileLabel(); });
    });

    createButton.addEventListener('click', openImportConfig);

    document.getElementById('nm-import-config-submit').addEventListener('click', function () {
        if (busy || (!editingBetScheme && !previewed)) return;
        var importSettings;
        try {
            importSettings = readImportSettings();
        } catch (error) {
            document.getElementById('nm-import-config-feedback').textContent = error.message;
            return;
        }
        if (editingBetScheme) {
            var confirmRealMode = Boolean(editingBetOriginalSettings
                && Number(editingBetOriginalSettings.is_test) === 1
                && Number(importSettings.is_test) === 0);
            if (confirmRealMode && !window.confirm('切换到真实下注后，该方案在满足遗漏条件时会自动提交实际注单。确定保存为真实模式吗？')) return;
            var updateForm = new FormData();
            updateForm.append('id', String(editingBetScheme.id));
            updateForm.append('bet_settings', JSON.stringify(importSettings));
            updateForm.append('confirm_real_mode', confirmRealMode ? '1' : '0');
            var submitButton = document.getElementById('nm-import-config-submit');
            submitButton.disabled = true;
            document.getElementById('nm-import-config-feedback').textContent = '正在保存设置…';
            request(root.dataset.updateBetSettingsUrl, updateForm).then(function () {
                closeImportConfig();
                setFeedback('已保存投注设置；遗漏与梯度进度保持不变', 'success');
                return loadData();
            }).catch(function (error) {
                document.getElementById('nm-import-config-feedback').textContent = error.message;
            }).finally(function () { submitButton.disabled = false; });
            return;
        }
        var accountSchemeCount = Number(state.account_scheme_count || 0);
        var accountSchemeLimit = Number(state.account_scheme_limit || 200);
        var incomingSchemeCount = importedSchemeCount();
        if (incomingSchemeCount > 0 && accountSchemeCount + incomingSchemeCount > accountSchemeLimit) {
            document.getElementById('nm-import-config-feedback').textContent = '账号号码监控额度不足：当前 ' + accountSchemeCount + '/' + accountSchemeLimit + ' 套，本次需要 ' + incomingSchemeCount + ' 套。请先删除不需要的方案，或联系管理员调整账号额度。';
            return;
        }
        if (Number(importSettings.is_test) === 0
            && !window.confirm('已选择真实下注，达到遗漏条件后会自动提交实际注单。确认按当前梯度和限额开始吗？')) return;
        closeImportConfig();
        if (selectedFolderFiles.length) {
            busy = true; updateFileLabel();
            var files = selectedFolderFiles.slice();
            var imported = 0;
            var importedSchemes = 0;
            function nextFile() {
                if (imported >= files.length) return Promise.resolve();
                var file = files[imported];
                setFeedback('正在导入 ' + (imported + 1) + '/' + files.length + '：' + file.name, '');
                var form = new FormData();
                form.append('file', file);
                form.append('folder_name', selectedFolderName);
                form.append('lottery_type', String(lotteryType));
                form.append('batch_token', selectedImportToken);
                form.append('bet_settings', JSON.stringify(importSettings));
                form.append('source_identity', file.webkitRelativePath || file.name);
                return request(root.dataset.createFolderUrl, form).then(function (body) {
                    if (importSettings.mode === 'monitor') saveMonitorSoundSettings(importSettings);
                    imported++;
                    importedSchemes += Number(body.file.scheme_count || 0);
                    return nextFile();
                });
            }
            nextFile().then(function () {
                selectedFolderFiles = [];
                selectedFolderName = '';
                selectedImportToken = '';
                folderPreviewEntries = [];
                previewed = false;
                folderInput.value = '';
                document.getElementById('nm-preview-list').hidden = true;
                document.getElementById('nm-preview-list').innerHTML = '';
                setFeedback('已导入 ' + imported + ' 个文件、' + importedSchemes + ' 套方案', 'success');
            }).catch(function (error) {
                selectedFolderFiles = files.slice(imported);
                folderPreviewEntries = [];
                previewed = false;
                setFeedback('已导入 ' + imported + ' 个文件、' + importedSchemes + ' 套；「' + files[imported].name + '」失败：' + error.message + '。请重新预览剩余文件', 'error');
                var preview = document.getElementById('nm-preview-list');
                preview.innerHTML = folderPreviewHtml(selectedFolderFiles);
            }).then(loadData).finally(function () { busy = false; updateFileLabel(); });
            return;
        }
        if (!selectedFile) return;
        busy = true; updateFileLabel(); setFeedback('', '');
        var importForm = formForFile();
        importForm.append('bet_settings', JSON.stringify(importSettings));
        request(root.dataset.createUrl, importForm).then(function () {
            if (importSettings.mode === 'monitor') saveMonitorSoundSettings(importSettings);
            selectedFile = null; selectedImportToken = ''; previewed = false; previewSchemes = []; input.value = '';
            document.getElementById('nm-preview-list').hidden = true;
            document.getElementById('nm-preview-list').innerHTML = '';
            setFeedback('号码文件已加入监控', 'success');
            return loadData();
        }).catch(function (error) { setFeedback(error.message, 'error'); })
            .finally(function () { busy = false; updateFileLabel(); });
    });

    document.getElementById('nm-import-config-close').addEventListener('click', closeImportConfig);
    document.getElementById('nm-import-config-cancel').addEventListener('click', closeImportConfig);
    importConfigDialog.addEventListener('click', function (event) {
        if (event.target.dataset.closeImportConfig) closeImportConfig();
    });
    document.querySelectorAll('input[name="nm-import-mode"]').forEach(function (radio) {
        radio.addEventListener('change', updateImportMode);
    });
    document.querySelector('.nm-config-filter-details').addEventListener('change', function (event) {
        var selectedOption = event.target;
        if (!selectedOption || selectedOption.tagName !== 'INPUT'
            || selectedOption.type !== 'checkbox'
            || selectedOption.name.indexOf('nm-filter-') !== 0
            || selectedOption.name.indexOf('-position') !== -1
            || !selectedOption.checked) {
            return;
        }
        document.querySelectorAll('.nm-config-filter-details input[type="checkbox"][name="' + selectedOption.name + '"]').forEach(function (option) {
            if (option !== selectedOption) option.checked = false;
        });
    });
    document.querySelectorAll('input[name="nm-bet-is-test"]').forEach(function (radio) {
        radio.addEventListener('change', updateRealWindowVisibility);
    });
    document.getElementById('nm-bet-trigger-misses').addEventListener('input', syncBetSoundControls);
    document.getElementById('nm-bet-sound-follow-trigger').addEventListener('change', syncBetSoundControls);
    document.getElementById('nm-monitor-alert-test').addEventListener('click', function () {
        playSoundTest('nm-monitor-alert-feedback');
    });
    document.getElementById('nm-bet-alert-test').addEventListener('click', function () {
        playSoundTest('nm-bet-alert-feedback');
    });
    document.getElementById('nm-bet-ladder').addEventListener('input', updateBetLadderPreview);
    document.getElementById('nm-filter-positions').addEventListener('input', function () {
        positionLimitsEdited = true;
    });

    document.getElementById('nm-board').addEventListener('click', function (event) {
        var ownerButton = event.target.closest('button[data-owner-uid]');
        if (ownerButton && isSuperAdmin) {
            window.location.href = window.location.pathname + '?lottery_type=' + lotteryType + '&owner_uid=' + Number(ownerButton.dataset.ownerUid);
            return;
        }
        var button = event.target.closest('button[data-action]');
        if (!button) return;
        var action = button.dataset.action;
        if (action === 'scheme-menu') {
            if (!canEdit) return;
            var box = button.getBoundingClientRect();
            showSchemeMenu(button.dataset.id, box.right, box.bottom);
            return;
        }
        hideSchemeMenu();
        if (action === 'view') { openScheme(button.dataset.id, button); return; }
        if (action === 'history') { openHistory(button.dataset.id, button); return; }
        if (!canEdit) return;
        if (action === 'alert-toggle') {
            var alertFileKey = String(Number(button.dataset.id));
            var fileWasEnabled = fileAlertEnabled(alertFileKey);
            var nextFileEnabled = alertSettings.enabled ? !fileWasEnabled : true;
            alertSettings.fileEnabled[alertFileKey] = nextFileEnabled;
            persistAlertSettings();
            button.setAttribute('aria-pressed', nextFileEnabled ? 'true' : 'false');
            button.setAttribute('aria-label', (nextFileEnabled ? '关闭' : '开启') + '此文件的遗漏声音提醒；点击试听');
            button.title = nextFileEnabled ? '此文件参与提醒；点击关闭并试听' : '此文件不参与提醒；点击开启并试听';
            button.querySelector('i').className = 'fa ' + (nextFileEnabled ? 'fa-bell' : 'fa-bell-o');
            renderAlertSettings();
            playSoundTest('nm-alert-status').then(function (played) {
                setFeedback(played
                    ? (nextFileEnabled ? '已试听并开启此文件声音提醒' : '已试听；此文件后续自动提醒已关闭')
                    : '铃铛状态已更新，但试听失败，请检查浏览器声音权限和设备音量', played ? 'success' : 'error');
            });
            return;
        }
        var form = new FormData();
        form.append('id', button.dataset.id);
        if (action === 'toggle') {
            form.append('active', button.dataset.active);
            request(root.dataset.toggleUrl, form).then(loadData).catch(function (error) { setFeedback(error.message, 'error'); });
            return;
        }
        var file = (state.files || []).find(function (item) { return Number(item.id) === Number(button.dataset.id); });
        if (!file || !window.confirm('清除「' + file.name + '」及其中的全部监控方案？')) return;
        request(root.dataset.clearUrl, form).then(loadData).catch(function (error) { setFeedback(error.message, 'error'); });
    });
    document.getElementById('nm-board').addEventListener('contextmenu', function (event) {
        if (!canEdit) return;
        var row = event.target.closest('.nm-scheme[data-scheme-id]');
        if (!row) return;
        event.preventDefault();
        showSchemeMenu(row.dataset.schemeId, event.clientX, event.clientY);
    });
    document.getElementById('nm-delete-scheme').addEventListener('click', function () {
        if (!canEdit) return;
        var id = selectedSchemeForDeletion;
        var scheme = null;
        (state.files || []).forEach(function (file) {
            (file.schemes || []).forEach(function (item) { if (Number(item.id) === id) scheme = item; });
        });
        hideSchemeMenu();
        if (!scheme || !window.confirm('删除「' + scheme.title + '」及其全部号码和监控历史？此操作不可恢复。')) return;
        var form = new FormData();
        form.append('id', String(id));
        request(root.dataset.deleteSchemeUrl, form).then(loadData)
            .then(function () { setFeedback('已删除这套监控方案', 'success'); })
            .catch(function (error) { setFeedback(error.message, 'error'); });
    });
    document.getElementById('nm-edit-scheme-settings').addEventListener('click', function () {
        if (!canEdit) return;
        var id = selectedSchemeForDeletion;
        var button = document.querySelector('.nm-scheme-menu-trigger[data-id="' + Number(id) + '"]');
        openBetSettings(id, button);
    });
    document.addEventListener('click', function (event) {
        if (!event.target.closest('#nm-scheme-menu, .nm-scheme-menu-trigger')) hideSchemeMenu();
    });
    document.getElementById('nm-scheme-close').addEventListener('click', closeScheme);
    schemeDialog.addEventListener('click', function (event) {
        if (event.target.dataset.closeScheme) closeScheme();
    });
    document.getElementById('nm-scheme-prev').addEventListener('click', function () {
        if (dialogMode === 'history') loadHistoryPage(openedSchemePage - 1);
        else loadSchemePage(openedSchemePage - 1);
    });
    document.getElementById('nm-scheme-next').addEventListener('click', function () {
        if (dialogMode === 'history') loadHistoryPage(openedSchemePage + 1);
        else loadSchemePage(openedSchemePage + 1);
    });
    document.getElementById('nm-scheme-last').addEventListener('click', function () {
        if (dialogMode === 'patterns') loadSchemePage(schemeTotalPages);
    });
    document.getElementById('nm-scheme-page-size').addEventListener('change', function (event) {
        previewPageSize = Number(event.target.value);
        schemeTotalPages = 0;
        if (dialogMode === 'patterns') loadSchemePage(1);
    });
    drawsToggle.addEventListener('click', openDraws);
    document.getElementById('nm-mobile-draws-close').addEventListener('click', closeDraws);
    drawsBackdrop.addEventListener('click', closeDraws);
    document.getElementById('nm-mode-compact').addEventListener('click', function () { setDisplayMode('compact'); });
    document.getElementById('nm-mode-detail').addEventListener('click', function () { setDisplayMode('detail'); });
    document.getElementById('nm-color-red-black').addEventListener('click', function () { setColorMode('red-black'); });
    document.getElementById('nm-color-green-red').addEventListener('click', function () { setColorMode('green-red'); });
    document.getElementById('nm-fullscreen').addEventListener('click', toggleFullscreen);
    document.getElementById('nm-wall-draws').addEventListener('click', openDraws);
    document.getElementById('nm-wall').addEventListener('click', function () {
        if (root.classList.contains('nm-wall')) return exitFocusMode();
        root.classList.add('nm-wall');
        root.classList.remove('nm-mode-detail');
        if (document.fullscreenElement === root || root.classList.contains('nm-focus-mode')) {
            updateFullscreenButton();
        } else {
            toggleFullscreen();
        }
    });
    var alertSettingsButton = document.getElementById('nm-alert-settings');
    var alertDialog = document.getElementById('nm-alert-dialog');
    if (alertSettingsButton && alertDialog && canEdit) {
        alertSettingsButton.addEventListener('click', openAlertSettings);
        document.getElementById('nm-alert-close').addEventListener('click', closeAlertSettings);
        document.getElementById('nm-alert-cancel').addEventListener('click', closeAlertSettings);
        document.getElementById('nm-alert-save').addEventListener('click', saveAlertSettings);
        alertDialog.addEventListener('click', function (event) {
            if (event.target.dataset.closeAlert) closeAlertSettings();
        });
        document.getElementById('nm-alert-test').addEventListener('click', function () {
            playSoundTest('nm-alert-feedback').then(function (played) {
                var feedbackNode = document.getElementById('nm-alert-feedback');
                if (!played) return;
                feedbackNode.textContent = '试听成功，声音提醒总开关已开启；检查遗漏期数和文件后点击保存。';
            });
        });
        document.getElementById('nm-alert-notification').addEventListener('click', requestDesktopNotifications);
    }
    var retentionSaveButton = document.getElementById('nm-save-history-retention');
    if (retentionSaveButton) {
        retentionSaveButton.addEventListener('click', function () {
            var input = document.getElementById('nm-history-retention-days');
            var message = document.getElementById('nm-retention-feedback');
            var days = Number(input.value);
            if (!Number.isInteger(days) || days < 1 || days > 3650) {
                message.textContent = '请输入 1 到 3650 之间的整数';
                message.className = 'nm-retention-feedback error';
                return;
            }
            var form = new FormData();
            form.append('days', String(days));
            retentionSaveButton.disabled = true;
            message.textContent = '';
            request(root.dataset.saveHistoryRetentionUrl, form).then(function (result) {
                input.value = String(result.retention_days);
                message.textContent = '已保存';
                message.className = 'nm-retention-feedback success';
                if (!schemeDialog.hidden && dialogMode === 'history') {
                    historyCursors = [0];
                    loadHistoryPage(1);
                }
            }).catch(function (error) {
                message.textContent = error.message || '保存失败';
                message.className = 'nm-retention-feedback error';
            }).finally(function () {
                retentionSaveButton.disabled = false;
            });
        });
    }
    document.addEventListener('fullscreenchange', updateFullscreenButton);
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (batchExportDialog && !batchExportDialog.hidden) { closeBatchExport(); return; }
        if (alertDialog && !alertDialog.hidden) { closeAlertSettings(); return; }
        if (!importConfigDialog.hidden) { closeImportConfig(); return; }
        if (!schemeMenu.hidden) { hideSchemeMenu(); return; }
        if (!schemeDialog.hidden) closeScheme();
        else if (root.classList.contains('nm-mobile-draws-open')) closeDraws();
        else if (root.classList.contains('nm-focus-mode')) exitFocusMode();
    });
    function openBatchExport() {
        if (!isSuperAdmin || !batchExportDialog) return;
        batchExportPreviousFocus = document.activeElement;
        batchExportDialog.hidden = false;
        document.body.classList.add('nm-dialog-open');
        if (!batchExportFrame.dataset.loaded) {
            batchExportFrame.src = root.dataset.batchExportUrl;
            batchExportFrame.dataset.loaded = '1';
        }
        document.getElementById('nm-close-batch-export').focus();
    }
    function closeBatchExport() {
        if (!batchExportDialog || batchExportDialog.hidden) return;
        batchExportDialog.hidden = true;
        document.body.classList.remove('nm-dialog-open');
        if (batchExportPreviousFocus && document.contains(batchExportPreviousFocus)) batchExportPreviousFocus.focus();
    }
    var batchExportButton = document.getElementById('nm-open-batch-export');
    if (batchExportButton) batchExportButton.addEventListener('click', openBatchExport);
    var batchExportCloseButton = document.getElementById('nm-close-batch-export');
    if (batchExportCloseButton) batchExportCloseButton.addEventListener('click', closeBatchExport);
    if (batchExportDialog) batchExportDialog.addEventListener('click', function (event) {
        if (event.target.dataset.closeBatchExport) closeBatchExport();
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 1600 || (root.classList.contains('nm-wall') && window.innerWidth >= 1250)) closeDraws();
    });

    document.getElementById('nm-lottery-type').addEventListener('change', function (event) {
        window.location.href = window.location.pathname + '?lottery_type=' + encodeURIComponent(event.target.value) +
            (isSuperAdmin ? '&owner_uid=' + ownerUid : '');
    });
    if (isSuperAdmin) {
        document.getElementById('nm-owner').addEventListener('change', function (event) {
            window.location.href = window.location.pathname + '?lottery_type=' + lotteryType +
                '&owner_uid=' + encodeURIComponent(event.target.value);
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            scheduleNextPoll(false);
        } else {
            loadData();
        }
    });

    setDisplayMode(displayMode);
    setColorMode(colorMode);
    updateFullscreenButton();
    renderBoard();
    scheduleNextPoll(true);
})();
</script>
