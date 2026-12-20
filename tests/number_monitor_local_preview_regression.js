const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const vm = require('node:vm');

const view = fs.readFileSync('backend/modules/forum/views/number-monitor/index.php', 'utf8');
const block = view.match(/\/\/ LOCAL_PREVIEW_START([\s\S]*?)\/\/ LOCAL_PREVIEW_END/);
assert.ok(block, 'local preview helpers missing');
const context = {TextDecoder, setTimeout, FileReader: class {
    readAsArrayBuffer(file) {
        this.result = file.bytes;
        this.onload();
    }
}};
vm.runInNewContext(block[1], context);
const file = (text, name = '示例.txt') => ({name, bytes: Buffer.from(text), size: Buffer.byteLength(text)});
const samples = [
    '', '   ', '1234 0042 1234', '\uFEFF0, 1, 2, 3\r\n \r\n12xx，XX34；12xx',
    '1,23,4,5678|0001、1234', '1234\r\n5678', '1234\n\n\n\n2222', '1234\u30005678',
    '1234, 2345;1234', '1234\n12XX', '1XXX', 'XXXX', '123', '12345', 'xxxY', '12xz',
    '1234,,5678', '1234 567', '1234\n\n1234 1234', '1,2,3,4  0,0,0,0',
    '1234\uFEFF5678', '\uFEFF\uFEFF1234', '1234\u00855678', '1234\n\n\n2345',
    ...['01-mixed.txt', '02-mixed.txt'].map(name => fs.readFileSync('tests/fixtures/number_monitor_folder/' + name, 'utf8')),
    Array(26).fill('1234').join('\n\n'), '1234 '.repeat(10001),
    Array(25).fill('1234 '.repeat(10000)).join('\n\n'),
];

// Compare to the actual upload parser, not a second hand-written expected result.
const reference = JSON.parse(execFileSync('php', ['-r', `
    require 'common/service/numberMonitor/NumberSchemeParser.php';
    foreach (json_decode(stream_get_contents(STDIN), true) as $text) {
        try { $results[] = common\\service\\numberMonitor\\NumberSchemeParser::parse($text); }
        catch (InvalidArgumentException $e) { $results[] = $e->getMessage(); }
    }
    echo json_encode($results);
`], {input: JSON.stringify(samples), maxBuffer: 4 * 1024 * 1024}));

(async () => {
    for (const [i, text] of samples.entries()) {
        const expected = reference[i];
        if (typeof expected === 'string') {
            await assert.rejects(context.previewFile(file(text)), {message: expected});
            continue;
        }
        const full = await context.previewFile(file(text));
        assert.deepEqual(JSON.parse(JSON.stringify(full)), expected, 'single file ' + i);
        const summary = await context.previewFile(file(text), true);
        assert.deepEqual(JSON.parse(JSON.stringify(summary)), expected.map(({patterns, ...rest}) => rest), 'folder ' + i);
    }
    await assert.rejects(context.previewFile(file(Buffer.from([0xff]))), /UTF-8/);
    await assert.rejects(context.previewFile(file('1234', 'bad.csv')), /有效的 TXT/);
    await assert.rejects(context.previewFile(file(' '.repeat(2097153))), /2 MB/);
    assert.doesNotMatch(view, /root\.dataset\.previewUrl|管理员可.*800 套/);
    assert.match(view, /request\(root.dataset.createFolderUrl, form\)/);
    assert.match(view, /request\(root.dataset.createUrl, importForm\)/);
    console.log('number_monitor_local_preview_regression: OK, PHP parity for ' + samples.length + ' samples');
})().catch(error => { console.error(error); process.exitCode = 1; });
