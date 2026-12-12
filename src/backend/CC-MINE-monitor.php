<?php
/* [CC-MINE-monitor-024]
CommunityCoins CC-MINE monitor tailer.
Base: - Derived from CC-MINE-monitor-023

Changes:
- [CC-MINE-monitor-024] Shows time since last invalid request using a bounded read of the separate security log.
- [CC-MINE-monitor-023] Builds worker_static.html from worker profile files first, so manual changes in workers/<coin>/ are picked up.
- [CC-MINE-monitor-021] Builds worker_static.html from the enriched monitor worker state first, so names and messages match the displayed worker rows.
- [CC-MINE-monitor-020] Writes worker_static.html for one-time dashboard startup loading: names, firstSeenAt and full messages.
- [CC-MINE-monitor-019] Writes worker_messages.json for one-time dashboard startup loading and allows 5k message-to-the-world text.
- [CC-MINE-monitor-018] Adds interact-bin proceedings archive for Interact claims.
- [CC-MINE-monitor-017] Raises Interact worker-name limit to 20 characters and allows spaces.
- [CC-MINE-monitor-016] Owns Interact publishing: creates monitor/interact-inbox, verifies queued signed claims, then writes workerName and message files as the monitor user.
- [CC-MINE-monitor-015] Adds miner identity/profile enrichment: firstSeenAt, optional workerName, and message-to-the-world display from worker profile files.
- [CC-MINE-monitor-013] Treats flushed as a separate deferred-queue resolution metric instead of a submit-classification summand, counts per-worker queue purges/clears as flushed, and labels the submit equation as submits= direct+ throttled+ stale.
- [CC-MINE-monitor-012] Reorganizes worker submit accounting as submits= direct+ throttled+ stale+ flushed, removes conn/job from the worker table, and uses compact last-status labels.
- [CC-MINE-monitor-011] Adds stale counters to worker and summary views, including stale submits dropped after an already accepted prevhash.
- [CC-MINE-monitor-010] Reads unix ts= log fields when available and emits
  local-time spans in dashboard fragments; old logs without ts= still fall back
  to parsed log timestamps.
- [CC-MINE-monitor-009] Shows workers that were seen today via profile/work-sent
  runtime events even before their first submit.
- [CC-MINE-monitor-008] Stops tailing stratumDebug.log for monitor state;
  throttleFlush/queue state is now read from runtime stratum.log.

- [CC-MINE-monitor-007] Follows CC-Stratum-3-241 submit-silence connection-kick wording and config fields.
- [CC-MINE-monitor-006] Calms overall health wording and only shows
  disconnect live-events prominently when a worker is attached. Anonymous
  read_eof disconnects still count in totals but no longer look alarming.
- [CC-MINE-monitor-005] Treats CONFIG_NO_SUBMIT_RECONNECT as configuration
  instead of a live no-submit reconnect event, preventing a startup false positive.
- [CC-MINE-monitor-004] Adds a combined blocksFound column to the workers
  section so direct and throttleFlush achievements are visible at a glance.
- [CC-MINE-monitor-003] Bootstraps static config from conf.php so the dashboard
  has coin/port/target/policy values even when the monitor starts after CC-MINE,
  and tracks active connections separately from total connects/disconnects.
- [CC-MINE-monitor-002] Adds workers.html and explorer.html, writes state.check
  before the dashboard fetches larger state/fragments, and archives/truncates log
  files at midnight. Worker ids are shortened for display. The monitor still
  starts at EOF by default and only tails appended log bytes.
- [CC-MINE-monitor-001] Initial tailer: renders overall, current block,
  5-minute summaries and live events from CC-MINE logs.

PHP <= 7.3, no classes, no external dependencies.
*/

define('CC_MINE_MONITOR_VERSION', 'CC-MINE-monitor-024');

$options = parseMonitorOptions($argv);
$root = rtrim($options['root'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$logsDir = is_dir($root . 'logs') ? ($root . 'logs' . DIRECTORY_SEPARATOR) : $root;
$monitorDir = $root . 'monitor' . DIRECTORY_SEPARATOR;

if (!is_dir($monitorDir)) {
    @mkdir($monitorDir, 0777, true);
}
ensureInteractInbox($monitorDir);

$files = [
    'stratum' => $logsDir . 'stratum.log',
    'events' => $logsDir . 'mining_events.log',
    'stats' => $logsDir . 'mining_stats.log',
    'achievements' => $logsDir . 'achievements.log',
];

$offsets = [];
foreach ($files as $key => $path) {
    if (!is_file($path)) {
        $offsets[$key] = 0;
        continue;
    }
    $offsets[$key] = !empty($options['fromStart']) ? 0 : filesize($path);
}

$state = initialMonitorState();
bootstrapMonitorConfigFromConf($state, $root);
processInteractInbox($state, $root, $monitorDir);
writeAllFragments($monitorDir, $state, true);

while (true) {
    maybeArchiveAtMidnight($state, $files, $offsets, $logsDir, $options);

    $changed = false;

    foreach ($files as $key => $path) {
        $lines = readNewLogLines($path, $offsets[$key]);
        if (!empty($lines)) {
            foreach ($lines as $line) {
                processMonitorLine($state, $key, $line);
            }
            $changed = true;
        }
    }

    if (processInteractInbox($state, $root, $monitorDir)) {
        $changed = true;
    }

    if ($changed || (time() - $state['lastWriteAt']) >= 10) {
        writeAllFragments($monitorDir, $state, false);
    }

    if (!empty($options['once'])) {
        break;
    }

    usleep(max(1, (int)$options['intervalMs']) * 1000);
}

function parseMonitorOptions($argv) {
    $options = [
        'root' => __DIR__,
        'intervalMs' => 1000,
        'historyRows' => 288,
        'events' => 160,
        'explorerRows' => 80,
        'workerRows' => 40,
        'fromStart' => false,
        'once' => false,
        'archive' => true,
        'archiveMaxMb' => 100,
    ];

    foreach ($argv as $arg) {
        if (strpos($arg, '--root=') === 0) {
            $options['root'] = substr($arg, 7);
        } elseif (strpos($arg, '--interval-ms=') === 0) {
            $options['intervalMs'] = max(250, (int)substr($arg, 14));
        } elseif (strpos($arg, '--history=') === 0) {
            $options['historyRows'] = max(1, (int)substr($arg, 10));
        } elseif (strpos($arg, '--events=') === 0) {
            $options['events'] = max(10, (int)substr($arg, 9));
        } elseif (strpos($arg, '--explorer=') === 0) {
            $options['explorerRows'] = max(10, (int)substr($arg, 11));
        } elseif (strpos($arg, '--workers=') === 0) {
            $options['workerRows'] = max(1, (int)substr($arg, 10));
        } elseif (strpos($arg, '--archive-max-mb=') === 0) {
            $options['archiveMaxMb'] = max(1, (int)substr($arg, 17));
        } elseif ($arg === '--no-archive') {
            $options['archive'] = false;
        } elseif ($arg === '--from-start') {
            $options['fromStart'] = true;
        } elseif ($arg === '--once') {
            $options['once'] = true;
        }
    }

    return $options;
}

function bootstrapMonitorConfigFromConf(&$state, $root) {
    $configPath = findMonitorConfigPath($root);
    if ($configPath === null) {
        return;
    }

    $config = [];
    @include $configPath;
    if (!isset($config) || !is_array($config)) {
        return;
    }

    $coinKey = '';
    if (isset($config['meta']) && is_array($config['meta']) && isset($config['meta']['coin'])) {
        $coinKey = strtolower(trim((string)$config['meta']['coin']));
    }
    $coinConfig = [];
    if ($coinKey !== '' && isset($config['coins']) && is_array($config['coins']) && isset($config['coins'][$coinKey]) && is_array($config['coins'][$coinKey])) {
        $coinConfig = $config['coins'][$coinKey];
    }

    if ($coinKey !== '') {
        $state['config']['coin'] = $coinKey;
    }
    if (isset($coinConfig['name'])) {
        $state['config']['coinName'] = $coinConfig['name'];
    } elseif (isset($config['meta']['name'])) {
        $state['config']['coinName'] = $config['meta']['name'];
    }

    $listenPort = firstMonitorConfigValue($coinConfig, ['stratumPort', 'listenPort']);
    if ($listenPort === null) {
        $listenPort = firstMonitorConfigValue($config, ['listenPort']);
    }
    if ($listenPort !== null) {
        $state['config']['listenPort'] = $listenPort;
    }

    $targetBlockSeconds = firstMonitorConfigValue($coinConfig, ['targetBlockSeconds', 'targetBlockTime']);
    if ($targetBlockSeconds === null && isset($config['coin']) && is_array($config['coin'])) {
        $targetBlockSeconds = firstMonitorConfigValue($config['coin'], ['targetBlockSeconds', 'targetBlockTime']);
    }
    if ($targetBlockSeconds === null) {
        $targetBlockSeconds = firstMonitorConfigValue($config, ['targetBlockSeconds', 'targetBlockTime']);
    }
    if ($targetBlockSeconds !== null) {
        $state['config']['targetBlockSeconds'] = $targetBlockSeconds;
    }

    $poolTarget = array_key_exists('poolTarget', $coinConfig) ? $coinConfig['poolTarget'] : (array_key_exists('poolTarget', $config) ? $config['poolTarget'] : null);
    if ($poolTarget === null || $poolTarget === '') {
        $state['config']['poolTarget'] = 'auto';
        $state['config']['poolTargetMode'] = 'auto';
    } else {
        $state['config']['poolTarget'] = $poolTarget;
        $state['config']['poolTargetMode'] = 'manual';
    }
    if (isset($config['poolTargetAuto']) && is_array($config['poolTargetAuto']) && isset($config['poolTargetAuto']['networkFraction'])) {
        $state['config']['poolTargetAutoFraction'] = $config['poolTargetAuto']['networkFraction'];
    }

    if (isset($config['periodicNotify']) && is_array($config['periodicNotify'])) {
        $p = $config['periodicNotify'];
        $state['config']['periodicNotify'] = 'enabled=' . boolWord(valueOr($p, 'enabled', '?')) . ' seconds=' . valueOr($p, 'seconds', '?') . ' cleanJobs=' . boolWord(valueOr($p, 'cleanJobs', '?'));
    }
    if (isset($config['vardiff']) && is_array($config['vardiff'])) {
        $v = $config['vardiff'];
        $state['config']['vardiff'] = 'enabled=' . boolWord(valueOr($v, 'enabled', '?'));
    }
    if (isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])) {
        $t = $config['coreSubmitThrottle'];
        $state['config']['coreThrottle'] = 'enabled=' . boolWord(valueOr($t, 'enabled', '?')) . ' min=' . valueOr($t, 'minSecondsBetweenCoreSubmits', '?') . ' acceptedCooldown=' . valueOr($t, 'acceptedBlockCooldownSeconds', '?');
    }
    if (isset($config['throttleFlush']) && is_array($config['throttleFlush'])) {
        $f = $config['throttleFlush'];
        $state['config']['throttleFlush'] = 'enabled=' . boolWord(valueOr($f, 'enabled', '?')) . ' speed=' . valueOr($f, 'flushSpeed', '?') . ' maxQueue=' . valueOr($f, 'maxQueue', '?') . ' after=' . valueOr($f, 'afterSeconds', '?');
    }

    if (isset($config['workerProfiles']) && is_array($config['workerProfiles']) && isset($config['workerProfiles']['dir']) && $config['workerProfiles']['dir'] !== '') {
        $state['config']['workerProfilesDir'] = (string)$config['workerProfiles']['dir'];
    } else {
        $state['config']['workerProfilesDir'] = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'workers';
    }

    applyMonitorCoinRuntimeConfig($config, $coinKey);
    if (isset($config['daemon']) && is_array($config['daemon'])) {
        $daemon = [];
        foreach (['host', 'port', 'user', 'pass'] as $key) {
            if (isset($config['daemon'][$key]) && $config['daemon'][$key] !== '') {
                $daemon[$key] = $config['daemon'][$key];
            }
        }
        if (count($daemon) === 4) {
            $state['config']['daemon'] = $daemon;
        }
    }
}

