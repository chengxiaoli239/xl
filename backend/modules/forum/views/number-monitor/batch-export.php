<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $csrfToken string */
/* @var $previewUrl string */
/* @var $statusUrl string */
/* @var $jobsUrl string */
/* @var $downloadUrl string */
/* @var $initialJobs array */
/* @var $embedded bool */

$this->title = '号码批量过滤与导出';
$embedded = !empty($embedded);
?>
<main class="nm-batch-page" id="nm-batch-page" data-embedded="<?= $embedded ? '1' : '0' ?>"
      data-preview-url="<?= Html::encode($previewUrl) ?>"
      data-status-url="<?= Html::encode($statusUrl) ?>"
      data-jobs-url="<?= Html::encode($jobsUrl) ?>"
      data-download-url="<?= Html::encode($downloadUrl) ?>"
      data-initial-jobs="<?= Html::encode(json_encode($initialJobs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"
      data-csrf="<?= Html::encode($csrfToken) ?>">
    <header class="nm-batch-heading" <?= $embedded ? 'hidden' : '' ?>>
        <a href="<?= Html::encode(\yii\helpers\Url::to(['/forum/number-monitor/index'])) ?>" class="nm-batch-back"><i class="fa fa-arrow-left" aria-hidden="true"></i> 返回号码监控</a>
        <div>
            <span class="nm-batch-eyebrow">ADMIN TOOL · LUCKY 5</span>
            <h1>号码批量过滤与导出</h1>
            <p>批量导入文件或文件夹，复用号码监控筛选条件，默认计算反码并打包 ZIP。</p>
        </div>
    </header>

    <section class="nm-batch-card">
        <div class="nm-batch-section-title"><span>01</span><div><h2>添加号码</h2><p>一个 TXT 可含最多 15 套号码；文件夹按每个 TXT 一套解析，单个文件夹最多 15 个 TXT。拖放支持多个文件或多个文件夹。</p></div></div>
        <div class="nm-batch-actions">
            <button type="button" class="nm-batch-button nm-batch-secondary" id="nm-batch-pick-files"><i class="fa fa-file-text-o" aria-hidden="true"></i> 选择 TXT 文件</button>
            <button type="button" class="nm-batch-button nm-batch-secondary" id="nm-batch-pick-folder"><i class="fa fa-folder-open-o" aria-hidden="true"></i> 选择文件夹</button>
            <span class="nm-batch-folder-note">浏览器会显示系统文件选择提示，这是目录读取的安全确认。</span>
            <button type="button" class="nm-batch-button nm-batch-clear" id="nm-batch-clear" disabled>清空全部</button>
        </div>
        <input type="file" id="nm-batch-files" accept=".txt,text/plain" multiple hidden>
        <input type="file" id="nm-batch-folders" accept=".txt,text/plain" webkitdirectory directory multiple hidden>
        <div class="nm-batch-drop" id="nm-batch-drop"><i class="fa fa-cloud-upload" aria-hidden="true"></i><strong id="nm-batch-drop-title">拖入 TXT 文件，或一个/多个文件夹</strong><span id="nm-batch-drop-detail">松开鼠标后会列出识别结果；可逐项删除后再预览</span></div>
        <div class="nm-batch-upload-list" id="nm-batch-upload-list"><div class="nm-batch-empty">尚未添加文件</div></div>
    </section>

    <section class="nm-batch-card">
        <div class="nm-batch-section-title"><span>02</span><div><h2>筛选与导出方式</h2><p>先对每套上传号码应用筛选，再从对应二定、三定或四定号码范围生成反码。</p></div></div>
        <div class="nm-batch-options">
            <label class="nm-batch-reverse"><input type="checkbox" id="nm-batch-reverse" checked><span><strong>导出反码</strong><small>默认开启：从完整玩法号码范围中排除筛选后的号码</small></span></label>
            <label class="nm-batch-field"><span>导出结构</span><select id="nm-batch-export-type"><option value="folder">文件夹：每套号码一个 TXT</option><option value="file">文件：所有方案放入一个 TXT</option></select></label>
            <label class="nm-batch-field"><span>名称格式</span><select id="nm-batch-name-style"><option value="arabic">阿拉伯数字：1、2、3</option><option value="chinese">中文数字：一、二、三</option></select></label>
        </div>

        <details class="nm-batch-filters">
            <summary><span><i class="fa fa-filter" aria-hidden="true"></i> 号码筛选条件</span><small>默认不启用筛选</small></summary>
            <div class="nm-batch-filter-grid">
                <label class="nm-batch-field"><span>位置数字限制</span><input id="nm-batch-position-limits" type="text" placeholder="千:012 百:35"><small>空白位置不限制</small></label>
                <label class="nm-batch-field"><span>包含数字</span><input id="nm-batch-include" type="text" maxlength="10" placeholder="例如 135"><small>号码中须包含这些数字</small></label>
                <label class="nm-batch-field"><span>排除数字</span><input id="nm-batch-exclude" type="text" maxlength="10" placeholder="例如 024"><small>号码出现这些数字时排除</small></label>
                <div class="nm-batch-field"><span>和值范围</span><div class="nm-batch-range"><input id="nm-batch-sum-min" type="number" min="0" max="36" placeholder="最小"><b>至</b><input id="nm-batch-sum-max" type="number" min="0" max="36" placeholder="最大"></div></div>
                <?php foreach ([['odd', '单数', '取单', '除单'], ['even', '双数', '取双', '除双'], ['big', '大数', '取大', '除大'], ['small', '小数', '取小', '除小']] as [$key, $label, $take, $exclude]): ?>
                    <fieldset class="nm-batch-position-filter" data-filter="<?= Html::encode($key) ?>">
                        <legend><?= Html::encode($label) ?></legend>
                        <select aria-label="<?= Html::encode($label) ?>筛选方式"><option value="">不筛选</option><option value="2"><?= Html::encode($take) ?></option><option value="1"><?= Html::encode($exclude) ?></option></select>
                        <div><?php foreach ([1, 2, 3, 4] as $position): ?><label><input type="checkbox" value="<?= $position ?>" checked><span><?= $position ?></span></label><?php endforeach; ?></div>
                    </fieldset>
                <?php endforeach; ?>
                <label class="nm-batch-field"><span>排除最近开奖</span><select id="nm-batch-recent"><option value="0">不启用</option><option value="1">最近 1 期</option><option value="2">最近 2 期</option><option value="3">最近 3 期</option></select></label>
            </div>
            <div class="nm-batch-type-grid">
                <?php foreach ([['2','双重'],['3','三重'],['4','四重'],['22','双双重'],['2b','两兄弟'],['22b','双两兄弟'],['3b','三兄弟'],['4b','四兄弟'],['3n-2b','三现'],['4s','四双']] as [$key, $label]): ?>
                    <label class="nm-batch-field"><span><?= Html::encode($label) ?></span><select data-type-filter="<?= Html::encode($key) ?>"><option value="">不筛选</option><option value="1">取</option><option value="0">除</option></select></label>
                <?php endforeach; ?>
            </div>
            <p class="nm-batch-filter-note">位置编号：1 千、2 百、3 十、4 个；大数为 5–9，小数为 0–4。筛选口径复用号码监控现有方案。</p>
        </details>
        <div class="nm-batch-footer">
            <div class="nm-batch-status" id="nm-batch-status" role="status" aria-live="polite"></div>
            <button type="button" class="nm-batch-button nm-batch-secondary" id="nm-batch-preview" disabled>提交过滤任务</button>
            <button type="button" class="nm-batch-button nm-batch-primary" id="nm-batch-download" disabled><i class="fa fa-download" aria-hidden="true"></i> 下载当前 ZIP</button>
        </div>
        <div class="nm-batch-results" id="nm-batch-results" hidden></div>
    </section>
    <section class="nm-batch-card nm-batch-history-card">
        <div class="nm-batch-section-title"><span>03</span><div><h2>任务与下载记录</h2><p>来源文件/目录名、处理状态、生成的 ZIP 名称和下载次数都会保留在记录中。</p></div></div>
        <div class="nm-batch-job-list" id="nm-batch-job-list"><div class="nm-batch-empty">正在读取任务记录…</div></div>
    </section>
