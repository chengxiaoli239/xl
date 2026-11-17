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
/* @var $ownerUid int */
/* @var $ownUid int */
/* @var $csrfToken string */

$this->title = '号码监控';
$stateJson = Json::htmlEncode($dashboard);
?>
<section class="number-monitor wrapper site-min-height"
         id="number-monitor"
         data-lottery-type="<?= (int)$lotteryType ?>"
         data-owner-uid="<?= (int)$ownerUid ?>"
         data-own-uid="<?= (int)$ownUid ?>"
         data-admin-view="<?= $isSuperAdmin ? '1' : '0' ?>"
         data-data-url="<?= Html::encode(Url::to(['/forum/number-monitor/data'])) ?>"
         data-scheme-url="<?= Html::encode(Url::to(['/forum/number-monitor/scheme'])) ?>"
         data-history-url="<?= Html::encode(Url::to(['/forum/number-monitor/history'])) ?>"
         data-save-history-retention-url="<?= Html::encode(Url::to(['/forum/number-monitor/save-history-retention'])) ?>"
         data-preview-url="<?= Html::encode(Url::to(['/forum/number-monitor/preview'])) ?>"
         data-create-url="<?= Html::encode(Url::to(['/forum/number-monitor/create'])) ?>"
         data-create-folder-url="<?= Html::encode(Url::to(['/forum/number-monitor/create-folder-scheme'])) ?>"
         data-toggle-url="<?= Html::encode(Url::to(['/forum/number-monitor/toggle'])) ?>"
         data-clear-url="<?= Html::encode(Url::to(['/forum/number-monitor/clear'])) ?>"
         data-delete-scheme-url="<?= Html::encode(Url::to(['/forum/number-monitor/delete-scheme'])) ?>"
         data-csrf="<?= Html::encode($csrfToken) ?>">
    <header class="nm-heading">
        <div>
            <h1>号码监控</h1>
            <div class="nm-live-line"><span class="nm-live-dot"></span><span id="nm-refresh-label">同步最新开奖</span><span class="nm-separator">·</span><span id="nm-current-issue">等待开奖</span></div>
        </div>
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
                        <span class="nm-muted">每个 TXT 可用空行分套，最多 15 套；每套最多 10,000 组（保留重复号码）</span>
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
            <?php endif; ?>
            <div class="nm-board-viewport">
                <div class="nm-board" id="nm-board" aria-live="polite"></div>
            </div>
            <div class="nm-scheme-menu" id="nm-scheme-menu" role="menu" hidden>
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
</section>