function applyMonitorCoinRuntimeConfig(&$config, $coinKey) {
    if ($coinKey === '' || empty($config['coins']) || !is_array($config['coins']) || empty($config['coins'][$coinKey]) || !is_array($config['coins'][$coinKey])) {
        return;
    }
    $coinConfig = $config['coins'][$coinKey];
    if (!isset($config['daemon']) || !is_array($config['daemon'])) {
        $config['daemon'] = [];
    }
    if (!empty($coinConfig['daemon']) && is_array($coinConfig['daemon'])) {
        foreach (['host', 'port', 'user', 'pass'] as $key) {
            if (array_key_exists($key, $coinConfig['daemon'])) {
                $config['daemon'][$key] = $coinConfig['daemon'][$key];
            }
        }
    }
    $daemonMap = [
        'rpcHost' => 'host',
        'rpcPort' => 'port',
        'rpcUser' => 'user',
        'rpcPassword' => 'pass',
        'rpcPass' => 'pass',
    ];
    foreach ($daemonMap as $source => $target) {
        if (array_key_exists($source, $coinConfig)) {
            $config['daemon'][$target] = $coinConfig[$source];
        }
    }
}

function findMonitorConfigPath($root) {
    $candidates = [
        rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'conf.php',
        dirname(rtrim($root, DIRECTORY_SEPARATOR)) . DIRECTORY_SEPARATOR . 'conf.php',
        __DIR__ . DIRECTORY_SEPARATOR . 'conf.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }
    return null;
}

function firstMonitorConfigValue($array, $keys) {
    if (!is_array($array)) {
        return null;
    }
    foreach ($keys as $key) {
        if (array_key_exists($key, $array) && $array[$key] !== null && $array[$key] !== '') {
            return $array[$key];
        }
    }
    return null;
}

function boolWord($value) {
    if ($value === true || $value === 1 || $value === '1') {
        return 'true';
    }
    if ($value === false || $value === 0 || $value === '0' || $value === '') {
        return 'false';
    }
    return (string)$value;
}

function initialMonitorState() {
    return [
        'startedAt' => time(),
        'lastWriteAt' => 0,
        'day' => date('Y-m-d'),
        'archiveDoneForDay' => date('Y-m-d'),
        'fragments' => [
            'overall' => 0,
            'current_block' => 0,
            'workers' => 0,
            'explorer' => 0,
            'summary_5min' => 0,
            'live_events' => 0,
        ],
        'config' => [],
        'currentBlock' => [
            'height' => '-',
            'job' => '-',
            'difficulty' => '-',
            'mode' => '-',
            'parentOeruHeight' => '-',
            'createdAt' => 0,
            'queueSize' => 0,
            'flushStatus' => 'waiting',
            'lastFlush' => '-',
            'submits' => 0,
            'throttled' => 0,
            'stale' => 0,
            'directCore' => 0,
            'flushSubmits' => 0,
            'flushAccepted' => 0,
        ],
        'counters' => [
            'summaryRows' => 0,
            'submits' => 0,
            'coreSubmits' => 0,
            'coreThrottled' => 0,
            'stale' => 0,
            'accepted' => 0,
            'acceptedDirect' => 0,
            'acceptedFlush' => 0,
            'flushSubmits' => 0,
            'flushAccepted' => 0,
            'flushHighHash' => 0,
            'queueAdded' => 0,
            'queueStalePurged' => 0,
            'queueCleared' => 0,
            'disconnects' => 0,
            'connects' => 0,
            'authorizes' => 0,
            'noSubmitReconnects' => 0,
            'archiveRuns' => 0,
        ],
        'lastSummary' => [],
        'summaryRows' => [],
        'events' => [],
        'workers' => [],
        'explorer' => [],
        'achievementsByHeight' => [],
        'lastTemplateHeight' => null,
        'activeConnections' => [],
    ];
}

function readNewLogLines($path, &$offset) {
    if (!is_file($path)) {
        $offset = 0;
        return [];
    }

    clearstatcache(false, $path);
    $size = filesize($path);
    if ($size === false) {
        return [];
    }
    if ($size < $offset) {
        $offset = 0;
    }
    if ($size == $offset) {
        return [];
    }

    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return [];
    }
    @fseek($fh, $offset);
    $data = '';
    while (!feof($fh)) {
        $chunk = fread($fh, 8192);
        if ($chunk === false) {
            break;
        }
        $data .= $chunk;
    }
    $offset = ftell($fh);
    fclose($fh);

    $data = str_replace("\r\n", "\n", $data);
    $data = str_replace("\r", "\n", $data);
    $lines = explode("\n", $data);
    if (end($lines) === '') {
        array_pop($lines);
    }
    return $lines;
}

function maybeArchiveAtMidnight(&$state, $files, &$offsets, $logsDir, $options) {
    if (empty($options['archive'])) {
        $state['day'] = date('Y-m-d');
        return;
    }

    $today = date('Y-m-d');
    if ($state['day'] === $today) {
        return;
    }

    $oldDay = $state['day'];
    archiveAndTruncateLogs($files, $offsets, $logsDir, $oldDay, $options);
    $state['day'] = $today;
    $state['summaryRows'] = [];
    $state['events'] = [];
    $state['explorer'] = [];
    addCounter($state, 'archiveRuns', 1);
    addMonitorEvent($state, 'midnight archive', 'archived logs for ' . $oldDay . ', reset daily tables');
}