</main>

<style>
.nm-batch-page{--ink:#17243a;--muted:#728198;--line:#dce6ef;--paper:#fff;--ground:#f1f6fb;--blue:#315efb;--teal:#18a69f;max-width:1240px;margin:0 auto;padding:24px;color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
.nm-batch-page[data-embedded="1"]{max-width:none;min-height:100%;padding:18px 20px 24px;background:radial-gradient(ellipse at 2% 0%,#e5efff 0,transparent 42%),radial-gradient(ellipse at 97% 3%,#e6f7f4 0,transparent 38%),#f3f7fb}.nm-batch-page[hidden],.nm-batch-heading[hidden]{display:none!important}.nm-batch-page *{box-sizing:border-box}.nm-batch-heading{display:grid;gap:12px;margin-bottom:18px}.nm-batch-back{color:#526783;text-decoration:none;font-size:12px}.nm-batch-back:hover{color:var(--blue)}.nm-batch-eyebrow{color:var(--blue);font-size:10px;font-weight:800;letter-spacing:.1em}.nm-batch-heading h1{margin:5px 0;color:var(--ink);font-size:26px}.nm-batch-heading p,.nm-batch-section-title p{margin:0;color:var(--muted);font-size:12px}.nm-batch-card{margin-bottom:15px;padding:20px;border:1px solid rgba(203,217,232,.85);border-radius:18px;background:linear-gradient(145deg,#fff,#fbfdff);box-shadow:0 9px 28px rgba(28,57,91,.055)}.nm-batch-section-title{display:flex;gap:12px;align-items:flex-start;margin-bottom:16px}.nm-batch-section-title>span{display:grid;flex:none;width:32px;height:32px;place-items:center;border-radius:10px;background:#edf2ff;color:var(--blue);font:800 10px ui-monospace,monospace}.nm-batch-section-title h2{margin:0 0 4px;font-size:15px}.nm-batch-actions{display:flex;gap:8px;flex-wrap:wrap}.nm-batch-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:0 15px;border:0;border-radius:10px;font-size:12px;font-weight:700;cursor:pointer}.nm-batch-button:disabled{opacity:.48;cursor:not-allowed}.nm-batch-secondary{border:1px solid var(--line);background:#fff;color:#52647e}.nm-batch-clear{background:#fff2f0;color:#b1473d}.nm-batch-primary{background:linear-gradient(120deg,#315efb,#4b77ff);color:#fff;box-shadow:0 6px 15px rgba(49,94,251,.18)}.nm-batch-drop{display:grid;justify-items:center;gap:8px;margin-top:13px;padding:25px;border:1px dashed #a9bcda;border-radius:13px;background:linear-gradient(120deg,#f5f8ff,#f2fbfa);color:#637792;text-align:center}.nm-batch-drop>i{color:var(--blue);font-size:21px}.nm-batch-drop strong{font-size:12px}.nm-batch-drop span{font-size:10px}.nm-batch-drop.dragging{border-color:var(--blue);background:#edf2ff}.nm-batch-upload-list{display:grid;gap:7px;margin-top:12px}.nm-batch-empty{padding:14px;border-radius:10px;background:#f6f8fb;color:#8a98aa;text-align:center;font-size:11px}.nm-batch-upload-item{display:flex;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid #e5ebf2;border-radius:10px;background:#fff;font-size:11px}.nm-batch-upload-item strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.nm-batch-upload-item small{flex:none;color:var(--muted)}.nm-batch-options{display:grid;grid-template-columns:minmax(220px,1.3fr) repeat(2,minmax(200px,1fr));gap:12px;align-items:stretch}.nm-batch-reverse{display:flex;align-items:center;gap:10px;padding:11px 13px;border:1px solid #cddaff;border-radius:12px;background:linear-gradient(110deg,#f0f4ff,#f2fbfa);cursor:pointer}.nm-batch-reverse input{width:18px;height:18px;accent-color:var(--blue)}.nm-batch-reverse span{display:grid;gap:3px}.nm-batch-reverse strong{font-size:12px}.nm-batch-reverse small{color:var(--muted);font-size:10px}.nm-batch-field{display:grid;gap:6px;min-width:0;color:#465a75;font-size:10px;font-weight:700}.nm-batch-field input,.nm-batch-field select,.nm-batch-position-filter select{min-width:0;height:36px;padding:0 9px;border:1px solid #dce5ef;border-radius:8px;background:#fff;color:var(--ink);font-family:inherit;font-size:11px;font-weight:500}.nm-batch-filters{margin-top:14px;border:1px solid #e2e9f1;border-radius:12px;background:#fbfcfe}.nm-batch-filters>summary{display:flex;justify-content:space-between;gap:10px;padding:12px;color:#405470;font-size:11px;font-weight:750;cursor:pointer;list-style:none}.nm-batch-filters>summary::-webkit-details-marker{display:none}.nm-batch-filters>summary span{display:flex;gap:8px;align-items:center}.nm-batch-filters>summary i{color:var(--blue)}.nm-batch-filters>summary small{color:#8593a5;font-weight:500}.nm-batch-filter-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;padding:13px;border-top:1px solid #e8edf3}.nm-batch-range{display:flex;gap:7px;align-items:center}.nm-batch-range input{width:100%}.nm-batch-range b{color:var(--muted)}.nm-batch-position-filter{display:grid;grid-template-columns:auto auto minmax(0,1fr);gap:9px;align-items:center;margin:0;padding:0;border:0}.nm-batch-position-filter legend{float:left;padding:0;color:#465a75;font-size:10px;font-weight:750}.nm-batch-position-filter select{width:76px}.nm-batch-position-filter>div{display:flex;gap:5px}.nm-batch-position-filter label{display:grid;place-items:center;width:23px;height:24px;border:1px solid #e1e7ef;border-radius:6px;color:#66758b;font-size:10px}.nm-batch-position-filter input{position:absolute;opacity:0}.nm-batch-position-filter label:has(input:checked){border-color:#9db1ff;background:#eef2ff;color:#3154c7}.nm-batch-type-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;padding:12px 13px 0}.nm-batch-filter-note{margin:12px 13px;color:#8390a3;font-size:10px}.nm-batch-footer{display:flex;align-items:center;gap:8px;margin-top:16px}.nm-batch-status{flex:1;color:#64758e;font-size:11px}.nm-batch-status.error{color:#b33c36}.nm-batch-status.success{color:#13835b}.nm-batch-results{display:grid;gap:7px;margin-top:13px}.nm-batch-result-item{padding:10px 12px;border:1px solid #e4eaf1;border-radius:9px;background:#fbfdff}.nm-batch-result-title{font-size:11px;font-weight:750}.nm-batch-result-schemes{display:flex;flex-wrap:wrap;gap:6px;margin-top:7px}.nm-batch-result-schemes span{padding:5px 7px;border-radius:6px;background:#eef3f9;color:#52647e;font-size:10px}
html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-page{--ink:#e4ebf5;--muted:#a0aec1;--line:#34445b;background:transparent;color:var(--ink)}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-card{border-color:#34445b;background:linear-gradient(145deg,#172231,#1b2939)}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-heading h1,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-section-title h2{color:var(--ink)}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-secondary,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-upload-item,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-field input,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-field select,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-position-filter select{border-color:#394a61;background:#202d3e;color:var(--ink)}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-drop,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-reverse,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-filters,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-result-item{border-color:#34445b;background:#1d2a3a;color:var(--ink)}html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-position-filter label,html[data-xl-theme="dark"] body.xl-admin-shell .nm-batch-result-schemes span{border-color:#394a61;background:#243246;color:#bfccde}
@media(max-width:800px){.nm-batch-page{padding:14px 10px}.nm-batch-card{padding:14px;border-radius:14px}.nm-batch-heading h1{font-size:21px}.nm-batch-options{grid-template-columns:1fr}.nm-batch-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.nm-batch-type-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.nm-batch-footer{align-items:stretch;flex-wrap:wrap}.nm-batch-status{flex-basis:100%}.nm-batch-footer button{flex:1}.nm-batch-position-filter{grid-template-columns:1fr auto}.nm-batch-position-filter legend{grid-column:1/-1}.nm-batch-position-filter>div{justify-content:flex-end}.nm-batch-drop{padding:19px 10px}}

/* Embedded workspace and a single, deliberate file-picker control per source type. */
#nm-batch-files[hidden],#nm-batch-folders[hidden]{display:none!important;position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important}
.nm-batch-page[data-embedded="1"] .nm-batch-card:first-of-type{position:relative;padding-top:18px}
.nm-batch-page[data-embedded="1"] .nm-batch-section-title{align-items:center;margin-bottom:13px}
.nm-batch-page[data-embedded="1"] .nm-batch-section-title>span{width:28px;height:28px;border-radius:9px}
.nm-batch-actions{align-items:center;gap:9px}
.nm-batch-actions .nm-batch-button{min-height:38px;border-radius:9px}
.nm-batch-actions #nm-batch-pick-files{background:linear-gradient(120deg,#315efb,#4b77ff);border:0;color:#fff;box-shadow:0 5px 13px rgba(49,94,251,.17)}
.nm-batch-actions #nm-batch-pick-files:hover{filter:brightness(1.04);transform:translateY(-1px)}
.nm-batch-actions #nm-batch-pick-folder{border-color:#bfe3dc;background:#f3fbf9;color:#24776f}
.nm-batch-actions #nm-batch-clear{min-height:34px;margin-left:auto;background:transparent;color:#8a6570}
.nm-batch-drop{min-height:88px;grid-template-columns:auto auto;justify-content:center;align-content:center;column-gap:10px;row-gap:4px;margin-top:11px;padding:17px;border-radius:12px}
.nm-batch-drop>i{grid-row:span 2;align-self:center;display:grid;width:34px;height:34px;place-items:center;border-radius:10px;background:#e7eeff;font-size:15px}
.nm-batch-drop strong{align-self:end}.nm-batch-drop span{align-self:start}
.nm-batch-upload-list{max-height:150px;overflow:auto}
.nm-batch-upload-item{align-items:center;min-height:38px;padding:7px 10px;border-color:#e9eef4;border-radius:8px}
.nm-batch-upload-item small{padding:4px 7px;border-radius:999px;background:#f0f4f8;font-size:9px}
.nm-batch-footer{padding-top:12px;border-top:1px solid #e8edf3}
.nm-batch-footer .nm-batch-button{min-height:38px;border-radius:9px}
.nm-batch-footer #nm-batch-preview{background:#fff}
.nm-batch-footer #nm-batch-download{min-width:172px}
.nm-batch-page[data-embedded="1"] .nm-batch-options{grid-template-columns:minmax(220px,1.25fr) repeat(2,minmax(170px,1fr))}
html[data-xl-theme="dark"] .nm-batch-page[data-embedded="1"] .nm-batch-actions #nm-batch-pick-folder{border-color:#375b62;background:#1c373d;color:#8ed4c8}
html[data-xl-theme="dark"] .nm-batch-upload-item small{background:#2a394a;color:#b6c4d7}
@media(max-width:800px){.nm-batch-page[data-embedded="1"]{padding:12px 10px 18px}.nm-batch-actions{display:grid;grid-template-columns:1fr 1fr}.nm-batch-actions #nm-batch-clear{grid-column:1/-1;justify-self:end;margin-left:0}.nm-batch-drop{min-height:78px;padding:12px 8px}.nm-batch-page[data-embedded="1"] .nm-batch-options{grid-template-columns:1fr}.nm-batch-footer #nm-batch-download{min-width:0}}
.nm-batch-job-list{display:grid;gap:8px}.nm-batch-job{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:center;padding:11px 13px;border:1px solid #e4eaf1;border-radius:10px;background:#fbfdff}.nm-batch-job-main{display:grid;gap:5px;min-width:0}.nm-batch-job-title{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:750}.nm-batch-job-title small{padding:3px 7px;border-radius:999px;background:#edf2f8;color:#60738d;font-size:9px;font-weight:650}.nm-batch-job-sources,.nm-batch-job-meta{overflow:hidden;color:#73829a;font-size:10px;text-overflow:ellipsis;white-space:nowrap}.nm-batch-job-meta strong{color:#485b75}.nm-batch-job-download{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:0 12px;border:1px solid #cbd8ff;border-radius:8px;background:#f0f4ff;color:#3154c7;font-size:10px;font-weight:750;text-decoration:none}.nm-batch-job-download[aria-disabled="true"]{border-color:#e5eaf0;background:#f5f7f9;color:#99a4b3;pointer-events:none}.nm-batch-job-error{color:#b33c36;font-size:10px}
html[data-xl-theme="dark"] .nm-batch-job{border-color:#34445b;background:#1d2a3a}html[data-xl-theme="dark"] .nm-batch-job-title{color:#e4ebf5}html[data-xl-theme="dark"] .nm-batch-job-title small{background:#2a394a;color:#bfccde}html[data-xl-theme="dark"] .nm-batch-job-download{border-color:#394a61;background:#243246;color:#b9c9ff}
@media(max-width:800px){.nm-batch-job{grid-template-columns:minmax(0,1fr);gap:8px}.nm-batch-job-download{justify-self:start}.nm-batch-job-sources{white-space:normal;overflow-wrap:anywhere}}

</style>

<script>
(function () {
    'use strict';
    var root = document.getElementById('nm-batch-page');
    if (!root) return;
    var items = [];
    var batchNumber = 0;
    var results = null;
    var activeJobId = '';
    var pollTimer = null;
    var fileInput = document.getElementById('nm-batch-files');
    var folderInput = document.getElementById('nm-batch-folders');
    var list = document.getElementById('nm-batch-upload-list');
    var status = document.getElementById('nm-batch-status');
    var resultsBox = document.getElementById('nm-batch-results');
    var previewButton = document.getElementById('nm-batch-preview');
    var downloadButton = document.getElementById('nm-batch-download');
    var jobList = document.getElementById('nm-batch-job-list');
    var numberMap = {'2':'二','3':'三','4':'四','22':'双双','2b':'两兄弟','22b':'双两兄弟','3b':'三兄弟','4b':'四兄弟','3n-2b':'三现','4s':'四双'};

    function setStatus(message, kind) { status.textContent = message || ''; status.className = 'nm-batch-status' + (kind ? ' ' + kind : ''); }
    function invalidatePreview() { results = null; resultsBox.hidden = true; previewButton.disabled = items.length === 0; }
    function pushItem(kind, label, files) {
        if (!files.length) return;
        items.push({kind:kind, label:label, files:files});
    }
    function addLooseFiles(fileList) {
        var accepted = Array.from(fileList || []).filter(function (file) { return /\.txt$/i.test(file.name); });
        var existingCount = items.reduce(function (sum, item) { return sum + item.files.length; }, 0);
        if (existingCount + accepted.length > 20) { setStatus('单次最多添加 20 个 TXT，请分批处理。', 'error'); return; }
        if (accepted.some(function (file) { return file.size > 2097152; })) { setStatus('单个 TXT 不能超过 2 MB。', 'error'); return; }
        var existingBytes = items.reduce(function (sum, item) { return sum + item.files.reduce(function (subtotal, file) { return subtotal + file.size; }, 0); }, 0);
        if (existingBytes + accepted.reduce(function (sum, file) { return sum + file.size; }, 0) > 41943040) { setStatus('单次上传总量不能超过 40 MB。', 'error'); return; }
        accepted.forEach(function (file) { pushItem('file', file.name, [file]); });
        if (accepted.length !== (fileList || []).length) setStatus('只保留了 TXT 文件。', 'error');
        else setStatus('已添加 ' + accepted.length + ' 个文件。');
        renderList();
    }
    function addFolderFiles(fileList) {
        var grouped = Object.create(null);
        var accepted = Array.from(fileList || []).filter(function (file) { return /\.txt$/i.test(file.name); });
        var existingCount = items.reduce(function (sum, item) { return sum + item.files.length; }, 0);
        if (existingCount + accepted.length > 20) { setStatus('单次最多添加 20 个 TXT，请分批处理。', 'error'); return; }
        if (accepted.some(function (file) { return file.size > 2097152; })) { setStatus('单个 TXT 不能超过 2 MB。', 'error'); return; }
        var existingBytes = items.reduce(function (sum, item) { return sum + item.files.reduce(function (subtotal, file) { return subtotal + file.size; }, 0); }, 0);
        if (existingBytes + accepted.reduce(function (sum, file) { return sum + file.size; }, 0) > 41943040) { setStatus('单次上传总量不能超过 40 MB。', 'error'); return; }
        var currentBatch = ++batchNumber;
        accepted.forEach(function (file) {
            var path = file.webkitRelativePath || file.name;
            var rootName = path.split('/')[0] || '文件夹';
            var key = currentBatch + ':' + rootName;
            if (!grouped[key]) grouped[key] = {name:rootName, files:[]};
            grouped[key].files.push(file);
        });
        var oversizedFolder = Object.keys(grouped).some(function (key) { return grouped[key].files.length > 15; });
        if (oversizedFolder) { setStatus('每个文件夹最多处理 15 个 TXT。', 'error'); return; }
        Object.keys(grouped).forEach(function (key) { pushItem('folder', grouped[key].name, grouped[key].files); });
        setStatus('已添加 ' + Object.keys(grouped).length + ' 个文件夹项目。');
        renderList();
    }
    function entryFile(entry) {
        return new Promise(function (resolve, reject) {
            entry.file(resolve, reject);
        });
    }
    function readDirectoryEntries(reader) {
        return new Promise(function (resolve, reject) {
            reader.readEntries(resolve, reject);
        });
    }
    async function walkDirectory(entry, output) {
        var reader = entry.createReader();
        while (true) {
            var children = await readDirectoryEntries(reader);
            if (!children.length) break;
            for (var i = 0; i < children.length; i++) {
                var child = children[i];
                if (child.isFile) {
                    var file = await entryFile(child);
                    if (/\.txt$/i.test(file.name)) output.push(file);
                } else if (child.isDirectory) {
                    await walkDirectory(child, output);
                }
            }
        }
    }
    async function addDroppedEntries(dataTransfer) {
        var transferItems = Array.from(dataTransfer.items || []);
        if (!transferItems.length) {
            addLooseFiles(dataTransfer.files || []);
            return;
        }
        var additions = [];
        var skipped = 0;
        for (var i = 0; i < transferItems.length; i++) {
            var transferItem = transferItems[i];
            if (transferItem.kind !== 'file') continue;
            var entry = typeof transferItem.webkitGetAsEntry === 'function' ? transferItem.webkitGetAsEntry() : null;
            if (entry && entry.isDirectory) {
                var folderFiles = [];
                await walkDirectory(entry, folderFiles);
                if (folderFiles.length) additions.push({kind:'folder', label:entry.name || '文件夹', files:folderFiles});
                else skipped++;
            } else if (entry && entry.isFile) {
                var droppedFile = await entryFile(entry);
                if (/\.txt$/i.test(droppedFile.name)) additions.push({kind:'file', label:droppedFile.name, files:[droppedFile]});
                else skipped++;
            } else {
                var plainFile = transferItem.getAsFile && transferItem.getAsFile();
                if (plainFile && /\.txt$/i.test(plainFile.name)) additions.push({kind:'file', label:plainFile.name, files:[plainFile]});
                else skipped++;
            }
        }
        if (!additions.length) {
            setStatus('没有识别到 TXT 文件。请直接拖入文件，或使用“选择文件夹”按钮。', 'error');
            document.getElementById('nm-batch-drop-title').textContent = '没有识别到 TXT 文件';
            document.getElementById('nm-batch-drop-detail').textContent = '可拖入文件夹，或点击上方“选择文件夹”';
            return;
        }
        var existingCount = items.reduce(function (sum, item) { return sum + item.files.length; }, 0);
        var incomingCount = additions.reduce(function (sum, item) { return sum + item.files.length; }, 0);
        if (existingCount + incomingCount > 20) {
            setStatus('本次最多添加 20 个 TXT，请分批处理。', 'error');
            return;
        }
        var existingBytes = items.reduce(function (sum, item) { return sum + item.files.reduce(function (subtotal, file) { return subtotal + file.size; }, 0); }, 0);
        var incomingBytes = additions.reduce(function (sum, item) { return sum + item.files.reduce(function (subtotal, file) { return subtotal + file.size; }, 0); }, 0);
        if (existingBytes + incomingBytes > 41943040) { setStatus('单次上传总量不能超过 40 MB。', 'error'); return; }
        if (additions.some(function (item) { return item.files.length > 15; })) {
            setStatus('每个文件夹最多处理 15 个 TXT，请拆分目录后重试。', 'error');
            return;
        }
        if (additions.some(function (item) { return item.files.some(function (file) { return file.size > 2097152; }); })) {
            setStatus('单个 TXT 不能超过 2 MB。', 'error');
            return;
        }
        additions.forEach(function (item) { pushItem(item.kind, item.label, item.files); });
        var filesAdded = additions.reduce(function (sum, item) { return sum + item.files.length; }, 0);
        var foldersAdded = additions.filter(function (item) { return item.kind === 'folder'; }).length;
        document.getElementById('nm-batch-drop-title').textContent = '已识别 ' + foldersAdded + ' 个文件夹、' + filesAdded + ' 个 TXT';
        document.getElementById('nm-batch-drop-detail').textContent = skipped ? '非 TXT 文件已跳过 ' + skipped + ' 个；可在下方删除单项。' : '文件已加入列表，可在下方删除单项。';
        setStatus('已添加 ' + additions.length + ' 个项目，共 ' + filesAdded + ' 个 TXT。', 'success');
        renderList();
    }
    function renderList() {
        if (!items.length) {
            list.innerHTML = '<div class="nm-batch-empty">尚未添加文件</div>';
        } else {
            list.innerHTML = items.map(function (item, index) {
                var fileCount = item.files.length;
                var label = item.kind === 'folder' ? '文件夹' : '文件';
                return '<div class="nm-batch-upload-item"><div class="nm-batch-upload-copy"><strong>' + escapeHtml(item.label) + '</strong><small>' + label + ' · ' + fileCount + ' 个 TXT</small></div><button type="button" class="nm-batch-remove-item" data-remove-item="' + index + '" aria-label="删除 ' + escapeHtml(item.label) + '"><i class="fa fa-trash-o" aria-hidden="true"></i><span>删除</span></button></div>';
            }).join('');
        }
        document.getElementById('nm-batch-clear').disabled = !items.length;
        invalidatePreview();
    }
    function escapeHtml(value) { return String(value).replace(/[&<>"']/g, function (char) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]; }); }
    function collectFilters() {
        var filters = {
            position_limits:document.getElementById('nm-batch-position-limits').value.trim(),
            include_digits:document.getElementById('nm-batch-include').value.trim(),
            exclude_digits:document.getElementById('nm-batch-exclude').value.trim(),
            sum_min:document.getElementById('nm-batch-sum-min').value,
            sum_max:document.getElementById('nm-batch-sum-max').value,
            recent_draws:Number(document.getElementById('nm-batch-recent').value || 0)
        };
        ['odd','even','big','small'].forEach(function (key) {
            var field = document.querySelector('.nm-batch-position-filter[data-filter="' + key + '"]');
            var mode = field.querySelector('select').value;
            filters[key + '_sel'] = mode === '' ? null : Number(mode);
            filters[key + '_pos'] = mode === '' ? '' : Array.from(field.querySelectorAll('input:checked')).map(function (input) { return input.value; }).join(',');
        });
        Object.keys(numberMap).forEach(function (key) {
            var selected = document.querySelector('[data-type-filter="' + key + '"]').value;
            filters['type_' + key.replace('-', '_')] = selected === '' ? null : Number(selected);
        });
        return filters;
    }
    function makeFormData() {
        var form = new FormData();
        var manifest = {items:[]};
        var index = 0;
        items.forEach(function (item) {
            var fileIndexes = [];
            item.files.forEach(function (file) { fileIndexes.push(index); form.append('files[' + index + ']', file, file.name); index++; });
            manifest.items.push({kind:item.kind, name:item.label, files:fileIndexes});
        });
        form.append('manifest', JSON.stringify(manifest));
        form.append('filters', JSON.stringify(collectFilters()));
        form.append('reverse', document.getElementById('nm-batch-reverse').checked ? '1' : '0');
        form.append('export_type', document.getElementById('nm-batch-export-type').value);
        form.append('name_style', document.getElementById('nm-batch-name-style').value);
        form.append('_csrf', root.dataset.csrf);
        return form;
    }
    function formatCount(count) { return Number(count || 0).toLocaleString('en-US'); }
    function formatTime(timestamp) { return timestamp ? new Date(Number(timestamp) * 1000).toLocaleString() : '—'; }
    function sourceNames(job) {
        return (job.input_items || []).map(function (item) {
            var files = (item.source_names || []).join('、');
            return (item.kind === 'folder' ? '目录 ' : '文件 ') + (item.name || '未命名') + (files ? '（' + files + '）' : '');
        }).join('；');
    }
    function jobStatusLabel(job) { return ({queued:'排队中',processing:'处理中',completed:'已完成',failed:'失败'})[job.status] || job.status || '未知'; }
    function renderJobs(jobs) {
        jobs = Array.isArray(jobs) ? jobs : [];
        if (!jobs.length) { jobList.innerHTML = '<div class="nm-batch-empty">暂无过滤任务记录</div>'; return; }
        jobList.innerHTML = jobs.map(function (job) {
            var completed = job.status === 'completed';
            var failed = job.status === 'failed';
            var downloadUrl = root.dataset.downloadUrl + '?job_id=' + encodeURIComponent(job.job_id || '');
            var meta = '创建 ' + formatTime(job.created_at) + ' · ' + (job.input_file_count || 0) + ' 个 TXT · ' + formatCount(job.input_bytes) + ' 字节';
            if (completed) meta += ' · ' + formatCount(job.scheme_count) + ' 套 · 导出 ' + formatCount(job.output_pattern_count) + ' 组 · 已下载 ' + formatCount(job.download_count) + ' 次';
            if (job.downloaded_at) meta += ' · 最近下载 ' + formatTime(job.downloaded_at);
            var details = failed ? '<div class="nm-batch-job-error">' + escapeHtml(job.message || '处理失败') + '</div>' : '';
            var downloadHistory = (job.downloads || []).slice(-3).map(function (download) { return escapeHtml(download.name || job.download_name || '') + ' · ' + formatTime(download.downloaded_at); }).join('；');
            if (downloadHistory) details += '<div class="nm-batch-job-meta">下载记录：' + downloadHistory + '</div>';
            return '<article class="nm-batch-job"><div class="nm-batch-job-main"><div class="nm-batch-job-title">' + escapeHtml(job.download_name || '号码过滤结果.zip') + '<small>' + escapeHtml(jobStatusLabel(job)) + '</small></div><div class="nm-batch-job-sources" title="' + escapeHtml(sourceNames(job)) + '">' + escapeHtml(sourceNames(job)) + '</div><div class="nm-batch-job-meta">' + escapeHtml(meta) + '</div>' + details + '</div><a class="nm-batch-job-download" href="' + escapeHtml(downloadUrl) + '" ' + (completed ? '' : 'aria-disabled="true" tabindex="-1"') + '>' + (completed ? '下载 ZIP' : failed ? '不可下载' : '等待完成') + '</a></article>';
        }).join('');
    }
    async function loadJobs() {
        var response = await fetch(root.dataset.jobsUrl, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
        var data = await parseJsonResponse(response, '读取任务记录失败');
        renderJobs(data.jobs);
        return data.jobs || [];
    }
    async function parseJsonResponse(response, fallbackMessage) {
        var body = await response.text();
        var data;
        try {
            data = JSON.parse(body);
        } catch (error) {
            var message = response.status === 401 || response.status === 403
                ? '登录状态已失效，请刷新页面后重试。'
                : '服务器返回了非 JSON 响应（HTTP ' + response.status + '），请稍后重试。';
            var responseError = new Error(message);
            responseError.status = response.status;
            throw responseError;
        }
        if (!response.ok || !data.success) {
            var apiError = new Error(data.message || fallbackMessage);
            apiError.status = response.status;
            throw apiError;
        }
        return data;
    }
    function showJob(job) {
        if (!job) return;
        activeJobId = job.job_id || '';
        if (job.status === 'completed') {
            renderResults({reverse:!!job.reverse, scheme_count:job.scheme_count || 0, output_pattern_count:job.output_pattern_count || 0, items:job.result_items || []});
            resultsBox.insertAdjacentHTML('afterbegin', '<div class="nm-batch-result-item"><div class="nm-batch-result-title">处理完成 · ZIP 名称：' + escapeHtml(job.download_name || '') + '</div><div class="nm-batch-result-title">来源：' + escapeHtml(sourceNames(job)) + '</div></div>');
        } else {
            resultsBox.innerHTML = '<div class="nm-batch-result-item"><div class="nm-batch-result-title">' + escapeHtml(jobStatusLabel(job)) + ' · 来源 ' + escapeHtml(sourceNames(job)) + '</div><div class="nm-batch-result-title">ZIP 名称：' + escapeHtml(job.download_name || '') + '</div></div>';
            resultsBox.hidden = false;
        }
        downloadButton.disabled = job.status !== 'completed';
        previewButton.disabled = items.length === 0 || job.status === 'queued' || job.status === 'processing';
        if (job.status === 'queued' || job.status === 'processing') startPolling();
        else if (pollTimer) { window.clearInterval(pollTimer); pollTimer = null; }
    }
    function startPolling() {
        if (pollTimer) return;
        pollTimer = window.setInterval(async function () {
            if (!activeJobId) return;
            try {
                var url = root.dataset.statusUrl + '?job_id=' + encodeURIComponent(activeJobId);
                var response = await fetch(url, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
                var data = await parseJsonResponse(response, '读取任务状态失败');
                showJob(data.job);
                await loadJobs();
                if (data.job.status === 'completed') setStatus('处理完成，ZIP：' + data.job.download_name, 'success');
                else if (data.job.status === 'failed') setStatus(data.job.message || '处理失败', 'error');
                else setStatus(data.job.message || '任务正在队列中处理…');
            } catch (error) {
                setStatus(error.message || '状态更新失败', 'error');
                if ([401, 403, 404].indexOf(Number(error.status)) !== -1) {
                    window.clearInterval(pollTimer);
                    pollTimer = null;
                }
            }
        }, 2000);
    }
    function renderResults(data) {
        resultsBox.innerHTML = '<div class="nm-batch-result-item"><div class="nm-batch-result-title">共 ' + formatCount(data.scheme_count) + ' 套方案 · 导出 ' + formatCount(data.output_pattern_count) + ' 组号码' + (data.reverse ? ' · 反码已开启' : '') + '</div></div>' +
            data.items.map(function (item, index) {
                var schemeText = item.schemes.map(function (scheme) {
                    return '<span>' + scheme.fixed_count + ' 定 · 原 ' + formatCount(scheme.input_count) + ' · 筛后 ' + formatCount(scheme.filtered_count) + ' · 导出 ' + formatCount(scheme.output_count) + '</span>';
                }).join('');
                return '<div class="nm-batch-result-item"><div class="nm-batch-result-title">' + escapeHtml(item.name || ('项目 ' + (index + 1))) + ' · ' + (item.kind === 'folder' ? '文件夹' : '文件') + ' · ' + item.scheme_count + ' 套</div><div class="nm-batch-result-schemes">' + schemeText + '</div></div>';
            }).join('');
        resultsBox.hidden = false;
    }
    async function requestJson(url) {
        var response = await fetch(url, {method:'POST', body:makeFormData(), credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
        return parseJsonResponse(response, '处理失败，请稍后重试');
    }
    previewButton.addEventListener('click', async function () {
        if (!items.length) return;
        previewButton.disabled = true; downloadButton.disabled = true; setStatus('正在安全暂存文件并提交后台队列…');
        try {
            var data = await requestJson(root.dataset.previewUrl);
            showJob(data.job);
            await loadJobs();
            setStatus('任务已进入队列；页面关闭后仍会继续处理。', 'success');
        }
        catch (error) { setStatus(error.message || '处理失败', 'error'); }
        finally { if (!activeJobId) previewButton.disabled = items.length === 0; }
    });
    downloadButton.addEventListener('click', async function () {
        if (!activeJobId) return;
        downloadButton.disabled = true; setStatus('正在准备下载…');
        try {
            var response = await fetch(root.dataset.downloadUrl + '?job_id=' + encodeURIComponent(activeJobId), {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
            var type = response.headers.get('content-type') || '';
            if (!response.ok || type.indexOf('application/zip') === -1) {
                var errorData = await response.json().catch(function () { return {}; });
                throw new Error(errorData.message || 'ZIP 生成失败');
            }
            var blob = await response.blob();
            var contentDisposition = response.headers.get('content-disposition') || '';
            var encodedName = contentDisposition.match(/filename\*=UTF-8''([^;]+)/i);
            var plainName = contentDisposition.match(/filename="?([^";]+)"?/i);
            var downloadName = encodedName ? decodeURIComponent(encodedName[1]) : (plainName ? plainName[1] : '号码过滤结果.zip');
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob); link.download = downloadName; document.body.appendChild(link); link.click(); link.remove();
            window.setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
            setStatus('已下载 ' + downloadName + '。', 'success');
            await loadJobs();
        } catch (error) { setStatus(error.message || '下载失败', 'error'); }
        finally { downloadButton.disabled = false; }
    });
    document.getElementById('nm-batch-pick-files').addEventListener('click', function () { fileInput.click(); });
    document.getElementById('nm-batch-pick-folder').addEventListener('click', function () { folderInput.click(); });
    fileInput.addEventListener('change', function () { addLooseFiles(fileInput.files); fileInput.value = ''; });
    folderInput.addEventListener('change', function () { addFolderFiles(folderInput.files); folderInput.value = ''; });
    document.getElementById('nm-batch-clear').addEventListener('click', function () { items = []; results = null; setStatus(''); renderList(); });
    list.addEventListener('click', function (event) {
        var removeButton = event.target.closest('[data-remove-item]');
        if (!removeButton) return;
        var index = Number(removeButton.dataset.removeItem);
        if (!Number.isInteger(index) || !items[index]) return;
        var removed = items.splice(index, 1)[0];
        setStatus('已移除“' + removed.label + '”。');
        document.getElementById('nm-batch-drop-title').textContent = items.length ? '文件已加入列表' : '拖入 TXT 文件，或一个/多个文件夹';
        document.getElementById('nm-batch-drop-detail').textContent = items.length ? '可继续添加、删除单项或开始检查。' : '松开鼠标后会列出识别结果；可逐项删除后再预览';
        renderList();
    });
    var drop = document.getElementById('nm-batch-drop');
    drop.addEventListener('dragover', function (event) { event.preventDefault(); drop.classList.add('dragging'); });
    drop.addEventListener('dragleave', function () { drop.classList.remove('dragging'); });
    drop.addEventListener('drop', function (event) {
        event.preventDefault(); drop.classList.remove('dragging');
        addDroppedEntries(event.dataTransfer).catch(function () {
            setStatus('读取拖入内容失败。请使用上方按钮选择 TXT 文件或文件夹。', 'error');
            document.getElementById('nm-batch-drop-title').textContent = '读取失败';
            document.getElementById('nm-batch-drop-detail').textContent = '可改用“选择文件”或“选择文件夹”';
        });
    });
    root.querySelectorAll('input,select').forEach(function (control) { control.addEventListener('change', invalidatePreview); control.addEventListener('input', invalidatePreview); });
    renderList();
    try {
        var initialJobs = JSON.parse(root.dataset.initialJobs || '[]');
        renderJobs(initialJobs);
        var runningJob = initialJobs.find(function (job) { return job.status === 'queued' || job.status === 'processing'; });
        var currentJob = runningJob || initialJobs.find(function (job) { return job.status === 'completed'; });
        if (currentJob) showJob(currentJob);
    } catch (error) { jobList.innerHTML = '<div class="nm-batch-empty">任务记录读取失败，请刷新页面重试</div>'; }
})();
</script>