<style>
.number-monitor{--nm-ink:#192b37;--nm-muted:#73838a;--nm-line:#dce4e6;--nm-paper:#fff;--nm-ground:#f2f6f5;--nm-teal:#168982;--nm-hit:#17835b;--nm-miss:#bb3838;color:var(--nm-ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;padding:22px 20px 36px;background:var(--nm-ground);min-height:calc(100vh - 74px)}
.number-monitor *{box-sizing:border-box;letter-spacing:0}
.nm-heading,.nm-heading>div,.nm-live-line,.nm-lottery-select,.nm-import-head,.nm-import-actions,.nm-dropzone,.nm-board-heading,.nm-board-heading>div,.nm-draws-heading,.nm-draws-heading>div,.nm-file-actions,.nm-file-title,.nm-scheme-head{display:flex;align-items:center}
.nm-heading{justify-content:space-between;gap:20px;margin:0 0 18px}.nm-heading>div{display:block}.nm-eyebrow{margin:0 0 5px;color:var(--nm-teal);font-size:11px;font-weight:700;text-transform:uppercase}.nm-heading h1{margin:0;color:var(--nm-ink);font-size:25px;font-weight:700;line-height:1.25}.nm-live-line{gap:8px;margin-top:8px;color:var(--nm-muted);font-size:12px}.nm-live-dot{width:8px;height:8px;border-radius:50%;background:#2c9b76;box-shadow:0 0 0 3px rgba(44,155,118,.12)}.nm-separator{color:#a5b0b4}.nm-lottery-select{gap:10px;color:var(--nm-muted);font-size:12px}.nm-lottery-select select{min-width:136px;height:36px;border:1px solid var(--nm-line);border-radius:6px;background:var(--nm-paper);color:var(--nm-ink);padding:0 30px 0 10px;font-size:13px}
.nm-workspace{display:grid;grid-template-columns:minmax(0,1fr) 270px;align-items:start;gap:16px}.nm-main{min-width:0}.nm-import-panel,.nm-draws{border:1px solid var(--nm-line);border-radius:8px;background:var(--nm-paper)}.nm-import-panel{padding:16px}.nm-import-head{justify-content:space-between;gap:16px;margin-bottom:12px}.nm-import-head h2,.nm-board-heading h2,.nm-draws-heading h2{margin:0;font-size:15px;font-weight:700;color:var(--nm-ink)}.nm-muted,.nm-draws-heading span{color:var(--nm-muted);font-size:11px}.nm-import-head .nm-muted{display:block;margin-top:4px}.nm-import-actions{gap:8px}.nm-button{height:34px;border:1px solid transparent;border-radius:5px;padding:0 13px;font-size:12px;font-weight:650;cursor:pointer;transition:background .15s,border-color .15s}.nm-button:disabled{cursor:not-allowed;opacity:.45}.nm-button-primary{background:var(--nm-teal);color:#fff}.nm-button-primary:hover:not(:disabled){background:#11736e}.nm-button-secondary{border-color:var(--nm-line);background:#fff;color:var(--nm-ink)}.nm-button-secondary:hover:not(:disabled){background:#f5f8f8}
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
body.xl-admin-shell .nm-file-top{background:var(--xl-header)}
@media(max-width:1100px){body.xl-admin-shell .nm-heading{flex-wrap:wrap}}
@media(max-width:760px){
    body.xl-admin-shell .number-monitor{padding:0 8px 16px}
    body.xl-admin-shell .nm-heading,
    html[data-xl-theme="dark"] body.xl-admin-shell .nm-heading{
        min-height:118px;padding:62px 8px 8px;border-radius:0 0 10px 10px;
    }
}
</style>

<script>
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
    var folderPreviewEntries = [];
    var previewed = false;
    var previewSchemes = [];
    var busy = false;
    var loadingData = false;
    var pollTimer = null;
    var pollDenied = false;
    var pollCycleMs = 5 * 60 * 1000;
    var pollStartMs = 20 * 1000;
    var pollEndMs = 90 * 1000;
    var clockOffsetMs = Number(state.server_now) ? Number(state.server_now) * 1000 - Date.now() : 0;
    var activeCycle = Math.floor((Date.now() + clockOffsetMs) / pollCycleMs);
    var settledCycle = -1;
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
    var drawsToggle = document.getElementById('nm-mobile-draws-toggle');
    var drawsBackdrop = document.getElementById('nm-draws-backdrop');
    var drawsPreviousFocus = null;
    var displayMode = 'compact';
    try { displayMode = localStorage.getItem('number-monitor-display-mode') === 'detail' ? 'detail' : 'compact'; } catch (error) {}
    var colorMode = 'green-red';
    try { colorMode = localStorage.getItem('number-monitor-color-mode') === 'red-black' ? 'red-black' : 'green-red'; } catch (error) {}

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char];
        });
    }

    function formatCount(value) {
        var number = Number(value || 0);
        return number.toLocaleString('en-US');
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
        schemeMenu.hidden = false;
        schemeMenu.style.left = Math.max(4, Math.min(x, window.innerWidth - schemeMenu.offsetWidth - 4)) + 'px';
        schemeMenu.style.top = Math.max(4, Math.min(y, window.innerHeight - schemeMenu.offsetHeight - 4)) + 'px';
        document.getElementById('nm-delete-scheme').focus();
    }

    function formForFile(file) {
        var form = new FormData();
        form.append('file', file || selectedFile);
        form.append('lottery_type', String(lotteryType));
        return form;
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

        if (isSuperAdmin && ownerUid === 0) {
            board.innerHTML = owners.length ? owners.map(function (owner) {
                var uid = Number(owner.uid);
                var name = owner.username || 'UID ' + uid;
                return '<button type="button" class="nm-owner-card" data-owner-uid="' + uid + '" aria-label="查看 ' + escapeHtml(name) + ' 的监控记录">' +
                    '<strong>' + escapeHtml(name) + '</strong><span>' + Number(owner.file_count) + ' 个文件 · ' +
                    Number(owner.scheme_count) + ' 套方案</span><span><b>' + Number(owner.active_file_count) +
                    ' 个文件运行中</b></span></button>';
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
                    var sample = String(scheme.sample || '');
                    return '<div class="nm-scheme" data-scheme-id="' + Number(scheme.id) + '"><button type="button" class="nm-scheme-view" data-action="view" data-id="' + Number(scheme.id) + '" aria-label="查看第' + number + '套，' + escapeHtml(scheme.title) + '，' + formatCount(scheme.pattern_count || 0) + '组号码" title="' + escapeHtml(scheme.title) + ' · 查看号码；右键可删除"><span class="nm-scheme-primary"><span class="nm-scheme-order">' + number + '.</span><span class="nm-scheme-quantity">' + formatCount(scheme.pattern_count || 0) + '</span><span class="nm-scheme-unit">组</span></span><span class="nm-scheme-detail"><strong>' + escapeHtml(scheme.title) + '</strong>' + (sample ? '<span>' + escapeHtml(sample) + '</span>' : '') + '<small>最近期号 ' + escapeHtml(scheme.last_qihao || '--') + '</small></span></button><button type="button" class="nm-streak-button" data-action="history" data-id="' + Number(scheme.id) + '" aria-label="' + escapeHtml(label + '，查看逐期监控历史') + '" title="' + escapeHtml(label) + ' · 查看历史"><span class="nm-streak ' + status + '"><i class="fa ' + icon + '" aria-hidden="true"></i><span class="nm-streak-text">' + statusText + '</span>' + streak + '</span></button><button type="button" class="nm-scheme-menu-trigger" data-action="scheme-menu" data-id="' + Number(scheme.id) + '" aria-label="第' + number + '套更多操作" title="更多操作"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button></div>';
                }).join('');
                return '<section class="nm-file-column ' + (Number(file.status) === 1 ? '' : 'paused') + '" data-file-id="' + Number(file.id) + '">' +
                    '<header class="nm-file-top"><div class="nm-file-title"><span class="nm-file-mark"><i class="fa fa-file-text-o" aria-hidden="true"></i></span><strong title="' + escapeHtml(file.name) + '">' + escapeHtml(file.name) + '</strong></div><div class="nm-file-meta"><small>' + schemes.length + '套</small><span class="nm-file-period" title="' + escapeHtml(period.full) + '">' + escapeHtml(period.short) + '</span></div>' +
                    (canEdit ? '<div class="nm-file-actions"><button type="button" data-action="toggle" data-id="' + Number(file.id) + '" data-active="' + (Number(file.status) === 1 ? '0' : '1') + '" aria-label="' + (Number(file.status) === 1 ? '暂停' : '继续') + '监控文件 ' + escapeHtml(file.name) + '" title="' + (Number(file.status) === 1 ? '暂停' : '继续') + '"><i class="fa ' + (Number(file.status) === 1 ? 'fa-pause' : 'fa-play') + '" aria-hidden="true"></i><span class="nm-file-action-label">' + (Number(file.status) === 1 ? '暂停' : '继续') + '</span></button><button type="button" data-action="clear" data-id="' + Number(file.id) + '" aria-label="清除监控文件 ' + escapeHtml(file.name) + '" title="清除"><i class="fa fa-trash-o" aria-hidden="true"></i><span class="nm-file-action-label">清除</span></button></div>' : '') + '</header>' +
                    (Number(file.status) === 1 ? '' : '<div class="nm-file-paused">已暂停监控</div>') +
                    '<div class="nm-scheme-list">' + cards + '</div></section>';
            }).join('');
        }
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
        return fetch(url, {credentials:'same-origin', headers:{'Accept':'application/json'}}).then(function (response) {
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
                if (Number(state.server_now)) clockOffsetMs = Number(state.server_now) * 1000 - Date.now();
                renderBoard();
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
            if (error.status === 401 || error.status === 403) pollDenied = true;
        }).then(function () {
            loadingData = false;
            scheduleNextPoll(false);
        });
    }

    function scheduleNextPoll(immediate) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
        if (document.hidden || pollDenied) return;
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
            function previewNext(index) {
                if (index >= files.length) return Promise.resolve();
                var batch = files.slice(index, index + 6);
                setFeedback('正在识别 ' + (index + 1) + '-' + (index + batch.length) + '/' + files.length, '');
                return Promise.all(batch.map(function (file, batchIndex) {
                    var form = formForFile(file);
                    form.append('summary_only', '1');
                    return request(root.dataset.previewUrl, form).catch(function (error) {
                        throw new Error('「' + file.name + '」：' + error.message);
                    }).then(function (body) {
                        folderPreviewEntries[index + batchIndex] = body.schemes;
                        total += body.schemes.length;
                    });
                })).then(function () {
                    return previewNext(index + batch.length);
                });
            }
            previewNext(0).then(function () {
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
        request(root.dataset.previewUrl, formForFile()).then(function (body) {
            renderPreview(body.schemes);
            setFeedback('识别到 ' + body.schemes.length + ' 套方案', 'success');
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
        request(root.dataset.previewUrl, formForFile(file)).then(function (body) {
            if (!body.schemes[schemeIndex]) throw new Error('方案不存在，请重新预览');
            previewSchemes = body.schemes;
            setFeedback('', '');
            openPreviewScheme(schemeIndex, folderPreview);
        }).catch(function (error) { setFeedback('「' + file.name + '」预览失败：' + error.message, 'error'); })
            .finally(function () { busy = false; updateFileLabel(); });
    });

    createButton.addEventListener('click', function () {
        if (selectedFolderFiles.length) {
            if (busy || !previewed) return;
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
                return request(root.dataset.createFolderUrl, form).then(function (body) {
                    imported++;
                    importedSchemes += Number(body.file.scheme_count || 0);
                    return nextFile();
                });
            }
            nextFile().then(function () {
                selectedFolderFiles = [];
                selectedFolderName = '';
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
        if (!selectedFile || !previewed || busy) return;
        busy = true; updateFileLabel(); setFeedback('', '');
        request(root.dataset.createUrl, formForFile()).then(function () {
            selectedFile = null; previewed = false; previewSchemes = []; input.value = '';
            document.getElementById('nm-preview-list').hidden = true;
            document.getElementById('nm-preview-list').innerHTML = '';
            setFeedback('号码文件已加入监控', 'success');
            return loadData();
        }).catch(function (error) { setFeedback(error.message, 'error'); })
            .finally(function () { busy = false; updateFileLabel(); });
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
        if (!schemeMenu.hidden) { hideSchemeMenu(); return; }
        if (!schemeDialog.hidden) closeScheme();
        else if (root.classList.contains('nm-mobile-draws-open')) closeDraws();
        else if (root.classList.contains('nm-focus-mode')) exitFocusMode();
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 1600) closeDraws();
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
    document.addEventListener('visibilitychange', function () { scheduleNextPoll(true); });

    setDisplayMode(displayMode);
    setColorMode(colorMode);
    updateFullscreenButton();
    renderBoard();
    scheduleNextPoll(true);
})();
</script>