function archiveAndTruncateLogs($files, &$offsets, $logsDir, $oldDay, $options) {
    $archiveDir = rtrim($logsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'archive' . DIRECTORY_SEPARATOR;
    if (!is_dir($archiveDir)) {
        @mkdir($archiveDir, 0777, true);
    }

    $stamp = date('Ymd-His');
    $archivePath = $archiveDir . 'cc-mine-logs-' . $oldDay . '-' . $stamp . '.log';
    $out = @fopen($archivePath, 'ab');
    if ($out) {
        foreach ($files as $key => $path) {
            fwrite($out, "\n===== " . basename($path) . " =====\n");
            if (is_file($path)) {
                $in = @fopen($path, 'rb');
                if ($in) {
                    while (!feof($in)) {
                        $chunk = fread($in, 1048576);
                        if ($chunk === false) {
                            break;
                        }
                        fwrite($out, $chunk);
                    }
                    fclose($in);
                }
            }
        }
        fclose($out);
    }

    foreach ($files as $key => $path) {
        @file_put_contents($path, '');
        $offsets[$key] = 0;
    }

    if (is_file($archivePath)) {
        $maxBytes = (int)$options['archiveMaxMb'] * 1024 * 1024;
        $size = filesize($archivePath);
        if ($size !== false && $size > $maxBytes && function_exists('gzopen')) {
            $gzPath = $archivePath . '.gz';
            $in = @fopen($archivePath, 'rb');
            $gz = @gzopen($gzPath, 'wb9');
            if ($in && $gz) {
                while (!feof($in)) {
                    $chunk = fread($in, 1048576);
                    if ($chunk === false) {
                        break;
                    }
                    gzwrite($gz, $chunk);
                }
                fclose($in);
                gzclose($gz);
                @unlink($archivePath);
            } else {
                if ($in) {
                    fclose($in);
                }
                if ($gz) {
                    gzclose($gz);
                }
            }
        }
    }
}

function processMonitorLine(&$state, $source, $line) {
    $line = trim($line);
    if ($line === '') {
        return;
    }

    $kv = parseKeyValues($line);
    $tsUnix = extractLogTimestampUnix($line);
    $ts = date('Y-m-d H:i:s', $tsUnix);

    if ($source === 'stats' && strpos($line, ' SUMMARY') !== false) {
        processSummaryLine($state, $ts, $kv);
        return;
    }

    if ($source === 'achievements' && strpos($line, 'ACHIEVEMENT') !== false) {
        processAchievementLine($state, $ts, $kv);
        return;
    }

    if ($source === 'events' && strpos($line, ' EVENT') !== false) {
        processMiningEventLine($state, $ts, $kv);
        return;
    }

    if ($source === 'stratum') {
        processStratumLine($state, $ts, $line, $kv);
        return;
    }

}

function processSummaryLine(&$state, $ts, $kv) {
    global $options;

    $state['lastSummary'] = $kv;
    $state['counters']['summaryRows']++;
    addCounter($state, 'submits', intValue($kv, 'intervalSubmits'));
    addCounter($state, 'coreSubmits', intValue($kv, 'intervalCoreSubmits'));
    addCounter($state, 'coreThrottled', intValue($kv, 'intervalCoreThrottled'));
    addCounter($state, 'stale', intValue($kv, 'intervalStale'));
    addCounter($state, 'accepted', intValue($kv, 'intervalAccepted'));
    addCounter($state, 'flushSubmits', intValue($kv, 'intervalThrottleFlushSubmits'));
    addCounter($state, 'flushAccepted', intValue($kv, 'intervalThrottleFlushAccepted'));
    addCounter($state, 'flushHighHash', intValue($kv, 'intervalThrottleFlushHighHash'));
    addCounter($state, 'queueAdded', intValue($kv, 'intervalThrottleQueueAdded'));
    addCounter($state, 'queueStalePurged', intValue($kv, 'intervalThrottleQueueStalePurged'));
    addCounter($state, 'queueCleared', intValue($kv, 'intervalThrottleQueueCleared'));

    if (isset($kv['blockHeight'])) {
        $state['currentBlock']['height'] = $kv['blockHeight'];
    }
    if (isset($kv['oeruMode'])) {
        $state['currentBlock']['mode'] = $kv['oeruMode'];
    }
    if (isset($kv['parentOeruHeight'])) {
        $state['currentBlock']['parentOeruHeight'] = $kv['parentOeruHeight'];
    }
    if (isset($kv['throttleQueueSize'])) {
        $state['currentBlock']['queueSize'] = (int)$kv['throttleQueueSize'];
    }
    if (isset($kv['networkDifficulty'])) {
        $state['currentBlock']['difficulty'] = $kv['networkDifficulty'];
    }
    if (isset($kv['poolTarget'])) {
        $state['config']['poolTarget'] = $kv['poolTarget'];
    }
    if (isset($kv['poolTargetMode'])) {
        $state['config']['poolTargetMode'] = $kv['poolTargetMode'];
    }

    $row = [
        'time' => substr($ts, 11, 8),
        'timeUnix' => strtotime($ts),
        'height' => valueOr($kv, 'blockHeight', '-'),
        'mode' => valueOr($kv, 'oeruMode', '-'),
        'mhs' => valueOr($kv, 'intervalNominalMHs', '0'),
        'submits' => valueOr($kv, 'intervalSubmits', '0'),
        'core' => valueOr($kv, 'intervalCoreSubmits', '0'),
        'throttled' => valueOr($kv, 'intervalCoreThrottled', '0'),
        'stale' => valueOr($kv, 'intervalStale', '0'),
        'acceptedCooldown' => valueOr($kv, 'intervalCoreThrottledAcceptedBlockCooldown', '0'),
        'coreCooldown' => valueOr($kv, 'intervalCoreThrottledCoreSubmitCooldown', '0'),
        'accepted' => valueOr($kv, 'intervalAccepted', '0'),
        'flushAccepted' => valueOr($kv, 'intervalThrottleFlushAccepted', '0'),
        'queue' => valueOr($kv, 'throttleQueueSize', '0'),
        'maxGap' => valueOr($kv, 'intervalMaxSubmitGap', '-'),
        'lastSubmitAge' => valueOr($kv, 'lastSubmitAge', '-'),
        'elapsed' => valueOr($kv, 'intervalElapsed', '-'),
    ];
    $state['summaryRows'][] = $row;
    while (count($state['summaryRows']) > $options['historyRows']) {
        array_shift($state['summaryRows']);
    }
}

function processAchievementLine(&$state, $ts, $kv) {
    $source = valueOr($kv, 'source', 'direct');
    $height = valueOr($kv, 'block', valueOr($kv, 'height', '-'));
    $finder = valueOr($kv, 'finder', '-');
    $diff = valueOr($kv, 'difficulty', valueOr($kv, 'netDiff', '-'));

    if ($source === 'throttleFlush') {
        addCounter($state, 'acceptedFlush', 1);
    } else {
        addCounter($state, 'acceptedDirect', 1);
    }
    addCounter($state, 'accepted', 1);

    updateWorkerAchievement($state, $finder, $source, $ts);
    addExplorerBlock($state, $height, $ts, $diff, shortWorkerId($finder), false);
    if ($height !== '-') {
        $state['achievementsByHeight'][(string)$height] = true;
    }
    addMonitorEvent($state, 'achievement', 'block=' . $height . ' source=' . $source . ' finder=' . shortWorkerId($finder), $ts);
}

function processMiningEventLine(&$state, $ts, $kv) {
    $worker = valueOr($kv, 'worker', '-');
    if ($worker === '-') {
        return;
    }
    $classification = valueOr($kv, 'classification', '-');
    $height = valueOr($kv, 'height', '-');
    $diff = valueOr($kv, 'submittedJobDiff', valueOr($kv, 'jobAssignedDiff', '-'));
    $connection = valueOr($kv, 'connection', '-');
    $job = valueOr($kv, 'job', '-');

    ensureWorker($state, $worker);
    $w =& $state['workers'][$worker];
    $w['lastSubmitAt'] = strtotime($ts);
    $w['lastSubmit'] = substr($ts, 11, 8);
    $w['lastSeenAt'] = $w['lastSubmitAt'];
    $w['lastSeen'] = substr($ts, 11, 8);
    $w['connection'] = $connection;
    $w['job'] = $job;
    $w['height'] = $height;
    $w['diff'] = $diff;
    $w['submits']++;
    if ($classification === 'core-throttled') {
        $w['throttled']++;
        $w['lastClassification'] = 'throttled';
    } elseif ($classification === 'stale') {
        $w['stale']++;
        $w['lastClassification'] = 'stale';
    } else {
        $w['direct']++;
        $w['core']++;
        $w['lastClassification'] = 'direct';
        if ($classification === 'accepted') {
            $w['accepted']++;
        }
    }

    $state['currentBlock']['submits']++;
    if ($classification === 'core-throttled') {
        $state['currentBlock']['throttled']++;
    } elseif ($classification === 'stale') {
        $state['currentBlock']['stale']++;
    } else {
        $state['currentBlock']['directCore']++;
    }
}

function processStratumLine(&$state, $ts, $line, $kv) {
    if (strpos($line, 'THROTTLE_') !== false) {
        processQueueStateLine($state, $ts, $line, $kv);
        return;
    }

    if (strpos($line, 'STARTUP') !== false) {
        $state['config']['version'] = valueOr($kv, 'version', '-');
        $state['config']['pid'] = valueOr($kv, 'pid', '-');
        addMonitorEvent($state, 'startup', 'version=' . valueOr($kv, 'version', '-') . ' pid=' . valueOr($kv, 'pid', '-'), $ts);
        return;
    }

    if (preg_match('/Stratum server listening on port\s+([0-9]+)/', $line, $m)) {
        $state['config']['listenPort'] = $m[1];
        if (isset($kv['version'])) {
            $state['config']['version'] = $kv['version'];
        }
        if (isset($kv['pid'])) {
            $state['config']['pid'] = $kv['pid'];
        }
        return;
    }

    if (strpos($line, 'CONFIG_EFFECTIVE') !== false) {
        foreach (['coin', 'listenPort', 'targetBlockSeconds', 'poolTarget', 'poolTargetMode', 'networkDifficulty'] as $key) {
            if (isset($kv[$key])) {
                $state['config'][$key] = $kv[$key];
            }
        }
        return;
    }
    if (strpos($line, 'CONFIG_PERIODIC_NOTIFY') !== false) {
        $state['config']['periodicNotify'] = 'enabled=' . valueOr($kv, 'enabled', '?') . ' seconds=' . valueOr($kv, 'seconds', '?') . ' cleanJobs=' . valueOr($kv, 'cleanJobs', '?');
        return;
    }
    if (strpos($line, 'CONFIG_VARDIFF') !== false) {
        $state['config']['vardiff'] = 'enabled=' . valueOr($kv, 'enabled', '?');
        return;
    }
    if (strpos($line, 'CONFIG_CORE_THROTTLE') !== false) {
        $state['config']['coreThrottle'] = 'enabled=' . valueOr($kv, 'enabled', '?') . ' min=' . valueOr($kv, 'minSecondsBetweenCoreSubmits', '?') . ' acceptedCooldown=' . valueOr($kv, 'acceptedBlockCooldownSeconds', '?');
        return;
    }
    if (strpos($line, 'CONFIG_THROTTLE_FLUSH') !== false) {
        $state['config']['throttleFlush'] = 'enabled=' . valueOr($kv, 'enabled', '?') . ' speed=' . valueOr($kv, 'flushSpeed', '?') . ' maxQueue=' . valueOr($kv, 'maxQueue', '?') . ' after=' . valueOr($kv, 'afterSeconds', '?');
        return;
    }
    if (strpos($line, 'CONFIG_NO_SUBMIT_RECONNECT') !== false) {
        $state['config']['noSubmitReconnect'] = 'enabled=' . valueOr($kv, 'enabled', '?') .
            ' seconds=' . valueOr($kv, 'seconds', '?') .
            ' minSamples=' . valueOr($kv, 'minSamples', '?') .
            ' maxExpected=' . valueOr($kv, 'maxExpectedSubmitSeconds', '?') .
            ' action=' . valueOr($kv, 'action', 'connectionKick');
        return;
    }

    if (strpos($line, 'WORKER_PROFILE_LOAD') !== false) {
        processWorkerSeenLine($state, $ts, $kv, 'profile');
        return;
    }

    if (strpos($line, 'WORK_SENT') !== false) {
        processWorkerSeenLine($state, $ts, $kv, 'work-sent');
        return;
    }

    if (strpos($line, 'New block template') !== false) {
        $newHeight = valueOr($kv, 'height', '-');
        registerExternalBlocksBeforeTemplate($state, $newHeight, $ts, valueOr($kv, 'networkDifficulty', '-'));

        $state['currentBlock']['height'] = $newHeight;
        $state['currentBlock']['job'] = valueOr($kv, 'job', '-');
        $state['currentBlock']['mode'] = valueOr($kv, 'oeruMode', '-');
        $state['currentBlock']['parentOeruHeight'] = valueOr($kv, 'parentOeruHeight', '-');
        $state['currentBlock']['difficulty'] = valueOr($kv, 'networkDifficulty', valueOr($state['currentBlock'], 'difficulty', '-'));
        $state['currentBlock']['createdAt'] = strtotime($ts);
        $state['currentBlock']['flushStatus'] = 'waiting for target time';
        $state['currentBlock']['submits'] = 0;
        $state['currentBlock']['throttled'] = 0;
        $state['currentBlock']['stale'] = 0;
        $state['currentBlock']['directCore'] = 0;
        $state['currentBlock']['flushSubmits'] = 0;
        $state['currentBlock']['flushAccepted'] = 0;
        addMonitorEvent($state, 'new template', 'height=' . $state['currentBlock']['height'] . ' mode=' . $state['currentBlock']['mode'] . ' parentOeruHeight=' . $state['currentBlock']['parentOeruHeight'], $ts);
        return;
    }

    if (strpos($line, 'FIRSTBYTES') !== false || strpos($line, 'Miner connected') !== false) {
        addCounter($state, 'connects', 1);
        addMonitorEvent($state, 'connect', 'connection=' . valueOr($kv, 'connection', '-'), $ts);
        return;
    }

    if (strpos($line, 'AUTHORIZE') !== false || strpos($line, 'authorized') !== false) {
        addCounter($state, 'authorizes', 1);
        $worker = valueOr($kv, 'worker', '-');
        if ($worker !== '-') {
            ensureWorker($state, $worker);
            $seenAt = strtotime($ts);
            $state['workers'][$worker]['authorizedAt'] = $seenAt;
            $state['workers'][$worker]['lastSeenAt'] = $seenAt;
            $state['workers'][$worker]['lastSeen'] = substr($ts, 11, 8);
            $state['workers'][$worker]['status'] = 'authorized';
            $state['workers'][$worker]['lastClassification'] = 'authorized';
        }
        return;
    }

    if (strpos($line, 'CONNECTION_KICK') !== false && valueOr($kv, 'reason', '') === 'submitSilence') {
        addCounter($state, 'noSubmitReconnects', 1);
        addMonitorEvent($state, 'submit-silence kick',
            'worker=' . shortWorkerId(valueOr($kv, 'worker', '-')) .
            ' lastSubmitAge=' . valueOr($kv, 'lastSubmitAge', '-') .
            ' threshold=' . valueOr($kv, 'thresholdSeconds', '-'),
            $ts);
        return;
    }

    if (preg_match('/\bNO_SUBMIT_RECONNECT\b/', $line) && isset($kv['connection'])) {
        addCounter($state, 'noSubmitReconnects', 1);
        addMonitorEvent($state, 'no-submit reconnect', 'worker=' . shortWorkerId(valueOr($kv, 'worker', '-')) . ' lastSubmitAge=' . valueOr($kv, 'lastSubmitAge', '-'), $ts);
        return;
    }

    if (strpos($line, 'Miner disconnected') !== false || strpos($line, 'read_eof') !== false) {
        addCounter($state, 'disconnects', 1);
        $connection = valueOr($kv, 'connection', valueOr($kv, 'disconnected:', '-'));
        if ($connection !== '-' && $connection !== '') {
            unset($state['activeConnections'][(string)$connection]);
        }
        $worker = valueOr($kv, 'worker', '-');
        // Anonymous EOF disconnects are usually pre-authorize, stale or half-open
        // sockets. Count them, but do not make them prominent live events.
        if ($worker !== '-' && $worker !== '') {
            addMonitorEvent($state, 'disconnect', 'connection=' . $connection . ' reason=' . valueOr($kv, 'reason', '-') . ' worker=' . shortWorkerId($worker), $ts);
        }
        return;
    }
}


function processWorkerSeenLine(&$state, $ts, $kv, $reason) {
    $worker = valueOr($kv, 'worker', '-');
    if ($worker === '-' || $worker === '') {
        return;
    }
    if (substr($ts, 0, 10) !== $state['day']) {
        return;
    }

    ensureWorker($state, $worker);
    $seenAt = strtotime($ts);
    if ($seenAt <= 0) {
        $seenAt = time();
    }

    $w =& $state['workers'][$worker];
    if (isset($kv['key']) && $kv['key'] !== '') {
        $w['workerKey'] = $kv['key'];
    }
    $w['lastSeenAt'] = $seenAt;
    $w['lastSeen'] = substr($ts, 11, 8);
    $w['status'] = 'connected';
    $w['lastClassification'] = $reason;

    if (isset($kv['connection'])) {
        $w['connection'] = $kv['connection'];
        $state['activeConnections'][(string)$kv['connection']] = [
            'worker' => $worker,
            'lastSeenAt' => $seenAt,
        ];
    }
    if (isset($kv['job'])) {
        $w['job'] = $kv['job'];
    }
    if (isset($kv['internalDiff'])) {
        $w['diff'] = $kv['internalDiff'];
    } elseif (isset($kv['safeStartDiff'])) {
        $w['diff'] = $kv['safeStartDiff'];
    } elseif (isset($kv['calibratedDiff'])) {
        $w['diff'] = $kv['calibratedDiff'];
    }
}

function workerWasSeenToday($worker, $day) {
    foreach (['lastSeenAt', 'lastSubmitAt', 'authorizedAt'] as $key) {
        if (!empty($worker[$key]) && date('Y-m-d', (int)$worker[$key]) === $day) {
            return true;
        }
    }
    return false;
}

function processQueueStateLine(&$state, $ts, $line, $kv) {
    if (strpos($line, 'THROTTLE_QUEUE_RESOLVED') !== false) {
        $worker = valueOr($kv, 'worker', '-');
        $count = intValue($kv, 'count', 0);
        if ($worker !== '-' && $worker !== '' && $count > 0) {
            ensureWorker($state, $worker);
            $seenAt = strtotime($ts);
            if ($seenAt <= 0) {
                $seenAt = time();
            }
            $w =& $state['workers'][$worker];
            $w['lastSeenAt'] = $seenAt;
            $w['lastSeen'] = substr($ts, 11, 8);
            $w['flushed'] += $count;
            $w['lastClassification'] = 'flushed';
        }
        return;
    }

    if (strpos($line, 'THROTTLE_FLUSH_SUBMIT') !== false) {
        $state['currentBlock']['lastFlush'] = 'height=' . valueOr($kv, 'height', '-') . ' classification=' . valueOr($kv, 'classification', '-') . ' queue=' . valueOr($kv, 'queueSize', '-');
        $state['currentBlock']['queueSize'] = intValue($kv, 'queueSize');
        $state['currentBlock']['flushStatus'] = 'flushing';
        $state['currentBlock']['flushSubmits']++;
        addCounter($state, 'flushSubmits', 1);
        $worker = valueOr($kv, 'worker', '-');
        if ($worker !== '-' && $worker !== '') {
            ensureWorker($state, $worker);
            $seenAt = strtotime($ts);
            if ($seenAt <= 0) {
                $seenAt = time();
            }
            $w =& $state['workers'][$worker];
            $w['lastSeenAt'] = $seenAt;
            $w['lastSeen'] = substr($ts, 11, 8);
            $w['flushed']++;
            $w['lastClassification'] = 'flushed';
            if (isset($kv['submitDifficulty'])) {
                $w['diff'] = $kv['submitDifficulty'];
            }
        }
        if (valueOr($kv, 'classification', '') === 'accepted') {
            $state['currentBlock']['flushAccepted']++;
            addCounter($state, 'flushAccepted', 1);
            addMonitorEvent($state, 'flush accepted', 'height=' . valueOr($kv, 'height', '-') . ' job=' . valueOr($kv, 'job', '-') . ' queue=' . valueOr($kv, 'queueSize', '-'), $ts);
        }
        return;
    }

    if (strpos($line, 'THROTTLE_QUEUE_ADD') !== false) {
        $state['currentBlock']['queueSize'] = intValue($kv, 'queueSize', valueOr($state['currentBlock'], 'queueSize', 0));
        return;
    }

    if (strpos($line, 'THROTTLE_QUEUE_PURGE_STALE') !== false) {
        addMonitorEvent($state, 'queue stale purge', 'dropped=' . valueOr($kv, 'dropped', '-') . ' queue=' . valueOr($kv, 'queueSize', '-'), $ts);
        $state['currentBlock']['queueSize'] = intValue($kv, 'queueSize');
        return;
    }

    if (strpos($line, 'THROTTLE_QUEUE_CLEAR') !== false) {
        addMonitorEvent($state, 'queue clear', 'reason=' . valueOr($kv, 'reason', '-') . ' dropped=' . valueOr($kv, 'dropped', '-') . ' queue=' . valueOr($kv, 'queueSize', '-'), $ts);
        $state['currentBlock']['queueSize'] = intValue($kv, 'queueSize');
        return;
    }
}

function ensureWorker(&$state, $worker) {
    if ($worker === '' || $worker === '-') {
        return;
    }
    if (!isset($state['workers'][$worker])) {
        $state['workers'][$worker] = [
            'id' => $worker,
            'status' => 'seen',
            'lastSubmitAt' => 0,
            'lastSubmit' => '-',
            'lastSeenAt' => 0,
            'lastSeen' => '-',
            'firstSeenAt' => 0,
            'authorizedAt' => 0,
            'connection' => '-',
            'workerKey' => '',
            'workerName' => '',
            'message' => '',
            'messageTitle' => '',
            'job' => '-',
            'height' => '-',
            'diff' => '-',
            'submits' => 0,
            'core' => 0,
            'direct' => 0,
            'throttled' => 0,
            'stale' => 0,
            'flushed' => 0,
            'accepted' => 0,
            'directAchievements' => 0,
            'flushAchievements' => 0,
            'lastClassification' => '-',
        ];
    }
}

function updateWorkerAchievement(&$state, $worker, $source, $ts) {
    if ($worker === '-' || $worker === '') {
        return;
    }
    ensureWorker($state, $worker);
    $seenAt = strtotime($ts);
    $state['workers'][$worker]['lastSeenAt'] = $seenAt;
    $state['workers'][$worker]['lastSeen'] = substr($ts, 11, 8);
    if ($source === 'throttleFlush') {
        $state['workers'][$worker]['flushAchievements']++;
    } else {
        $state['workers'][$worker]['directAchievements']++;
    }
    $state['workers'][$worker]['status'] = 'found block';
}

function registerExternalBlocksBeforeTemplate(&$state, $newHeight, $ts, $difficulty) {
    if (!is_numeric($newHeight)) {
        return;
    }
    $newHeightInt = (int)$newHeight;
    if ($state['lastTemplateHeight'] === null) {
        $state['lastTemplateHeight'] = $newHeightInt;
        return;
    }

    $prevBlockHeight = $newHeightInt - 1;
    $from = (int)$state['lastTemplateHeight'];
    if ($prevBlockHeight >= $from) {
        for ($h = $from; $h <= $prevBlockHeight; $h++) {
            if (!isset($state['achievementsByHeight'][(string)$h])) {
                addExplorerBlock($state, $h, $ts, $difficulty, 'external', true);
            }
        }
    }
    $state['lastTemplateHeight'] = $newHeightInt;
}

function addExplorerBlock(&$state, $height, $ts, $difficulty, $extractedBy, $external) {
    global $options;

    if ($height === '-' || $height === '') {
        return;
    }
    $height = (string)$height;
    $new = [
        'height' => $height,
        'time' => $ts,
        'timeUnix' => strtotime($ts),
        'difficulty' => $difficulty,
        'extractedBy' => $extractedBy,
        'external' => $external ? 1 : 0,
    ];

    $out = [$new];
    foreach ($state['explorer'] as $row) {
        if ((string)valueOr($row, 'height', '') === $height) {
            continue;
        }
        $out[] = $row;
    }
    while (count($out) > $options['explorerRows']) {
        array_pop($out);
    }
    $state['explorer'] = $out;
}

function parseKeyValues($line) {
    $out = [];
    if (preg_match_all('/\b([A-Za-z0-9_]+)=([^\s]+)/', $line, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) {
            $out[$match[1]] = $match[2];
        }
    }
    return $out;
}

function extractLogTimestampUnix($line) {
    if (preg_match('/\bts=([0-9]{9,11})\b/', $line, $m)) {
        return (int)$m[1];
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $line, $m)) {
        $t = strtotime($m[1]);
        if ($t !== false && $t > 0) {
            return $t;
        }
    }
    return time();
}

