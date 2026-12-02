# Supervisor 进程说明

宝塔「进程守护管理器」的“备注”列由其插件的 `config.json` 中每个进程的 `ps` 字段提供；备注不会改变命令、进程数或队列行为。部署 Supervisor 配置时也要保留各 `.ini` 文件开头的中文用途注释。

| 进程组 | 处理内容 | 备注 |
| --- | --- | --- |
| `xl_queue` | 普通后台异步任务，包括开奖统计和通用作业。 | 默认单个 worker。 |
| `xl_queue_fast` | 计划、下注及要求快速完成的业务统计任务。 | 当前两个 worker。 |
| `xl_queue_open` | 微信、Telegram、澳洲五等开放平台消息和相关任务。 | 与号码监控队列隔离。 |
| `xl_queue_monitor` | 号码监控开奖匹配、遗漏投注状态推进及投注任务生成。 | 当前两个 worker；它们执行任务，不会为一个慢任务重复启动消费。 |
| `xl_queue_monitor_scheduler` | 每 3 秒扫描监控任务并入列。 | 单个调度器；负责派发，不直接计算全部方案。 |
| `xl_queue_batch_export` | 管理员批量过滤导出、文件处理和 ZIP 生成。 | 与其他队列隔离。 |
| `vmq_alipaycode` | 站点支付插件的账单监控脚本。 | 外部支付插件进程，不属于 lottery_xl 的 Yii 队列。 |

生产环境版本约定：Web 由 PHP-FPM 8.4 提供服务；目前队列启动脚本仍指定 PHP 7.4 CLI。新代码在不增加高版本语法依赖的前提下同时通过 PHP 7.4 与 PHP 8.4 检查，直到队列 CLI 也迁移到 PHP 8 后，再把项目最低版本约束提高到 PHP 8。不要只因 Web 已使用 PHP 8.4 就把 `composer.json` 的版本要求升高，否则当前 CLI 队列可能无法启动。
