<?php

namespace common\service\numberMonitor;

use InvalidArgumentException;
use backend\service\NumService;
use common\service\lottery\CommonLotteryService;
use common\service\numberMonitor\NumberSchemeParser;
use ZipArchive;
use Yii;

/**
 * Builds position-aware two-, three- and four-fixed number pools for the admin batch tool.
 * It is intentionally independent from betting and monitor persistence.
 */
class NumberMonitorBatchExportService
{
    private static $universeCache = [];

    public static function queueBusinessId(string $jobId): string
    {
        if (!self::validJobId($jobId)) {
            throw new InvalidArgumentException('批量导出任务编号无效');
        }

        // queue_log.business_id is limited to 32 characters in the live schema.
        return 'nmb-' . substr($jobId, 0, 28);
    }

    public static function createQueuedJob(int $uid, array $uploadedFiles, array $manifest, array $filterInput, bool $reverse, string $exportType, string $nameStyle): array
    {
        if ($uid !== 1 || !$uploadedFiles || count($uploadedFiles) > 20) {
            throw new InvalidArgumentException('仅管理员可提交任务，单次最多 20 个 TXT');
        }
        if (!in_array($exportType, ['folder', 'file'], true) || !in_array($nameStyle, ['arabic', 'chinese'], true)) {
            throw new InvalidArgumentException('导出类型或命名方式无效');
        }
        if (empty($manifest['items']) || !is_array($manifest['items']) || count($manifest['items']) > 20) {
            throw new InvalidArgumentException('上传项目清单无效，单次最多 20 个文件或文件夹');
        }

        $uploadedFiles = array_values($uploadedFiles);
        $totalBytes = 0;
        foreach ($uploadedFiles as $file) {
            if (!$file || (int)$file->error !== UPLOAD_ERR_OK || strtolower((string)$file->extension) !== 'txt') {
                throw new InvalidArgumentException('只支持正常上传的 TXT 文件');
            }
            if ((int)$file->size > NumberSchemeParser::MAX_FILE_BYTES) {
                throw new InvalidArgumentException('单个 TXT 文件不能超过 2 MB');
            }
            $totalBytes += (int)$file->size;
            if ($totalBytes > 41943040) {
                throw new InvalidArgumentException('单次上传总量不能超过 40 MB');
            }
        }

        $normalizedItems = [];
        $usedIndexes = [];
        foreach ($manifest['items'] as $item) {
            if (!is_array($item) || !in_array($item['kind'] ?? '', ['file', 'folder'], true)
                || empty($item['files']) || !is_array($item['files'])) {
                throw new InvalidArgumentException('上传项目格式无效');
            }
            if (($item['kind'] === 'file' && count($item['files']) !== 1)
                || ($item['kind'] === 'folder' && count($item['files']) > 15)) {
                throw new InvalidArgumentException($item['kind'] === 'folder' ? '每个文件夹最多支持 15 个 TXT' : '文件项目必须包含一个 TXT');
            }
            $fileIndexes = [];
            $sourceNames = [];
            foreach ($item['files'] as $fileIndex) {
                if ((!is_int($fileIndex) && !ctype_digit((string)$fileIndex))
                    || !isset($uploadedFiles[(int)$fileIndex]) || isset($usedIndexes[(int)$fileIndex])) {
                    throw new InvalidArgumentException('上传文件映射重复或不存在');
                }
                $fileIndex = (int)$fileIndex;
                $usedIndexes[$fileIndex] = true;
                $fileIndexes[] = $fileIndex;
                $sourceNames[] = basename(str_replace('\\', '/', (string)$uploadedFiles[$fileIndex]->name));
            }
            $label = trim((string)($item['name'] ?? ''));
            if ($label === '') {
                $label = $item['kind'] === 'folder'
                    ? (string)pathinfo($sourceNames[0] ?? '文件夹', PATHINFO_FILENAME)
                    : (string)($sourceNames[0] ?? '号码文件.txt');
            }
            $normalizedItems[] = [
                'kind' => $item['kind'],
                'name' => mb_substr($label, 0, 180, 'UTF-8'),
                'file_indexes' => $fileIndexes,
                'source_names' => $sourceNames,
            ];
        }
        if (count($usedIndexes) !== count($uploadedFiles)) {
            throw new InvalidArgumentException('上传文件清单与文件数量不一致');
        }

        $jobId = bin2hex(random_bytes(16));
        $jobDir = self::jobDirectory($uid, $jobId);
        if (!@mkdir($jobDir . '/input', 0775, true) && !is_dir($jobDir . '/input')) {
            throw new \RuntimeException('无法创建队列任务存储目录');
        }
        @chmod($jobDir, 0775);
        @chmod($jobDir . '/input', 0775);
        $fileMap = [];
        foreach ($uploadedFiles as $index => $file) {
            $storedName = sprintf('%03d.txt', $index + 1);
            $targetPath = $jobDir . '/input/' . $storedName;
            if (!@copy((string)$file->tempName, $targetPath)) {
                self::removeJobDirectory($jobDir);
                throw new \RuntimeException('上传文件暂存失败，请重试');
            }
            @chmod($targetPath, 0660);
            $fileMap[$index] = [
                'path' => 'input/' . $storedName,
                'name' => basename(str_replace('\\', '/', (string)$file->name)),
                'size' => (int)$file->size,
            ];
        }
        $items = [];
        foreach ($normalizedItems as $item) {
            $files = [];
            $sourceNames = [];
            foreach ($item['file_indexes'] as $index) {
                $files[] = $fileMap[$index];
                $sourceNames[] = $fileMap[$index]['name'];
            }
            $items[] = ['kind' => $item['kind'], 'name' => $item['name'], 'source_names' => $sourceNames, 'files' => $files];
        }
        $now = time();
        $status = [
            'job_id' => $jobId,
            'uid' => $uid,
            'status' => 'queued',
            'created_at' => $now,
            'updated_at' => $now,
            'input_items' => $items,
            'input_file_count' => count($uploadedFiles),
            'input_bytes' => $totalBytes,
            'reverse' => $reverse,
            'export_type' => $exportType,
            'name_style' => $nameStyle,
            'filters' => $filterInput,
            'download_name' => self::formatArchiveName(count($items), $nameStyle, $items),
            'download_count' => 0,
            'downloads' => [],
            'message' => '等待队列处理',
        ];
        try {
            self::writeJobStatus($uid, $jobId, $status);
        } catch (\Throwable $exception) {
            self::removeJobDirectory($jobDir);
            throw $exception;
        }
        return $status;
    }