function localTimeCell($unix, $fallback = '') {
    $unix = (int)$unix;
    if ($unix <= 0) {
        return h($fallback !== '' ? $fallback : '-');
    }
    if ($fallback === '') {
        $fallback = date('H:i:s', $unix);
    }
    $serverTime = date('Y-m-d H:i:s', $unix);
    return '<span class="local-time" data-ts="' . h((string)$unix) . '" title="server/pool time ' . h($serverTime) . '">' . h($fallback) . '</span>';
}

function addCounter(&$state, $key, $amount) {
    if (!isset($state['counters'][$key])) {
        $state['counters'][$key] = 0;
    }
    $state['counters'][$key] += (int)$amount;
}

function addMonitorEvent(&$state, $type, $message, $ts = null) {
    global $options;

    if ($ts === null) {
        $tsUnix = time();
        $ts = date('Y-m-d H:i:s', $tsUnix);
    } else {
        $tsUnix = is_numeric($ts) ? (int)$ts : strtotime($ts);
        if ($tsUnix === false || $tsUnix <= 0) {
            $tsUnix = time();
            $ts = date('Y-m-d H:i:s', $tsUnix);
        } else {
            $ts = date('Y-m-d H:i:s', $tsUnix);
        }
    }
    array_unshift($state['events'], [
        'time' => substr($ts, 11, 8),
        'timeUnix' => $tsUnix,
        'type' => $type,
        'message' => $message,
    ]);
    while (count($state['events']) > $options['events']) {
        array_pop($state['events']);
    }
}

