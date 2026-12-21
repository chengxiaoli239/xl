<?php

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__).'/common/config/bootstrap.php';

use backend\service\StaticService;
use backend\models\thirdD\BetsBackend;
use backend\service\clients\TzSystemUsersService;

function sameQuickQueryValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message.' expected='.var_export($expected, true).' actual='.var_export($actual, true));
    }
}

$where = StaticService::buildPositionMatchWhere([
    '1,2,X,X',
    'X,X,3,4',
], 2);
sameQuickQueryValue([
    'OR',
    ['AND', ['=', 'code1', 1], ['=', 'code2', 2]],
    ['AND', ['=', 'code3', 3], ['=', 'code4', 4]],
], $where, 'two-digit patterns must match only their selected positions');

$mixedWhere = StaticService::buildPositionMatchWhere([
    '1,2,X,X',
    'bad,2,X,X',
    '1,2,3,X',
    'X,X,3,4',
], 2);
sameQuickQueryValue(2, count($mixedWhere) - 1, 'invalid and wrong-length patterns must not broaden the query');
sameQuickQueryValue(null, StaticService::buildPositionMatchWhere(['X,X,X,X', '1,2,3,4'], 2), 'empty two-digit selection must not become an unrestricted query');
sameQuickQueryValue(null, StaticService::buildPositionMatchWhere(['1,2,X,X'], 5), 'unsupported fixed-position count must fail closed');

$toLocal = TzSystemUsersService::getBetLocationAttributes(BetsBackend::BET_TYPE_LOCAL_API, 123);
sameQuickQueryValue(1, $toLocal['is_local_bet'], 'cloud-to-local transition must save the local mode');
sameQuickQueryValue(0, $toLocal['is_auto_login'], 'local mode must disable cloud auto-login');
sameQuickQueryValue(0, $toLocal['is_use_proxy'], 'local mode must disable proxy use');
$toCloud = TzSystemUsersService::getBetLocationAttributes(BetsBackend::BET_TYPE_SERVER_API, 456);
sameQuickQueryValue(0, $toCloud['is_local_bet'], 'local-to-cloud transition must save the cloud mode');
sameQuickQueryValue(1, $toCloud['is_auto_login'], 'cloud mode must enable cloud auto-login');

$locationView = file_get_contents(dirname(__DIR__).'/backend/modules/forum/views/user/_bet_location.php');
sameQuickQueryValue(true, strpos($locationView, "'post'") !== false, 'switch form must POST');
sameQuickQueryValue(true, strpos($locationView, '$request->csrfToken') !== false, 'switch form must include CSRF token');
sameQuickQueryValue(true, strpos($locationView, 'BET_TYPE_SERVER_API') !== false, 'cloud target must remain available');
sameQuickQueryValue(true, strpos($locationView, 'BET_TYPE_LOCAL_API') !== false, 'local target must remain available');
sameQuickQueryValue(true, strpos($locationView, '正在切换…') !== false, 'mobile click must provide immediate switching feedback');
sameQuickQueryValue(true, strpos($locationView, "setAttribute('aria-busy', 'true')") !== false, 'switch submission must expose its pending state');
sameQuickQueryValue(false, strpos($locationView, 'window.confirm') !== false, 'switch submission must not be blocked by a mobile browser native confirmation dialog');
sameQuickQueryValue(false, strpos($locationView, 'button.disabled = true') !== false, 'switch submission must not disable its submit control before navigation');

$staticSource = file_get_contents(dirname(__DIR__).'/backend/service/StaticService.php');
$twoDigitMissMethodStart = strpos($staticSource, 'public static function getYlByCodes2(');
$twoDigitMissMethodEnd = strpos($staticSource, 'public static function qihaoSpace(', $twoDigitMissMethodStart);
$twoDigitMissMethod = substr($staticSource, $twoDigitMissMethodStart, $twoDigitMissMethodEnd - $twoDigitMissMethodStart);
sameQuickQueryValue(true, strpos($twoDigitMissMethod, 'buildPositionMatchWhere((array)$codes, 2)') !== false, 'binary omission query must use two-digit positional matching');
sameQuickQueryValue(true, strpos($twoDigitMissMethod, '$allSscKjData = [];') !== false, 'binary omission query must safely initialize empty draw data');
sameQuickQueryValue(false, strpos($twoDigitMissMethod, '$SscKjData[$key-1]') !== false, 'binary omission query must not read an undefined previous row');

$staticMethodStart = strpos($staticSource, 'public static function getYlByCodes(');
$staticMethodEnd = strpos($staticSource, 'public static function buildPositionMatchWhere(', $staticMethodStart);
$staticMethod = substr($staticSource, $staticMethodStart, $staticMethodEnd - $staticMethodStart);
sameQuickQueryValue(true, strpos($staticMethod, 'if(count($SscKjData) > 1)') !== false, 'two-digit omission history must include two consecutive hits');
sameQuickQueryValue(true, strpos($staticMethod, 'array_merge([(string)$current_times], $historyParts)') !== false, 'current omission must be the first history item');
sameQuickQueryValue(true, strpos($staticMethod, "rtrim(\$yl_str, '-')") !== false, 'omission history must not end with a dangling separator');

echo "two_digit_quick_query_regression: OK (position matching, fail-closed empty input, both switch targets)\n";
