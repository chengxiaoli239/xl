<?php

$index = file_get_contents(dirname(__DIR__).'/backend/modules/forum/views/ssc-static-yl/index.php');
$columns = file_get_contents(dirname(__DIR__).'/backend/modules/forum/views/ssc-static-yl/_code_type_columns.php');

foreach ([
    'code-type-mobile-serial' => $index,
    'code-type-mobile-omission' => $columns,
    'grid-column: 1' => $columns,
    'grid-column: 2' => $columns,
    'grid-column: 3' => $columns,
    'grid-template-columns:' => $columns,
    '当前：' => $columns,
    '上次：' => $columns,
    '区间最大：' => $columns,
] as $needle => $source) {
    if (strpos($source, $needle) === false) {
        throw new RuntimeException('missing mobile header compatibility rule: '.$needle);
    }
}

if (substr_count($index . $columns, 'code-type-mobile-history') < 3) {
    throw new RuntimeException('history header/body selectors are incomplete');
}

echo "ssc_static_yl_mobile_header_regression: OK\n";