function intValue($kv, $key, $default = 0) {
    return isset($kv[$key]) && is_numeric($kv[$key]) ? (int)$kv[$key] : $default;
}

function valueOr($kv, $key, $default) {
    return isset($kv[$key]) ? $kv[$key] : $default;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function writeAllFragments($monitorDir, &$state, $force) {
    global $root;
    refreshWorkerProfileExtras($state, $root);

    $fragments = [
        'overall' => renderOverall($state),
        'current_block' => renderCurrentBlock($state),
        'workers' => renderWorkers($state),
        'explorer' => renderExplorer($state),
        'summary_5min' => renderSummaryTable($state),
        'live_events' => renderLiveEvents($state),
    ];

    foreach ($fragments as $name => $html) {
        writeFragment($monitorDir, $state, $name, $html, $force);
    }

    writeWorkerStaticHtml($monitorDir, $state, $root, $force);

    $state['lastWriteAt'] = time();
    $json = json_encode([
        'version' => CC_MINE_MONITOR_VERSION,
        'generatedAt' => date('Y-m-d H:i:s'),
        'generatedUnix' => time(),
        'fragments' => $state['fragments'],
    ]);
    @file_put_contents($monitorDir . 'state.json', $json);
    @file_put_contents($monitorDir . 'state.check', sha1($json));
}

function writeFragment($monitorDir, &$state, $name, $html, $force) {
    $path = $monitorDir . $name . '.html';
    $old = is_file($path) ? @file_get_contents($path) : '';
    if ($force || $old !== $html) {
        @file_put_contents($path, $html);
        $state['fragments'][$name]++;
    }
}

function writeWorkerStaticHtml($monitorDir, $state, $root, $force) {
    $workers = [];
    $byAddress = [];
    $dir = monitorWorkerProfilesDir($state, $root);

    // Static worker information is owned by workers/<coin>/.
    // Manual changes in <workerkey>.json and <workerkey>.txt must be visible
    // after the next monitor write and a dashboard reload.
    if (is_dir($dir)) {
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json');
        if (is_array($files)) {
            sort($files);
            foreach ($files as $path) {
                $key = monitorSafeWorkerKey(basename($path, '.json'));
                if ($key === '') {
                    continue;
                }

                $raw = @file_get_contents($path);
                $profile = ($raw !== false) ? json_decode($raw, true) : null;
                if (!is_array($profile)) {
                    continue;
                }

                $worker = trim((string)valueOr($profile, 'worker', ''));
                if ($worker === '') {
                    continue;
                }

                $message = '';
                $messageUpdatedAt = 0;
                $messagePath = dirname($path) . DIRECTORY_SEPARATOR . $key . '.txt';
                if (is_file($messagePath) && is_readable($messagePath)) {
                    $text = @file_get_contents($messagePath);
                    if ($text !== false) {
                        $text = trim($text);
                        if ($text !== '' && monitorValidUtf8($text)) {
                            $message = $text;
                            $mtime = @filemtime($messagePath);
                            $messageUpdatedAt = $mtime ? (int)$mtime : 0;
                        }
                    }
                }

                $workers[$key] = [
                    'workerKey' => $key,
                    'workerAddress' => $worker,
                    'workerName' => trim((string)valueOr($profile, 'workerName', '')),
                    'firstSeenAt' => (int)valueOr($profile, 'firstSeenAt', 0),
                    'claimUpdatedAt' => (int)valueOr($profile, 'claimUpdatedAt', 0),
                    'messageUpdatedAt' => $messageUpdatedAt,
                    'messageTitle' => $message !== '' ? utf8Snippet($message, 80) : '',
                    'message' => $message,
                ];
                $byAddress[$worker] = $key;
            }
        }
    }

    // Add live workers for which no static profile exists yet.
    if (!empty($state['workers']) && is_array($state['workers'])) {
        foreach ($state['workers'] as $workerAddress => $w) {
            if (!is_array($w)) {
                continue;
            }
            $worker = trim((string)valueOr($w, 'id', $workerAddress));
            if ($worker === '') {
                continue;
            }

            $key = '';
            if (isset($byAddress[$worker])) {
                $key = $byAddress[$worker];
            } else {
                $profileInfo = monitorLoadProfileByWorker($state, $root, $worker);
                if ($profileInfo !== null) {
                    $key = monitorSafeWorkerKey($profileInfo['key']);
                }
                if ($key === '') {
                    $key = monitorSafeWorkerKey(valueOr($w, 'workerKey', ''));
                }
            }

            if ($key === '' || isset($workers[$key])) {
                continue;
            }

            $workers[$key] = [
                'workerKey' => $key,
                'workerAddress' => $worker,
                'workerName' => '',
                'firstSeenAt' => (int)valueOr($w, 'firstSeenAt', 0),
                'claimUpdatedAt' => 0,
                'messageUpdatedAt' => 0,
                'messageTitle' => '',
                'message' => '',
            ];
            $byAddress[$worker] = $key;
        }
    }

    ksort($workers);
    ksort($byAddress);
    $data = [
        'version' => CC_MINE_MONITOR_VERSION,
        'generatedAt' => date('Y-m-d H:i:s'),
        'generatedUnix' => time(),
        'workers' => $workers,
        'byAddress' => $byAddress,
    ];
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($json === false) {
        return;
    }

    $html = "<!doctype html><meta charset=\"utf-8\">\n" .
        "<script type=\"application/json\" id=\"worker-static-data\">" . $json . "</script>\n";
    $path = $monitorDir . 'worker_static.html';
    $old = is_file($path) ? @file_get_contents($path) : '';
    if ($force || $old !== $html) {
        @file_put_contents($path, $html);
    }
}

function lastInvalidRequestAge($logsDir) {
    $path = $logsDir . 'security' . DIRECTORY_SEPARATOR . 'invalid_requests.log';
    clearstatcache(true, $path);
    if (!is_file($path)) {return '-';}
    $fh = @fopen($path, 'rb');
    if (!$fh) {return 'Unavailable';}

    $stat = fstat($fh);
    $size = $stat ? $stat['size'] : 0;
    $start = max(0, $size - 8192);
    $tail = '';
    if ($size > 0 && fseek($fh, $start) === 0) {
        $tail = fread($fh, $size - $start);
    }
    fclose($fh);

    if ($tail === false || $tail === '') {return '-';}
    // Only consider complete log records, not an append still in progress.
    if (!preg_match_all('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} ts=([0-9]{9,11}) INVALID_REQUEST [^\r\n]*\r?\n/m', $tail, $matches)) {
        return '-';
    }
    return formatSeconds(time() - (int)end($matches[1]));
}

function renderOverall($state) {
    global $logsDir;
    $c = $state['counters'];
    $cfg = $state['config'];
    $uptime = time() - (int)$state['startedAt'];
    $last = $state['lastSummary'];
    $lastAge = valueOr($last, 'lastSubmitAge', '-');
    $health = healthText($lastAge);

    $html = '<h2>Overall summary <span class="muted">since monitor start</span></h2>';
    $html .= '<div class="bigline ' . h($health['class']) . '">' . h($health['label']) . '</div>';
    $html .= '<table class="kv">';
    $html .= row('Monitor', CC_MINE_MONITOR_VERSION . ' uptime=' . formatSeconds($uptime));
    $html .= row('CC-MINE', valueOr($cfg, 'version', '-') . ' coin=' . valueOr($cfg, 'coin', '-') . ' port=' . valueOr($cfg, 'listenPort', '-'));
    $html .= row('Config', 'poolTarget=' . valueOr($cfg, 'poolTarget', '-') . ' mode=' . valueOr($cfg, 'poolTargetMode', '-') . ' autoFraction=' . valueOr($cfg, 'poolTargetAutoFraction', '-') . ' targetBlockSeconds=' . valueOr($cfg, 'targetBlockSeconds', '-'));
    $html .= row('Periodic', valueOr($cfg, 'periodicNotify', '-'));
    $html .= row('VARDIFF', valueOr($cfg, 'vardiff', '-'));
    $html .= row('Core throttle', valueOr($cfg, 'coreThrottle', '-'));
    $html .= row('Throttle flush', valueOr($cfg, 'throttleFlush', '-'));
    $html .= row('Achievements', 'direct=' . $c['acceptedDirect'] . ' flush=' . $c['acceptedFlush'] . ' total=' . ($c['acceptedDirect'] + $c['acceptedFlush']));
    $html .= row('Submits', 'total=' . $c['submits'] . ' core=' . $c['coreSubmits'] . ' throttled=' . $c['coreThrottled'] . ' stale=' . valueOr($c, 'stale', 0));
    $html .= row('Flush', 'submits=' . $c['flushSubmits'] . ' accepted=' . $c['flushAccepted'] . ' highHash=' . $c['flushHighHash']);
    $html .= row('Queue', 'added=' . $c['queueAdded'] . ' stalePurged=' . $c['queueStalePurged'] . ' cleared=' . $c['queueCleared']);
    $html .= row('Connections', 'active=' . count($state['activeConnections']) . ' connects=' . $c['connects'] . ' disconnects=' . $c['disconnects'] . ' noSubmitReconnects=' . $c['noSubmitReconnects']);
    $html .= row('Last summary', 'MH/s=' . valueOr($last, 'intervalNominalMHs', '-') . ' lastSubmitAge=' . valueOr($last, 'lastSubmitAge', '-') . ' maxGap=' . valueOr($last, 'intervalMaxSubmitGap', '-'));
    $html .= row('Time since last invalid request', lastInvalidRequestAge($logsDir));
    $html .= '</table>';
    return $html;
}

function renderCurrentBlock($state) {
    $b = $state['currentBlock'];
    $age = '-';
    if (!empty($b['createdAt'])) {
        $age = formatSeconds(time() - (int)$b['createdAt']);
    }

    $html = '<h2>Current block / round</h2>';
    $html .= '<table class="kv">';
    $html .= row('Height', valueOr($b, 'height', '-'));
    $html .= row('Job', valueOr($b, 'job', '-'));
    $html .= row('Age', $age);
    $html .= row('Difficulty', valueOr($b, 'difficulty', '-'));
    $html .= row('OERU mode', valueOr($b, 'mode', '-') . ' parentOeruHeight=' . valueOr($b, 'parentOeruHeight', '-'));
    $html .= row('Round submits', 'total=' . valueOr($b, 'submits', 0) . ' directCore=' . valueOr($b, 'directCore', 0) . ' throttled=' . valueOr($b, 'throttled', 0) . ' stale=' . valueOr($b, 'stale', 0));
    $html .= row('Throttle queue', valueOr($b, 'queueSize', 0));
    $html .= row('Flush status', valueOr($b, 'flushStatus', '-'));
    $html .= row('Round flush', 'submits=' . valueOr($b, 'flushSubmits', 0) . ' accepted=' . valueOr($b, 'flushAccepted', 0));
    $html .= row('Last flush', valueOr($b, 'lastFlush', '-'));
    $html .= '</table>';
    return $html;
}


function monitorWorkerProfilesDir($state, $root) {
    $base = valueOr(valueOr($state, 'config', []), 'workerProfilesDir', '');
    if ($base === '') {
        $base = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'workers';
    }
    return rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . monitorProfileCoinKey($state);
}

function monitorProfileCoinKey($state) {
    $coin = valueOr(valueOr($state, 'config', []), 'coin', 'default');
    $coin = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$coin));
    return $coin !== '' ? $coin : 'default';
}