    public static function markEnqueueFailed(int $uid, string $jobId, string $message): ?array
    {
        $status = self::readJob($uid, $jobId);
        if (!$status) {
            return null;
        }
        $status['status'] = 'failed';
        $status['message'] = mb_substr($message, 0, 240, 'UTF-8');
        $status['updated_at'] = time();
        self::writeJobStatus($uid, $jobId, $status);
        self::removeInputFiles(self::jobDirectory($uid, $jobId));
        return $status;
    }

    public static function processQueuedJob(int $uid, string $jobId): array
    {
        $status = self::readJob($uid, $jobId);
        if (!$status) {
            throw new \RuntimeException('批量导出任务不存在');
        }
        if ($status['status'] === 'completed') {
            return $status;
        }
        $status['status'] = 'processing';
        $status['message'] = '正在解析号码、应用筛选并生成 ZIP';
        $status['updated_at'] = time();
        self::writeJobStatus($uid, $jobId, $status);
        try {
            $batchItems = [];
            $resultItems = [];
            $schemeCount = 0;
            $outputCount = 0;
            foreach ($status['input_items'] as $item) {
                $schemes = [];
                $schemeSummaries = [];
                foreach ($item['files'] as $file) {
                    $content = @file_get_contents(self::jobFilePath($uid, $jobId, $file['path']));
                    if (!is_string($content)) {
                        throw new \RuntimeException('暂存文件缺失：' . $file['name']);
                    }
                    $parsed = NumberSchemeParser::parse($content);
                    if ($item['kind'] === 'file' && count($parsed) > 15) {
                        throw new InvalidArgumentException('单个 TXT 文件最多包含 15 套号码');
                    }
                    if ($item['kind'] === 'folder' && count($parsed) !== 1) {
                        throw new InvalidArgumentException('文件夹“' . $item['name'] . '”中的每个 TXT 必须只含一套号码');
                    }
                    foreach ($parsed as $scheme) {
                        $filtered = self::filterPatterns(
                            $scheme['patterns'],
                            (int)$scheme['fixed_count'],
                            $status['filters'],
                            CommonLotteryService::LOTTERY_TYPE_LUCKY5
                        );
                        $patterns = $status['reverse']
                            ? self::complement($filtered, (int)$scheme['fixed_count'])
                            : $filtered;
                        $scheme['input_count'] = count($scheme['patterns']);
                        $scheme['filtered_count'] = count($filtered);
                        $schemeSummaries[] = [
                            'fixed_count' => (int)$scheme['fixed_count'],
                            'input_count' => $scheme['input_count'],
                            'filtered_count' => $scheme['filtered_count'],
                            'output_count' => count($patterns),
                        ];
                        $scheme['patterns'] = $patterns;
                        $schemes[] = $scheme;
                        $schemeCount++;
                        $outputCount += count($patterns);
                        if ($schemeCount > 300 || $outputCount > 250000) {
                            throw new InvalidArgumentException('本次处理量超出安全上限，请拆分为多个 ZIP 任务');
                        }
                    }
                }
                $batchItems[] = ['kind' => $item['kind'], 'name' => $item['name'], 'schemes' => $schemes];
                $resultItems[] = [
                    'kind' => $item['kind'],
                    'name' => $item['name'],
                    'scheme_count' => count($schemeSummaries),
                    'schemes' => $schemeSummaries,
                ];
            }
            $jobDir = self::jobDirectory($uid, $jobId);
            $zipPath = $jobDir . '/output.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('无法创建 ZIP 压缩包');
            }
            foreach ($batchItems as $itemIndex => $item) {
                $itemName = self::formatItemName($itemIndex + 1, $status['name_style']);
                if ($status['export_type'] === 'file') {
                    $contents = [];
                    foreach ($item['schemes'] as $scheme) {
                        $contents[] = self::formatPatterns($scheme['patterns']);
                    }
                    if (!$zip->addFromString($itemName . '.txt', implode("\n", $contents))) {
                        throw new \RuntimeException('ZIP 文件写入失败');
                    }
                    continue;
                }
                $usedNames = [];
                foreach ($item['schemes'] as $scheme) {
                    $baseName = (string)count($scheme['patterns']);
                    $usedNames[$baseName] = ($usedNames[$baseName] ?? 0) + 1;
                    $fileName = $baseName . ($usedNames[$baseName] > 1 ? '-' . $usedNames[$baseName] : '') . '.txt';
                    if (!$zip->addFromString($itemName . '/' . $fileName, self::formatPatterns($scheme['patterns']))) {
                        throw new \RuntimeException('ZIP 文件写入失败');
                    }
                }
            }
            if (!$zip->close()) {
                throw new \RuntimeException('ZIP 压缩包生成失败');
            }
            @chmod($zipPath, 0660);
            $status['status'] = 'completed';
            $status['updated_at'] = time();
            $status['message'] = '处理完成，可下载 ZIP';
            $status['scheme_count'] = $schemeCount;
            $status['output_pattern_count'] = $outputCount;
            $status['result_items'] = $resultItems;
            $status['download_name'] = self::formatArchiveName(
                count($batchItems),
                $status['name_style'],
                $status['input_items'] ?? $batchItems
            );
            $status['completed_at'] = time();
            self::writeJobStatus($uid, $jobId, $status);
            self::removeInputFiles($jobDir);
            return $status;
        } catch (\Throwable $exception) {
            $status['status'] = 'failed';
            $status['message'] = mb_substr($exception->getMessage(), 0, 240, 'UTF-8');
            $status['updated_at'] = time();
            self::writeJobStatus($uid, $jobId, $status);
            self::removeInputFiles(self::jobDirectory($uid, $jobId));
            throw $exception;
        }
    }

    public static function readJob(int $uid, string $jobId): ?array
    {
        if (!self::validJobId($jobId)) {
            return null;
        }
        $path = self::jobDirectory($uid, $jobId) . '/status.json';
        $contents = @file_get_contents($path);
        $status = is_string($contents) ? json_decode($contents, true) : null;
        return is_array($status) && (int)($status['uid'] ?? 0) === $uid ? $status : null;
    }

    public static function listJobs(int $uid, int $limit = 30): array
    {
        $directory = self::userDirectory($uid);
        if (!is_dir($directory)) {
            return [];
        }
        $jobs = [];
        foreach (glob($directory . '/*/status.json') ?: [] as $path) {
            $status = json_decode((string)@file_get_contents($path), true);
            if (is_array($status) && (int)($status['uid'] ?? 0) === $uid) {
                $jobs[] = $status;
            }
        }
        usort($jobs, static function ($left, $right) {
            return (int)($right['created_at'] ?? 0) <=> (int)($left['created_at'] ?? 0);
        });
        return array_slice($jobs, 0, max(1, min(100, $limit)));
    }

    public static function downloadPath(int $uid, string $jobId): ?string
    {
        $status = self::readJob($uid, $jobId);
        if (!$status || ($status['status'] ?? '') !== 'completed') {
            return null;
        }
        $path = self::jobDirectory($uid, $jobId) . '/output.zip';
        return is_file($path) ? $path : null;
    }

    public static function markDownloaded(int $uid, string $jobId): ?array
    {
        $status = self::readJob($uid, $jobId);
        if (!$status || ($status['status'] ?? '') !== 'completed') {
            return null;
        }
        $status['download_count'] = (int)($status['download_count'] ?? 0) + 1;
        $status['downloaded_at'] = time();
        $status['updated_at'] = time();
        $downloads = is_array($status['downloads'] ?? null) ? $status['downloads'] : [];
        $downloads[] = [
            'name' => (string)($status['download_name'] ?? '号码过滤结果.zip'),
            'downloaded_at' => $status['downloaded_at'],
        ];
        $status['downloads'] = array_slice($downloads, -50);
        self::writeJobStatus($uid, $jobId, $status);
        return $status;
    }

    private static function storageRoot(): string
    {
        return Yii::getAlias('@backend/runtime/number-monitor-batch-export');
    }

    private static function userDirectory(int $uid): string
    {
        if ($uid !== 1) {
            throw new InvalidArgumentException('仅管理员可访问批量导出任务');
        }
        return self::storageRoot() . '/uid-' . $uid;
    }

    private static function jobDirectory(int $uid, string $jobId): string
    {
        if (!self::validJobId($jobId)) {
            throw new InvalidArgumentException('批量导出任务编号无效');
        }
        return self::userDirectory($uid) . '/' . $jobId;
    }

    private static function jobFilePath(int $uid, string $jobId, string $relativePath): string
    {
        if (!preg_match('#^input/[0-9]{3}\.txt$#D', $relativePath)) {
            throw new InvalidArgumentException('任务输入文件路径无效');
        }
        return self::jobDirectory($uid, $jobId) . '/' . $relativePath;
    }

    private static function validJobId(string $jobId): bool
    {
        return (bool)preg_match('/^[a-f0-9]{32}$/D', $jobId);
    }

    private static function writeJobStatus(int $uid, string $jobId, array $status): void
    {
        $directory = self::jobDirectory($uid, $jobId);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('无法创建批量导出任务记录目录');
        }
        $path = $directory . '/status.json';
        $temporaryPath = $path . '.tmp-' . bin2hex(random_bytes(4));
        $bytes = json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($bytes) || file_put_contents($temporaryPath, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('无法保存批量导出任务记录');
        }
        @chmod($temporaryPath, 0660);
        if (!@rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new \RuntimeException('无法更新批量导出任务记录');
        }
    }

    private static function removeJobDirectory(string $directory): void
    {
        foreach (glob($directory . '/input/*') ?: [] as $file) {
            if (is_file($file)) @unlink($file);
        }
        @rmdir($directory . '/input');
        @rmdir($directory);
    }

    private static function removeInputFiles(string $jobDirectory): void
    {
        foreach (glob($jobDirectory . '/input/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($jobDirectory . '/input');
    }

    public static function universe(int $fixedCount): array
    {
        if (!in_array($fixedCount, [2, 3, 4], true)) {
            throw new InvalidArgumentException('仅支持二定、三定和四定号码');
        }
        if (isset(self::$universeCache[$fixedCount])) {
            return self::$universeCache[$fixedCount];
        }

        $result = [];
        foreach (self::positionMasks($fixedCount) as $fixedPositions) {
            self::appendPositionCodes($fixedPositions, 0, '', $result);
        }
        sort($result, SORT_STRING);
        self::$universeCache[$fixedCount] = $result;
        return $result;
    }

    public static function complement(array $patterns, int $fixedCount): array
    {
        $included = [];
        foreach ($patterns as $pattern) {
            $pattern = strtoupper(trim((string)$pattern));
            if (!preg_match('/^[0-9X]{4}$/D', $pattern)
                || strlen(str_replace('X', '', $pattern)) !== $fixedCount) {
                throw new InvalidArgumentException('号码与识别出的定数不匹配');
            }
            $included[$pattern] = true;
        }

        $result = [];
        foreach (self::universe($fixedCount) as $pattern) {
            if (!isset($included[$pattern])) {
                $result[] = $pattern;
            }
        }
        return $result;
    }

    public static function filterPatterns(array $patterns, int $fixedCount, array $filterInput, int $lotteryType): array
    {
        if (!$patterns) {
            return [];
        }
        $playway = [2 => 1, 3 => 2, 4 => 3][$fixedCount] ?? 0;
        if (!$playway) {
            throw new InvalidArgumentException('仅支持二定、三定和四定号码');
        }
        $normalized = NumberMonitorBetConfig::normalize([
            'mode' => NumberMonitorBetConfig::MODE_BET,
            'ladder' => $fixedCount === 2 ? '1' : '0.1',
            'filters' => $filterInput,
        ], [['fixed_count' => $fixedCount]]);
        $filters = $normalized['filters'];

        // Match the existing monitor scheme semantics: its first pattern defines which
        // positions are fixed for position and recent-draw filters across that scheme.
        $group = ['positions' => [], 'patterns' => []];
        foreach ($patterns as $pattern) {
            $pattern = strtoupper(str_replace(',', '', trim((string)$pattern)));
            if (!preg_match('/^[0-9X]{4}$/D', $pattern)
                || strlen(str_replace('X', '', $pattern)) !== $fixedCount) {
                throw new InvalidArgumentException('号码与识别出的定数不匹配');
            }
            $group['patterns'][] = $pattern;
        }
        foreach (str_split(reset($group['patterns'])) as $index => $digit) {
            if ($digit !== 'X') {
                $group['positions'][] = $index + 1;
            }
        }

        $resultByPattern = [];
        $hz = [
                'fixed_pos_sel' => NumService::OBTAIN,
                'change_per' => 0,
                'turn_key' => 0,
            ];
        foreach (($filters['position_limits'] ?? []) as $position => $digits) {
            $hz['p' . (int)$position] = $digits;
        }
        if (!empty($filters['include_digits'])) {
            $hz['arise_in'] = $filters['include_digits'];
            $hz['arise_in_sel'] = 2;
        }
        if (!empty($filters['exclude_digits'])) {
            $hz['exclude_codes'] = $filters['exclude_digits'];
        }
        if ($filters['sum_min'] !== null || $filters['sum_max'] !== null) {
            $min = $filters['sum_min'] === null ? 0 : (int)$filters['sum_min'];
            $max = $filters['sum_max'] === null ? 36 : (int)$filters['sum_max'];
            $hz['hz'] = range($min, $max);
        }
        foreach ([['odd_sel', 'odd_pos'], ['even_sel', 'even_pos'], ['big_sel', 'big_pos'], ['small_sel', 'small_pos']] as [$modeKey, $positionKey]) {
            if ($filters[$modeKey] === null) {
                continue;
            }
            $selectedPositions = array_map('intval', explode(',', (string)$filters[$positionKey]));
            $applicablePositions = array_values(array_intersect($selectedPositions, $group['positions']));
            if ($applicablePositions) {
                $hz[$modeKey] = (int)$filters[$modeKey];
                $hz[$positionKey] = implode(',', $applicablePositions);
            }
        }
        foreach (['type_2', 'type_3', 'type_4', 'type_22', 'type_2b', 'type_22b', 'type_3b', 'type_4b', 'type_3n_2b', 'type_4s'] as $typeKey) {
            if ($filters[$typeKey] !== null) {
                $hz[$typeKey] = (int)$filters[$typeKey];
            }
        }
        if ((int)$filters['recent_draws'] > 0) {
            $hz['filters'] = [
                'is_filter' => 1,
                'filter_xQ_before' => '1~' . (int)$filters['recent_draws'],
                'filter_pos1' => $group['positions'],
                'filter_pos2' => [],
                'playway' => $playway,
                'lottery_type' => $lotteryType,
            ];
        }
        $matched = NumService::getCodesKuaiXuan($hz, $fixedCount, array_values(array_unique($group['patterns'])), $lotteryType);
        foreach ((array)$matched as $pattern) {
            $resultByPattern[strtoupper(str_replace(',', '', (string)$pattern))] = true;
        }

        return array_values(array_filter($patterns, static function ($pattern) use ($resultByPattern) {
            return isset($resultByPattern[strtoupper(str_replace(',', '', trim((string)$pattern)))]);
        }));
    }

    public static function formatItemName(int $index, string $style): string
    {
        if ($index < 1 || $index > 999) {
            throw new InvalidArgumentException('导出项目数量超出支持范围');
        }
        if ($style !== 'chinese') {
            return (string)$index;
        }

        $digits = ['零', '一', '二', '三', '四', '五', '六', '七', '八', '九'];
        if ($index < 10) {
            return $digits[$index];
        }
        if ($index === 10) {
            return '十';
        }
        if ($index < 20) {
            return '十' . $digits[$index % 10];
        }
        if ($index < 100) {
            $tens = intdiv($index, 10);
            $units = $index % 10;
            return $digits[$tens] . '十' . ($units ? $digits[$units] : '');
        }
        $hundreds = intdiv($index, 100);
        $remainder = $index % 100;
        if ($remainder === 0) {
            return $digits[$hundreds] . '百';
        }
        if ($remainder < 10) {
            return $digits[$hundreds] . '百零' . $digits[$remainder];
        }
        return $digits[$hundreds] . '百' . self::formatItemName($remainder, 'chinese');
    }

    public static function formatArchiveName(int $itemCount, string $style, array $items = []): string
    {
        if ($itemCount < 1 || $itemCount > 20) {
            throw new InvalidArgumentException('导出项目数量无效');
        }
        if ($itemCount === 1 && ($items[0]['kind'] ?? '') === 'folder') {
            $folderName = basename(str_replace('\\', '/', trim((string)($items[0]['name'] ?? ''))));
            $folderName = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $folderName);
            $folderName = trim($folderName, " .\t\n\r\0\x0B");
            if ($folderName !== '') {
                return mb_substr($folderName, 0, 120, 'UTF-8') . '.zip';
            }
        }
        $first = self::formatItemName(1, $style);
        $last = self::formatItemName($itemCount, $style);
        $range = $itemCount === 1 ? $first : $first . ($style === 'chinese' ? '至' : '-') . $last;
        return $range . '_号码过滤结果.zip';
    }

    public static function formatPatterns(array $patterns): string
    {
        $lines = [];
        foreach (array_chunk(array_values($patterns), 20) as $chunk) {
            $lines[] = implode(' ', $chunk);
        }
        return implode("\n", $lines) . "\n";
    }

    private static function positionMasks(int $fixedCount): array
    {
        $masks = [];
        for ($mask = 0; $mask < 16; $mask++) {
            $positions = [];
            for ($position = 0; $position < 4; $position++) {
                if (($mask & (1 << $position)) !== 0) {
                    $positions[] = $position;
                }
            }
            if (count($positions) === $fixedCount) {
                $masks[] = $positions;
            }
        }
        return $masks;
    }

    private static function appendPositionCodes(array $fixedPositions, int $position, string $prefix, array &$result): void
    {
        if ($position >= 4) {
            $result[] = $prefix;
            return;
        }
        if (!in_array($position, $fixedPositions, true)) {
            self::appendPositionCodes($fixedPositions, $position + 1, $prefix . 'X', $result);
            return;
        }
        for ($digit = 0; $digit <= 9; $digit++) {
            self::appendPositionCodes($fixedPositions, $position + 1, $prefix . $digit, $result);
        }
    }
}
