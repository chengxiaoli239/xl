const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const view = fs.readFileSync('backend/modules/forum/views/number-monitor/index.php', 'utf8');
const controller = fs.readFileSync('backend/modules/forum/controllers/NumberMonitorController.php', 'utf8');
const pageScript = view.match(/<script>([\s\S]*?)<\/script>/);
assert.ok(pageScript, 'number monitor page script is missing');
assert.doesNotThrow(() => new vm.Script(pageScript[1].replace('<?= $stateJson ?>', '{}')),
    'the complete page JavaScript must parse, including the sound settings and click handlers');
assert.match(view, /var alertSettings = \{enabled:false, monitorMisses:3, minCount:1/,
    'sound reminders must remain opt-in by default');
assert.match(view, /data-action="alert-toggle"/,
    'each file column must have an independent reminder toggle');
assert.match(view, /id="nm-monitor-alert-misses"/,
    'monitor-only import settings must expose its sound reminder threshold');
assert.match(view, /id="nm-bet-alert-test"/,
    'bet scheme settings must expose a direct sound preview');
assert.match(view, /data-heartbeat-url=/,
    'the monitor page must expose a lightweight heartbeat endpoint');
assert.match(view, /hiddenHeartbeatMs = 30 \* 1000/,
    'hidden tabs must keep checking lightweight status at a low frequency');
assert.match(view, /Notification\.requestPermission\(\)/,
    'desktop notifications must require explicit browser permission');
assert.match(view, /new Notification\('号码监控提醒'/,
    'a background page must notify after a processed draw reaches the alert threshold');
assert.match(view, /if \(document\.hidden\) \{\s*scheduleNextPoll\(false\);\s*\} else \{\s*loadData\(\);/,
    'returning to the page must immediately reload the full monitor data');
assert.match(view, /试听成功，已开启。/,
    'sound preview success feedback must stay concise');
assert.match(view, /sound_misses_follow_trigger:soundMissesFollowTrigger \? 1 : 0/,
    'bet sound reminder threshold must be saved independently or follow its trigger');
assert.match(view, /gain\.gain\.exponentialRampToValueAtTime\(0\.32,/,
    'sound reminder playback gain must remain increased for audibility');
assert.match(view, /data-xl-theme="dark"[^\n]*nm-alert-settings-button/,
    'sound reminder controls must support the dark admin theme');
const helperBlock = view.match(/\/\/ SOUND_ALERT_HELPERS_START([\s\S]*?)\/\/ SOUND_ALERT_HELPERS_END/);
assert.ok(helperBlock, 'sound alert helper block is missing');

const sandbox = {};
vm.runInNewContext(helperBlock[1] + '\nthis.matches = numberMonitorSoundAlertMatches; this.ready = numberMonitorSoundAlertReady; this.threshold = numberMonitorSoundAlertThresholdReached; this.heartbeatNeedsRefresh = numberMonitorHeartbeatNeedsRefresh; this.retryDelay = numberMonitorRetryDelay;', sandbox);

const files = [
    {id: 1, name: 'A.txt', status: 1, schemes: [
        {bet_mode: 0, current_status: 2, streak_count: 3},
        {bet_mode: 0, current_status: 2, streak_count: 7},
        {bet_mode: 0, current_status: 1, streak_count: 8},
        {bet_mode: 0, current_status: 2, streak_count: 2},
        {bet_mode: 1, current_status: 2, streak_count: 4, bet_sound_misses: 5},
        {bet_mode: 1, current_status: 2, streak_count: 5, bet_sound_misses: 5},
    ]},
    {id: 2, name: 'B.txt', status: 1, schemes: [
        {bet_mode: 1, current_status: 2, streak_count: 3, bet_sound_misses: 3},
    ]},
    {id: 3, name: 'Paused.txt', status: 0, schemes: [
        {bet_mode: 0, current_status: 2, streak_count: 99},
    ]},
];

const allEnabled = sandbox.matches(files, 3, {});
assert.equal(allEnabled.count, 4, 'monitor and bet schemes must each use their own missed-period threshold');
assert.equal(allEnabled.monitor_count, 2, 'monitor-only schemes must use the monitor sound threshold');
assert.equal(allEnabled.bet_count, 2, 'bet schemes must use their independent sound threshold');
assert.deepEqual(JSON.parse(JSON.stringify(allEnabled.files)), [
    {name: 'A.txt', count: 3, monitor_count: 2, bet_count: 1},
    {name: 'B.txt', count: 1, monitor_count: 0, bet_count: 1},
]);

const oneFileMuted = sandbox.matches(files, 3, {'2': false});
const turnRules = sandbox.numberMonitorTurnRules({
    1:{enabled:true, before:3, after:2, color:'#123456', sound:true},
    2:{enabled:true, before:2, after:3, color:'#fceb00', sound:false}
});
const turnScheme = {current_status:1, previous_streak_count:4, streak_count:2, last_qihao:'101'};
const reverse = {current_status:2, previous_streak_count:2, streak_count:3, last_qihao:'101', bet_mode:1, bet_sound_misses:3};
const turnFiles = [{id:3, status:1, schemes:[turnScheme, reverse]}];
assert.equal(sandbox.numberMonitorTurnMatch(turnScheme, turnRules, '101').color, '#123456');
assert.equal(sandbox.numberMonitorTurnMatch(reverse, turnRules, '101').color, '#fceb00');
assert.equal(sandbox.numberMonitorTurnMatch(turnScheme, turnRules, '102'), null);
assert.equal(sandbox.numberMonitorTurnMatch(turnScheme, sandbox.numberMonitorTurnRules(), '101'), null);
for (const changes of [{streak_count:1}, {streak_count:3}, {previous_streak_count:2}, {previous_streak_count:undefined}, {current_status:0}]) {
    assert.equal(sandbox.numberMonitorTurnMatch({...turnScheme, ...changes}, turnRules, '101'), null);
}
assert.equal(sandbox.numberMonitorTurnInk('#ffffff'), '#000');
assert.equal(sandbox.numberMonitorTurnInk('#000000'), '#fff');
const invalid = sandbox.numberMonitorTurnRules({1:{enabled:true, before:0, after:1, color:'" bad'}});
assert.equal(invalid[1].enabled, false);
assert.match(invalid[1].color, /^#[a-f0-9]{6}$/i);
assert.equal(sandbox.matches(turnFiles, 3, {}, turnRules, '101', true).count, 1, 'silent turn overrides omission');
assert.equal(sandbox.matches(turnFiles, 3, {3:false}, turnRules, '101', false).count, 0);
assert.equal(sandbox.matches(files, 3, {}, turnRules, '101', false).count, 0, 'turn-only mode');
turnRules[2].sound = true;
assert.equal(sandbox.matches(turnFiles, 3, {}, turnRules, '101', true).count, 2, 'dual match counts once');
turnFiles[0].status = 0;
assert.equal(sandbox.matches(turnFiles, 3, {}, turnRules, '101', true).count, 0);
assert.equal(oneFileMuted.count, 3, 'per-file opt-out must exclude that column from reminders');
assert.equal(sandbox.threshold(oneFileMuted.count, 4), false, 'minimum matched scheme count must gate a reminder');
assert.equal(sandbox.threshold(allEnabled.count, 3), true, 'the configured minimum matched scheme count must allow a reminder');

const dashboard = {draws: [{qihao: '20261203001'}], latest_draw_id: 42, processed_draw_id: 41};
assert.equal(sandbox.ready(dashboard, true, true, ''), false, 'do not alert until draw processing has caught up');
dashboard.processed_draw_id = 42;
assert.equal(sandbox.ready(dashboard, false, true, ''), false, 'master switch off must suppress alerts');
assert.equal(sandbox.ready(dashboard, true, false, ''), false, 'read-only/admin overview must not use the current user alert settings');
assert.equal(sandbox.ready(dashboard, true, true, '20261203001'), false, 'the same draw must not repeat an alert');
assert.equal(sandbox.ready(dashboard, true, true, ''), true, 'enabled owner view alerts once after draw processing');

assert.equal(sandbox.heartbeatNeedsRefresh({latest_draw_id:43, processed_draw_id:42}, 42, 42), false,
    'background refresh must wait until monitor processing catches up');
assert.equal(sandbox.heartbeatNeedsRefresh({latest_draw_id:43, processed_draw_id:43}, 42, 42), true,
    'background refresh must load full data when a new processed draw is available');
assert.equal(sandbox.heartbeatNeedsRefresh({latest_draw_id:42, processed_draw_id:42}, 42, 42), false,
    'background heartbeat must not reload full data without a new draw');
assert.equal(sandbox.heartbeatNeedsRefresh({latest_draw_id:43, processed_draw_id:43}, 43, 42), true,
    'background refresh must reload when the cursor catches up with a draw already shown on page load');
assert.equal(sandbox.retryDelay(1), 10000, 'the first failed full refresh must retry after ten seconds');
assert.equal(sandbox.retryDelay(3), 40000, 'repeated failures must back off progressively');
assert.equal(sandbox.retryDelay(8), 60000, 'retry delay must be capped at one minute');
assert.match(view, /pollFailureCount = 0;\s*pollRetryDelay = 0;/,
    'a successful full refresh must reset retry backoff');
assert.match(controller, /\['data', 'heartbeat'\]/,
    'heartbeat must reach its JSON login-expiration response when the session is gone');
assert.match(view, /if \(pollDenied\) \{\s*pollTimer = window\.setTimeout\([\s\S]*?60000\)/,
    'expired sessions must be rechecked once per minute instead of permanently stopping refresh');
assert.match(view, /state = body\.dashboard;\s*pollDenied = false;/,
    'a successful refresh must restore polling after the session becomes valid again');

console.log('number_monitor_sound_alert_regression: OK');