function monitorSafeWorkerKey($key) {
    $key = strtolower(trim((string)$key));
    return preg_match('/^[a-f0-9]{16,64}$/', $key) ? $key : '';
}

function monitorWorkerSeenCandidate($w) {
    $candidates = [];
    foreach (['firstSeenAt', 'lastSeenAt', 'lastSubmitAt', 'authorizedAt'] as $key) {
        if (!empty($w[$key]) && is_numeric($w[$key]) && (int)$w[$key] > 0) {
            $candidates[] = (int)$w[$key];
        }
    }
    if (empty($candidates)) {
        return time();
    }
    return min($candidates);
}


function ensureInteractInbox($monitorDir) {
    $dir = rtrim($monitorDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'interact-inbox';
    if (!is_dir($dir)) {
        @mkdir($dir, 01733, true);
    }
    if (is_dir($dir)) {
        @chmod($dir, 01733);
    }
    return is_dir($dir);
}

function ensureInteractBin($monitorDir) {
    $dir = rtrim($monitorDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'interact-bin';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (is_dir($dir)) {
        @chmod($dir, 0700);
    }
    return is_dir($dir) ? $dir : null;
}

function archiveInteractClaim($path, $status) {
    $inboxDir = dirname($path);
    $monitorDir = dirname($inboxDir);
    $binDir = ensureInteractBin($monitorDir);
    if ($binDir === null) {
        return;
    }

    $raw = @file_get_contents($path);
    $claim = ($raw !== false) ? json_decode($raw, true) : null;
    if (!is_array($claim)) {
        $claim = ['rawBase64' => $raw !== false ? base64_encode($raw) : ''];
    }
    $record = [
        'processedAt' => time(),
        'status' => $status,
        'sourceFile' => basename($path),
        'claim' => $claim,
    ];
    $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }
    $target = $binDir . DIRECTORY_SEPARATOR . basename($path, '.json') . '.' . $status . '.json';
    @file_put_contents($target, $json . "\n", LOCK_EX);
    @chmod($target, 0600);

    $line = date('Y-m-d H:i:s') . ' status=' . $status . ' file=' . basename($path);
    if (isset($claim['action'])) {
        $line .= ' action=' . $claim['action'];
    }
    if (isset($claim['worker'])) {
        $line .= ' worker=' . $claim['worker'];
    }
    @file_put_contents($binDir . DIRECTORY_SEPARATOR . 'proceedings.log', $line . "\n", FILE_APPEND | LOCK_EX);
    @chmod($binDir . DIRECTORY_SEPARATOR . 'proceedings.log', 0600);
}

function processInteractInbox(&$state, $root, $monitorDir) {
    $dir = rtrim($monitorDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'interact-inbox';
    ensureInteractInbox($monitorDir);
    if (!is_dir($dir)) {
        return false;
    }
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.json');
    if (!is_array($files) || empty($files)) {
        return false;
    }

    $changed = false;
    sort($files);
    foreach ($files as $path) {
        $ok = processInteractClaimFile($state, $root, $path);
        archiveInteractClaim($path, $ok ? 'published' : 'rejected');
        if ($ok) {
            $changed = true;
        }
        @unlink($path);
    }
    return $changed;
}

function processInteractClaimFile(&$state, $root, $path) {
    $raw = @file_get_contents($path);
    $claim = ($raw !== false) ? json_decode($raw, true) : null;
    if (!is_array($claim)) {
        return false;
    }

    $coin = monitorProfileCoinKey($state);
    if ((string)valueOr($claim, 'coin', '') !== $coin) {
        return false;
    }

    $worker = trim((string)valueOr($claim, 'worker', ''));
    $workerKey = monitorSafeWorkerKey(valueOr($claim, 'workerKey', ''));
    $action = trim((string)valueOr($claim, 'action', ''));
    $valueBase64 = (string)valueOr($claim, 'valueBase64', '');
    $signMessage = strtolower(trim((string)valueOr($claim, 'signMessage', '')));
    $signature = trim((string)valueOr($claim, 'signature', ''));

    if ($worker === '' || $workerKey === '' || ($action !== 'worker-name' && $action !== 'message-to-the-world')) {
        return false;
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $signMessage) || $signature === '') {
        return false;
    }

    $value = base64_decode($valueBase64, true);
    if ($value === false) {
        return false;
    }
    $value = monitorNormalizeClaimText($value);
    if ($action === 'worker-name') {
        if (!preg_match('/^[A-Za-z0-9 _-]{1,20}$/', $value)) {
            return false;
        }
    } else {
        if ($value === '' || !monitorValidUtf8($value) || monitorUtf8Length($value) > 5000) {
            return false;
        }
    }

    $canonical = monitorCanonicalClaimText($coin, $worker, $action, $value);
    $hash = hash('sha256', $canonical);
    if (!hash_equals($hash, $signMessage)) {
        return false;
    }

    $profileInfo = monitorLoadProfileByWorker($state, $root, $worker);
    if ($profileInfo === null || $profileInfo['key'] !== $workerKey) {
        return false;
    }

    $rpc = monitorDaemonRpc($state, 'verifymessage', [$worker, $signature, $hash]);
    if (empty($rpc['ok']) || empty($rpc['result'])) {
        return false;
    }

    $profile = $profileInfo['data'];
    $now = time();
    if (empty($profile['firstSeenAt'])) {
        $profile['firstSeenAt'] = !empty($profile['lastSeenAt']) ? (int)$profile['lastSeenAt'] : $now;
    }
    $profile['claimUpdatedAt'] = $now;

    if ($action === 'worker-name') {
        $profile['workerName'] = $value;
        if (!monitorWriteProfile($profileInfo['path'], $profile)) {
            return false;
        }
        addMonitorEvent($state, 'interact', 'worker-name published worker=' . $worker . ' name=' . $value);
        return true;
    }

    $messagePath = dirname($profileInfo['path']) . DIRECTORY_SEPARATOR . $profileInfo['key'] . '.txt';
    if (!monitorWriteTextFile($messagePath, $value)) {
        return false;
    }
    if (!monitorWriteProfile($profileInfo['path'], $profile)) {
        return false;
    }
    addMonitorEvent($state, 'interact', 'message-to-the-world published worker=' . $worker);
    return true;
}

function monitorNormalizeClaimText($value) {
    $value = (string)$value;
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    return trim($value);
}

function monitorCanonicalClaimText($coin, $worker, $action, $value) {
    return "CC-MINE miner claim\n" .
        "coin=" . $coin . "\n" .
        "worker=" . $worker . "\n" .
        "action=" . $action . "\n" .
        "value=" . monitorNormalizeClaimText($value);
}

function monitorValidUtf8($value) {
    if (function_exists('mb_check_encoding')) {
        return mb_check_encoding($value, 'UTF-8');
    }
    return preg_match('//u', $value) === 1;
}

function monitorUtf8Length($value) {
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    return strlen($value);
}

function monitorLoadProfileByWorker($state, $root, $worker) {
    $dir = monitorWorkerProfilesDir($state, $root);
    if (!is_dir($dir)) {
        return null;
    }
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.json');
    if (!is_array($files)) {
        return null;
    }
    foreach ($files as $path) {
        $raw = @file_get_contents($path);
        $json = ($raw !== false) ? json_decode($raw, true) : null;
        if (!is_array($json) || empty($json['worker'])) {
            continue;
        }
        if ((string)$json['worker'] === (string)$worker) {
            return ['path' => $path, 'key' => basename($path, '.json'), 'data' => $json];
        }
    }
    return null;
}

function monitorDaemonRpc($state, $method, $params) {
    $config = valueOr($state, 'config', []);
    $daemon = valueOr($config, 'daemon', []);
    if (!is_array($daemon)) {
        return ['ok' => false, 'error' => 'daemon config missing'];
    }
    foreach (['host', 'port', 'user', 'pass'] as $key) {
        if (!isset($daemon[$key]) || $daemon[$key] === '') {
            return ['ok' => false, 'error' => 'daemon config incomplete'];
        }
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'php curl missing'];
    }

    $url = 'http://' . $daemon['host'] . ':' . $daemon['port'];
    $payload = json_encode([
        'jsonrpc' => '1.0',
        'id' => 'cc-mine-monitor-interact',
        'method' => $method,
        'params' => $params,
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    curl_setopt($ch, CURLOPT_USERPWD, $daemon['user'] . ':' . $daemon['pass']);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ['ok' => false, 'error' => $error];
    }
    curl_close($ch);

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'invalid_json_response'];
    }
    if (!empty($decoded['error'])) {
        return ['ok' => false, 'error' => 'rpc_error'];
    }
    return ['ok' => true, 'result' => array_key_exists('result', $decoded) ? $decoded['result'] : null];
}

