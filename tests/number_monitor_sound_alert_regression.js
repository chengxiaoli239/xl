const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const view = fs.readFileSync('backend/modules/forum/views/number-monitor/index.php', 'utf8');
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
vm.runInNewContext(helperBlock[1] + '\nthis.matches = numberMonitorSoundAlertMatches; this.ready = numberMonitorSoundAlertReady; this.threshold = numberMonitorSoundAlertThresholdReached;', sandbox);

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

console.log('number_monitor_sound_alert_regression: OK');
