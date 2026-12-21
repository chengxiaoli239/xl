<?php

function assertUiCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$downloadView = file_get_contents(dirname(__DIR__).'/backend/modules/forum/views/user/_client_download_links.php');
assertUiCondition(strpos($downloadView, '客户端：Windows版') !== false, 'Windows download label should name the client without the long download copy');
assertUiCondition(strpos($downloadView, '客户端：macOS Apple芯片版') !== false, 'Apple Silicon label should stay identifiable and compact');
assertUiCondition(strpos($downloadView, '客户端：macOS Intel版') !== false, 'Intel label should stay identifiable and compact');
assertUiCondition(strpos($downloadView, '下载 Windows 客户端 (ZIP)') === false, 'long Windows package copy should not be shown on the button');

$planView = file_get_contents(dirname(__DIR__).'/backend/modules/forum/views/user-sys-plans/index.php');
assertUiCondition(strpos($planView, 'grid-template-columns: repeat(3, minmax(0, 1fr))') !== false, 'each mobile action group should share a three-column grid');
assertUiCondition(strpos($planView, 'min-height: 40px;') !== false, 'mobile batch actions should be more compact than the previous 44px controls');
assertUiCondition(strpos($planView, "'id' => 'batchDelete'") !== false, 'batch delete action must remain available');

echo "user_ui_compact_actions_regression: OK\n";