function monitorWriteTextFile($path, $text) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $text . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function refreshWorkerProfileExtras(&$state, $root) {
    if (empty($state['workers']) || !is_array($state['workers'])) {
        return;
    }

    $dir = monitorWorkerProfilesDir($state, $root);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $profilesByWorker = [];
    if (is_dir($dir)) {
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json');
        if (is_array($files)) {
            foreach ($files as $path) {
                $raw = @file_get_contents($path);
                $json = ($raw !== false) ? json_decode($raw, true) : null;
                if (!is_array($json) || empty($json['worker'])) {
                    continue;
                }
                $key = basename($path, '.json');
                $profilesByWorker[(string)$json['worker']] = ['path' => $path, 'key' => $key, 'data' => $json];
            }
        }
    }

    foreach ($state['workers'] as $worker => &$w) {
        if (empty($w['firstSeenAt'])) {
            $w['firstSeenAt'] = monitorWorkerSeenCandidate($w);
        }

        if (isset($profilesByWorker[$worker])) {
            $profileInfo = $profilesByWorker[$worker];
            $profile = $profileInfo['data'];
            $path = $profileInfo['path'];
            $w['workerKey'] = $profileInfo['key'];

            $changed = false;
            if (empty($profile['firstSeenAt'])) {
                $profile['firstSeenAt'] = (int)$w['firstSeenAt'];
                $changed = true;
            }
            if (!empty($profile['firstSeenAt'])) {
                $w['firstSeenAt'] = (int)$profile['firstSeenAt'];
            }
            if (!empty($profile['workerName']) && is_string($profile['workerName'])) {
                $w['workerName'] = $profile['workerName'];
            }
            if ($changed) {
                monitorWriteProfile($path, $profile);
            }
            $messagePath = dirname($path) . DIRECTORY_SEPARATOR . $profileInfo['key'] . '.txt';
            if (is_file($messagePath) && is_readable($messagePath)) {
                $message = @file_get_contents($messagePath);
                if ($message !== false) {
                    $message = trim($message);
                    if ($message !== '') {
                        $w['message'] = $message;
                        $w['messageTitle'] = utf8Snippet($message, 30);
                    }
                }
            }
            continue;
        }

        $key = isset($w['workerKey']) ? monitorSafeWorkerKey($w['workerKey']) : '';
        if ($key !== '' && is_dir($dir)) {
            $path = $dir . DIRECTORY_SEPARATOR . $key . '.json';
            $profile = [
                'version' => 1,
                'coin' => monitorProfileCoinKey($state),
                'worker' => $worker,
                'workerKey' => $key,
                'keyType' => strlen($key) === 40 ? 'hash160' : 'hash',
                'updatedAt' => 0,
                'lastSeenAt' => !empty($w['lastSeenAt']) ? (int)$w['lastSeenAt'] : 0,
                'firstSeenAt' => !empty($w['firstSeenAt']) ? (int)$w['firstSeenAt'] : monitorWorkerSeenCandidate($w),
            ];
            monitorWriteProfile($path, $profile);
        }
    }
    unset($w);
}

