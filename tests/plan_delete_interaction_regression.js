const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const view = fs.readFileSync(__dirname + '/../backend/modules/forum/views/user-sys-plans/index.php', 'utf8');
const controller = fs.readFileSync(__dirname + '/../backend/modules/forum/controllers/UserSysPlansController.php', 'utf8');
const single = view.slice(view.indexOf("    $(document).off('click.planDelete'"), view.indexOf('    // 修改拖拽功能的实现'));
const batch = view.slice(view.indexOf('        var batchDeleteBusy'), view.indexOf("        $('#batchTrue').click"));
const update = view.slice(view.indexOf('        function batchUpdate('), view.indexOf('        $(".set_remark_pop").click'));
assert(single.includes("type: 'POST', dataType: 'json'"));
assert(!view.includes("$(document).one('click', '.delete-button'"));
assert(controller.includes("'delete' => ['POST']"));
assert(controller.includes("return ['success' => true]"));
assert(controller.includes("UserSysPlansService::deleteOnePlanDatas((int)$plan->id, (int)$plan->uid)"));
const elements = new Map();
function element(key) {
  if (!elements.has(key)) elements.set(key, {disabled: false});
  return elements.get(key);
}
const callbacks = {};
const requests = [];
const confirmations = [];
const alerts = [];
let confirmResult = false;
let ids = ['11', '12'];
let reloads = 0;
let always;
let done;
let fail;
function jquery(selector) {
  if (selector === 'input[name="selection[]"]:checked') return {map(fn) { return {get() { return ids.map(value => fn.call({value})); }}; }};
  const entry = element(selector);
  return {
    off() { return this; },
    on(name, target, fn) { callbacks[target] = fn; return this; },
    click(fn) { callbacks[selector] = fn; return this; },
    prop(name, value) { if (arguments.length === 1) return entry[name]; entry[name] = value; return this; },
    data(name) { return name === 'url' ? '/fixture/delete?id=11' : 11; },
    attr() { return selector.includes('csrf-param') ? '_csrf' : 'synthetic-csrf'; },
  };
}
function deferred() {
  return {done(fn) { done = fn; return this; }, fail(fn) { fail = fn; return this; }, always(fn) { always = fn; return this; }};
}
jquery.ajax = options => { requests.push(options); return deferred(); };
jquery.post = (url, data, callback) => { requests.push({url, data, callback}); return deferred(); };
const sandbox = {
  $: jquery, document: {},
  window: {confirm(message) { confirmations.push(message); return confirmResult; }, alert(message) { alerts.push(message); }, location: {reload() { reloads++; }}},
  layer: {alert(message) { alerts.push(message); }}, console: {log() {}}, setTimeout(fn) { fn(); },
};
vm.runInNewContext(single + '\n' + update + '\n' + batch, sandbox);
const button = {};
const event = {preventDefault() {}, stopImmediatePropagation() {}};
callbacks['.plan-delete-button'].call(button, event);
assert.equal(requests.length, 0, 'single cancel must send no request');
confirmResult = true;
callbacks['.plan-delete-button'].call(button, event);
assert.equal(requests.length, 1);
assert.equal(requests[0].type, 'POST');
assert.equal(requests[0].data._csrf, 'synthetic-csrf');
callbacks['.plan-delete-button'].call(button, event);
assert.equal(requests.length, 1, 'double tap must not submit twice');
done({success: true}); always();
assert.equal(reloads, 1);
callbacks['.plan-delete-button'].call(button, event);
done({success: false, message: 'synthetic failure'}); always();
assert.equal(reloads, 1, 'failure must not report success');
assert(alerts.includes('synthetic failure'));
requests.length = 0;
ids = [];
callbacks['#batchDelete']();
assert.equal(requests.length, 0, 'empty batch must send no request');
ids = ['11', '12'];
confirmResult = false;
callbacks['#batchDelete']();
assert.equal(requests.length, 0, 'batch cancel must send no request');
confirmResult = true;
callbacks['#batchDelete']();
assert.equal(requests.length, 1);
assert(confirmations.at(-1).includes('2 个计划'));
assert.equal(requests[0].data.val, -2);
assert.equal(requests[0].data._csrf, 'synthetic-csrf');
callbacks['#batchDelete']();
assert.equal(requests.length, 1, 'batch double tap must not submit twice');
always();
assert.equal(element('#batchDelete').disabled, false);
console.log('plan_delete_interaction_regression: OK');