function monitorWriteProfile($path, $profile) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $json = json_encode($profile, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function utf8Snippet($text, $length) {
    $text = trim((string)$text);
    $length = max(1, (int)$length);
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $length, 'UTF-8');
    }
    return strlen($text) > $length ? substr($text, 0, $length) : $text;
}

function renderWorkers($state) {
    global $options;

    $workers = array_values($state['workers']);
    $day = valueOr($state, 'day', date('Y-m-d'));
    $workers = array_values(array_filter($workers, function($w) use ($day) {
        return workerWasSeenToday($w, $day);
    }));
    usort($workers, 'sortWorkersByRecent');
    $workers = array_slice($workers, 0, $options['workerRows']);

    $html = '<h2>Workers & achievements</h2>';
    $html .= '<table><thead><tr>';
    foreach (['worker','status','last seen','diff','submits=','direct+','throttled+','stale','flushed','blocks found','last'] as $head) {
        $html .= '<th>' . h($head) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($workers as $w) {
        $lastSeenAt = !empty($w['lastSubmitAt']) ? (int)$w['lastSubmitAt'] : (!empty($w['lastSeenAt']) ? (int)$w['lastSeenAt'] : 0);
        $age = $lastSeenAt > 0 ? formatSeconds(time() - $lastSeenAt) : '-';
        if (!empty($w['lastSubmitAt']) && (time() - (int)$w['lastSubmitAt']) < 300) {
            $status = 'active';
        } elseif (!empty($w['lastSeenAt']) && (time() - (int)$w['lastSeenAt']) < 600) {
            $status = 'connected';
        } else {
            $status = valueOr($w, 'status', 'seen');
        }
        $firstSeenAt = !empty($w['firstSeenAt']) ? (int)$w['firstSeenAt'] : 0;
        $workerAddress = valueOr($w, 'id', '-');
        $workerDisplay = valueOr($w, 'workerName', '');
        if ($workerDisplay === '') {
            $workerDisplay = shortWorkerId($workerAddress);
        }
        $message = valueOr($w, 'message', '');
        $workerKey = monitorSafeWorkerKey(valueOr($w, 'workerKey', ''));
        $messageKey = $workerKey;
        $title = $message !== '' ? utf8Snippet($message, 30) : $workerAddress;
        if ($message === '' && $firstSeenAt > 0) {
            $title .= ' firstSeen=' . date('Y-m-d H:i:s', $firstSeenAt);
        }
        $rowClass = $message !== '' ? ' class="worker-with-message"' : '';
        $cellAttrs = ' title="' . h($title) . '" data-worker-address="' . h($workerAddress) . '"';
        if ($workerKey !== '') {
            $cellAttrs .= ' data-worker-key="' . h($workerKey) . '"';
        }
        if ($message !== '' && $messageKey !== '') {
            $cellAttrs .= ' class="worker-message-cell" data-worker-message-key="' . h($messageKey) . '"';
        }
        $html .= '<tr' . $rowClass . '>';
        $html .= '<td' . $cellAttrs . '>' . h($workerDisplay) . '</td>';
        $html .= '<td>' . h($status) . '</td>';
        $html .= '<td>' . h($age) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'diff', '-')) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'submits', '0')) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'direct', valueOr($w, 'core', '0'))) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'throttled', '0')) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'stale', '0')) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'flushed', '0')) . '</td>';
        $blocksFound = (int)valueOr($w, 'directAchievements', 0) + (int)valueOr($w, 'flushAchievements', 0);
        $html .= '<td>' . h((string)$blocksFound) . '</td>';
        $html .= '<td>' . h(valueOr($w, 'lastClassification', '-')) . '</td>';
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function sortWorkersByRecent($a, $b) {
    $at = max(
        isset($a['lastSubmitAt']) ? (int)$a['lastSubmitAt'] : 0,
        isset($a['lastSeenAt']) ? (int)$a['lastSeenAt'] : 0,
        isset($a['authorizedAt']) ? (int)$a['authorizedAt'] : 0
    );
    $bt = max(
        isset($b['lastSubmitAt']) ? (int)$b['lastSubmitAt'] : 0,
        isset($b['lastSeenAt']) ? (int)$b['lastSeenAt'] : 0,
        isset($b['authorizedAt']) ? (int)$b['authorizedAt'] : 0
    );
    if ($at == $bt) {
        return 0;
    }
    return $at > $bt ? -1 : 1;
}

function renderExplorer($state) {
    $html = '<h2>Compact explorer</h2>';
    $html .= '<table><thead><tr><th>Block Height</th><th>Age</th><th>Difficulty</th><th>Extracted By</th></tr></thead><tbody>';
    foreach ($state['explorer'] as $row) {
        $age = !empty($row['timeUnix']) ? formatSeconds(time() - (int)$row['timeUnix']) : '-';
        $by = valueOr($row, 'extractedBy', '-');
        $html .= '<tr>';
        $html .= '<td>' . h(valueOr($row, 'height', '-')) . '</td>';
        $html .= '<td>' . h($age) . '</td>';
        $html .= '<td>' . h(valueOr($row, 'difficulty', '-')) . '</td>';
        $html .= '<td>' . h($by) . '</td>';
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function renderSummaryTable($state) {
    $html = '<h2>5-minute summaries <span class="muted">reset at midnight</span></h2>';
    $html .= '<table><thead><tr>';
    foreach (['time','height','mode','elapsed','MH/s','submits','direct','throttled','stale','accCD','coreCD','accepted','flushBlocks','queue','maxGap','lastAge'] as $head) {
        $html .= '<th>' . h($head) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach (array_reverse($state['summaryRows']) as $r) {
        $html .= '<tr>';
        foreach (['time','height','mode','elapsed','mhs','submits','core','throttled','stale','acceptedCooldown','coreCooldown','accepted','flushAccepted','queue','maxGap','lastSubmitAge'] as $key) {
            if ($key === 'time') {
                $html .= '<td>' . localTimeCell(valueOr($r, 'timeUnix', 0), valueOr($r, 'time', '-')) . '</td>';
            } else {
                $html .= '<td>' . h(valueOr($r, $key, '-')) . '</td>';
            }
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function renderLiveEvents($state) {
    $html = '<h2>Live events</h2>';
    $html .= '<table><thead><tr><th>time</th><th>type</th><th>event</th></tr></thead><tbody>';
    foreach ($state['events'] as $event) {
        $html .= '<tr><td>' . localTimeCell(valueOr($event, 'timeUnix', 0), valueOr($event, 'time', '-')) . '</td><td>' . h($event['type']) . '</td><td>' . h($event['message']) . '</td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function row($k, $v) {
    return '<tr><th>' . h($k) . '</th><td>' . h($v) . '</td></tr>';
}

function formatSeconds($seconds) {
    $seconds = max(0, (int)$seconds);
    $h = floor($seconds / 3600);
    $m = floor(($seconds % 3600) / 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%dh %02dm %02ds', $h, $m, $s);
    }
    if ($m > 0) {
        return sprintf('%dm %02ds', $m, $s);
    }
    return $s . 's';
}

function shortWorkerId($id) {
    $id = (string)$id;
    if ($id === '-' || $id === '') {
        return '-';
    }
    if (strlen($id) <= 10) {
        return $id;
    }
    return substr($id, 0, 7) . '...';
}

function healthText($lastSubmitAge) {
    if (!is_numeric($lastSubmitAge)) {
        return ['label' => 'WARMING UP', 'class' => 'warn'];
    }
    $age = (int)$lastSubmitAge;
    if ($age < 120) {
        return ['label' => 'MINER LIVE', 'class' => 'ok'];
    }
    if ($age < 300) {
        return ['label' => 'SUBMIT GAP WATCH', 'class' => 'warn'];
    }
    if ($age < 600) {
        return ['label' => 'NO RECENT SUBMITS', 'class' => 'warn'];
    }
    return ['label' => 'MINER SILENT', 'class' => 'bad'];
}
