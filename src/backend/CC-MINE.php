<?php
/* [CC-Stratum-3-260]
CommunityCoins CC-MINE PHP server - jobmap fixes and client input hardening
Base: - Derived from CC-Stratum-3-259
Changes:
- [CC-Stratum-3-260] Integrates client input hardening from the independent 3-257 security build (derived from 3-256).
- Preserves the original 3-257 jobmap lifetime fix and all subsequent 3-259 changes.
- Retains bounded requests, centralized validation, per-request exception containment, password redaction and dedicated security logging.
Full changelog moved to CC-MINE-HISTORY.md.
*/
define('CC_STRATUM_VERSION', 'CC-Stratum-3-260');
define('CC_STRATUM_VERSION_SUMMARY', 'Preserves 3-259 jobmap fixes and integrates client input hardening from the independent 3-257 security build.');

$config = [
    // Required / identity defaults. conf.php normally supplies real coin/RPC/reward values.
    'meta' => ['coin' => '', 'name' => '', 'symbol' => ''],
    'coin' => [
        'algo' => 'scrypt', 'submitBlockRpc' => 'submitblock',
        'coinbaseTag' => 'https://communitycoins.org/CC-MINE|',
        'extranoncePlaceholderBytes' => 8,
        'poolRewardAddress' => '', 'rewardScriptPubKey' => '',
        'addressVersions' => ['p2pkh' => [], 'p2sh' => []],
        'targetBlockSeconds' => 120,
        'oeruShield' => ['privateKey' => '', 'address' => '', 'certifyAtParentOeruHeight' => 5],
    ],
    'daemon' => ['host' => '127.0.0.1', 'port' => 12345, 'user' => 'rpcuser', 'pass' => 'rpcpass'],
    'coins' => [],

    // Normal operation defaults.
    'listenHost' => '0.0.0.0', 'listenPort' => 3333, 'closeAfter' => 7200,
    'templateCheckEvery' => 15, 'extranonce2Size' => 4,
    'periodicNotify' => ['enabled' => true, 'seconds' => 30, 'cleanJobs' => false],
    'poolTarget' => null,
    'poolTargetAuto' => ['networkFraction' => 0.10, 'minDifficulty' => 0.0001, 'maxDifficulty' => null],
    'coreSubmitThrottle' => ['enabled' => true, 'minSecondsBetweenCoreSubmits' => 10, 'acceptedBlockCooldownSeconds' => null],
    'throttleFlush' => ['enabled' => true, 'flushSpeed' => 1, 'maxQueue' => 500, 'afterSeconds' => null],
    'workerProfiles' => [
        'enabled' => true, 'dir' => __DIR__ . '/workers', 'ttlSeconds' => 2592000,
        'minConfidence' => 2, 'writeMinSeconds' => 30, 'targetSubmitSeconds' => 60,
        'minDifficulty' => 0.0001, 'maxDifficulty' => 1000000, 'maxCalibrationFactor' => 16,
    ],

    // Optional / diagnostic layers. Keep disabled or narrow unless deliberately testing.
    'vardiff' => [
        'enabled' => false, 'testModeAcceptAllSubmits' => false,
        'honorSuggestDifficulty' => true, 'maxInitialNetworkDifficultyFraction' => 0.10,
        'targetSeconds' => 60, 'minDifficulty' => 0.0001, 'maxDifficulty' => 1000000, 'factor' => 1.5,
    ],
    'sharePacing' => [
        'enabled' => false, 'targetSeconds' => 60, 'startupObserveSeconds' => 180,
        'burstSubmitCount' => 6, 'factor' => 2.0, 'minDifficulty' => 0.0001, 'maxDifficulty' => 1000000,
    ],
    'shareDiffMultiplier' => [
        'enabled' => true, 'algo' => 'scrypt', 'factor' => 65536,
        'autoOnBurst' => true, 'burstWindowSeconds' => 30, 'burstSubmitCount' => 6,
        'autoAgentPattern' => '/(cgminer|antminer|bitmain|miningrigrentals|mrr)/i',
    ],
    'noSubmitReconnect' => ['enabled' => false, 'seconds' => 300, 'minSamples' => 3, 'maxExpectedSubmitSeconds' => 180, 'thresholdMultiplier' => 4],
    'connectionPenalty' => ['threshold' => 25, 'decaySeconds' => 3600, 'kickSeconds' => 3600],
    'stratumWireLog' => ['enabled' => false],
    'debugSettings' => [
        'DEBUG_HEADER' => true, 'DEBUG_HEADER_EQUIVALENCE' => false,
        'DEBUG_2' => true, 'DEBUG_2_SUMMARY_SECONDS' => 300,
        'DEBUG_STRATUM_DEBUG' => true,
    ],
];

$localConfigFile = __DIR__ . '/conf.php';
if (is_readable($localConfigFile)) {
    require $localConfigFile;
}

$oeruShieldConfigured = false;
$oeruShieldConfig = [];

applyCoinConfigFromMeta();

function normalizeDebugConfigValue($value, $default) {
    if (is_bool($default)) {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return ((int)$value) !== 0;
        }
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if (in_array($v, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }
        return (bool)$value;
    }

    if (is_int($default)) {
        return (int)$value;
    }

    if (is_float($default)) {
        return (float)$value;
    }

    return $value;
}

function defineDebugConfigConstant($name, $default) {
    global $config;

    $value = $default;
    if (isset($config['debugSettings']) && is_array($config['debugSettings']) && array_key_exists($name, $config['debugSettings'])) {
        $value = normalizeDebugConfigValue($config['debugSettings'][$name], $default);
    }

    if (!defined($name)) {
        define($name, $value);
    }
}

defineDebugConfigConstant('DEBUG_HEADER', true);

defineDebugConfigConstant('DEBUG_HEADER_EQUIVALENCE', false);

defineDebugConfigConstant('DEBUG_2', true);
defineDebugConfigConstant('DEBUG_2_SUMMARY_SECONDS', 300);

defineDebugConfigConstant('DEBUG_STRATUM_DEBUG', true);

$stratum = [
    'nextClientId' => 1,
    'nextJobId' => 1,
    'nextExtranonce1' => 1,
];

$sessions = [];
$workers = [];
$jobs = [];
$deferredCoreCandidates = [];
$deferredCoreQueueState = ['nextFlushTime' => 0];
$acceptedPrevhashes = [];
$templateRefreshRequest = ['pending' => false, 'reason' => '', 'requestedAt' => 0, 'context' => []];

$miningStats = [
    'startTime' => 0,
    'lastSummaryTime' => 0,
    'total' => 0,
    'highHash' => 0,
    'accepted' => 0,
    'stale' => 0,
    'duplicate' => 0,
    'other' => 0,
    'coreThrottled' => 0,
    'workDiffSum' => 0.0,
    'expectedBlocks' => 0.0,

    'coreThrottledAcceptedBlockCooldown' => 0,
    'coreThrottledCoreSubmitCooldown' => 0,
    'coreThrottledOther' => 0,
    'staleAfterAcceptedBlock' => 0,
    'throttleQueueAdded' => 0,
    'throttleQueueTrimDropped' => 0,
    'throttleQueueStalePurged' => 0,
    'throttleQueueCleared' => 0,
    'throttleFlushSubmits' => 0,
    'throttleFlushAccepted' => 0,
    'throttleFlushHighHash' => 0,
    'throttleFlushStale' => 0,
    'throttleFlushDuplicate' => 0,
    'throttleFlushOther' => 0,
    'lastSubmitAt' => 0,
    'intervalMaxSubmitGap' => 0,

    'lastSummaryTotal' => 0,
    'lastSummaryHighHash' => 0,
    'lastSummaryStale' => 0,
    'lastSummaryAccepted' => 0,
    'lastSummaryCoreThrottled' => 0,
    'lastSummaryWorkDiffSum' => 0.0,
];

$template = [
    'jobId' => null,
    'prevhash' => null,
    'coinb1' => null,
    'coinb2' => null,
    'merkleBranch' => [],
    'version' => null,
    'nbits' => null,
    'ntime' => null,
    'target' => null,
    'height' => null,
    'coinbaseValue' => 0,
    'parentOeruHeight' => null,
    'oeruRequired' => false,
    'oeruMode' => 'worker-direct',
    'oeruOpReturnScript' => '',
    'oeruCertifiedAddress' => '',
    'transactions' => [],
    'raw' => null,
    'createdAt' => 0,
];

function configBoolText($value) {
    return !empty($value) ? 'true' : 'false';
}

function configScalarText($value) {
    if ($value === null) {
        return 'null';
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if (is_array($value)) {
        return json_encode($value);
    }
    return (string)$value;
}

function isManualPoolTarget() {
    global $config;
    return array_key_exists('poolTarget', $config) && is_numeric($config['poolTarget']) && (float)$config['poolTarget'] > 0;
}

function getPoolTargetAutoFraction() {
    global $config;
    if (isset($config['poolTargetAuto']) && is_array($config['poolTargetAuto']) && isset($config['poolTargetAuto']['networkFraction']) && is_numeric($config['poolTargetAuto']['networkFraction'])) {
        return max(0.000001, (float)$config['poolTargetAuto']['networkFraction']);
    }
    return 0.10;
}

function getConfiguredPoolTarget() {
    global $config;

    if (isManualPoolTarget()) {
        return (float)$config['poolTarget'];
    }
    if (isset($config['poolTargetEffective']) && is_numeric($config['poolTargetEffective']) && (float)$config['poolTargetEffective'] > 0) {
        return (float)$config['poolTargetEffective'];
    }
    return 0.5;
}

function updateEffectivePoolTarget($networkDifficulty, $context = 'template') {
    global $config;

    if (isManualPoolTarget()) {
        $effective = getConfiguredPoolTarget();
        $mode = 'manual';
        $fraction = getPoolTargetAutoFraction();
    } else {
        $fraction = getPoolTargetAutoFraction();
        $effective = ((float)$networkDifficulty > 0) ? ((float)$networkDifficulty * $fraction) : 0.5;
        $min = 0.0001;
        $max = null;
        if (isset($config['poolTargetAuto']) && is_array($config['poolTargetAuto'])) {
            if (isset($config['poolTargetAuto']['minDifficulty']) && is_numeric($config['poolTargetAuto']['minDifficulty'])) {
                $min = max(0.00000001, (float)$config['poolTargetAuto']['minDifficulty']);
            }
            if (array_key_exists('maxDifficulty', $config['poolTargetAuto']) && $config['poolTargetAuto']['maxDifficulty'] !== null && is_numeric($config['poolTargetAuto']['maxDifficulty'])) {
                $max = max($min, (float)$config['poolTargetAuto']['maxDifficulty']);
            }
        }
        if ($effective < $min) {
            $effective = $min;
        }
        if ($max !== null && $effective > $max) {
            $effective = $max;
        }
        $mode = 'auto';
    }

    $old = isset($config['poolTargetEffective']) && is_numeric($config['poolTargetEffective']) ? (float)$config['poolTargetEffective'] : 0.0;
    $config['poolTargetEffective'] = $effective;
    $config['poolTargetMode'] = $mode;

    if (abs($old - $effective) > 0.00000001 || empty($config['lastPoolTargetLog'])) {
        $config['lastPoolTargetLog'] = time();
        logRuntime('POOL_TARGET_EFFECTIVE context=' . $context .
            ' mode=' . $mode .
            ' networkDifficulty=' . sprintf('%.8f', (float)$networkDifficulty) .
            ' fraction=' . sprintf('%.8f', (float)$fraction) .
            ' poolTarget=' . sprintf('%.8f', (float)$effective));
    }

    return $effective;
}

function logEffectiveRuntimeConfig($context) {
    global $config, $oeruShieldConfigured;

    $metaCoin = isset($config['meta']['coin']) ? $config['meta']['coin'] : '';
    $periodic = (isset($config['periodicNotify']) && is_array($config['periodicNotify'])) ? $config['periodicNotify'] : [];
    $vardiff = (isset($config['vardiff']) && is_array($config['vardiff'])) ? $config['vardiff'] : [];
    $throttle = (isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])) ? $config['coreSubmitThrottle'] : [];
    $wire = (isset($config['stratumWireLog']) && is_array($config['stratumWireLog'])) ? $config['stratumWireLog'] : [];
    $noSubmitReconnect = (isset($config['noSubmitReconnect']) && is_array($config['noSubmitReconnect'])) ? $config['noSubmitReconnect'] : [];
    $shareDiffMultiplier = (isset($config['shareDiffMultiplier']) && is_array($config['shareDiffMultiplier'])) ? $config['shareDiffMultiplier'] : [];
    $throttleFlush = (isset($config['throttleFlush']) && is_array($config['throttleFlush'])) ? $config['throttleFlush'] : [];
    $workerProfiles = (isset($config['workerProfiles']) && is_array($config['workerProfiles'])) ? $config['workerProfiles'] : [];
    $sharePacing = (isset($config['sharePacing']) && is_array($config['sharePacing'])) ? $config['sharePacing'] : [];

    logRuntime('CONFIG_EFFECTIVE context=' . $context .
        ' coin=' . ($metaCoin !== '' ? $metaCoin : '-') .
        ' listenPort=' . (isset($config['listenPort']) ? $config['listenPort'] : '?') .
        ' targetBlockSeconds=' . (isset($config['coin']['targetBlockSeconds']) ? $config['coin']['targetBlockSeconds'] : '?') .
        ' poolTarget=' . sprintf('%.8f', getConfiguredPoolTarget()) .
        ' poolTargetMode=' . (isset($config['poolTargetMode']) ? $config['poolTargetMode'] : (isManualPoolTarget() ? 'manual' : 'auto')) .
        ' poolTargetAutoFraction=' . sprintf('%.8f', getPoolTargetAutoFraction()));

    logRuntime('CONFIG_PERIODIC_NOTIFY context=' . $context .
        ' enabled=' . configBoolText(isset($periodic['enabled']) ? $periodic['enabled'] : false) .
        ' seconds=' . (isset($periodic['seconds']) ? (int)$periodic['seconds'] : 30) .
        ' cleanJobs=' . configBoolText(isset($periodic['cleanJobs']) ? $periodic['cleanJobs'] : false) .
        ' mode=fresh_job_from_cached_template');

    logRuntime('CONFIG_VARDIFF context=' . $context .
        ' enabled=' . configBoolText(isset($vardiff['enabled']) ? $vardiff['enabled'] : false) .
        ' targetSeconds=' . (isset($vardiff['targetSeconds']) ? (int)$vardiff['targetSeconds'] : '?') .
        ' minDifficulty=' . (isset($vardiff['minDifficulty']) ? sprintf('%.8f', (float)$vardiff['minDifficulty']) : '?') .
        ' maxDifficulty=' . (isset($vardiff['maxDifficulty']) ? sprintf('%.8f', (float)$vardiff['maxDifficulty']) : '?') .
        ' factor=' . (isset($vardiff['factor']) ? sprintf('%.8f', (float)$vardiff['factor']) : '?') .
        ' maxInitialNetworkDifficultyFraction=' . (isset($vardiff['maxInitialNetworkDifficultyFraction']) ? sprintf('%.8f', (float)$vardiff['maxInitialNetworkDifficultyFraction']) : '0.00000000') .
        ' rule=interval_vs_targetSeconds');

    logRuntime('CONFIG_SHARE_PACING context=' . $context .
        ' enabled=' . configBoolText(isset($sharePacing['enabled']) ? $sharePacing['enabled'] : false) .
        ' targetSeconds=' . (isset($sharePacing['targetSeconds']) ? (int)$sharePacing['targetSeconds'] : 60) .
        ' startupObserveSeconds=' . (isset($sharePacing['startupObserveSeconds']) ? (int)$sharePacing['startupObserveSeconds'] : 180) .
        ' burstSubmitCount=' . (isset($sharePacing['burstSubmitCount']) ? (int)$sharePacing['burstSubmitCount'] : 6) .
        ' factor=' . (isset($sharePacing['factor']) ? sprintf('%.8f', (float)$sharePacing['factor']) : '2.00000000'));

    logRuntime('CONFIG_WORKER_PROFILES context=' . $context .
        ' enabled=' . configBoolText(isset($workerProfiles['enabled']) ? $workerProfiles['enabled'] : false) .
        ' dir=' . (isset($workerProfiles['dir']) ? (string)$workerProfiles['dir'] : (__DIR__ . '/workers')) .
        ' ttlSeconds=' . (isset($workerProfiles['ttlSeconds']) ? (int)$workerProfiles['ttlSeconds'] : 2592000) .
        ' minConfidence=' . (isset($workerProfiles['minConfidence']) ? (int)$workerProfiles['minConfidence'] : 2) .
        ' targetSubmitSeconds=' . (isset($workerProfiles['targetSubmitSeconds']) ? (int)$workerProfiles['targetSubmitSeconds'] : 60) .
        ' maxCalibrationFactor=' . (isset($workerProfiles['maxCalibrationFactor']) ? sprintf('%.2f', (float)$workerProfiles['maxCalibrationFactor']) : '16.00'));

    logRuntime('CONFIG_CORE_THROTTLE context=' . $context .
        ' enabled=' . configBoolText(isset($throttle['enabled']) ? $throttle['enabled'] : false) .
        ' minSecondsBetweenCoreSubmits=' . (isset($throttle['minSecondsBetweenCoreSubmits']) ? (int)$throttle['minSecondsBetweenCoreSubmits'] : '?') .
        ' acceptedBlockCooldownSeconds=' . (array_key_exists('acceptedBlockCooldownSeconds', $throttle) ? configScalarText($throttle['acceptedBlockCooldownSeconds']) : 'null'));

    logRuntime('CONFIG_STRATUM_WIRE_LOG context=' . $context .
        ' enabled=' . configBoolText(isset($wire['enabled']) ? $wire['enabled'] : false) .
        ' dir=' . (__DIR__ . DIRECTORY_SEPARATOR . 'logs'));

    logRuntime('CONFIG_NO_SUBMIT_RECONNECT context=' . $context .
        ' enabled=' . configBoolText(isset($noSubmitReconnect['enabled']) ? $noSubmitReconnect['enabled'] : false) .
        ' seconds=' . (isset($noSubmitReconnect['seconds']) ? (int)$noSubmitReconnect['seconds'] : 300) .
        ' minSamples=' . (isset($noSubmitReconnect['minSamples']) ? (int)$noSubmitReconnect['minSamples'] : 3) .
        ' maxExpectedSubmitSeconds=' . (isset($noSubmitReconnect['maxExpectedSubmitSeconds']) ? (int)$noSubmitReconnect['maxExpectedSubmitSeconds'] : 180) .
        ' thresholdMultiplier=' . (isset($noSubmitReconnect['thresholdMultiplier']) ? sprintf('%.2f', (float)$noSubmitReconnect['thresholdMultiplier']) : '4.00') .
        ' action=connectionKick');

    logRuntime('CONFIG_SHARE_DIFF_MULTIPLIER context=' . $context .
        ' enabled=' . configBoolText(isset($shareDiffMultiplier['enabled']) ? $shareDiffMultiplier['enabled'] : false) .
        ' algo=' . (isset($shareDiffMultiplier['algo']) ? $shareDiffMultiplier['algo'] : 'scrypt') .
        ' factor=' . (isset($shareDiffMultiplier['factor']) ? sprintf('%.8f', (float)$shareDiffMultiplier['factor']) : '65536.00000000') .
        ' autoOnBurst=' . configBoolText(isset($shareDiffMultiplier['autoOnBurst']) ? $shareDiffMultiplier['autoOnBurst'] : false) .
        ' burstWindowSeconds=' . (isset($shareDiffMultiplier['burstWindowSeconds']) ? (int)$shareDiffMultiplier['burstWindowSeconds'] : 30) .
        ' burstSubmitCount=' . (isset($shareDiffMultiplier['burstSubmitCount']) ? (int)$shareDiffMultiplier['burstSubmitCount'] : 6));

    logRuntime('CONFIG_THROTTLE_FLUSH context=' . $context .
        ' enabled=' . configBoolText(array_key_exists('enabled', $throttleFlush) ? $throttleFlush['enabled'] : true) .
        ' flushSpeed=' . (isset($throttleFlush['flushSpeed']) ? (int)$throttleFlush['flushSpeed'] : 1) .
        ' maxQueue=' . (isset($throttleFlush['maxQueue']) ? (int)$throttleFlush['maxQueue'] : 500) .
        ' afterSeconds=' . (array_key_exists('afterSeconds', $throttleFlush) ? configScalarText($throttleFlush['afterSeconds']) : 'null'));

    logRuntime('CONFIG_OERUSHIELD context=' . $context .
        ' configured=' . configBoolText(!empty($oeruShieldConfigured)) .
        ' address=' . (isset($config['coin']['oeruShield']['address']) && $config['coin']['oeruShield']['address'] !== '' ? 'set' : 'missing') .
        ' privateKey=' . (isset($config['coin']['oeruShield']['privateKey']) && $config['coin']['oeruShield']['privateKey'] !== '' ? 'set' : 'missing'));
}

function getInitialNetworkDifficultyCap(&$networkDifficulty = null, &$fraction = null) {
    global $config, $template;

    $networkDifficulty = isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0.0;
    $fraction = isset($config['vardiff']['maxInitialNetworkDifficultyFraction']) ? (float)$config['vardiff']['maxInitialNetworkDifficultyFraction'] : 0.0;

    if ($networkDifficulty <= 0 || $fraction <= 0) {
        return 0.0;
    }

    $cap = $networkDifficulty * $fraction;
    $min = isset($config['vardiff']['minDifficulty']) ? (float)$config['vardiff']['minDifficulty'] : 0.0001;
    $max = isset($config['vardiff']['maxDifficulty']) ? (float)$config['vardiff']['maxDifficulty'] : 1000000.0;

    if ($cap < $min) {
        $cap = $min;
    }
    if ($cap > $max) {
        $cap = $max;
    }

    return $cap;
}

function applyInitialNetworkDifficultyCap($difficulty, &$capApplied, &$cap, &$networkDifficulty, &$fraction) {
    $difficulty = (float)$difficulty;
    $capApplied = false;
    $cap = getInitialNetworkDifficultyCap($networkDifficulty, $fraction);

    if ($cap > 0 && $difficulty > $cap) {
        $difficulty = $cap;
        $capApplied = true;
    }

    return $difficulty;
}

function applyCoinConfigFromMeta() {
    global $config, $oeruShieldConfigured, $oeruShieldConfig;

    $coin = '';
    if (isset($config['meta']) && is_array($config['meta']) && !empty($config['meta']['coin'])) {
        $coin = strtolower(trim((string)$config['meta']['coin']));
        $config['meta']['coin'] = $coin;
    }

    if ($coin === '') {
        return;
    }

    if (empty($config['coins']) || !is_array($config['coins']) || empty($config['coins'][$coin]) || !is_array($config['coins'][$coin])) {
        logRuntime('CONFIG coin=' . $coin . ' no per-coin config found; using existing coin/daemon/listen settings');
        return;
    }

    $coinConfig = $config['coins'][$coin];

    if (!isset($config['daemon']) || !is_array($config['daemon'])) {
        $config['daemon'] = [];
    }
    if (!isset($config['coin']) || !is_array($config['coin'])) {
        $config['coin'] = [];
    }
    if (!isset($config['meta']) || !is_array($config['meta'])) {
        $config['meta'] = [];
    }

    foreach (['name', 'symbol'] as $key) {
        if (array_key_exists($key, $coinConfig)) {
            $config['meta'][$key] = $coinConfig[$key];
        }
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

    if (array_key_exists('stratumPort', $coinConfig)) {
        $config['listenPort'] = (int)$coinConfig['stratumPort'];
    } elseif (array_key_exists('listenPort', $coinConfig)) {
        $config['listenPort'] = (int)$coinConfig['listenPort'];
    }

    if (array_key_exists('poolTarget', $coinConfig) && is_numeric($coinConfig['poolTarget'])) {
        $config['poolTarget'] = (float)$coinConfig['poolTarget'];
    }

    if (!empty($coinConfig['coin']) && is_array($coinConfig['coin'])) {
        foreach ($coinConfig['coin'] as $key => $value) {
            $config['coin'][$key] = $value;
        }
    }

    $coinKeys = [
        'algo',
        'submitBlockRpc',
        'coinbaseTag',
        'extranoncePlaceholderBytes',
        'poolRewardAddress',
        'rewardScriptPubKey',
        'addressVersions',
        'bech32',
        'targetBlockSeconds',
        'targetBlockTime',
        'oeruShield',
    ];

    foreach ($coinKeys as $key) {
        if (array_key_exists($key, $coinConfig)) {
            $config['coin'][$key] = $coinConfig[$key];
        }
    }

    foreach (['vardiff', 'sharePacing', 'workerProfiles', 'coreSubmitThrottle', 'throttleFlush', 'debugSettings', 'periodicNotify', 'noSubmitReconnect', 'shareDiffMultiplier', 'stratumWireLog'] as $sectionKey) {
        if (array_key_exists($sectionKey, $coinConfig) && is_array($coinConfig[$sectionKey])) {
            if (!isset($config[$sectionKey]) || !is_array($config[$sectionKey])) {
                $config[$sectionKey] = [];
            }
            $config[$sectionKey] = array_replace_recursive($config[$sectionKey], $coinConfig[$sectionKey]);
        }
    }

    if (isset($config['daemon']['port'])) {
        $config['daemon']['port'] = (int)$config['daemon']['port'];
    }
    if (isset($config['coin']['extranoncePlaceholderBytes'])) {
        $config['coin']['extranoncePlaceholderBytes'] = (int)$config['coin']['extranoncePlaceholderBytes'];
    }

    $coinTargetSeconds = 0;
    if (isset($config['coin']['targetBlockSeconds']) && is_numeric($config['coin']['targetBlockSeconds'])) {
        $coinTargetSeconds = (int)$config['coin']['targetBlockSeconds'];
    } elseif (isset($config['coin']['targetBlockTime']) && is_numeric($config['coin']['targetBlockTime'])) {
        $coinTargetSeconds = (int)$config['coin']['targetBlockTime'];
    }
    if ($coinTargetSeconds > 0) {
        $config['coin']['targetBlockSeconds'] = $coinTargetSeconds;
    }

    $oeruShieldConfigured = false;
    $oeruShieldConfig = [];

    if (isset($config['coin']['oeruShield']) && is_array($config['coin']['oeruShield'])) {
        $oeruShieldConfig = $config['coin']['oeruShield'];
    }

    $oeruDisabled = isset($oeruShieldConfig['enabled']) && empty($oeruShieldConfig['enabled']);
    $oeruHasKeys = !$oeruDisabled && !empty($oeruShieldConfig['privateKey']) && !empty($oeruShieldConfig['address']);

    if ($oeruHasKeys) {
        $oeruFile = __DIR__ . '/oerushield.php';

        if (is_readable($oeruFile)) {
            require_once $oeruFile;

            if (function_exists('oeruSetConfig')) {
                oeruSetConfig($oeruShieldConfig);
            }

            if (function_exists('oeruOpReturnScript') && (!function_exists('oeruIsAvailable') || oeruIsAvailable())) {
                $oeruShieldConfigured = true;
            }
        }
    }

    $rewardState = !empty($config['coin']['rewardScriptPubKey']) ? 'script' : (!empty($config['coin']['poolRewardAddress']) ? 'address' : 'missing');
    logRuntime('CONFIG coin=' . $coin .
        ' daemon=' . (isset($config['daemon']['host']) ? $config['daemon']['host'] : '?') .
        ':' . (isset($config['daemon']['port']) ? $config['daemon']['port'] : '?') .
        ' rpcUser=' . (isset($config['daemon']['user']) ? $config['daemon']['user'] : '?') .
        ' stratumPort=' . (isset($config['listenPort']) ? $config['listenPort'] : '?') .
        ' reward=' . $rewardState .
        ' p2pkh=' . (isset($config['coin']['addressVersions']['p2pkh']) ? implode(',', (array)$config['coin']['addressVersions']['p2pkh']) : '?'));
}

function handleSocketRequests($deadline) {
    static $server = null;
    static $clients = [];
    static $buffers = [];

    global $sessions, $config;

    // Incoming line limit (excluding LF, allowing a trailing CR). Do not limit outgoing work.
    $maxRequestBytes = 65536;
    $logInvalid = function($sock, $connectionId, $reason, $bytes, $method = '') {
        $peer = @stream_socket_get_name($sock, true);
        $dir = logDirPath() . 'security';
        if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
        $entry = 'INVALID_REQUEST connection=' . $connectionId .
            ' peer=' . ($peer === false ? '-' : $peer) .
            ' reason=' . $reason . ' bytes=' . $bytes .
            ' method=' . json_encode(substr($method, 0, 128), JSON_INVALID_UTF8_SUBSTITUTE);
        // Never store raw rejected payloads or credentials here.
        if (is_dir($dir) && is_writable($dir)) {
            $ok = @file_put_contents($dir . DIRECTORY_SEPARATOR . 'invalid_requests.log', timestampedLogLine($entry) . "\n", FILE_APPEND | LOCK_EX);
            if ($ok !== false) {return;}
        }
        // Keep evidence visible even when the dedicated log cannot be written.
        error_log(timestampedLogLine($entry . ' securityLogWriteFailed'));
    };

    if ($server === null) {
        $server = stream_socket_server(
            'tcp://' . $config['listenHost'] . ':' . $config['listenPort'],
            $errno,
            $errstr
        );

        if (!$server) {
            die('Socket error: ' . $errstr . ' (' . $errno . ')');
        }

        stream_set_blocking($server, false);
        logRuntime('Stratum server listening on port ' . $config['listenPort'] .
            ' version=' . (defined('CC_STRATUM_VERSION') ? CC_STRATUM_VERSION : 'unknown') .
            ' pid=' . (function_exists('getmypid') ? getmypid() : 'unknown'));
    }

    while (microtime(true) < $deadline) {
        maintainTemplate($clients);
        maintainClients($clients, $buffers);
        flushDeferredCoreCandidatesIfDue();

        $read = $clients;
        $read[] = $server;

        $write = null;
        $except = null;

        $remainingTime = $deadline - microtime(true);
        if ($remainingTime <= 0) {
            break;
        }

        $timeoutSec = (int)$remainingTime;
        $timeoutUsec = (int)(($remainingTime - $timeoutSec) * 1000000);

        $ready = @stream_select($read, $write, $except, $timeoutSec, $timeoutUsec);

        if ($ready === false) {
            $err = error_get_last();
            if (strpos(isset($err['message']) ? $err['message'] : '', 'Interrupted system call') !== false) {continue;}
            logRuntime('stream_select failed: ' . (isset($err['message']) ? $err['message'] : 'unknown'));
            break;
        }

        if ($ready === 0) {continue;}

        foreach ($read as $sock) {
            if ($sock === $server) {
                $client = stream_socket_accept($server, 0);

                if ($client) {
                    stream_set_blocking($client, false);
                    $connectionId = (int)$client;
                    $clients[$connectionId] = $client;
                    $buffers[$connectionId] = '';
                    createSession($connectionId);
                }
                continue;
            }

            $connectionId = (int)$sock;
            $chunk = fread($sock, 8192);

            if ($chunk === false || ($chunk === '' && feof($sock))) {
                closeClient($connectionId, $clients, $buffers, 'read_eof');
                continue;
            }

            if ($chunk === '') {continue;}

            touchSession($connectionId);
            $buffers[$connectionId] .= $chunk;

            if (isset($sessions[$connectionId]) && empty($sessions[$connectionId]['preambleChecked'])) {
                $sessions[$connectionId]['preambleChecked'] = true;
                $preambleReason = detectNonStratumPreamble($buffers[$connectionId]);
                logDebug('FIRSTBYTES connection=' . $connectionId .
                    ' hex=' . bin2hex(substr($buffers[$connectionId], 0, 16)) .
                    ' verdict=' . ($preambleReason === '' ? 'stratum' : $preambleReason));
                if ($preambleReason !== '') {
                    $logInvalid($sock, $connectionId, $preambleReason, strlen($buffers[$connectionId]));
                    closeClient($connectionId, $clients, $buffers, $preambleReason);
                    continue;
                }
            }

            while (($pos = strpos($buffers[$connectionId], "\n")) !== false) {
                if ($pos > $maxRequestBytes + 1) {
                    $logInvalid($sock, $connectionId, 'requestTooLong', $pos);
                    closeClient($connectionId, $clients, $buffers, 'request_too_long');
                    continue 2;
                }
                $line = substr($buffers[$connectionId], 0, $pos);
                $buffers[$connectionId] = substr($buffers[$connectionId], $pos + 1);
                $line = rtrim($line, "\r");

                if ($line === '') {continue;}
                if (strlen($line) > $maxRequestBytes) {
                    $logInvalid($sock, $connectionId, 'requestTooLong', strlen($line));
                    closeClient($connectionId, $clients, $buffers, 'request_too_long');
                    continue 2;
                }

                $method = '';
                try {
                    $id = null;
                    $reason = validateClientRequest($line, $id, $method);
                    if ($reason !== '') {
                        $logInvalid($sock, $connectionId, $reason, strlen($line), $method);
                        if ($reason !== 'unknownMethod') {
                            addConnectionPenalty($connectionId, 1, $reason);
                        }
                        $message = $reason === 'unknownMethod' ? 'Unknown method' :
                            ($reason === 'invalidJson' ? 'Invalid JSON' : 'Invalid request');
                        $responses = [E($id, 20, $message)];
                    } else {
                        logDebug('REQ[' . $connectionId . ']: ' . stratumWireSanitizeJsonLine($line));
                        stratumWireLogClient($connectionId, $line);
                        $responses = handleClientRequest($connectionId, $line);
                    }

                    foreach ($responses as $response) {
                        if ($response === null) {continue;}
                        if (!writeMinerLine($sock, $connectionId, $response)) {
                            logDebug('WRITE_FAIL connection=' . $connectionId . ' bytes=' . strlen($response));
                            closeClient($connectionId, $clients, $buffers, 'write_failed');
                            continue 3; // Skip the closed socket, not just its next buffered line.
                        }
                    }
                    @fflush($sock);
                } catch (\Throwable $e) {
                    $logInvalid($sock, $connectionId, 'handlerException:' . get_class($e) .
                        ':' . basename($e->getFile()) . ':' . $e->getLine(), strlen($line), $method);
                    closeClient($connectionId, $clients, $buffers, 'handler_exception');
                    continue 2;
                }
            }
            // Bound only the unfinished line, not a batch of complete valid requests.
            if (strlen($buffers[$connectionId]) > $maxRequestBytes + 1) {
                $logInvalid($sock, $connectionId, 'bufferTooLong', strlen($buffers[$connectionId]));
                closeClient($connectionId, $clients, $buffers, 'buffer_too_long');
            }
        }
    }
}

function createSession($connectionId) {
    global $sessions, $config;

    $sessions[$connectionId] = [
        'subscribed' => false,
        'authorized' => false,
        'handshakeNotifySent' => false,
        'preambleChecked' => false,
        'pendingSuggestedDifficulty' => 0.0,
        'extranonce1' => null,

        'difficulty' => getConfiguredPoolTarget(),

        'shareDiffMultiplier' => false,
        'shareDiffMultiplierFactor' => 1.0,
        'shareDiffMultiplierReason' => '',
        'subscriptionAgent' => '',
        'lastWireDifficultySent' => getConfiguredPoolTarget(),
        'lastSeen' => time(),
        'lastNotify' => 0,
        'worker' => null,
        'workerProfile' => null,
        'workerProfileLastWriteAt' => 0,
        'workerProfileLastIntervalCount' => 0,
        'shareCount' => 0,
        'lastShareTime' => 0,
        'validSubmitCount' => 0,
        'lastSubmitTime' => 0,
        'recentSubmitTimes' => [],
        'submitIntervalCount' => 0,
        'submitIntervalTotal' => 0,
        'submitIntervalAvg' => 0.0,
        'estimatedHashrateMhs' => 0.0,
        'submitSilenceKickArmed' => false,
        'lastDifficultyChange' => 0,
        'submits' => [],
        'penaltyScore' => 0,
        'penaltyScoreTime' => time(),
        'penaltyUntil' => 0,
    ];
}

function touchSession($connectionId) {
    global $sessions;
    if (isset($sessions[$connectionId])) {
        $sessions[$connectionId]['lastSeen'] = time();
    }
}

function maintainTemplate(&$clients) {
    static $lastCheck = 0;
    static $lastPrevhash = '';

    global $template, $sessions, $config, $templateRefreshRequest;

    $now = time();
    $checkEvery = isset($config['templateCheckEvery']) ? $config['templateCheckEvery'] : 15;
    $forced = !empty($templateRefreshRequest['pending']);
    $forceReason = $forced && isset($templateRefreshRequest['reason']) ? (string)$templateRefreshRequest['reason'] : '';

    if (!$forced && ($now - $lastCheck) < $checkEvery) {
        return;
    }

    $lastCheck = $now;

    $oldPrevhash = isset($template['raw']['previousblockhash']) ? strtolower((string)$template['raw']['previousblockhash']) : '';
    if ($oldPrevhash === '' && isset($template['rpcPrevhash'])) {
        $oldPrevhash = strtolower((string)$template['rpcPrevhash']);
    }

    $gbt = daemonRpc('getblocktemplate', []);
    if (!$gbt) {
        $gbt = daemonRpc('getblocktemplate', [[]]);
    }

    if (!$gbt || empty($gbt['previousblockhash'])) {
        if ($forced) {
            logRuntime('TEMPLATE_REFRESH_FAILED reason=' . $forceReason . ' error=invalid_gbt');
            clearTemplateRefreshRequest();
        }
        return;
    }

    $newPrevhash = strtolower((string)$gbt['previousblockhash']);

    if ($lastPrevhash === '') {
        $lastPrevhash = $oldPrevhash !== '' ? $oldPrevhash : $newPrevhash;
    }

    $comparePrevhash = $oldPrevhash !== '' ? $oldPrevhash : strtolower((string)$lastPrevhash);
    if ($newPrevhash === $comparePrevhash) {
        if ($forced) {
            logDebug('TEMPLATE_REFRESH_NO_CHANGE reason=' . $forceReason . ' prevhash=' . $newPrevhash);
            clearTemplateRefreshRequest();
        }
        $lastPrevhash = $newPrevhash;
        return;
    }

    logDebug('TEMPLATE newPrevhash=' . $newPrevhash . ' oldPrevhash=' . $comparePrevhash . ($forced ? ' forcedReason=' . $forceReason : ''));
    logRuntime('New daemon template detected prevhash=' . $newPrevhash . ($forced ? ' reason=' . $forceReason : ''));

    if (!refreshTemplateFromGbt($gbt)) {
        logRuntime('Template refresh failed' . ($forced ? ' reason=' . $forceReason : ''));
        if ($forced) { clearTemplateRefreshRequest(); }
        return;
    }

    $lastPrevhash = $newPrevhash;
    if ($forced) { clearTemplateRefreshRequest(); }
    broadcastCurrentNotify($clients, true);
}

function requestTemplateRefresh($reason, $context = []) {
    global $templateRefreshRequest;

    if (!is_array($context)) { $context = []; }
    $templateRefreshRequest = [
        'pending' => true,
        'reason' => (string)$reason,
        'requestedAt' => time(),
        'context' => $context,
    ];

    $parts = [];
    foreach ($context as $key => $value) {
        if (is_array($value)) { $value = json_encode($value); }
        if ($value === null) { $value = 'null'; }
        $parts[] = $key . '=' . $value;
    }
    logRuntime('TEMPLATE_REFRESH_REQUEST reason=' . (string)$reason . (empty($parts) ? '' : ' ' . implode(' ', $parts)));
}

function clearTemplateRefreshRequest() {
    global $templateRefreshRequest;
    $templateRefreshRequest = ['pending' => false, 'reason' => '', 'requestedAt' => 0, 'context' => []];
}

function currentTemplateRpcPrevhash() {
    global $template;

    if (isset($template['rpcPrevhash']) && $template['rpcPrevhash'] !== '') {
        return strtolower((string)$template['rpcPrevhash']);
    }
    if (isset($template['rpcPrev']) && $template['rpcPrev'] !== '') {
        return strtolower((string)$template['rpcPrev']);
    }
    if (isset($template['raw']['previousblockhash']) && $template['raw']['previousblockhash'] !== '') {
        return strtolower((string)$template['raw']['previousblockhash']);
    }
    return '';
}

function maybeRequestTemplateRefreshAfterCoreResult($classification, $job, $source, $context = []) {
    $jobPrevhash = getCoreThrottleJobPrevhash($job);
    $currentPrevhash = currentTemplateRpcPrevhash();

    if ($classification === 'accepted') {
        $context['classification'] = $classification;
        $context['source'] = $source;
        if ($jobPrevhash !== '') { $context['submitPrevhash'] = substr($jobPrevhash, 0, 12); }
        requestTemplateRefresh($source . 'AcceptedBlock', $context);
        return;
    }

    if ($classification === 'stale' && $jobPrevhash !== '' && $currentPrevhash !== '' && $jobPrevhash === $currentPrevhash) {
        $context['classification'] = $classification;
        $context['source'] = $source;
        $context['submitPrevhash'] = substr($jobPrevhash, 0, 12);
        $context['currentPrevhash'] = substr($currentPrevhash, 0, 12);
        requestTemplateRefresh($source . 'CoreStaleCurrentPrevhash', $context);
    }
}

function broadcastCurrentNotify(&$clients, $cleanJobs) {
    global $sessions;

    foreach ($clients as $connectionId => $sock) {
        if (empty($sessions[$connectionId]['subscribed'])) {continue;}

        if (empty($sessions[$connectionId]['authorized'])) {
            logDebug('NOTIFY_SKIP connection=' . $connectionId . ' reason=not_authorized');
            continue;
        }

        logDebug('WORK_BROADCAST connection=' . $connectionId . ' reason=newTemplate job=' . $GLOBALS['template']['jobId'] . ' clean=' . ($cleanJobs ? 'true' : 'false') . ' diff=' . (isset($GLOBALS['sessions'][$connectionId]['difficulty']) ? $GLOBALS['sessions'][$connectionId]['difficulty'] : '?') . ' prevhash=' . $GLOBALS['template']['prevhash']);

        sendWork($sock, $connectionId, 'newTemplate', $cleanJobs);
    }
}

function maintainClients(&$clients, &$buffers) {
    global $sessions, $config;

    $now = time();
    $closeAfter = isset($config['closeAfter']) ? $config['closeAfter'] : 7200;

    foreach ($clients as $connectionId => $sock) {
        if (!isset($sessions[$connectionId])) {
            closeClient($connectionId, $clients, $buffers, 'missing_session');
            continue;
        }

        $lastSeen = isset($sessions[$connectionId]['lastSeen']) ? $sessions[$connectionId]['lastSeen'] : $now;
        $lastNotify = isset($sessions[$connectionId]['lastNotify']) ? $sessions[$connectionId]['lastNotify'] : 0;

        if (!empty($sessions[$connectionId]['penaltyUntil']) && $sessions[$connectionId]['penaltyUntil'] > $now) {
            logRuntime('CONNECTION_KICK connection=' . $connectionId . ' reason=penaltyActive worker=' . (isset($sessions[$connectionId]['worker']) && $sessions[$connectionId]['worker'] !== null ? $sessions[$connectionId]['worker'] : '-') . ' penaltyUntil=' . $sessions[$connectionId]['penaltyUntil']);
            closeClient($connectionId, $clients, $buffers, 'penalty_active');
            continue;
        }

        if (($now - $lastSeen) > $closeAfter) {

            if (!empty($sessions[$connectionId]['subscribed']) && !empty($sessions[$connectionId]['authorized'])) {
                if (empty($sessions[$connectionId]['idleTimeoutSkippedLogged'])) {
                    logDebug('IDLE_TIMEOUT_SKIP connection=' . $connectionId .
                        ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
                        ' lastSeenAge=' . ($now - $lastSeen) .
                        ' reason=authorized_session');
                    $sessions[$connectionId]['idleTimeoutSkippedLogged'] = true;
                }
            } else {
                closeClient($connectionId, $clients, $buffers, 'idle_timeout');
                continue;
            }
        }

        $submitSilenceDetails = [];
        if (shouldKickForSubmitSilence($connectionId, $now, $submitSilenceDetails)) {
            logRuntime('CONNECTION_KICK connection=' . $connectionId .
                ' reason=submitSilence' .
                ' worker=' . (isset($submitSilenceDetails['worker']) && $submitSilenceDetails['worker'] !== '' ? $submitSilenceDetails['worker'] : '-') .
                ' thresholdSeconds=' . $submitSilenceDetails['seconds'] .
                ' lastSubmitAge=' . $submitSilenceDetails['lastSubmitAge'] .
                ' lastNotifyAge=' . $submitSilenceDetails['lastNotifyAge'] .
                ' validSubmits=' . $submitSilenceDetails['validSubmitCount'] .
                ' lastJob=' . (isset($submitSilenceDetails['lastIssuedJobId']) ? $submitSilenceDetails['lastIssuedJobId'] : '') .
                ' lastOeruMode=' . (isset($submitSilenceDetails['lastIssuedOeruMode']) ? $submitSilenceDetails['lastIssuedOeruMode'] : '') .
                ' lastParentOeruHeight=' . (array_key_exists('lastIssuedParentOeruHeight', $submitSilenceDetails) && $submitSilenceDetails['lastIssuedParentOeruHeight'] !== null ? $submitSilenceDetails['lastIssuedParentOeruHeight'] : '-') .
                ' avgSubmitInterval=' . (isset($submitSilenceDetails['avgSubmitInterval']) ? sprintf('%.2f', (float)$submitSilenceDetails['avgSubmitInterval']) : '0.00') .
                ' submitSamples=' . (isset($submitSilenceDetails['submitSamples']) ? (int)$submitSilenceDetails['submitSamples'] : 0) .
                ' estimatedHashrateMhs=' . (isset($submitSilenceDetails['estimatedHashrateMhs']) ? sprintf('%.3f', (float)$submitSilenceDetails['estimatedHashrateMhs']) : '0.000'));
            closeClient($connectionId, $clients, $buffers, 'submit_silence');
            continue;
        }

        $periodicNotify = (isset($config['periodicNotify']) && is_array($config['periodicNotify'])) ? $config['periodicNotify'] : [];
        $periodicNotifyEnabled = !empty($periodicNotify['enabled']);
        $periodicNotifySeconds = isset($periodicNotify['seconds']) ? max(1, (int)$periodicNotify['seconds']) : 30;
        $periodicNotifyCleanJobs = !empty($periodicNotify['cleanJobs']);

        if ($periodicNotifyEnabled && !empty($sessions[$connectionId]['subscribed']) && !empty($sessions[$connectionId]['authorized'])) {
            if ($lastNotify > 0 && ($now - $lastNotify) >= $periodicNotifySeconds) {
                logDebug('[*4*] PERIODIC_NOTIFY connection=' . $connectionId .
                    ' age=' . ($now - $lastNotify) .
                    ' seconds=' . $periodicNotifySeconds .
                    ' clean=' . ($periodicNotifyCleanJobs ? 'true' : 'false') .
                    ' reason=periodicNotify');
                sendWork($sock, $connectionId, 'periodicNotify', $periodicNotifyCleanJobs);
                maybeWriteMiningSummary($now, 'periodicNotify');
            }
        }
    }
}

function shouldKickForSubmitSilence($connectionId, $now, &$details) {
    global $sessions, $config;

    $details = [];
    if (empty($config['noSubmitReconnect']['enabled']) || !isset($sessions[$connectionId])) {
        return false;
    }

    $s = $sessions[$connectionId];
    if (empty($s['subscribed']) || empty($s['authorized'])) {
        return false;
    }

    $lastSubmitTime = !empty($s['lastSubmitTime']) ? (int)$s['lastSubmitTime'] : 0;
    if ($lastSubmitTime <= 0) {
        return false;
    }

    $lastNotify = !empty($s['lastNotify']) ? (int)$s['lastNotify'] : 0;
    if ($lastNotify <= $lastSubmitTime) {
        return false;
    }

    $baseSeconds = isset($config['noSubmitReconnect']['seconds']) ? max(1, (int)$config['noSubmitReconnect']['seconds']) : 300;
    $minSamples = isset($config['noSubmitReconnect']['minSamples']) ? max(1, (int)$config['noSubmitReconnect']['minSamples']) : 3;
    $maxExpected = isset($config['noSubmitReconnect']['maxExpectedSubmitSeconds']) ? max(1, (int)$config['noSubmitReconnect']['maxExpectedSubmitSeconds']) : 180;
    $multiplier = isset($config['noSubmitReconnect']['thresholdMultiplier']) ? max(1.0, (float)$config['noSubmitReconnect']['thresholdMultiplier']) : 4.0;

    $avg = isset($s['submitIntervalAvg']) ? (float)$s['submitIntervalAvg'] : 0.0;
    $samples = isset($s['submitIntervalCount']) ? (int)$s['submitIntervalCount'] : 0;
    $armed = ($samples >= $minSamples && $avg > 0 && $avg <= $maxExpected);

    if (!$armed) {
        if (!empty($sessions[$connectionId]['submitSilenceKickArmed'])) {
            logDebug('SUBMIT_SILENCE_KICK_DISARM connection=' . $connectionId .
                ' worker=' . (isset($s['worker']) ? $s['worker'] : '') .
                ' samples=' . $samples .
                ' minSamples=' . $minSamples .
                ' avgSubmitInterval=' . sprintf('%.2f', $avg) .
                ' maxExpected=' . $maxExpected);
        }
        $sessions[$connectionId]['submitSilenceKickArmed'] = false;
        return false;
    }

    $seconds = max($baseSeconds, (int)ceil($avg * $multiplier));
    if (empty($sessions[$connectionId]['submitSilenceKickArmed'])) {
        logDebug('SUBMIT_SILENCE_KICK_ARM connection=' . $connectionId .
            ' worker=' . (isset($s['worker']) ? $s['worker'] : '') .
            ' samples=' . $samples .
            ' avgSubmitInterval=' . sprintf('%.2f', $avg) .
            ' estimatedHashrateMhs=' . (isset($s['estimatedHashrateMhs']) ? sprintf('%.3f', (float)$s['estimatedHashrateMhs']) : '0.000') .
            ' threshold=' . $seconds);
    }
    $sessions[$connectionId]['submitSilenceKickArmed'] = true;

    $lastSubmitAge = $now - $lastSubmitTime;
    if ($lastSubmitAge < $seconds) {
        return false;
    }

    $details = [
        'seconds' => $seconds,
        'lastSubmitAge' => $lastSubmitAge,
        'lastNotifyAge' => $lastNotify > 0 ? ($now - $lastNotify) : 'never',
        'validSubmitCount' => isset($s['validSubmitCount']) ? (int)$s['validSubmitCount'] : 0,
        'worker' => isset($s['worker']) ? $s['worker'] : '',
        'lastIssuedJobId' => isset($s['lastIssuedJobId']) ? $s['lastIssuedJobId'] : '',
        'lastIssuedOeruMode' => isset($s['lastIssuedOeruMode']) ? $s['lastIssuedOeruMode'] : '',
        'lastIssuedParentOeruHeight' => array_key_exists('lastIssuedParentOeruHeight', $s) ? $s['lastIssuedParentOeruHeight'] : null,
        'avgSubmitInterval' => $avg,
        'submitSamples' => $samples,
        'estimatedHashrateMhs' => isset($s['estimatedHashrateMhs']) ? (float)$s['estimatedHashrateMhs'] : 0.0,
    ];

    return true;
}

function closeClient($connectionId, &$clients, &$buffers, $reason = 'unknown') {
    global $sessions;

    $now = time();
    $state = sessionLifecycleState($connectionId, $now);

    stratumWireLogEvent($connectionId, 'disconnect reason=' . $reason . ' ' . $state);

    if (isset($clients[$connectionId])) {
        @fclose($clients[$connectionId]);
        unset($clients[$connectionId]);
    }
    unset($buffers[$connectionId]);
    unset($sessions[$connectionId]);

    if (shouldLogConnectionLifecycleState($state)) {
        logRuntime('Miner disconnected: ' . $connectionId . ' reason=' . $reason . ' ' . $state);
    }
}

function shouldLogConnectionLifecycleState($state) {

    if (strpos($state, 'subscribed=yes') !== false) {
        return true;
    }
    if (preg_match('/shares=([1-9][0-9]*)/', $state)) {
        return true;
    }
    if (strpos($state, 'worker=-') === false && strpos($state, 'session=missing') === false) {
        return true;
    }
    return false;
}

function sessionLifecycleState($connectionId, $now = null) {
    global $sessions;

    if ($now === null) {
        $now = time();
    }

    if (!isset($sessions[$connectionId])) {
        return 'session=missing';
    }

    $s = $sessions[$connectionId];
    $worker = isset($s['worker']) && $s['worker'] !== null ? $s['worker'] : '-';
    $diff = isset($s['difficulty']) ? $s['difficulty'] : '?';
    $subscribed = !empty($s['subscribed']) ? 'yes' : 'no';
    $shareCount = isset($s['shareCount']) ? $s['shareCount'] : 0;
    $validSubmitCount = isset($s['validSubmitCount']) ? $s['validSubmitCount'] : 0;
    $lastSeenAge = isset($s['lastSeen']) ? ($now - $s['lastSeen']) : '?';
    $lastShareAge = !empty($s['lastShareTime']) ? ($now - $s['lastShareTime']) : 'never';
    $lastSubmitAge = !empty($s['lastSubmitTime']) ? ($now - $s['lastSubmitTime']) : 'never';
    $lastNotifyAge = !empty($s['lastNotify']) ? ($now - $s['lastNotify']) : 'never';
    $penaltyScore = isset($s['penaltyScore']) ? $s['penaltyScore'] : 0;

    return 'worker=' . $worker .
        ' subscribed=' . $subscribed .
        ' diff=' . $diff .
        ' shares=' . $shareCount .
        ' validSubmits=' . $validSubmitCount .
        ' lastSeenAge=' . $lastSeenAge .
        ' lastShareAge=' . $lastShareAge .
        ' lastSubmitAge=' . $lastSubmitAge .
        ' lastNotifyAge=' . $lastNotifyAge .
        ' penaltyScore=' . $penaltyScore;
}

function detectNonStratumPreamble($buffer) {

    if ($buffer === '') {
        return '';
    }

    $b0 = ord($buffer[0]);

    if ($b0 === 0x16 && strlen($buffer) >= 2 && ord($buffer[1]) === 0x03) {
        return 'tls_handshake';
    }

    foreach (['GET ', 'POST ', 'HEAD ', 'PUT ', 'CONNECT ', 'OPTIONS '] as $verb) {
        if (strncmp($buffer, $verb, strlen($verb)) === 0) {
            return 'http_probe';
        }
    }

    if ($b0 < 0x20 && $b0 !== 0x0a && $b0 !== 0x0d && $b0 !== 0x09) {
        return 'binary_garbage';
    }

    return '';
}

// Validate the external protocol envelope before any logging or handler state changes.
// Return an empty string on success or a fixed, log-safe rejection reason.
function validateClientRequest($line, &$id, &$method) {
    $id = null;
    $method = '';
    $request = json_decode($line);
    if (json_last_error() !== JSON_ERROR_NONE) {return 'invalidJson';}
    if (!is_object($request)) {return 'invalidRequestObject';}

    if (isset($request->id)) {
        if (!is_string($request->id) && !is_int($request->id) &&
            !(is_float($request->id) && is_finite($request->id))) {return 'invalidId';}
        $id = $request->id;
    }
    if (!isset($request->method) || !is_string($request->method) || $request->method === '') {
        return 'invalidMethod';
    }
    $method = $request->method;
    if (!in_array($method, ['mining.subscribe', 'mining.authorize', 'mining.submit',
        'mining.get_transactions', 'mining.extranonce.subscribe', 'mining.suggest_difficulty',
        'client.get_version', 'mining.configure'], true)) {return 'unknownMethod';}

    // Missing/null params remain equivalent to [] for optional-parameter calls.
    $params = isset($request->params) ? $request->params : [];
    if (!is_array($params)) {return 'invalidParams';}

    // Worker names also become wire-log filenames. Prevent control characters and long names.
    $safeWorker = function($value) {
        return is_string($value) && strlen($value) <= 200 && !preg_match('/[\x00-\x1f\x7f]/', $value);
    };
    $safeJobId = function($value) {
        return is_int($value) || (is_string($value) && !preg_match('/[\x00-\x1f\x7f]/', $value));
    };

    switch ($method) {
        case 'mining.subscribe':
            if (isset($params[0]) && (!is_string($params[0]) || preg_match('/[\x00-\x1f\x7f]/', $params[0]))) {return 'invalidSubscriptionAgent';}
            if (isset($params[1]) && !is_string($params[1]) && !is_int($params[1])) {return 'invalidSubscriptionId';}
            break;
        case 'mining.authorize':
            if (!isset($params[0]) || !$safeWorker($params[0])) {return 'invalidWorker';}
            if (isset($params[1]) && !is_string($params[1])) {return 'invalidPassword';}
            // Ensure the existing password-redacting logger can re-encode this request.
            if (isset($params[1]) && json_encode($request) === false) {return 'invalidJsonValue';}
            break;
        case 'mining.submit':
            if (count($params) < 5) {return 'invalidSubmitParams';}
            if (!$safeWorker($params[0])) {return 'invalidWorker';}
            if (!$safeJobId($params[1])) {return 'invalidJobId';}
            for ($i = 2; $i < 5; $i++) {
                if (!is_string($params[$i])) {return 'invalidSubmitField';}
            }
            break;
        case 'mining.get_transactions':
            if (!isset($params[0]) || !$safeJobId($params[0])) {return 'invalidJobId';}
            break;
        case 'mining.suggest_difficulty':
            if (!isset($params[0]) || !is_numeric($params[0]) ||
                !is_finite((float)$params[0]) || (float)$params[0] <= 0) {return 'invalidDifficulty';}
            break;
        case 'mining.configure':
            if (!isset($params[0]) || !is_array($params[0])) {return 'invalidExtensions';}
            foreach ($params[0] as $extension) {
                if (!is_string($extension) || $extension === '' || preg_match('/[\x00-\x1f\x7f]/', $extension)) {return 'invalidExtension';}
            }
            if (isset($params[1]) && !is_object($params[1]) && $params[1] !== []) {return 'invalidExtensionOptions';}
            break;
    }

    return '';
}

function handleClientRequest($connectionId, $line) {
    if (isConnectionPenaltyActive($connectionId)) {
        return [E(null, 20, 'Temporarily blocked')];
    }

    $request = json_decode($line, true);

    if (!is_array($request)) {
        addConnectionPenalty($connectionId, 1, 'invalidJson');
        return [E(null, 20, 'Invalid JSON')];
    }

    if (isConnectionPenaltyActive($connectionId)) {
        return [E(isset($request['id']) ? $request['id'] : null, 20, 'Temporarily blocked')];
    }

    $method = isset($request['method']) ? $request['method'] : '';

    if ($method === 'mining.subscribe') {
        return handleSubscribe($connectionId, $request);
    }
    if ($method === 'mining.authorize') {
        return handleAuthorize($connectionId, $request);
    }
    if ($method === 'mining.submit') {
        return handleSubmit($connectionId, $request);
    }
    if ($method === 'mining.get_transactions') {
        return handleGetTransactions($connectionId, $request);
    }
    if ($method === 'mining.extranonce.subscribe') {
        return handleExtranonceSubscribe($connectionId, $request);
    }
    if ($method === 'mining.suggest_difficulty') {
        return handleSuggestDifficulty($connectionId, $request);
    }
    if ($method === 'client.get_version') {
        return handleClientGetVersion($connectionId, $request);
    }
    if ($method === 'mining.configure') {
        return handleMiningConfigure($connectionId, $request);
    }

    return [E(isset($request['id']) ? $request['id'] : null, 20, 'Unknown method')];
}

function handleSubscribe($connectionId, $request) {
    global $sessions, $config;

    $extranonce1 = getNewExtranonce1();
    $params = isset($request['params']) && is_array($request['params']) ? $request['params'] : [];
    $subscriptionAgent = isset($params[0]) && is_string($params[0]) ? $params[0] : '';

    $sessions[$connectionId]['subscriptionAgent'] = $subscriptionAgent;
    $sessions[$connectionId]['subscribed'] = true;
    $sessions[$connectionId]['extranonce1'] = $extranonce1;

    if (empty($sessions[$connectionId]['authorized'])) {
        $pending = isset($sessions[$connectionId]['pendingSuggestedDifficulty']) ? (float)$sessions[$connectionId]['pendingSuggestedDifficulty'] : 0.0;
        $honorPreference = !isset($config['vardiff']['honorSuggestDifficulty']) || !empty($config['vardiff']['honorSuggestDifficulty']);
        if ($honorPreference && $pending > 0) {
            $sessions[$connectionId]['difficulty'] = clampMinerSuggestedDifficulty($pending);
        } else {
            $sessions[$connectionId]['difficulty'] = getConfiguredPoolTarget();
        }
    }

    $sessions[$connectionId]['lastNotify'] = time();

    logDebug('SESSION_SUBSCRIBE connection=' . $connectionId .
        ' extranonce1=' . bin2hex($extranonce1) .
        ' extranonce2Size=' . $config['extranonce2Size'] .
        ' diff=' . $sessions[$connectionId]['difficulty'] .
        ' agent=' . ($subscriptionAgent !== '' ? $subscriptionAgent : '-') .
        ' authorized=' . (!empty($sessions[$connectionId]['authorized']) ? 'yes' : 'no'));

    $responses = [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => [
                [
                    ['mining.set_difficulty', '1'],
                    ['mining.notify', '1'],
                ],
                bin2hex($extranonce1),
                $config['extranonce2Size'],
            ],
            'error' => null,
        ]),
    ];

    return array_merge($responses, makeHandshakeCompletionResponses($connectionId));
}

function makeHandshakeCompletionResponses($connectionId) {
    global $sessions;

    if (empty($sessions[$connectionId]['subscribed']) || empty($sessions[$connectionId]['authorized'])) {
        logDebug('HANDSHAKE_WAIT connection=' . $connectionId .
            ' subscribed=' . (!empty($sessions[$connectionId]['subscribed']) ? 'yes' : 'no') .
            ' authorized=' . (!empty($sessions[$connectionId]['authorized']) ? 'yes' : 'no'));
        return [];
    }

    if (!empty($sessions[$connectionId]['handshakeNotifySent'])) {
        logDebug('HANDSHAKE_NOTIFY_SKIPPED connection=' . $connectionId .
            ' reason=already_sent' .
            ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
            ' diff=' . (isset($sessions[$connectionId]['difficulty']) ? $sessions[$connectionId]['difficulty'] : '?'));
        return [];
    }

    $handshakeInternalDiff = (float)$sessions[$connectionId]['difficulty'];
    $handshakeWireDiff = getWireDifficultyForConnection($connectionId, $handshakeInternalDiff);
    logDebug('HANDSHAKE_COMPLETE connection=' . $connectionId .
        ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
        ' internalDiff=' . sprintf('%.8f', $handshakeInternalDiff) .
        ' wireDiff=' . sprintf('%.8f', $handshakeWireDiff) .
        ' shareDiffMultiplier=' . (!empty($sessions[$connectionId]['shareDiffMultiplier']) ? 'true' : 'false'));

    $responses = [makeSetDifficultyForConnection($connectionId, $sessions[$connectionId]['difficulty'])];
    $sessions[$connectionId]['lastDifficultyChange'] = time();

    $notify = makeCurrentNotify($connectionId, true);
    if ($notify !== null) {
        $responses[] = $notify;
        $sessions[$connectionId]['handshakeNotifySent'] = true;
        $sessions[$connectionId]['lastNotify'] = time();
    }

    return $responses;
}

function handleAuthorize($connectionId, $request) {
    global $sessions, $config;

    $params = isset($request['params']) ? $request['params'] : [];
    $worker = isset($params[0]) ? $params[0] : '';
    $password = isset($params[1]) ? $params[1] : '';

    $sessions[$connectionId]['worker'] = $worker;
    $sessions[$connectionId]['authorized'] = true;
    $identity = initWorkerIdentity($connectionId, $worker);

    $passwordMultiplier = parsePasswordShareDiffMultiplier($password);
    if ($passwordMultiplier === true) {
        setShareDiffMultiplierForConnection($connectionId, true, 'password');
    } elseif ($passwordMultiplier === false) {
        setShareDiffMultiplierForConnection($connectionId, false, 'passwordOff');
    } else {
        applyRememberedShareDiffMultiplier($connectionId);
    }

    $honorPreference = !isset($config['vardiff']['honorSuggestDifficulty']) || !empty($config['vardiff']['honorSuggestDifficulty']);
    $passwordDiff = parsePasswordDifficulty($password);
    $pending = isset($sessions[$connectionId]['pendingSuggestedDifficulty']) ? (float)$sessions[$connectionId]['pendingSuggestedDifficulty'] : 0.0;

    if ($honorPreference && $passwordDiff > 0) {
        $chosen = clampMinerSuggestedDifficulty($passwordDiff);
        $reason = 'passwordDifficulty';
    } elseif ($honorPreference && $pending > 0) {
        $chosen = clampMinerSuggestedDifficulty($pending);
        $reason = 'suggestedDifficulty';
    } else {
        $chosen = getInitialDifficultyForWorker($worker, $identity);
        $reason = 'workerDefault';
    }

    $chosenBeforeInitialCap = $chosen;
    $initialCapApplied = false;
    $initialCap = 0.0;
    $initialCapNetwork = 0.0;
    $initialCapFraction = 0.0;
    $chosen = applyInitialNetworkDifficultyCap($chosen, $initialCapApplied, $initialCap, $initialCapNetwork, $initialCapFraction);

    $sessions[$connectionId]['difficulty'] = $chosen;

    logDebug('SESSION_AUTHORIZE connection=' . $connectionId .
        ' worker=' . $worker .
        ' diff=' . $sessions[$connectionId]['difficulty'] .
        ' reason=' . $reason .
        ' passwordDiff=' . sprintf('%.8f', $passwordDiff) .
        ' pendingSuggested=' . sprintf('%.8f', $pending) .
        ' initialBeforeCap=' . sprintf('%.8f', $chosenBeforeInitialCap) .
        ' initialCap=' . sprintf('%.8f', $initialCap) .
        ' initialCapNetwork=' . sprintf('%.8f', $initialCapNetwork) .
        ' initialCapFraction=' . sprintf('%.8f', $initialCapFraction) .
        ' initialCapApplied=' . ($initialCapApplied ? 'true' : 'false') .
        ' shareDiffMultiplier=' . (!empty($sessions[$connectionId]['shareDiffMultiplier']) ? 'true' : 'false') .
        ' shareDiffFactor=' . (isset($sessions[$connectionId]['shareDiffMultiplierFactor']) ? sprintf('%.8f', (float)$sessions[$connectionId]['shareDiffMultiplierFactor']) : '1.00000000') .
        ' passwordMultiplier=' . ($passwordMultiplier === null ? 'auto' : ($passwordMultiplier ? 'on' : 'off')));

    $responses = [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ]),
    ];

    return array_merge($responses, makeHandshakeCompletionResponses($connectionId));
}

function handleGetTransactions($connectionId, $request) {
    global $jobs;

    $params = isset($request['params']) ? $request['params'] : [];
    $jobId = isset($params[0]) ? $params[0] : null;
    $txs = [];

    if ($jobId !== null && isset($jobs[$jobId]['transactions'])) {
        foreach ($jobs[$jobId]['transactions'] as $tx) {
            if (isset($tx['data'])) {
                $txs[] = $tx['data'];
            }
        }
    }

    logDebug('GETTX job=' . $jobId . ' count=' . count($txs));

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => $txs,
            'error' => null,
        ]),
    ];
}

function handleExtranonceSubscribe($connectionId, $request) {

    logDebug('EXTRANONCE_SUBSCRIBE connection=' . $connectionId . ' result=false reason=set_extranonce_not_supported');
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => null,
        ]),
    ];
}

function handleSuggestDifficulty($connectionId, $request) {
    global $sessions, $config, $workers;

    $honorPreference = !isset($config['vardiff']['honorSuggestDifficulty']) || !empty($config['vardiff']['honorSuggestDifficulty']);
    $params = isset($request['params']) ? $request['params'] : [];
    $requested = isset($params[0]) && is_numeric($params[0]) ? (float)$params[0] : 0.0;

    $okResponse = json_encode([
        'id' => isset($request['id']) ? $request['id'] : null,
        'result' => true,
        'error' => null,
    ]);

    if (!$honorPreference || $requested <= 0 || !isset($sessions[$connectionId])) {
        logDebug('SUGGEST_DIFFICULTY_IGNORED connection=' . $connectionId .
            ' requested=' . sprintf('%.8f', $requested) .
            ' honor=' . ($honorPreference ? 'yes' : 'no'));
        return [$okResponse];
    }

    $sessions[$connectionId]['pendingSuggestedDifficulty'] = $requested;

    $handshakeComplete = !empty($sessions[$connectionId]['subscribed']) && !empty($sessions[$connectionId]['authorized']);

    if (!$handshakeComplete) {
        logDebug('SUGGEST_DIFFICULTY_PENDING connection=' . $connectionId .
            ' requested=' . sprintf('%.8f', $requested) .
            ' subscribed=' . (!empty($sessions[$connectionId]['subscribed']) ? 'yes' : 'no') .
            ' authorized=' . (!empty($sessions[$connectionId]['authorized']) ? 'yes' : 'no'));
        return [$okResponse];
    }

    $chosen = clampMinerSuggestedDifficulty($requested);
    $current = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : 0.0;
    $sessions[$connectionId]['difficulty'] = $chosen;
    $sessions[$connectionId]['lastDifficultyChange'] = time();

    rememberWorkerDifficulty($connectionId, $chosen, time());

    logDebug('SUGGEST_DIFFICULTY_APPLIED connection=' . $connectionId .
        ' requested=' . sprintf('%.8f', $requested) .
        ' previous=' . sprintf('%.8f', $current) .
        ' chosen=' . sprintf('%.8f', $chosen));

    $responses = [$okResponse, makeSetDifficultyForConnection($connectionId, $chosen)];

    $notify = makeCurrentNotify($connectionId, true);
    if ($notify !== null) {
        $responses[] = $notify;
    }

    return $responses;
}

function parsePasswordDifficulty($password) {

    if (!is_string($password) || $password === '') {
        return 0.0;
    }

    foreach (preg_split('/[;,\s]+/', $password) as $part) {
        if (preg_match('/^(?:d|diff)=([0-9]*\.?[0-9]+)$/i', trim($part), $m)) {
            $value = (float)$m[1];
            return $value > 0 ? $value : 0.0;
        }
    }

    return 0.0;
}

function parsePasswordShareDiffMultiplier($password) {

    if (!is_string($password) || $password === '') {
        return null;
    }

    foreach (preg_split('/[;,\s]+/', $password) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        if (preg_match('/^(?:sdm|shareDiffMultiplier|share_diff_multiplier|scale65536)=(1|true|yes|on)$/i', $part)) {
            return true;
        }
        if (preg_match('/^(?:sdm|shareDiffMultiplier|share_diff_multiplier|scale65536)=(0|false|no|off)$/i', $part)) {
            return false;
        }
    }

    return null;
}

function currentCoinAlgo() {
    global $config;

    foreach (['algo', 'algorithm', 'miningAlgorithm', 'powAlgorithm'] as $key) {
        if (isset($config['coin'][$key]) && is_string($config['coin'][$key]) && $config['coin'][$key] !== '') {
            return strtolower(trim($config['coin'][$key]));
        }
    }

    return '';
}


function workerProfilesConfig() {
    global $config;
    return (isset($config['workerProfiles']) && is_array($config['workerProfiles'])) ? $config['workerProfiles'] : [];
}

function workerProfilesEnabled() {
    $cfg = workerProfilesConfig();
    return !isset($cfg['enabled']) || !empty($cfg['enabled']);
}

function workerProfileConfigValue($key, $default) {
    $cfg = workerProfilesConfig();
    return array_key_exists($key, $cfg) ? $cfg[$key] : $default;
}

function workerProfileCoinKey() {
    global $config;
    $coin = '';
    if (isset($config['meta']['coin']) && $config['meta']['coin'] !== '') {
        $coin = strtolower((string)$config['meta']['coin']);
    } elseif (isset($config['meta']['symbol']) && $config['meta']['symbol'] !== '') {
        $coin = strtolower((string)$config['meta']['symbol']);
    }
    $coin = preg_replace('/[^a-z0-9_-]+/i', '_', $coin);
    return $coin !== '' ? $coin : 'default';
}

function workerProfileRootDir() {
    $dir = (string)workerProfileConfigValue('dir', __DIR__ . DIRECTORY_SEPARATOR . 'workers');
    return rtrim($dir, DIRECTORY_SEPARATOR);
}

function workerProfileHash160FromScriptPubKey($scriptPubKey) {
    $scriptPubKey = strtolower((string)$scriptPubKey);
    if (preg_match('/^76a914([0-9a-f]{40})88ac$/', $scriptPubKey, $m)) {
        return $m[1];
    }
    if (preg_match('/^a914([0-9a-f]{40})87$/', $scriptPubKey, $m)) {
        return $m[1];
    }
    return '';
}

function workerProfileKeyForIdentity($identity, &$keyType = null) {
    $keyType = 'hash';
    if (!is_array($identity) || empty($identity['valid']) || empty($identity['publicKeyId'])) {
        return '';
    }

    $hash160 = '';
    if (!empty($identity['scriptPubKey'])) {
        $hash160 = workerProfileHash160FromScriptPubKey($identity['scriptPubKey']);
    }
    if ($hash160 !== '') {
        $keyType = 'hash160';
        return $hash160;
    }

    return substr(hash('sha256', workerProfileCoinKey() . '|' . (string)$identity['publicKeyId']), 0, 32);
}

function workerProfileDirForIdentity($identity) {
    return workerProfileRootDir() . DIRECTORY_SEPARATOR . workerProfileCoinKey();
}

function workerProfilePathForIdentity($identity, &$key = null, &$keyType = null) {
    $key = workerProfileKeyForIdentity($identity, $keyType);
    if ($key === '') {
        return '';
    }
    return workerProfileDirForIdentity($identity) . DIRECTORY_SEPARATOR . $key . '.json';
}

function workerProfileDefaultForIdentity($identity, $path, $key, $keyType) {
    return [
        'version' => 1,
        'coin' => workerProfileCoinKey(),
        'worker' => isset($identity['publicKeyId']) ? (string)$identity['publicKeyId'] : '',
        'workerKey' => $key,
        'keyType' => $keyType,
        'updatedAt' => 0,
        'lastSeenAt' => 0,
        'calibratedDifficulty' => 0.0,
        'observedIdealDifficulty' => 0.0,
        'safeStartDifficulty' => 0.0,
        'difficultyCapApplied' => false,
        'difficultyCap' => 0.0,
        'difficultyCapNetwork' => 0.0,
        'difficultyCapFraction' => 0.0,
        'avgSubmitSeconds' => 0.0,
        'samples' => 0,
        'confidence' => 0,
        'shareDiffMultiplier' => false,
        'shareDiffMultiplierReason' => '',
        'lastUserAgent' => '',
        'lastWireDifficulty' => 0.0,
        'estimatedHashrateMhs' => 0.0,
        'acceptedBlocks' => 0,
        'lastAcceptedBlockHeight' => 0,
        '_path' => $path,
        '_loaded' => false,
    ];
}

function workerProfilePublicData($profile) {
    $out = [];
    if (!is_array($profile)) {
        return $out;
    }
    foreach ($profile as $key => $value) {
        if (strlen((string)$key) > 0 && substr((string)$key, 0, 1) === '_') {
            continue;
        }
        $out[$key] = $value;
    }
    return $out;
}

function loadWorkerProfileForIdentity($identity) {
    if (!workerProfilesEnabled() || !is_array($identity) || empty($identity['valid'])) {
        return null;
    }

    $key = '';
    $keyType = '';
    $path = workerProfilePathForIdentity($identity, $key, $keyType);
    if ($path === '') {
        return null;
    }

    $profile = workerProfileDefaultForIdentity($identity, $path, $key, $keyType);
    if (is_file($path) && is_readable($path)) {
        $raw = @file_get_contents($path);
        $json = ($raw !== false) ? json_decode($raw, true) : null;
        if (is_array($json)) {
            $profile = array_replace($profile, $json);
            $profile['_path'] = $path;
            $profile['_loaded'] = true;
            $profile['workerKey'] = $key;
            $profile['keyType'] = $keyType;
        }
    }

    return $profile;
}

function workerProfileIsFresh($profile) {
    if (!is_array($profile)) {
        return false;
    }
    $updatedAt = isset($profile['updatedAt']) ? (int)$profile['updatedAt'] : 0;
    if ($updatedAt <= 0) {
        return false;
    }
    $ttl = (int)workerProfileConfigValue('ttlSeconds', 2592000);
    if ($ttl <= 0) {
        return true;
    }
    return (time() - $updatedAt) <= $ttl;
}

function workerProfileRawStartDifficulty($profile) {
    if (!is_array($profile)) {
        return 0.0;
    }
    foreach (['observedIdealDifficulty', 'safeStartDifficulty', 'calibratedDifficulty'] as $key) {
        if (isset($profile[$key]) && is_numeric($profile[$key]) && (float)$profile[$key] > 0) {
            return (float)$profile[$key];
        }
    }
    return 0.0;
}

function workerProfileSafeStartDifficulty($difficulty, &$capApplied = null, &$cap = null, &$networkDifficulty = null, &$fraction = null) {
    $difficulty = workerProfileClampDifficulty($difficulty);
    $safe = applyInitialNetworkDifficultyCap($difficulty, $capApplied, $cap, $networkDifficulty, $fraction);
    return workerProfileClampDifficulty($safe);
}

function workerProfileIsUsable($profile) {
    if (!workerProfileIsFresh($profile)) {
        return false;
    }
    $minConfidence = max(0, (int)workerProfileConfigValue('minConfidence', 2));
    $confidence = isset($profile['confidence']) ? (int)$profile['confidence'] : 0;
    $difficulty = workerProfileRawStartDifficulty($profile);
    return $difficulty > 0 && $confidence >= $minConfidence;
}

function saveWorkerProfile($profile) {
    if (!workerProfilesEnabled() || !is_array($profile) || empty($profile['_path'])) {
        return false;
    }

    $path = $profile['_path'];
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }

    $data = workerProfilePublicData($profile);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    $ok = @file_put_contents($tmp, $json . "\n", LOCK_EX);
    if ($ok === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function attachWorkerProfileToSession($connectionId, &$identity) {
    global $sessions, $workers;

    if (!isset($sessions[$connectionId])) {
        return null;
    }

    $profile = loadWorkerProfileForIdentity($identity);
    $sessions[$connectionId]['workerProfile'] = $profile;
    $sessions[$connectionId]['workerProfileLastWriteAt'] = 0;
    $sessions[$connectionId]['workerProfileLastIntervalCount'] = 0;
    if (is_array($profile)) {
        $identity['profile'] = $profile;
        $publicKeyId = isset($identity['publicKeyId']) ? (string)$identity['publicKeyId'] : '';
        if ($publicKeyId !== '') {
            if (!isset($workers[$publicKeyId]) || !is_array($workers[$publicKeyId])) {
                $workers[$publicKeyId] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
            }
            $profileRawDiff = workerProfileRawStartDifficulty($profile);
            if ($profileRawDiff > 0) {
                $profileSafeDiff = workerProfileSafeStartDifficulty($profileRawDiff);
                $workers[$publicKeyId]['difficulty'] = $profileSafeDiff;
                $workers[$publicKeyId]['lastDifficultySeen'] = isset($profile['updatedAt']) ? (int)$profile['updatedAt'] : time();
            }
            if (!empty($profile['shareDiffMultiplier'])) {
                $workers[$publicKeyId]['shareDiffMultiplier'] = true;
                $workers[$publicKeyId]['shareDiffMultiplierReason'] = 'workerProfile';
                $workers[$publicKeyId]['shareDiffMultiplierFactor'] = shareDiffMultiplierFactor();
            }
        }

        logRuntime('WORKER_PROFILE_LOAD connection=' . $connectionId .
            ' worker=' . (isset($identity['publicKeyId']) ? $identity['publicKeyId'] : '') .
            ' key=' . (isset($profile['workerKey']) ? $profile['workerKey'] : '-') .
            ' loaded=' . (!empty($profile['_loaded']) ? 'true' : 'false') .
            ' fresh=' . (workerProfileIsFresh($profile) ? 'true' : 'false') .
            ' usable=' . (workerProfileIsUsable($profile) ? 'true' : 'false') .
            ' calibratedDiff=' . (isset($profile['calibratedDifficulty']) ? sprintf('%.8f', (float)$profile['calibratedDifficulty']) : '0.00000000') .
            ' observedIdealDiff=' . (isset($profile['observedIdealDifficulty']) ? sprintf('%.8f', (float)$profile['observedIdealDifficulty']) : '0.00000000') .
            ' safeStartDiff=' . (isset($profile['safeStartDifficulty']) ? sprintf('%.8f', (float)$profile['safeStartDifficulty']) : '0.00000000') .
            ' capApplied=' . (!empty($profile['difficultyCapApplied']) ? 'true' : 'false') .
            ' avgSubmitSeconds=' . (isset($profile['avgSubmitSeconds']) ? sprintf('%.2f', (float)$profile['avgSubmitSeconds']) : '0.00') .
            ' samples=' . (isset($profile['samples']) ? (int)$profile['samples'] : 0) .
            ' confidence=' . (isset($profile['confidence']) ? (int)$profile['confidence'] : 0) .
            ' shareDiffMultiplier=' . (!empty($profile['shareDiffMultiplier']) ? 'true' : 'false'));
    }

    return $profile;
}

function workerProfileClampDifficulty($difficulty) {
    $difficulty = (float)$difficulty;
    $min = (float)workerProfileConfigValue('minDifficulty', 0.0001);
    $max = (float)workerProfileConfigValue('maxDifficulty', 1000000.0);
    if ($min <= 0) {$min = 0.0001;}
    if ($max < $min) {$max = $min;}
    if ($difficulty < $min) {$difficulty = $min;}
    if ($difficulty > $max) {$difficulty = $max;}
    return $difficulty;
}

function workerProfileConfidenceFromSamples($samples) {
    $samples = (int)$samples;
    if ($samples >= 12) {return 3;}
    if ($samples >= 6) {return 2;}
    if ($samples >= 3) {return 1;}
    return 0;
}

function updateWorkerProfileFromSession($connectionId, $reason = 'submit', $force = false) {
    global $sessions;

    if (!workerProfilesEnabled() || !isset($sessions[$connectionId])) {
        return false;
    }

    $profile = isset($sessions[$connectionId]['workerProfile']) && is_array($sessions[$connectionId]['workerProfile']) ? $sessions[$connectionId]['workerProfile'] : null;
    if (!is_array($profile)) {
        return false;
    }

    $now = time();
    $writeMinSeconds = max(0, (int)workerProfileConfigValue('writeMinSeconds', 30));
    $lastWrite = isset($sessions[$connectionId]['workerProfileLastWriteAt']) ? (int)$sessions[$connectionId]['workerProfileLastWriteAt'] : 0;
    if (!$force && $lastWrite > 0 && ($now - $lastWrite) < $writeMinSeconds) {
        return false;
    }

    $intervalCount = isset($sessions[$connectionId]['submitIntervalCount']) ? (int)$sessions[$connectionId]['submitIntervalCount'] : 0;
    $lastSavedCount = isset($sessions[$connectionId]['workerProfileLastIntervalCount']) ? (int)$sessions[$connectionId]['workerProfileLastIntervalCount'] : 0;
    $delta = max(0, $intervalCount - $lastSavedCount);
    if (!$force && $delta <= 0 && empty($sessions[$connectionId]['validSubmitCount'])) {
        return false;
    }

    $oldSamples = isset($profile['samples']) ? (int)$profile['samples'] : 0;
    $samples = $oldSamples + $delta;
    if ($force && $samples === $oldSamples && !empty($sessions[$connectionId]['validSubmitCount'])) {
        $samples = max($samples, min((int)$sessions[$connectionId]['validSubmitCount'], 3));
    }

    $currentDiff = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : getConfiguredPoolTarget();
    $sessionAvg = isset($sessions[$connectionId]['submitIntervalAvg']) ? (float)$sessions[$connectionId]['submitIntervalAvg'] : 0.0;
    $target = max(1, (int)workerProfileConfigValue('targetSubmitSeconds', 60));
    $maxFactor = (float)workerProfileConfigValue('maxCalibrationFactor', 16.0);
    if ($maxFactor < 1.0) {$maxFactor = 1.0;}

    $existingIdeal = workerProfileRawStartDifficulty($profile);
    $observedIdeal = $currentDiff > 0 ? $currentDiff : $existingIdeal;
    if ($sessionAvg > 0 && $currentDiff > 0) {
        $estimate = $currentDiff * ((float)$target / $sessionAvg);
        $estimateMax = $currentDiff * $maxFactor;
        $estimateMin = ($maxFactor > 1.0) ? ($currentDiff / $maxFactor) : $currentDiff;
        if ($estimate > $estimateMax) {$estimate = $estimateMax;}
        if ($estimate < $estimateMin) {$estimate = $estimateMin;}
        $estimate = workerProfileClampDifficulty($estimate);
        $oldConfidence = isset($profile['confidence']) ? (int)$profile['confidence'] : 0;
        if ($existingIdeal > 0 && $oldConfidence >= 2) {
            $observedIdeal = ($existingIdeal * 0.70) + ($estimate * 0.30);
        } else {
            $observedIdeal = $estimate;
        }
    }
    $observedIdeal = workerProfileClampDifficulty($observedIdeal);
    $capApplied = false;
    $difficultyCap = 0.0;
    $difficultyCapNetwork = 0.0;
    $difficultyCapFraction = 0.0;
    $safeStart = workerProfileSafeStartDifficulty($observedIdeal, $capApplied, $difficultyCap, $difficultyCapNetwork, $difficultyCapFraction);

    $confidence = max(isset($profile['confidence']) ? (int)$profile['confidence'] : 0, workerProfileConfidenceFromSamples($samples));
    $profile['updatedAt'] = $now;
    $profile['lastSeenAt'] = $now;
    $profile['observedIdealDifficulty'] = $observedIdeal;
    $profile['safeStartDifficulty'] = $safeStart;
    $profile['calibratedDifficulty'] = $safeStart;
    $profile['difficultyCapApplied'] = $capApplied ? true : false;
    $profile['difficultyCap'] = $difficultyCap;
    $profile['difficultyCapNetwork'] = $difficultyCapNetwork;
    $profile['difficultyCapFraction'] = $difficultyCapFraction;
    $profile['avgSubmitSeconds'] = $sessionAvg;
    $profile['samples'] = $samples;
    $profile['confidence'] = $confidence;
    $profile['shareDiffMultiplier'] = !empty($sessions[$connectionId]['shareDiffMultiplier']);
    $profile['shareDiffMultiplierReason'] = isset($sessions[$connectionId]['shareDiffMultiplierReason']) ? (string)$sessions[$connectionId]['shareDiffMultiplierReason'] : '';
    $profile['lastUserAgent'] = isset($sessions[$connectionId]['subscriptionAgent']) ? (string)$sessions[$connectionId]['subscriptionAgent'] : '';
    $profile['lastWireDifficulty'] = isset($sessions[$connectionId]['lastWireDifficultySent']) ? (float)$sessions[$connectionId]['lastWireDifficultySent'] : 0.0;
    $profile['estimatedHashrateMhs'] = isset($sessions[$connectionId]['estimatedHashrateMhs']) ? (float)$sessions[$connectionId]['estimatedHashrateMhs'] : 0.0;

    if (saveWorkerProfile($profile)) {
        $sessions[$connectionId]['workerProfile'] = $profile;
        $sessions[$connectionId]['workerProfileLastWriteAt'] = $now;
        $sessions[$connectionId]['workerProfileLastIntervalCount'] = $intervalCount;
        logRuntime('WORKER_PROFILE_UPDATE connection=' . $connectionId .
            ' worker=' . (isset($profile['worker']) ? $profile['worker'] : '') .
            ' key=' . (isset($profile['workerKey']) ? $profile['workerKey'] : '-') .
            ' reason=' . $reason .
            ' calibratedDiff=' . sprintf('%.8f', (float)$profile['calibratedDifficulty']) .
            ' observedIdealDiff=' . sprintf('%.8f', (float)$profile['observedIdealDifficulty']) .
            ' safeStartDiff=' . sprintf('%.8f', (float)$profile['safeStartDifficulty']) .
            ' capApplied=' . (!empty($profile['difficultyCapApplied']) ? 'true' : 'false') .
            ' cap=' . sprintf('%.8f', (float)$profile['difficultyCap']) .
            ' avgSubmitSeconds=' . sprintf('%.2f', (float)$profile['avgSubmitSeconds']) .
            ' samples=' . (int)$profile['samples'] .
            ' confidence=' . (int)$profile['confidence'] .
            ' shareDiffMultiplier=' . (!empty($profile['shareDiffMultiplier']) ? 'true' : 'false') .
            ' estimatedHashrateMhs=' . sprintf('%.3f', (float)$profile['estimatedHashrateMhs']));
        return true;
    }

    return false;
}

function updateWorkerProfileShareDiffMultiplier($connectionId, $enabled, $reason) {
    global $sessions;
    if (!isset($sessions[$connectionId]) || empty($sessions[$connectionId]['workerProfile']) || !is_array($sessions[$connectionId]['workerProfile'])) {
        return false;
    }
    $sessions[$connectionId]['workerProfile']['shareDiffMultiplier'] = $enabled ? true : false;
    $sessions[$connectionId]['workerProfile']['shareDiffMultiplierReason'] = $reason;
    return updateWorkerProfileFromSession($connectionId, 'shareDiffMultiplier:' . $reason, true);
}

function rememberWorkerProfileAcceptedBlock($worker, $height, $source, $connectionId = 0) {
    global $sessions;

    if ($connectionId && isset($sessions[$connectionId]['workerProfile']) && is_array($sessions[$connectionId]['workerProfile'])) {
        $profile = $sessions[$connectionId]['workerProfile'];
    } else {
        $scriptPubKey = addressToScriptPubKey($worker);
        $identity = ['valid' => ($scriptPubKey !== false), 'publicKeyId' => ($scriptPubKey !== false ? $worker : ''), 'workerName' => $worker, 'scriptPubKey' => ($scriptPubKey !== false ? $scriptPubKey : '')];
        $profile = loadWorkerProfileForIdentity($identity);
    }

    if (!is_array($profile)) {
        return false;
    }

    $profile['updatedAt'] = time();
    $profile['lastSeenAt'] = time();
    $profile['acceptedBlocks'] = isset($profile['acceptedBlocks']) ? ((int)$profile['acceptedBlocks'] + 1) : 1;
    $profile['lastAcceptedBlockHeight'] = (int)$height;
    $profile['lastAcceptedBlockSource'] = $source;
    $ok = saveWorkerProfile($profile);
    if ($ok && $connectionId && isset($sessions[$connectionId])) {
        $sessions[$connectionId]['workerProfile'] = $profile;
        $sessions[$connectionId]['workerProfileLastWriteAt'] = time();
    }
    if ($ok) {
        logRuntime('WORKER_PROFILE_BLOCK worker=' . $worker .
            ' key=' . (isset($profile['workerKey']) ? $profile['workerKey'] : '-') .
            ' height=' . (int)$height .
            ' source=' . $source .
            ' acceptedBlocks=' . (isset($profile['acceptedBlocks']) ? (int)$profile['acceptedBlocks'] : 0));
    }
    return $ok;
}

function shareDiffMultiplierConfig() {
    global $config;
    return (isset($config['shareDiffMultiplier']) && is_array($config['shareDiffMultiplier'])) ? $config['shareDiffMultiplier'] : [];
}

function shareDiffMultiplierAllowedForCoin() {
    $cfg = shareDiffMultiplierConfig();
    if (empty($cfg['enabled'])) {
        return false;
    }

    $required = isset($cfg['algo']) ? strtolower((string)$cfg['algo']) : 'scrypt';
    if ($required === '' || $required === 'any' || $required === '*') {
        return true;
    }

    return currentCoinAlgo() === $required;
}

function shareDiffMultiplierFactor() {
    $cfg = shareDiffMultiplierConfig();
    $factor = isset($cfg['factor']) && is_numeric($cfg['factor']) ? (float)$cfg['factor'] : 65536.0;
    return $factor > 1.0 ? $factor : 1.0;
}

function shareDiffMultiplierAgentMatches($agent) {
    $cfg = shareDiffMultiplierConfig();
    $pattern = isset($cfg['autoAgentPattern']) ? (string)$cfg['autoAgentPattern'] : '/(cgminer|antminer|bitmain|miningrigrentals|mrr)/i';
    if ($pattern === '') {
        return false;
    }
    return is_string($agent) && $agent !== '' && @preg_match($pattern, $agent) === 1;
}

function setShareDiffMultiplierForConnection($connectionId, $enabled, $reason) {
    global $sessions, $workers;

    if (!isset($sessions[$connectionId])) {
        return false;
    }

    if ($enabled && !shareDiffMultiplierAllowedForCoin()) {
        return false;
    }

    $factor = $enabled ? shareDiffMultiplierFactor() : 1.0;
    $sessions[$connectionId]['shareDiffMultiplier'] = $enabled ? true : false;
    $sessions[$connectionId]['shareDiffMultiplierFactor'] = $factor;
    $sessions[$connectionId]['shareDiffMultiplierReason'] = $enabled ? $reason : '';

    $publicKeyId = getWorkerIdentityPublicKeyId($connectionId);
    if ($publicKeyId !== '') {
        if (!isset($workers[$publicKeyId]) || !is_array($workers[$publicKeyId])) {
            $workers[$publicKeyId] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
        }
        $workers[$publicKeyId]['shareDiffMultiplier'] = $enabled ? true : false;
        $workers[$publicKeyId]['shareDiffMultiplierFactor'] = $factor;
        $workers[$publicKeyId]['shareDiffMultiplierReason'] = $enabled ? $reason : '';
    }

    if ($reason !== 'workerProfile') {
        updateWorkerProfileShareDiffMultiplier($connectionId, $enabled, $reason);
    }

    logDebug('SHARE_DIFF_MULTIPLIER connection=' . $connectionId .
        ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
        ' enabled=' . ($enabled ? 'true' : 'false') .
        ' factor=' . sprintf('%.8f', $factor) .
        ' reason=' . $reason .
        ' algo=' . currentCoinAlgo());

    return true;
}

function applyRememberedShareDiffMultiplier($connectionId) {
    global $sessions, $workers;

    if (isset($sessions[$connectionId]['workerProfile']) && is_array($sessions[$connectionId]['workerProfile'])) {
        $profile = $sessions[$connectionId]['workerProfile'];
        if (!empty($profile['shareDiffMultiplier']) && workerProfileIsFresh($profile)) {
            return setShareDiffMultiplierForConnection($connectionId, true, 'workerProfile');
        }
    }

    $publicKeyId = getWorkerIdentityPublicKeyId($connectionId);
    if ($publicKeyId === '' || empty($workers[$publicKeyId]['shareDiffMultiplier'])) {
        return false;
    }

    return setShareDiffMultiplierForConnection($connectionId, true, 'rememberedWorker');
}

function getWireDifficultyForConnection($connectionId, $internalDifficulty) {
    global $sessions;

    $internalDifficulty = (float)$internalDifficulty;
    $factor = 1.0;
    if (isset($sessions[$connectionId]) && !empty($sessions[$connectionId]['shareDiffMultiplier'])) {
        $factor = isset($sessions[$connectionId]['shareDiffMultiplierFactor']) && is_numeric($sessions[$connectionId]['shareDiffMultiplierFactor'])
            ? (float)$sessions[$connectionId]['shareDiffMultiplierFactor']
            : shareDiffMultiplierFactor();
    }

    $out = $internalDifficulty * $factor;
    return $out > 0 ? $out : $internalDifficulty;
}

function makeSetDifficultyForConnection($connectionId, $internalDifficulty) {
    global $sessions;

    $wireDifficulty = getWireDifficultyForConnection($connectionId, $internalDifficulty);
    if (isset($sessions[$connectionId])) {
        $sessions[$connectionId]['lastWireDifficultySent'] = $wireDifficulty;
    }

    logDebug('SET_DIFFICULTY connection=' . $connectionId .
        ' internalDiff=' . sprintf('%.8f', (float)$internalDifficulty) .
        ' wireDiff=' . sprintf('%.8f', (float)$wireDifficulty) .
        ' multiplier=' . (isset($sessions[$connectionId]) && !empty($sessions[$connectionId]['shareDiffMultiplier']) ? 'true' : 'false') .
        ' factor=' . (isset($sessions[$connectionId]['shareDiffMultiplierFactor']) ? sprintf('%.8f', (float)$sessions[$connectionId]['shareDiffMultiplierFactor']) : '1.00000000'));

    return makeSetDifficulty($wireDifficulty);
}

function resetSubmitTimingEstimate($connectionId) {
    global $sessions;
    if (!isset($sessions[$connectionId])) {
        return;
    }
    $sessions[$connectionId]['recentSubmitTimes'] = [];
    $sessions[$connectionId]['submitIntervalCount'] = 0;
    $sessions[$connectionId]['submitIntervalTotal'] = 0;
    $sessions[$connectionId]['submitIntervalAvg'] = 0.0;
    $sessions[$connectionId]['estimatedHashrateMhs'] = 0.0;
    $sessions[$connectionId]['submitSilenceKickArmed'] = false;
}

function maybeAutoEnableShareDiffMultiplier($connectionId) {
    global $sessions, $config;

    if (!isset($sessions[$connectionId]) || !shareDiffMultiplierAllowedForCoin()) {
        return [];
    }
    if (!empty($sessions[$connectionId]['shareDiffMultiplier'])) {
        return [];
    }

    $cfg = shareDiffMultiplierConfig();
    if (empty($cfg['autoOnBurst'])) {
        return [];
    }

    $agent = isset($sessions[$connectionId]['subscriptionAgent']) ? $sessions[$connectionId]['subscriptionAgent'] : '';
    if (!shareDiffMultiplierAgentMatches($agent)) {
        return [];
    }

    $window = isset($cfg['burstWindowSeconds']) ? max(1, (int)$cfg['burstWindowSeconds']) : 30;
    $needed = isset($cfg['burstSubmitCount']) ? max(2, (int)$cfg['burstSubmitCount']) : 6;
    $recent = isset($sessions[$connectionId]['recentSubmitTimes']) && is_array($sessions[$connectionId]['recentSubmitTimes'])
        ? $sessions[$connectionId]['recentSubmitTimes']
        : [];
    $now = time();
    $recent = array_values(array_filter($recent, function($t) use ($now, $window) { return ($now - (int)$t) <= $window; }));
    $sessions[$connectionId]['recentSubmitTimes'] = $recent;

    if (count($recent) < $needed) {
        return [];
    }

    if (!setShareDiffMultiplierForConnection($connectionId, true, 'autoBurst')) {
        return [];
    }

    resetSubmitTimingEstimate($connectionId);
    $internal = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : getConfiguredPoolTarget();
    $sessions[$connectionId]['lastDifficultyChange'] = $now;

    $responses = [makeSetDifficultyForConnection($connectionId, $internal)];
    $notify = makeCurrentNotify($connectionId, false);
    if ($notify !== null) {
        $responses[] = $notify;
        $sessions[$connectionId]['lastNotify'] = $now;
    }

    return $responses;
}

function clampMinerSuggestedDifficulty($difficulty) {
    global $config;

    $difficulty = (float)$difficulty;

    $min = isset($config['vardiff']['minDifficulty']) ? (float)$config['vardiff']['minDifficulty'] : 0.0001;
    $max = isset($config['vardiff']['maxDifficulty']) ? (float)$config['vardiff']['maxDifficulty'] : 1000000.0;

    if ($difficulty < $min) {
        return $min;
    }
    if ($difficulty > $max) {
        return $max;
    }

    return $difficulty;
}

function handleClientGetVersion($connectionId, $request) {
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => 'CommunityCoins PHP Stratum',
            'error' => null,
        ]),
    ];
}

function handleMiningConfigure($connectionId, $request) {

    $params = isset($request['params']) ? $request['params'] : [];
    $extensions = isset($params[0]) && is_array($params[0]) ? $params[0] : [];

    $result = new stdClass();
    foreach ($extensions as $extension) {
        if (is_string($extension) && $extension !== '') {
            $result->{$extension} = false;
        }
    }

    logDebug('MINING_CONFIGURE connection=' . $connectionId .
        ' extensions=' . json_encode($extensions));

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => $result,
            'error' => null,
        ]),
    ];
}

function getCoinTargetBlockSeconds() {
    global $config;

    $candidates = [];
    if (isset($config['coin']['targetBlockSeconds'])) {
        $candidates[] = $config['coin']['targetBlockSeconds'];
    }
    if (isset($config['coin']['targetBlockTime'])) {
        $candidates[] = $config['coin']['targetBlockTime'];
    }
    foreach ($candidates as $value) {
        if (is_numeric($value) && (int)$value > 0) {
            return (int)$value;
        }
    }

    return 120;
}

function getAcceptedBlockCooldownSeconds() {
    global $config;

    $cfg = isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])
        ? $config['coreSubmitThrottle']
        : [];

    if (array_key_exists('acceptedBlockCooldownSeconds', $cfg)
        && $cfg['acceptedBlockCooldownSeconds'] !== null
        && $cfg['acceptedBlockCooldownSeconds'] !== '') {
        return max(0, (int)$cfg['acceptedBlockCooldownSeconds']);
    }

    return getCoinTargetBlockSeconds();
}

function getCoreThrottleWorkerKey($connectionId, $worker) {
    $worker = is_string($worker) ? trim($worker) : '';
    return $worker !== '' ? $worker : ('connection:' . $connectionId);
}

function getCoreThrottleJobPrevhash($job) {
    if (!is_array($job)) {
        return '';
    }
    foreach (['rpcPrev', 'rpcPrevhash', 'prevhash'] as $key) {
        if (isset($job[$key]) && $job[$key] !== '') {
            return strtolower((string)$job[$key]);
        }
    }
    return '';
}

function rememberAcceptedPrevhash($prevhash, $height, $worker, $now = null) {
    global $acceptedPrevhashes;

    $prevhash = strtolower(trim((string)$prevhash));
    if ($prevhash === '') {return;}
    if ($now === null) {$now = time();}

    $acceptedPrevhashes[$prevhash] = [
        'time' => (int)$now,
        'height' => is_numeric($height) ? (int)$height : 0,
        'worker' => (string)$worker,
    ];

    pruneAcceptedPrevhashes($now);
}

function pruneAcceptedPrevhashes($now = null) {
    global $acceptedPrevhashes;

    if ($now === null) {$now = time();}
    if (empty($acceptedPrevhashes) || !is_array($acceptedPrevhashes)) {return;}

    $ttl = getAcceptedBlockCooldownSeconds();
    if ($ttl <= 0) {$ttl = getCoinTargetBlockSeconds();}
    $ttl = max(60, (int)$ttl);

    foreach ($acceptedPrevhashes as $prevhash => $entry) {
        $age = $now - (isset($entry['time']) ? (int)$entry['time'] : 0);
        if ($age > $ttl) {unset($acceptedPrevhashes[$prevhash]);}
    }
}

function findAcceptedPrevhash($prevhash, $now = null) {
    global $acceptedPrevhashes;

    $prevhash = strtolower(trim((string)$prevhash));
    if ($prevhash === '') {return null;}
    if ($now === null) {$now = time();}

    pruneAcceptedPrevhashes($now);
    if (isset($acceptedPrevhashes[$prevhash]) && is_array($acceptedPrevhashes[$prevhash])) {
        return $acceptedPrevhashes[$prevhash];
    }
    return null;
}

function getCoreSubmitThrottleDecision($connectionId, $worker, $jobId, $job = null) {
    global $config, $workers;

    $cfg = isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])
        ? $config['coreSubmitThrottle']
        : [];

    $now = time();
    $workerKey = getCoreThrottleWorkerKey($connectionId, $worker);
    $acceptedCooldown = getAcceptedBlockCooldownSeconds();
    $submitPrevhash = getCoreThrottleJobPrevhash($job);
    $acceptedPrevhash = findAcceptedPrevhash($submitPrevhash, $now);
    $lastAcceptedPrevhash = $acceptedPrevhash !== null ? $submitPrevhash : '';

    if (!isset($workers[$workerKey]) || !is_array($workers[$workerKey])) {
        $workers[$workerKey] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
    }

    if ($acceptedPrevhash !== null) {
        $acceptedAt = isset($acceptedPrevhash['time']) ? (int)$acceptedPrevhash['time'] : 0;
        $age = $acceptedAt > 0 ? ($now - $acceptedAt) : 0;
        return [
            'throttle' => false,
            'stale' => true,
            'reason' => 'staleAfterAcceptedBlock',
            'remaining' => 0,
            'workerKey' => $workerKey,
            'acceptedCooldown' => $acceptedCooldown,
            'submitPrevhash' => $submitPrevhash,
            'lastAcceptedPrevhash' => $lastAcceptedPrevhash,
            'acceptedHeight' => isset($acceptedPrevhash['height']) ? (int)$acceptedPrevhash['height'] : 0,
            'acceptedBy' => isset($acceptedPrevhash['worker']) ? (string)$acceptedPrevhash['worker'] : '',
            'acceptedAge' => $age,
        ];
    }

    if (empty($cfg['enabled'])) {
        return ['throttle' => false, 'reason' => 'disabled', 'remaining' => 0, 'workerKey' => $workerKey, 'acceptedCooldown' => $acceptedCooldown, 'submitPrevhash' => $submitPrevhash, 'lastAcceptedPrevhash' => $lastAcceptedPrevhash];
    }

    // acceptedBlockCooldown has two distinct jobs:
    // 1) same-prevhash work after an accepted block is stale and was handled above;
    // 2) new-prevhash work from the same worker may still be paced until the
    //    configured block-target cooldown has elapsed.
    if ($acceptedCooldown > 0 && !empty($workers[$workerKey]['lastAcceptedBlockTime'])) {
        $acceptedAge = $now - (int)$workers[$workerKey]['lastAcceptedBlockTime'];
        if ($acceptedAge < $acceptedCooldown) {
            $workerAcceptedPrevhash = '';
            if (isset($workers[$workerKey]['lastAcceptedBlockPrevhash']) && $workers[$workerKey]['lastAcceptedBlockPrevhash'] !== '') {
                $workerAcceptedPrevhash = strtolower((string)$workers[$workerKey]['lastAcceptedBlockPrevhash']);
            }
            if ($submitPrevhash === '' || $workerAcceptedPrevhash === '' || $submitPrevhash !== $workerAcceptedPrevhash) {
                return [
                    'throttle' => true,
                    'reason' => 'acceptedBlockCooldown',
                    'remaining' => $acceptedCooldown - $acceptedAge,
                    'workerKey' => $workerKey,
                    'acceptedCooldown' => $acceptedCooldown,
                    'submitPrevhash' => $submitPrevhash,
                    'lastAcceptedPrevhash' => $workerAcceptedPrevhash,
                    'acceptedAge' => $acceptedAge,
                ];
            }
        }
    }

    $minInterval = isset($cfg['minSecondsBetweenCoreSubmits']) ? (int)$cfg['minSecondsBetweenCoreSubmits'] : 10;
    if ($minInterval > 0 && !empty($workers[$workerKey]['lastCoreSubmitTime'])) {
        $age = $now - (int)$workers[$workerKey]['lastCoreSubmitTime'];
        if ($age < $minInterval) {
            return [
                'throttle' => true,
                'reason' => 'coreSubmitCooldown',
                'remaining' => $minInterval - $age,
                'workerKey' => $workerKey,
                'acceptedCooldown' => $acceptedCooldown,
                'submitPrevhash' => $submitPrevhash,
                'lastAcceptedPrevhash' => $lastAcceptedPrevhash,
            ];
        }
    }

    return [
        'throttle' => false,
        'reason' => 'allowed',
        'remaining' => 0,
        'workerKey' => $workerKey,
        'acceptedCooldown' => $acceptedCooldown,
        'submitPrevhash' => $submitPrevhash,
        'lastAcceptedPrevhash' => $lastAcceptedPrevhash,
    ];
}

function rememberCoreSubmitResult($connectionId, $worker, $classification, $job = null) {
    global $workers;

    $workerKey = getCoreThrottleWorkerKey($connectionId, $worker);
    if (!isset($workers[$workerKey]) || !is_array($workers[$workerKey])) {
        $workers[$workerKey] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
    }

    $now = time();
    $workers[$workerKey]['lastCoreSubmitTime'] = $now;

    if ($classification === 'accepted') {
        $workers[$workerKey]['lastAcceptedBlockTime'] = $now;
        $prevhash = getCoreThrottleJobPrevhash($job);
        if ($prevhash !== '') {
            $workers[$workerKey]['lastAcceptedBlockPrevhash'] = $prevhash;
            rememberAcceptedPrevhash($prevhash, is_array($job) && isset($job['height']) ? (int)$job['height'] : 0, $worker, $now);
        }
        if (is_array($job) && isset($job['height'])) {
            $workers[$workerKey]['lastAcceptedBlockHeight'] = (int)$job['height'];
        }
    }
}

// Deferred Core-candidate recovery layer.
// FIFO policy: first throttled candidate is first flushed. This is cheaper and
// fairer than the former difficulty-priority sort. Log names keep the historical
// THROTTLE_FLUSH/THROTTLE_QUEUE vocabulary so existing monitors remain compatible.
function deferredCoreQueueConfig() {
    global $config;

    return (isset($config['throttleFlush']) && is_array($config['throttleFlush'])) ? $config['throttleFlush'] : [];
}

function deferredCoreQueueEnabled() {
    $cfg = deferredCoreQueueConfig();
    return !array_key_exists('enabled', $cfg) || !empty($cfg['enabled']);
}

function deferredCoreQueueAfterSeconds() {
    $cfg = deferredCoreQueueConfig();
    if (array_key_exists('afterSeconds', $cfg) && $cfg['afterSeconds'] !== null && $cfg['afterSeconds'] !== '' && is_numeric($cfg['afterSeconds'])) {
        return max(1, (int)$cfg['afterSeconds']);
    }
    return getCoinTargetBlockSeconds();
}

function deferredCoreQueueSpeedSeconds() {
    $cfg = deferredCoreQueueConfig();
    return isset($cfg['flushSpeed']) ? max(1, (int)$cfg['flushSpeed']) : 1;
}

function deferredCoreQueueMaxItems() {
    $cfg = deferredCoreQueueConfig();
    return isset($cfg['maxQueue']) ? max(1, (int)$cfg['maxQueue']) : 500;
}

function throttledSubmitDifficulty($connectionId, $result) {
    global $sessions, $config;

    if (isset($result['job']['assignedDifficulty'])) {
        return (float)$result['job']['assignedDifficulty'];
    }
    if (isset($sessions[$connectionId]['difficulty'])) {
        return (float)$sessions[$connectionId]['difficulty'];
    }
    return getConfiguredPoolTarget();
}

function rememberDeferredCoreCandidate($connectionId, $worker, $jobId, $result, $throttle, $ntime, $nonce) {
    global $deferredCoreCandidates, $template;

    if (!deferredCoreQueueEnabled()) {
        return;
    }
    if (empty($result['blockHex']) || empty($result['job']) || !is_array($result['job'])) {
        return;
    }

    $job = $result['job'];
    $now = time();
    $submitDiff = throttledSubmitDifficulty($connectionId, $result);
    $rpcPrevhash = isset($job['rpcPrev']) ? strtolower($job['rpcPrev']) : (isset($job['rpcPrevhash']) ? strtolower($job['rpcPrevhash']) : '');
    if ($rpcPrevhash === '' && isset($template['rpcPrevhash'])) {
        $rpcPrevhash = strtolower($template['rpcPrevhash']);
    }

    $item = [
        'queuedAt' => $now,
        'connectionId' => $connectionId,
        'worker' => $worker,
        'workerKey' => isset($throttle['workerKey']) ? $throttle['workerKey'] : getCoreThrottleWorkerKey($connectionId, $worker),
        'jobId' => $jobId,
        'height' => isset($job['height']) ? (int)$job['height'] : 0,
        'rpcPrevhash' => $rpcPrevhash,
        'stratumPrevhash' => isset($job['prevhash']) ? strtolower($job['prevhash']) : '',
        'blockHex' => $result['blockHex'],
        'submitDifficulty' => $submitDiff,
        'reason' => isset($throttle['reason']) ? $throttle['reason'] : 'core-throttled',
        'ntime' => $ntime,
        'nonce' => $nonce,
        'parentOeruHeight' => array_key_exists('parentOeruHeight', $job) ? $job['parentOeruHeight'] : null,
        'oeruMode' => isset($job['oeruMode']) ? $job['oeruMode'] : '',
    ];

    $deferredCoreCandidates[] = $item;
    miningStatAdd('throttleQueueAdded');
    trimDeferredCoreQueue();

    logRuntime('THROTTLE_QUEUE_ADD connection=' . $connectionId .
        ' worker=' . $worker .
        ' job=' . $jobId .
        ' reason=' . $item['reason'] .
        ' height=' . $item['height'] .
        ' submitDifficulty=' . sprintf('%.8f', $submitDiff) .
        ' queueSize=' . count($deferredCoreCandidates));
}


function logDeferredCoreQueueResolvedByWorker($items, $reason, $queueSize) {
    if (empty($items) || !is_array($items)) {
        return;
    }

    $byWorker = [];
    foreach ($items as $item) {
        $worker = isset($item['worker']) ? (string)$item['worker'] : '';
        if ($worker === '') {
            $worker = '-';
        }
        if (!isset($byWorker[$worker])) {
            $byWorker[$worker] = 0;
        }
        $byWorker[$worker]++;
    }

    foreach ($byWorker as $worker => $count) {
        logRuntime('THROTTLE_QUEUE_RESOLVED worker=' . $worker .
            ' reason=' . $reason .
            ' count=' . (int)$count .
            ' queueSize=' . (int)$queueSize);
    }
}


function trimDeferredCoreQueue() {
    global $deferredCoreCandidates;

    $maxQueue = deferredCoreQueueMaxItems();
    $count = count($deferredCoreCandidates);
    if ($count <= $maxQueue) {
        return;
    }

    $drop = $count - $maxQueue;
    $deferredCoreCandidates = array_slice($deferredCoreCandidates, 0, $maxQueue);
    miningStatAdd('throttleQueueTrimDropped', $drop);
    logRuntime('THROTTLE_QUEUE_TRIM policy=fifo droppedNewest=' . $drop . ' queueSize=' . count($deferredCoreCandidates));
}

function purgeDeferredCoreQueueForCurrentPrevhash() {
    global $deferredCoreCandidates, $template;

    if (empty($deferredCoreCandidates)) {
        return;
    }

    $currentPrev = isset($template['rpcPrevhash']) ? strtolower($template['rpcPrevhash']) : '';
    if ($currentPrev === '') {
        return;
    }

    $kept = [];
    $dropped = 0;
    $droppedItems = [];
    foreach ($deferredCoreCandidates as $item) {
        $itemPrev = isset($item['rpcPrevhash']) ? strtolower($item['rpcPrevhash']) : '';
        if ($itemPrev === $currentPrev) {
            $kept[] = $item;
        } else {
            $dropped++;
            $droppedItems[] = $item;
        }
    }

    if ($dropped > 0) {
        $deferredCoreCandidates = $kept;
        miningStatAdd('throttleQueueStalePurged', $dropped);
        logRuntime('THROTTLE_QUEUE_PURGE_STALE dropped=' . $dropped . ' queueSize=' . count($deferredCoreCandidates) . ' currentPrevhash=' . $currentPrev);
        logDeferredCoreQueueResolvedByWorker($droppedItems, 'stalePurged', count($deferredCoreCandidates));
    }
}

function clearDeferredCoreQueueForPrevhash($rpcPrevhash, $reason) {
    global $deferredCoreCandidates;

    $rpcPrevhash = strtolower((string)$rpcPrevhash);
    if ($rpcPrevhash === '' || empty($deferredCoreCandidates)) {
        return;
    }

    $kept = [];
    $dropped = 0;
    $droppedItems = [];
    foreach ($deferredCoreCandidates as $item) {
        $itemPrev = isset($item['rpcPrevhash']) ? strtolower($item['rpcPrevhash']) : '';
        if ($itemPrev === $rpcPrevhash) {
            $dropped++;
            $droppedItems[] = $item;
        } else {
            $kept[] = $item;
        }
    }
    if ($dropped > 0) {
        $deferredCoreCandidates = $kept;
        miningStatAdd('throttleQueueCleared', $dropped);
        logRuntime('THROTTLE_QUEUE_CLEAR prevhash=' . $rpcPrevhash . ' reason=' . $reason . ' dropped=' . $dropped . ' queueSize=' . count($deferredCoreCandidates));
        logDeferredCoreQueueResolvedByWorker($droppedItems, 'cleared_' . $reason, count($deferredCoreCandidates));
    }
}

function deferredCoreQueueCurrentBlockAge($now) {
    global $template;

    if (!empty($template['createdAt'])) {
        return $now - (int)$template['createdAt'];
    }
    return 0;
}

function popNextDeferredCoreCandidate() {
    global $deferredCoreCandidates;

    purgeDeferredCoreQueueForCurrentPrevhash();
    if (empty($deferredCoreCandidates)) {
        return null;
    }
    return array_shift($deferredCoreCandidates);
}

function flushDeferredCoreCandidatesIfDue() {
    global $deferredCoreCandidates, $deferredCoreQueueState, $template;

    if (!deferredCoreQueueEnabled() || empty($deferredCoreCandidates)) {
        return;
    }

    $now = time();
    purgeDeferredCoreQueueForCurrentPrevhash();
    if (empty($deferredCoreCandidates)) {
        return;
    }

    $afterSeconds = deferredCoreQueueAfterSeconds();
    $blockAge = deferredCoreQueueCurrentBlockAge($now);
    if ($blockAge < $afterSeconds) {
        return;
    }

    $nextFlushTime = isset($deferredCoreQueueState['nextFlushTime']) ? (int)$deferredCoreQueueState['nextFlushTime'] : 0;
    if ($nextFlushTime > 0 && $now < $nextFlushTime) {
        return;
    }

    $item = popNextDeferredCoreCandidate();
    if ($item === null) {
        return;
    }

    $submit = submitBlock($item['blockHex']);
    $classification = classifySubmitBlockResult($submit);
    $flushJobContext = [
        'height' => isset($item['height']) ? (int)$item['height'] : 0,
        'rpcPrevhash' => isset($item['rpcPrevhash']) ? $item['rpcPrevhash'] : '',
        'prevhash' => isset($item['stratumPrevhash']) ? $item['stratumPrevhash'] : '',
    ];
    rememberCoreSubmitResult(
        isset($item['connectionId']) ? $item['connectionId'] : 0,
        isset($item['worker']) ? $item['worker'] : '',
        $classification,
        $flushJobContext
    );
    maybeRequestTemplateRefreshAfterCoreResult($classification, $flushJobContext, 'throttleFlush', [
        'connection' => isset($item['connectionId']) ? $item['connectionId'] : 0,
        'worker' => isset($item['worker']) ? $item['worker'] : '',
        'job' => isset($item['jobId']) ? $item['jobId'] : '',
        'height' => isset($item['height']) ? (int)$item['height'] : 0,
    ]);
    miningStatAdd('throttleFlushSubmits');
    if ($classification === 'accepted') {
        miningStatAdd('throttleFlushAccepted');
    } elseif ($classification === 'high-hash') {
        miningStatAdd('throttleFlushHighHash');
    } elseif ($classification === 'stale') {
        miningStatAdd('throttleFlushStale');
    } elseif ($classification === 'duplicate') {
        miningStatAdd('throttleFlushDuplicate');
    } else {
        miningStatAdd('throttleFlushOther');
    }

    $coreResult = (isset($submit['result']) && $submit['result'] !== null) ? $submit['result'] : 'null';
    logRuntime('THROTTLE_FLUSH_SUBMIT connection=' . (isset($item['connectionId']) ? $item['connectionId'] : 0) .
        ' worker=' . (isset($item['worker']) ? $item['worker'] : '') .
        ' job=' . (isset($item['jobId']) ? $item['jobId'] : '') .
        ' height=' . (isset($item['height']) ? $item['height'] : 0) .
        ' blockAge=' . $blockAge .
        ' afterSeconds=' . $afterSeconds .
        ' submitDifficulty=' . (isset($item['submitDifficulty']) ? sprintf('%.8f', (float)$item['submitDifficulty']) : '0.00000000') .
        ' classification=' . $classification .
        ' coreResult=' . $coreResult .
        ' queueSize=' . count($deferredCoreCandidates));

    if ($classification === 'accepted') {
        logAchievement('ACHIEVEMENT ' . date('Y-m-d H:i:s', $now) .
            ' block=' . (isset($item['height']) ? $item['height'] : 0) .
            ' finder=' . (isset($item['worker']) ? $item['worker'] : '') .
            ' source=throttleFlush' .
            ' submittedJobDiff=' . (isset($item['submitDifficulty']) ? sprintf('%.8f', (float)$item['submitDifficulty']) : '0.00000000') .
            ' job=' . (isset($item['jobId']) ? $item['jobId'] : '') .
            ' ntime=' . (isset($item['ntime']) ? $item['ntime'] : '') .
            ' nonce=' . (isset($item['nonce']) ? $item['nonce'] : ''));
        rememberWorkerProfileAcceptedBlock(
            isset($item['worker']) ? $item['worker'] : '',
            isset($item['height']) ? (int)$item['height'] : 0,
            'throttleFlush',
            isset($item['connectionId']) ? (int)$item['connectionId'] : 0
        );
        $prev = isset($item['rpcPrevhash']) ? $item['rpcPrevhash'] : '';
        clearDeferredCoreQueueForPrevhash($prev, 'accepted');
    }

    $deferredCoreQueueState['nextFlushTime'] = $now + deferredCoreQueueSpeedSeconds();
}

function markValidSubmitActivity($connectionId, $jobDifficulty = null) {
    global $sessions;

    if (!isset($sessions[$connectionId])) {
        return;
    }

    $now = time();
    $lastSubmitTime = !empty($sessions[$connectionId]['lastSubmitTime']) ? (int)$sessions[$connectionId]['lastSubmitTime'] : 0;

    $sessions[$connectionId]['validSubmitCount'] = isset($sessions[$connectionId]['validSubmitCount'])
        ? ((int)$sessions[$connectionId]['validSubmitCount'] + 1)
        : 1;

    if ($lastSubmitTime > 0 && $now >= $lastSubmitTime) {
        $interval = max(0, $now - $lastSubmitTime);
        if ($interval > 0) {
            $sessions[$connectionId]['submitIntervalCount'] = isset($sessions[$connectionId]['submitIntervalCount']) ? ((int)$sessions[$connectionId]['submitIntervalCount'] + 1) : 1;
            $sessions[$connectionId]['submitIntervalTotal'] = isset($sessions[$connectionId]['submitIntervalTotal']) ? ((int)$sessions[$connectionId]['submitIntervalTotal'] + $interval) : $interval;
            $count = max(1, (int)$sessions[$connectionId]['submitIntervalCount']);
            $avg = (float)$sessions[$connectionId]['submitIntervalTotal'] / $count;
            $sessions[$connectionId]['submitIntervalAvg'] = $avg;

            $diff = ($jobDifficulty !== null && is_numeric($jobDifficulty)) ? (float)$jobDifficulty : (isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : getConfiguredPoolTarget());
            if ($avg > 0 && $diff > 0) {
                $sessions[$connectionId]['estimatedHashrateMhs'] = ($diff * 4294967296.0 / $avg) / 1000000.0;
            }
        }
    }

    $sessions[$connectionId]['lastSubmitTime'] = $now;

    $recent = isset($sessions[$connectionId]['recentSubmitTimes']) && is_array($sessions[$connectionId]['recentSubmitTimes']) ? $sessions[$connectionId]['recentSubmitTimes'] : [];
    $recent[] = $now;
    $cfg = shareDiffMultiplierConfig();
    $window = isset($cfg['burstWindowSeconds']) ? max(1, (int)$cfg['burstWindowSeconds']) : 30;
    $recent = array_values(array_filter($recent, function($t) use ($now, $window) { return ($now - (int)$t) <= $window; }));
    $sessions[$connectionId]['recentSubmitTimes'] = $recent;

    updateWorkerProfileFromSession($connectionId, 'submit', false);
}

function handleSubmit($connectionId, $request) {
    global $config, $sessions;
    $params = isset($request['params']) ? $request['params'] : [];

    if (count($params) < 5) {
        return [E(isset($request['id']) ? $request['id'] : null, 20, 'Invalid submit params')];
    }

    $worker = $params[0];
    $jobId = $params[1];
    $extranonce2 = $params[2];
    $ntime = $params[3];
    $nonce = $params[4];

    $difficultyResponses = [];

    if (!empty($config['vardiff']['testModeAcceptAllSubmits'])) {
        return array_merge([
            json_encode([
                'id' => isset($request['id']) ? $request['id'] : null,
                'result' => true,
                'error' => null,
            ]),
        ], $difficultyResponses);
    }

    $result = validateSubmittedWork($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce);

    if (empty($result['valid'])) {
        return [json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [23, isset($result['reason']) ? $result['reason'] : 'Invalid share', null],
        ])];
    }

    logHeaderEquivalence($connectionId, $worker, $jobId, $result, $ntime, $nonce);
    $jobDiffForActivity = isset($result['job']['assignedDifficulty']) ? (float)$result['job']['assignedDifficulty'] : null;
    markValidSubmitActivity($connectionId, $jobDiffForActivity);
    $difficultyResponses = array_merge($difficultyResponses, maybeAutoEnableShareDiffMultiplier($connectionId));

    $throttle = getCoreSubmitThrottleDecision($connectionId, $worker, $jobId, isset($result['job']) ? $result['job'] : null);

    if (!empty($throttle['stale'])) {
        $classification = 'stale';
        $submit = [
            'result' => null,
            'error' => [21, 'stale share', null],
            'stale' => true,
            'reason' => isset($throttle['reason']) ? $throttle['reason'] : 'stale',
        ];

        logDebug('SUBMITBLOCK_STALE connection=' . $connectionId .
            ' worker=' . $worker .
            ' workerKey=' . $throttle['workerKey'] .
            ' job=' . $jobId .
            ' reason=' . $submit['reason'] .
            ' submitPrevhash=' . (isset($throttle['submitPrevhash']) && $throttle['submitPrevhash'] !== '' ? substr($throttle['submitPrevhash'], 0, 12) : '-') .
            ' acceptedPrevhash=' . (isset($throttle['lastAcceptedPrevhash']) && $throttle['lastAcceptedPrevhash'] !== '' ? substr($throttle['lastAcceptedPrevhash'], 0, 12) : '-') .
            ' acceptedHeight=' . (isset($throttle['acceptedHeight']) ? (int)$throttle['acceptedHeight'] : 0) .
            ' acceptedBy=' . (isset($throttle['acceptedBy']) && $throttle['acceptedBy'] !== '' ? $throttle['acceptedBy'] : '-') .
            ' acceptedAge=' . (isset($throttle['acceptedAge']) ? (int)$throttle['acceptedAge'] : 0));

        recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce);

        return array_merge([json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [21, 'stale share', null],
        ])], $difficultyResponses);
    }

    if (!empty($throttle['throttle'])) {
        markVardiffThrottleSkip($connectionId, $jobId, isset($result['job']) ? $result['job'] : null, isset($throttle['reason']) ? $throttle['reason'] : 'core-throttled');
    } else {
        $difficultyResponses = array_merge($difficultyResponses, updateVardiffOnSubmit($connectionId, $jobId, isset($result['job']) ? $result['job'] : null));
    }
    if (!empty($throttle['throttle'])) {
        $classification = 'core-throttled';
        $submit = [
            'result' => null,
            'error' => null,
            'throttled' => true,
            'reason' => $throttle['reason'],
        ];

        logDebug(((isset($throttle['reason']) && $throttle['reason'] === 'coreSubmitCooldown') ? '[*1*] ' : '') . 'SUBMITBLOCK_THROTTLED connection=' . $connectionId .
            ' worker=' . $worker .
            ' workerKey=' . $throttle['workerKey'] .
            ' job=' . $jobId .
            ' reason=' . $throttle['reason'] .
            ' remaining=' . $throttle['remaining'] .
            ' acceptedCooldown=' . (isset($throttle['acceptedCooldown']) ? $throttle['acceptedCooldown'] : '?') .
            ' submitPrevhash=' . (isset($throttle['submitPrevhash']) && $throttle['submitPrevhash'] !== '' ? substr($throttle['submitPrevhash'], 0, 12) : '-') .
            ' lastAcceptedPrevhash=' . (isset($throttle['lastAcceptedPrevhash']) && $throttle['lastAcceptedPrevhash'] !== '' ? substr($throttle['lastAcceptedPrevhash'], 0, 12) : '-') .
            ' coinTargetSeconds=' . getCoinTargetBlockSeconds() .
            ' submittedJobDiff=' . (isset($sessions[$connectionId]['lastSubmittedJobDifficulty']) ? sprintf('%.8f', $sessions[$connectionId]['lastSubmittedJobDifficulty']) : '?') .
            ' jobAssignedDiff=' . (isset($result['job']['assignedDifficulty']) ? sprintf('%.8f', (float)$result['job']['assignedDifficulty']) : '?') .
            ' currentSessionDiff=' . (isset($sessions[$connectionId]['difficulty']) ? sprintf('%.8f', (float)$sessions[$connectionId]['difficulty']) : '?'));

        recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce);
        rememberDeferredCoreCandidate($connectionId, $worker, $jobId, $result, $throttle, $ntime, $nonce);

        return array_merge([json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ])], $difficultyResponses);
    }

    $submit = submitBlock($result['blockHex']);
    $classification = classifySubmitBlockResult($submit);
    rememberCoreSubmitResult($connectionId, $worker, $classification, isset($result['job']) ? $result['job'] : null);
    maybeRequestTemplateRefreshAfterCoreResult($classification, isset($result['job']) ? $result['job'] : null, 'directSubmit', [
        'connection' => $connectionId,
        'worker' => $worker,
        'job' => $jobId,
        'height' => isset($result['job']['height']) ? (int)$result['job']['height'] : 0,
    ]);

    recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce);

    if ($classification === 'accepted') {
        clearConnectionPenalty($connectionId);
    }

    if ($classification === 'other') {
        return [json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [23, 'submitblock reconstruction failed', null],
        ])];
    }

    if ($classification === 'stale') {
        return [json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [21, 'stale share', null],
        ])];
    }

    if ($classification === 'duplicate') {
        return [json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [22, 'duplicate block', null],
        ])];
    }

    return array_merge([json_encode([
        'id' => isset($request['id']) ? $request['id'] : null,
        'result' => true,
        'error' => null,
    ])], $difficultyResponses);
}

function connectionPenaltyConfigValue($key, $default) {
    global $config;

    if (isset($config['connectionPenalty']) && is_array($config['connectionPenalty']) && array_key_exists($key, $config['connectionPenalty'])) {
        return $config['connectionPenalty'][$key];
    }

    if (isset($config['ban']) && is_array($config['ban'])) {
        $legacyKey = $key === 'kickSeconds' ? 'banSeconds' : $key;
        if (array_key_exists($legacyKey, $config['ban'])) {
            return $config['ban'][$legacyKey];
        }
    }

    return $default;
}

function addConnectionPenalty($connectionId, $points, $reason) {
    global $sessions;

    if (!isset($sessions[$connectionId])) return;

    $now = time();
    $decaySeconds = max(1, (int)connectionPenaltyConfigValue('decaySeconds', 3600));
    $threshold = max(1, (int)connectionPenaltyConfigValue('threshold', 25));
    $kickSeconds = max(1, (int)connectionPenaltyConfigValue('kickSeconds', 3600));

    if ($now - $sessions[$connectionId]['penaltyScoreTime'] > $decaySeconds) {
        $sessions[$connectionId]['penaltyScore'] = 0;
    }

    $sessions[$connectionId]['penaltyScoreTime'] = $now;
    $sessions[$connectionId]['penaltyScore'] += $points;

    logDebug('CONNECTION_PENALTY connection=' . $connectionId . ' +' . $points . ' reason=' . $reason . ' total=' . $sessions[$connectionId]['penaltyScore'] . ' threshold=' . $threshold);

    if ($sessions[$connectionId]['penaltyScore'] >= $threshold) {
        $sessions[$connectionId]['penaltyUntil'] = $now + $kickSeconds;
        logRuntime('CONNECTION_KICK connection=' . $connectionId . ' reason=penaltyThreshold seconds=' . $kickSeconds . ' lastPenaltyReason=' . $reason . ' penaltyScore=' . $sessions[$connectionId]['penaltyScore']);
    }
}

function clearConnectionPenalty($connectionId) {
    global $sessions;

    if (!isset($sessions[$connectionId])) return;

    $sessions[$connectionId]['penaltyScore'] = 0;
    $sessions[$connectionId]['penaltyUntil'] = 0;
    $sessions[$connectionId]['penaltyScoreTime'] = time();

    logDebug('CONNECTION_PENALTY connection=' . $connectionId . ' cleared');
}

function isConnectionPenaltyActive($connectionId) {
    global $sessions;

    if (!isset($sessions[$connectionId])) {
        return false;
    }

    if (empty($sessions[$connectionId]['penaltyUntil'])) {
        return false;
    }

    if ($sessions[$connectionId]['penaltyUntil'] <= time()) {
        $sessions[$connectionId]['penaltyUntil'] = 0;
        return false;
    }

    return true;
}

function getInitialDifficultyForWorker($worker, $identity = null) {
    global $workers;

    if ($identity === null) {
        $scriptPubKey = addressToScriptPubKey($worker);
        $isValid = ($scriptPubKey !== false);
        $identity = [
            'valid' => $isValid,
            'publicKeyId' => $isValid ? $worker : '',
            'workerName' => $worker,
            'scriptPubKey' => $isValid ? $scriptPubKey : '',
        ];
    }

    $publicKeyId = (!empty($identity['valid']) && !empty($identity['publicKeyId'])) ? $identity['publicKeyId'] : '';
    $profile = (isset($identity['profile']) && is_array($identity['profile'])) ? $identity['profile'] : null;

    $base = getConfiguredPoolTarget();
    $reliefFactor = 4.0;
    $isValidWorker = ($publicKeyId !== '');
    $hasProfile = workerProfileIsUsable($profile);
    $profileRawDifficulty = $hasProfile ? workerProfileRawStartDifficulty($profile) : 0.0;
    $profileCapApplied = false;
    $profileCap = 0.0;
    $profileCapNetwork = 0.0;
    $profileCapFraction = 0.0;
    $profileDifficulty = $hasProfile ? workerProfileSafeStartDifficulty($profileRawDifficulty, $profileCapApplied, $profileCap, $profileCapNetwork, $profileCapFraction) : 0.0;
    $hasRemembered = ($isValidWorker && isset($workers[$publicKeyId]['difficulty']));
    $remembered = $hasRemembered ? (float)$workers[$publicKeyId]['difficulty'] : 0.0;
    $relieved = $hasRemembered ? ($remembered / $reliefFactor) : 0.0;
    $chosen = $base;
    $reason = 'base';

    if (!$isValidWorker) {
        $reason = 'invalidWorker';
    } elseif ($hasProfile) {
        $chosen = $profileDifficulty;
        $reason = 'workerProfile';
    } elseif (!$hasRemembered) {
        $reason = 'noRememberedDifficulty';
    } elseif ($relieved < $base) {
        $reason = 'relievedBelowBase';
    } else {
        $chosen = $relieved;
        $reason = 'rememberedRelieved';
    }

    logDebug('INITIAL_DIFF worker=' . $worker .
        ' publicKeyId=' . ($publicKeyId !== '' ? $publicKeyId : '-') .
        ' validPublicKey=' . ($isValidWorker ? 'yes' : 'no') .
        ' profileUsable=' . ($hasProfile ? 'yes' : 'no') .
        ' profileKey=' . (is_array($profile) && isset($profile['workerKey']) ? $profile['workerKey'] : '-') .
        ' profileConfidence=' . (is_array($profile) && isset($profile['confidence']) ? (int)$profile['confidence'] : 0) .
        ' profileAvgSubmitSeconds=' . (is_array($profile) && isset($profile['avgSubmitSeconds']) ? sprintf('%.2f', (float)$profile['avgSubmitSeconds']) : '0.00') .
        ' profileRawDifficulty=' . sprintf('%.8f', $profileRawDifficulty) .
        ' profileDifficulty=' . sprintf('%.8f', $profileDifficulty) .
        ' profileCap=' . sprintf('%.8f', $profileCap) .
        ' profileCapNetwork=' . sprintf('%.8f', $profileCapNetwork) .
        ' profileCapFraction=' . sprintf('%.8f', $profileCapFraction) .
        ' profileCapApplied=' . ($profileCapApplied ? 'true' : 'false') .
        ' remembered=' . sprintf('%.8f', $remembered) .
        ' reliefFactor=' . sprintf('%.8f', $reliefFactor) .
        ' relieved=' . sprintf('%.8f', $relieved) .
        ' base=' . sprintf('%.8f', $base) .
        ' chosen=' . sprintf('%.8f', $chosen) .
        ' reason=' . $reason);

    return $chosen;
}

function markVardiffThrottleSkip($connectionId, $submittedJobId = '', $submittedJob = null, $reason = 'core-throttled') {
    global $sessions, $config;

    if (!isset($sessions[$connectionId])) {
        return;
    }

    $now = time();
    $current = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : getConfiguredPoolTarget();
    $submittedDiff = $current;
    if (is_array($submittedJob) && isset($submittedJob['assignedDifficulty'])) {
        $submittedDiff = (float)$submittedJob['assignedDifficulty'];
    }

    $previousShareTime = !empty($sessions[$connectionId]['lastShareTime']) ? (int)$sessions[$connectionId]['lastShareTime'] : 0;
    $sessions[$connectionId]['shareCount']++;
    $sessions[$connectionId]['lastShareTime'] = $now;
    $sessions[$connectionId]['lastSubmittedJobDifficulty'] = $submittedDiff;
    $sessions[$connectionId]['lastNextSessionDifficulty'] = $current;
    $sessions[$connectionId]['lastVardiffInterval'] = 'throttle-skip';
    $sessions[$connectionId]['lastVardiffChanged'] = false;

    logDebug('VARDIFF_SKIP connection=' . $connectionId .
        ' reason=' . $reason .
        ' submittedJob=' . $submittedJobId .
        ' interval=' . ($previousShareTime > 0 ? ($now - $previousShareTime) : 'first') .
        ' submittedJobDiff=' . sprintf('%.8f', $submittedDiff) .
        ' currentSessionDiff=' . sprintf('%.8f', $current));
}

function updateVardiffOnSubmit($connectionId, $submittedJobId = '', $submittedJob = null) {
    global $sessions, $config, $template;

    if (empty($config['vardiff']['enabled']) || !isset($sessions[$connectionId])) {
        return [];
    }

    $now = time();
    $responses = [];
    $sessions[$connectionId]['shareCount']++;

    $current = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : getConfiguredPoolTarget();
    $submittedDiff = $current;
    if (is_array($submittedJob) && isset($submittedJob['assignedDifficulty'])) {
        $submittedDiff = (float)$submittedJob['assignedDifficulty'];
    }

    $sessions[$connectionId]['lastSubmittedJobDifficulty'] = $submittedDiff;
    $sessions[$connectionId]['lastNextSessionDifficulty'] = $current;
    $sessions[$connectionId]['lastVardiffInterval'] = null;
    $sessions[$connectionId]['lastVardiffChanged'] = false;

    $latestJobId = isset($sessions[$connectionId]['lastIssuedJobId']) ? $sessions[$connectionId]['lastIssuedJobId'] : '';
    if ($submittedJobId !== '' && $latestJobId !== '' && !isSameJobId($submittedJobId, $latestJobId)) {
        $sessions[$connectionId]['lastVardiffInterval'] = 'old-job';
        logDebug('VARDIFF_SKIP connection=' . $connectionId .
            ' reason=old_job' .
            ' submittedJob=' . $submittedJobId .
            ' latestJob=' . $latestJobId .
            ' submittedJobDiff=' . sprintf('%.8f', $submittedDiff) .
            ' currentSessionDiff=' . sprintf('%.8f', $current));
        return [];
    }

    if (empty($sessions[$connectionId]['lastShareTime'])) {
        $sessions[$connectionId]['lastShareTime'] = $now;
        logDebug('VARDIFF_SAMPLE connection=' . $connectionId .
            ' interval=first' .
            ' submittedJob=' . $submittedJobId .
            ' submittedJobDiff=' . sprintf('%.8f', $submittedDiff) .
            ' nextSessionDiff=' . sprintf('%.8f', $current));
        return [];
    }

    $interval = $now - $sessions[$connectionId]['lastShareTime'];
    $sessions[$connectionId]['lastShareTime'] = $now;
    $sessions[$connectionId]['lastVardiffInterval'] = $interval;

    $targetSeconds = isset($config['vardiff']['targetSeconds']) ? max(1, (int)$config['vardiff']['targetSeconds']) : 60;
    $factor = isset($config['vardiff']['factor']) ? (float)$config['vardiff']['factor'] : 1.5;
    if ($factor <= 1.0) {
        $factor = 1.5;
    }

    $new = $current;
    if ($interval < ($targetSeconds / 2.0)) {
        $new = $current * $factor;
    } elseif ($interval > ($targetSeconds * 2.0)) {
        $new = $current / $factor;
    }

    $min = isset($config['vardiff']['minDifficulty']) ? (float)$config['vardiff']['minDifficulty'] : 0.0001;
    $max = isset($config['vardiff']['maxDifficulty']) ? (float)$config['vardiff']['maxDifficulty'] : 1000000.0;
    if ($new < $min) {
        $new = $min;
    }
    if ($new > $max) {
        $new = $max;
    }

    $sessions[$connectionId]['lastNextSessionDifficulty'] = $new;
    $sessions[$connectionId]['lastVardiffChanged'] = ($new != $current);

    if ($new != $current) {
        $sessions[$connectionId]['difficulty'] = $new;
        rememberWorkerDifficulty($connectionId, $new, $now);
        $sessions[$connectionId]['lastDifficultyChange'] = $now;
        logDebug(($new > $current ? '[*3*] ' : '') . 'VARDIFF connection=' . $connectionId .
            ' rule=interval_vs_targetSeconds' .
            ' interval=' . $interval .
            ' targetSeconds=' . $targetSeconds .
            ' submittedJob=' . $submittedJobId .
            ' submittedJobDiff=' . sprintf('%.8f', $submittedDiff) .
            ' currentSessionDiff=' . sprintf('%.8f', $current) .
            ' nextSessionDiff=' . sprintf('%.8f', $new) .
            ' network=' . (isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0));
        $responses[] = makeSetDifficultyForConnection($connectionId, $new);
        $responses[] = makeCurrentNotify($connectionId, false);
    } else {
        logDebug('VARDIFF_SAMPLE connection=' . $connectionId .
            ' rule=interval_vs_targetSeconds' .
            ' interval=' . $interval .
            ' targetSeconds=' . $targetSeconds .
            ' submittedJob=' . $submittedJobId .
            ' submittedJobDiff=' . sprintf('%.8f', $submittedDiff) .
            ' nextSessionDiff=' . sprintf('%.8f', $new) .
            ' network=' . (isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0));
    }

    return $responses;
}

function getJobMapRpcPrevFromTemplate($activeTemplate) {
    if (!is_array($activeTemplate)) {return '';}
    if (!empty($activeTemplate['rpcPrevhash'])) {return strtolower((string)$activeTemplate['rpcPrevhash']);}
    if (!empty($activeTemplate['rpcPrev'])) {return strtolower((string)$activeTemplate['rpcPrev']);}
    if (!empty($activeTemplate['raw']['previousblockhash'])) {return strtolower((string)$activeTemplate['raw']['previousblockhash']);}
    return '';
}

function getJobMapRpcPrevFromJob($job) {
    if (!is_array($job)) {return '';}
    if (!empty($job['rpcPrev'])) {return strtolower((string)$job['rpcPrev']);}
    if (!empty($job['rpcPrevhash'])) {return strtolower((string)$job['rpcPrevhash']);}
    if (!empty($job['raw']['previousblockhash'])) {return strtolower((string)$job['raw']['previousblockhash']);}
    return '';
}

function rememberJob($job) {
    global $jobs;
    if (!is_array($job) || empty($job['jobId'])) {return false;}

    // A connection job is created from the current block template, but it is
    // issued later.  Do not keep the template creation time here: notify-time
    // age purging must measure the lifetime of the miner-visible job itself.
    $job['createdAt'] = time();

    $jobId = $job['jobId'];
    $jobs[$jobId] = $job;
    $rpcPrev = getJobMapRpcPrevFromJob($job);
    logDebug('JOBMAP_ADD job=' . $jobId .
        ' connection=' . (isset($job['connectionId']) ? (int)$job['connectionId'] : '-') .
        ' worker=' . (!empty($job['worker']) ? $job['worker'] : '-') .
        ' rpcPrev=' . ($rpcPrev !== '' ? $rpcPrev : '-') .
        ' size=' . count($jobs));
    return true;
}

function purgeJobMapForTemplate($activeTemplate = null) {
    global $jobs, $config;
    if (empty($jobs) || !is_array($jobs)) {return;}

    $now = time();
    $maxAge = isset($config['closeAfter']) ? max(600, (int)$config['closeAfter']) : 7200;
    $activeRpcPrev = getJobMapRpcPrevFromTemplate($activeTemplate);

    $removed = 0;
    $removedOld = 0;
    $removedPrev = 0;
    foreach ($jobs as $jobId => $job) {
        $jobCreatedAt = isset($job['createdAt']) ? (int)$job['createdAt'] : 0;
        $jobRpcPrev = getJobMapRpcPrevFromJob($job);
        $tooOld = ($jobCreatedAt > 0 && ($now - $jobCreatedAt) > $maxAge);

        // Only purge by previous-hash when the active RPC previous hash is
        // known.  If it is unknown, age-based cleanup is still safe, but a
        // prevhash purge would risk deleting valid miner-visible jobs.
        $wrongPrev = ($activeRpcPrev !== '' && $jobRpcPrev !== '' && $jobRpcPrev !== $activeRpcPrev);

        if ($tooOld || $wrongPrev) {
            unset($jobs[$jobId]);
            $removed++;
            if ($tooOld) {$removedOld++;}
            if ($wrongPrev) {$removedPrev++;}
        }
    }
    if ($removed > 0) {
        logDebug('JOBMAP_PURGE removed=' . $removed .
            ' old=' . $removedOld .
            ' wrongPrev=' . $removedPrev .
            ' remaining=' . count($jobs) .
            ' activeRpcPrev=' . ($activeRpcPrev !== '' ? $activeRpcPrev : '-') .
            ' maxAge=' . $maxAge);
    }
}

function findSubmitJob($connectionId, $worker, $jobId, &$job, &$reason) {
    global $jobs;
    $job = null;
    $reason = '';
    if (!isset($jobs[$jobId])) {
        logDebug('SUBMIT_JOB_REJECT connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId . ' reason=unknownJob');
        $reason = 'unknownJob';
        return false;
    }

    $candidate = $jobs[$jobId];
    if (isset($candidate['connectionId']) && (int)$candidate['connectionId'] !== (int)$connectionId) {
        logDebug('SUBMIT_JOB_REJECT connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId . ' jobConnection=' . (int)$candidate['connectionId'] . ' reason=jobConnectionMismatch');
        $reason = 'jobConnectionMismatch';
        return false;
    }
    if (isset($candidate['worker']) && (string)$candidate['worker'] !== '' && (string)$candidate['worker'] !== (string)$worker) {
        logDebug('SUBMIT_JOB_REJECT connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId . ' jobWorker=' . $candidate['worker'] . ' reason=jobWorkerMismatch');
        $reason = 'jobWorkerMismatch';
        return false;
    }
    $job = $candidate;
    return true;
}

function isSameJobId($a, $b) {
    return strtolower((string)$a) === strtolower((string)$b);
}

function getNetworkDifficulty() {
    $difficulty = daemonRpc('getdifficulty', []);

    if (is_array($difficulty)) {
        if (isset($difficulty['proof-of-work'])) {
            return (float)$difficulty['proof-of-work'];
        }
        if (isset($difficulty['proof-of-stake'])) {
            return (float)$difficulty['proof-of-stake'];
        }
        return 0;
    }

    return $difficulty === null ? 0 : (float)$difficulty;
}

function getNewExtranonce1() {
    global $stratum;
    $value = $stratum['nextExtranonce1'];
    $stratum['nextExtranonce1']++;
    return pack('N', $value);
}

function makeSetDifficulty($difficulty) {
    return json_encode([
        'id' => null,
        'method' => 'mining.set_difficulty',
        'params' => [$difficulty],
    ]);
}

function currentWorkNtimeHex($baseNtimeHex) {
    $base = 0;
    if (isHexString($baseNtimeHex) && strlen($baseNtimeHex) === 8) {
        $base = hexdec($baseNtimeHex);
    }

    $now = time();
    $ntime = $now > $base ? $now : $base;
    return sprintf('%08x', $ntime);
}

function buildConnectionJob($connectionId, $jobId = '') {
    global $template, $sessions;

    if (empty($template) || empty($template['prevhash'])) {
        return false;
    }

    $job = $template;

    $job['templateNtime'] = isset($job['ntime']) ? $job['ntime'] : '';
    $job['ntime'] = currentWorkNtimeHex($job['templateNtime']);

    if ($jobId !== '') {
        $job['jobId'] = $jobId;
        $job['coinbaseUniqueHex'] = bin2hex('job:' . $jobId);
    } else {
        $job['coinbaseUniqueHex'] = '';
    }

    $rewardScriptPubKey = getWorkerIdentityScriptPubKey($connectionId);
    if ($rewardScriptPubKey === '') {
        $rewardScriptPubKey = getRewardScriptPubKey();
    }
    if ($rewardScriptPubKey === '' || $rewardScriptPubKey === false) {
        return false;
    }

    if (!buildCoinbaseTransactionForJob($job, $rewardScriptPubKey)) {
        return false;
    }

    if (!buildMerkleBranchForJob($job)) {
        return false;
    }

    $job['connectionId'] = $connectionId;
    $job['worker'] = isset($GLOBALS['sessions'][$connectionId]['worker']) ? $GLOBALS['sessions'][$connectionId]['worker'] : '';
    $job['rpcPrev'] = isset($template['raw']['previousblockhash']) ? strtolower($template['raw']['previousblockhash']) : '';
    $job['stratumPrev'] = isset($job['prevhash']) ? strtolower($job['prevhash']) : '';

    return $job;
}

function makeCurrentNotify($connectionId, $cleanJobs) {
    global $template, $stratum;

    if (empty($template['jobId'])) {
        return null;
    }

    $jobId = dechex($stratum['nextJobId']);
    $stratum['nextJobId']++;

    $job = buildConnectionJob($connectionId, $jobId);
    if ($job === false) {
        return null;
    }

    $job['jobId'] = $jobId;

    $notifySession = isset($GLOBALS['sessions'][$connectionId]) ? $GLOBALS['sessions'][$connectionId] : [];
    $job['assignedDifficulty'] = isset($notifySession['difficulty'])
        ? (float)$notifySession['difficulty']
        : getConfiguredPoolTarget();

    purgeJobMapForTemplate($template);
    rememberJob($job);
    if (isset($GLOBALS['sessions'][$connectionId])) {
        $GLOBALS['sessions'][$connectionId]['lastIssuedJobId'] = $job['jobId'];
        $GLOBALS['sessions'][$connectionId]['lastFreshJobTime'] = time();
        $GLOBALS['sessions'][$connectionId]['lastIssuedOeruMode'] = isset($job['oeruMode']) ? $job['oeruMode'] : '';
        $GLOBALS['sessions'][$connectionId]['lastIssuedParentOeruHeight'] = isset($job['parentOeruHeight']) ? $job['parentOeruHeight'] : null;
    }

    $notifyPrevhash = reverseBytesInsideHex32Words($job['prevhash']);
    if ($notifyPrevhash === '') {
        logDebug('NOTIFY_FAIL connection=' . $connectionId . ' reason=bad_notify_prevhash internalPrevhash=' . (isset($job['prevhash']) ? $job['prevhash'] : ''));
        return null;
    }

    $session = isset($GLOBALS['sessions'][$connectionId]) ? $GLOBALS['sessions'][$connectionId] : [];
    debugHeaderLine('NOTIFY', [
        'connection' => $connectionId,
        'job' => $job['jobId'],
        'clean' => $cleanJobs ? 'true' : 'false',
        'jobAssignedDiff' => isset($job['assignedDifficulty']) ? sprintf('%.8f', $job['assignedDifficulty']) : '',
        'worker' => isset($job['worker']) ? $job['worker'] : '',
        'extranonce1' => isset($session['extranonce1']) ? bin2hex($session['extranonce1']) : '',
        'extranonce2Size' => isset($GLOBALS['config']['extranonce2Size']) ? $GLOBALS['config']['extranonce2Size'] : '',
        'rpcPrev' => isset($job['rpcPrev']) ? $job['rpcPrev'] : '',
        'internalPrevhash' => isset($job['prevhash']) ? $job['prevhash'] : '',
        'notifyPrevhash' => $notifyPrevhash,
        'version' => isset($job['version']) ? $job['version'] : '',
        'nbits' => isset($job['nbits']) ? $job['nbits'] : '',
        'ntime' => isset($job['ntime']) ? $job['ntime'] : '',
        'templateNtime' => isset($job['templateNtime']) ? $job['templateNtime'] : '',
        'coinb1' => isset($job['coinb1']) ? $job['coinb1'] : '',
        'coinb2' => isset($job['coinb2']) ? $job['coinb2'] : '',
        'merkleBranch' => isset($job['merkleBranch']) ? $job['merkleBranch'] : [],
        'coinbaseUniqueHex' => isset($job['coinbaseUniqueHex']) ? $job['coinbaseUniqueHex'] : '',
        'parentOeruHeight' => isset($job['parentOeruHeight']) ? ($job['parentOeruHeight'] === null ? '-' : $job['parentOeruHeight']) : '-',
        'oeruMode' => isset($job['oeruMode']) ? $job['oeruMode'] : '',
        'oeruOpReturn' => !empty($job['oeruOpReturnScript']) ? 'yes' : 'no',
        'oeruCertifiedAddress' => isset($job['oeruCertifiedAddress']) ? $job['oeruCertifiedAddress'] : '',
    ]);

    return json_encode([
        'id' => null,
        'method' => 'mining.notify',
        'params' => [
            $job['jobId'],
            $notifyPrevhash,
            $job['coinb1'],
            $job['coinb2'],
            $job['merkleBranch'],
            $job['version'],
            $job['nbits'],
            $job['ntime'],
            $cleanJobs ? true : false,
        ],
    ]);
}

function sendWork($sock, $connectionId, $reason, $cleanJobs) {
    global $sessions;

    $notify = makeCurrentNotify($connectionId, $cleanJobs);
    if ($notify === null) {
        logDebug('WORK_SEND_FAIL connection=' . $connectionId . ' reason=' . $reason . ' detail=makeCurrentNotify_null');
        return false;
    }
    if (!writeMinerLine($sock, $connectionId, $notify)) {
        logDebug('WORK_SEND_FAIL connection=' . $connectionId . ' reason=' . $reason . ' detail=write_failed bytes=' . strlen($notify));
        return false;
    }
    if (isset($sessions[$connectionId])) {
        $sessions[$connectionId]['lastNotify'] = time();
        $internalDiff = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : 0.0;
        $wireDiff = getWireDifficultyForConnection($connectionId, $internalDiff);
        logRuntime('WORK_SENT connection=' . $connectionId .
            ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '-') .
            ' job=' . (isset($sessions[$connectionId]['lastIssuedJobId']) ? $sessions[$connectionId]['lastIssuedJobId'] : '-') .
            ' reason=' . $reason .
            ' cleanJobs=' . ($cleanJobs ? 'true' : 'false') .
            ' internalDiff=' . sprintf('%.8f', $internalDiff) .
            ' wireDiff=' . sprintf('%.8f', $wireDiff) .
            ' shareDiffMultiplier=' . (!empty($sessions[$connectionId]['shareDiffMultiplier']) ? 'true' : 'false'));
    }
    @fflush($sock);
    return true;
}

function logDirPath() {
    $base = defined('ROOT') ? ROOT : (__DIR__ . DIRECTORY_SEPARATOR);
    $dir = $base . 'logs';

    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    if (is_dir($dir) && is_writable($dir)) {
        return $dir . DIRECTORY_SEPARATOR;
    }

    return $base;
}

function logFilePath($filename) {
    return logDirPath() . $filename;
}

function miningStatsPath() {
    return logFilePath('mining_stats.log');
}

function miningEventsPath() {
    return logFilePath('mining_events.log');
}

function achievementsPath() {
    return logFilePath('achievements.log');
}

function appendLogLine($path, $message) {
    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "
")) {
        $extra = "
";
    }
    file_put_contents($path, $message . $extra, FILE_APPEND);
}

function stratumWireLogEnabled() {
    global $config;
    return !empty($config['stratumWireLog']) && is_array($config['stratumWireLog']) && !empty($config['stratumWireLog']['enabled']);
}

function stratumWireLogDir() {
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir . DIRECTORY_SEPARATOR;
}

function stratumWireSafeName($name) {
    $name = trim((string)$name);
    if ($name === '') {
        $name = 'unknown';
    }
    $safe = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $name);
    $safe = trim($safe, '._-');
    return $safe === '' ? 'unknown' : $safe;
}

function stratumWireWorkerName($connectionId, $line = null) {
    global $sessions;

    if ($line !== null) {
        $request = json_decode($line, true);
        if (is_array($request)
            && isset($request['method'])
            && $request['method'] === 'mining.authorize'
            && isset($request['params']) && is_array($request['params'])
            && isset($request['params'][0]) && is_string($request['params'][0])
            && $request['params'][0] !== '') {
            return $request['params'][0];
        }
    }

    if (isset($sessions[$connectionId]['worker']) && is_string($sessions[$connectionId]['worker']) && $sessions[$connectionId]['worker'] !== '') {
        return $sessions[$connectionId]['worker'];
    }

    return 'connection-0';
}

function stratumWireTimestamp() {
    $mt = microtime(true);
    $sec = (int)$mt;
    $usec = (int)(($mt - $sec) * 1000000);
    return date('Y-m-d H:i:s', $sec) . sprintf('.%06d', $usec);
}

function stratumWireSanitizeJsonLine($line) {
    $request = json_decode($line, true);
    if (is_array($request)
        && isset($request['method'])
        && $request['method'] === 'mining.authorize'
        && isset($request['params'])
        && is_array($request['params'])
        && array_key_exists(1, $request['params'])) {
        $request['params'][1] = '***';
        $encoded = json_encode($request);
        if ($encoded !== false) {
            return $encoded;
        }
    }
    return $line;
}

function stratumWireLogLine($connectionId, $direction, $line, $workerName = null) {
    if (!stratumWireLogEnabled()) {
        return;
    }

    if ($workerName === null || $workerName === '') {
        $workerName = stratumWireWorkerName($connectionId, $line);
    }

    $path = stratumWireLogDir() . stratumWireSafeName($workerName) . '.log';
    $payload = str_replace(["\r", "\n"], ['\\r', '\\n'], $line);
    $entry = stratumWireTimestamp() . ' cid=' . $connectionId . ' ' . $direction . ' ' . $payload . "\n";
    @file_put_contents($path, $entry, FILE_APPEND);
}

function stratumWireLogClient($connectionId, $line) {
    stratumWireLogLine($connectionId, 'C>S', stratumWireSanitizeJsonLine($line), stratumWireWorkerName($connectionId, $line));
}

function stratumWireLogServer($connectionId, $line) {
    stratumWireLogLine($connectionId, 'S>C', $line);
}

function stratumWireLogEvent($connectionId, $message) {
    stratumWireLogLine($connectionId, 'EVENT', $message);
}

function writeMinerLine($sock, $connectionId, $line) {
    stratumWireLogServer($connectionId, $line);
    $written = @fwrite($sock, $line . "\n");
    return !($written === false || $written === 0);
}

function logMiningStatsLine($message) {
    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    appendLogLine(miningStatsPath(), $message);
}

function logMiningEvent($message) {
    appendLogLine(miningEventsPath(), $message);
}

function logAchievement($message) {
    appendLogLine(achievementsPath(), $message);
}

function miningStatAdd($key, $amount = 1) {
    global $miningStats;

    if (!isset($miningStats[$key]) || !is_numeric($miningStats[$key])) {
        $miningStats[$key] = 0;
    }
    $miningStats[$key] += $amount;
}

function miningStatGet($key, $default = 0) {
    global $miningStats;

    if (!isset($miningStats[$key]) || !is_numeric($miningStats[$key])) {
        return $default;
    }
    return $miningStats[$key];
}

function miningStatSnapshotKey($key) {
    return 'lastSummary' . strtoupper(substr($key, 0, 1)) . substr($key, 1);
}

function miningStatInterval($key) {
    global $miningStats;

    $current = miningStatGet($key, 0);
    $snapshotKey = miningStatSnapshotKey($key);
    $previous = isset($miningStats[$snapshotKey]) && is_numeric($miningStats[$snapshotKey]) ? $miningStats[$snapshotKey] : 0;
    return $current - $previous;
}

function miningStatSnapshot($key) {
    global $miningStats;

    $miningStats[miningStatSnapshotKey($key)] = miningStatGet($key, 0);
}

function miningStatSnapshotMany($keys) {
    foreach ($keys as $key) {
        miningStatSnapshot($key);
    }
}

function recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce) {
    global $miningStats, $sessions;

    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    $now = time();

    if (!empty($miningStats['lastSubmitAt'])) {
        $submitGap = $now - (int)$miningStats['lastSubmitAt'];
        if ($submitGap > miningStatGet('intervalMaxSubmitGap', 0)) {
            $miningStats['intervalMaxSubmitGap'] = $submitGap;
        }
    }
    $miningStats['lastSubmitAt'] = $now;

    if (empty($miningStats['startTime'])) {
        $miningStats['startTime'] = $now;
        $miningStats['lastSummaryTime'] = $now;
    }

    $submittedJobDiff = 0.0;
    $nextSessionDiff = 0.0;
    $vardiffInterval = 'unknown';

    if (isset($result['job']['assignedDifficulty'])) {
        $submittedJobDiff = (float)$result['job']['assignedDifficulty'];
    } elseif (isset($sessions[$connectionId]['lastSubmittedJobDifficulty'])) {
        $submittedJobDiff = (float)$sessions[$connectionId]['lastSubmittedJobDifficulty'];
    } elseif (isset($sessions[$connectionId]['difficulty'])) {
        $submittedJobDiff = (float)$sessions[$connectionId]['difficulty'];
    }

    if (isset($sessions[$connectionId]['lastNextSessionDifficulty'])) {
        $nextSessionDiff = (float)$sessions[$connectionId]['lastNextSessionDifficulty'];
    } elseif (isset($sessions[$connectionId]['difficulty'])) {
        $nextSessionDiff = (float)$sessions[$connectionId]['difficulty'];
    }

    if (array_key_exists('lastVardiffInterval', $sessions[$connectionId])) {
        $vardiffInterval = ($sessions[$connectionId]['lastVardiffInterval'] === null) ? 'first' : $sessions[$connectionId]['lastVardiffInterval'];
    }

    $netDiff = 0.0;
    if (isset($result['job']['networkDifficulty'])) {
        $netDiff = (float)$result['job']['networkDifficulty'];
    } elseif (isset($GLOBALS['template']['networkDifficulty'])) {
        $netDiff = (float)$GLOBALS['template']['networkDifficulty'];
    }

    $miningStats['total']++;

    if ($classification === 'high-hash') {
        $miningStats['highHash']++;
    } elseif ($classification === 'accepted') {
        $miningStats['accepted']++;
    } elseif ($classification === 'stale') {
        $miningStats['stale']++;
        $staleReason = isset($submit['reason']) ? (string)$submit['reason'] : '';
        if ($staleReason === 'staleAfterAcceptedBlock') {
            miningStatAdd('staleAfterAcceptedBlock');
        }
    } elseif ($classification === 'duplicate') {
        $miningStats['duplicate']++;
    } elseif ($classification === 'core-throttled') {
        $miningStats['coreThrottled']++;
        $throttleReason = isset($submit['reason']) ? (string)$submit['reason'] : '';
        if ($throttleReason === 'acceptedBlockCooldown') {
            miningStatAdd('coreThrottledAcceptedBlockCooldown');
        } elseif ($throttleReason === 'coreSubmitCooldown') {
            miningStatAdd('coreThrottledCoreSubmitCooldown');
        } else {
            miningStatAdd('coreThrottledOther');
        }
    } else {
        $miningStats['other']++;
    }

    if ($submittedJobDiff > 0) {
        $miningStats['workDiffSum'] += $submittedJobDiff;
    }

    $elapsed = max(1, $now - $miningStats['startTime']);

    $coreResult = (isset($submit['result']) && $submit['result'] !== null) ? $submit['result'] : 'null';
    $blockBytes = isset($result['blockHex']) ? (strlen($result['blockHex']) / 2) : 0;
    $height = isset($result['job']['height']) ? $result['job']['height'] : 0;
    $coinbaseHash = isset($result['coinbaseHash']) ? $result['coinbaseHash'] : '';
    $merkleRoot = isset($result['merkleRoot']) ? $result['merkleRoot'] : '';
    $prevhashStratum = isset($result['job']['prevhash']) ? $result['job']['prevhash'] : '';
    $prevhashRpc = isset($result['job']['rpcPrev']) ? $result['job']['rpcPrev'] : '';

    $eventLine = 'EVENT ' . date('Y-m-d H:i:s', $now) .
        ' connection=' . $connectionId .
        ' worker=' . $worker .
        ' job=' . $jobId .
        ' height=' . $height .
        ' submittedJobDiff=' . sprintf('%.8f', $submittedJobDiff) .
        ' jobAssignedDiff=' . (isset($result['job']['assignedDifficulty']) ? sprintf('%.8f', (float)$result['job']['assignedDifficulty']) : '?') .
        ' nextSessionDiff=' . sprintf('%.8f', $nextSessionDiff) .
        ' vardiffInterval=' . $vardiffInterval .
        ' netDiff=' . sprintf('%.8f', $netDiff) .
        ' classification=' . $classification .
        ' reason=' . (isset($submit['reason']) ? $submit['reason'] : '-') .
        ' coreResult=' . $coreResult .
        ' blockBytes=' . $blockBytes .
        ' ntime=' . $ntime .
        ' nonce=' . $nonce .
        ' coinbaseHash=' . $coinbaseHash .
        ' merkleRoot=' . $merkleRoot .
        ' prevhashStratum=' . $prevhashStratum .
        ' prevhashRpc=' . $prevhashRpc;

    logMiningEvent($eventLine);

    if ($classification === 'accepted') {
        logAchievement('ACHIEVEMENT ' . date('Y-m-d H:i:s', $now) .
            ' block=' . $height .
            ' finder=' . $worker .
            ' difficulty=' . sprintf('%.8f', $netDiff) .
            ' submittedJobDiff=' . sprintf('%.8f', $submittedJobDiff) .
            ' job=' . $jobId .
            ' ntime=' . $ntime .
            ' nonce=' . $nonce .
            ' blockBytes=' . $blockBytes);
        rememberWorkerProfileAcceptedBlock($worker, $height, 'direct', $connectionId);
    }

    maybeWriteMiningSummary($now, 'submit');
}

function maybeWriteMiningSummary($now = null, $trigger = 'timer') {
    global $miningStats, $deferredCoreCandidates, $template, $config;

    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    if ($now === null) {
        $now = time();
    }

    if (empty($miningStats['startTime'])) {
        $miningStats['startTime'] = $now;
    }
    if (empty($miningStats['lastSummaryTime'])) {
        $miningStats['lastSummaryTime'] = $now;
        return;
    }

    $summarySeconds = defined('DEBUG_2_SUMMARY_SECONDS') ? DEBUG_2_SUMMARY_SECONDS : 300;
    if (($now - $miningStats['lastSummaryTime']) < $summarySeconds) {
        return;
    }

    $intervalElapsed = max(1, $now - $miningStats['lastSummaryTime']);
    $intervalSubmits = $miningStats['total'] - (isset($miningStats['lastSummaryTotal']) ? $miningStats['lastSummaryTotal'] : 0);
    $intervalAccepted = $miningStats['accepted'] - (isset($miningStats['lastSummaryAccepted']) ? $miningStats['lastSummaryAccepted'] : 0);
    $intervalHighHash = $miningStats['highHash'] - (isset($miningStats['lastSummaryHighHash']) ? $miningStats['lastSummaryHighHash'] : 0);
    $intervalStale = $miningStats['stale'] - (isset($miningStats['lastSummaryStale']) ? $miningStats['lastSummaryStale'] : 0);
    $intervalCoreThrottled = $miningStats['coreThrottled'] - (isset($miningStats['lastSummaryCoreThrottled']) ? $miningStats['lastSummaryCoreThrottled'] : 0);
    $intervalAssignedDiffSum = $miningStats['workDiffSum'] - (isset($miningStats['lastSummaryWorkDiffSum']) ? $miningStats['lastSummaryWorkDiffSum'] : 0.0);
    $intervalNominalHashrate = ($intervalAssignedDiffSum > 0) ? (($intervalAssignedDiffSum * 4294967296) / $intervalElapsed) : 0.0;
    $intervalNominalMHs = $intervalNominalHashrate / 1000000;
    $intervalAvgSubmitTime = ($intervalSubmits > 0) ? ($intervalElapsed / $intervalSubmits) : 0.0;
    $activeWorkers = countActiveWorkers();

    $monitorKeys = [
        'coreThrottledAcceptedBlockCooldown',
        'coreThrottledCoreSubmitCooldown',
        'coreThrottledOther',
        'staleAfterAcceptedBlock',
        'throttleQueueAdded',
        'throttleQueueTrimDropped',
        'throttleQueueStalePurged',
        'throttleQueueCleared',
        'throttleFlushSubmits',
        'throttleFlushAccepted',
        'throttleFlushHighHash',
        'throttleFlushStale',
        'throttleFlushDuplicate',
        'throttleFlushOther',
    ];

    $intervalCoreThrottledAcceptedBlockCooldown = miningStatInterval('coreThrottledAcceptedBlockCooldown');
    $intervalCoreThrottledCoreSubmitCooldown = miningStatInterval('coreThrottledCoreSubmitCooldown');
    $intervalCoreThrottledOther = miningStatInterval('coreThrottledOther');
    $intervalStaleAfterAcceptedBlock = miningStatInterval('staleAfterAcceptedBlock');
    $intervalCoreSubmits = $intervalSubmits - $intervalCoreThrottled - $intervalStaleAfterAcceptedBlock;
    if ($intervalCoreSubmits < 0) {
        $intervalCoreSubmits = 0;
    }
    $intervalThrottleQueueAdded = miningStatInterval('throttleQueueAdded');
    $intervalThrottleQueueTrimDropped = miningStatInterval('throttleQueueTrimDropped');
    $intervalThrottleQueueStalePurged = miningStatInterval('throttleQueueStalePurged');
    $intervalThrottleQueueCleared = miningStatInterval('throttleQueueCleared');
    $intervalThrottleFlushSubmits = miningStatInterval('throttleFlushSubmits');
    $intervalThrottleFlushAccepted = miningStatInterval('throttleFlushAccepted');
    $intervalThrottleFlushHighHash = miningStatInterval('throttleFlushHighHash');
    $intervalThrottleFlushStale = miningStatInterval('throttleFlushStale');
    $intervalThrottleFlushDuplicate = miningStatInterval('throttleFlushDuplicate');
    $intervalThrottleFlushOther = miningStatInterval('throttleFlushOther');
    $lastSubmitAge = !empty($miningStats['lastSubmitAt']) ? ($now - (int)$miningStats['lastSubmitAt']) : -1;
    $intervalMaxSubmitGap = miningStatGet('intervalMaxSubmitGap', 0);
    $throttleQueueSize = is_array($deferredCoreCandidates) ? count($deferredCoreCandidates) : 0;
    $blockHeight = isset($template['height']) ? (int)$template['height'] : 0;
    $blockAge = !empty($template['createdAt']) ? ($now - (int)$template['createdAt']) : 0;
    $oeruMode = isset($template['oeruMode']) ? $template['oeruMode'] : '';
    $parentOeruHeight = array_key_exists('parentOeruHeight', $template) && $template['parentOeruHeight'] !== null ? $template['parentOeruHeight'] : '-';
    $networkDifficulty = isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0.0;
    $effectivePoolTarget = getConfiguredPoolTarget();
    $poolTargetMode = isset($config['poolTargetMode']) ? $config['poolTargetMode'] : (isManualPoolTarget() ? 'manual' : 'auto');

    logMiningStatsLine(date('Y-m-d H:i:s', $now) .
        ' SUMMARY' .
        ' trigger=' . $trigger .
        ' intervalElapsed=' . $intervalElapsed .
        ' intervalSubmits=' . $intervalSubmits .
        ' intervalCoreSubmits=' . $intervalCoreSubmits .
        ' intervalCoreThrottled=' . $intervalCoreThrottled .
        ' intervalAccepted=' . $intervalAccepted .
        ' intervalHighHash=' . $intervalHighHash .
        ' intervalStale=' . $intervalStale .
        ' intervalStaleAfterAcceptedBlock=' . $intervalStaleAfterAcceptedBlock .
        ' intervalAssignedDiffSum=' . sprintf('%.8f', $intervalAssignedDiffSum) .
        ' intervalNominalMHs=' . sprintf('%.6f', $intervalNominalMHs) .
        ' intervalAvgSubmitTime=' . sprintf('%.2f', $intervalAvgSubmitTime) .
        ' activeWorkers=' . $activeWorkers .
        ' networkDifficulty=' . sprintf('%.8f', $networkDifficulty) .
        ' poolTarget=' . sprintf('%.8f', $effectivePoolTarget) .
        ' poolTargetMode=' . $poolTargetMode .
        ' blockHeight=' . $blockHeight .
        ' blockAge=' . $blockAge .
        ' oeruMode=' . $oeruMode .
        ' parentOeruHeight=' . $parentOeruHeight .
        ' lastSubmitAge=' . $lastSubmitAge .
        ' intervalMaxSubmitGap=' . $intervalMaxSubmitGap .
        ' throttleQueueSize=' . $throttleQueueSize .
        ' intervalCoreThrottledAcceptedBlockCooldown=' . $intervalCoreThrottledAcceptedBlockCooldown .
        ' intervalCoreThrottledCoreSubmitCooldown=' . $intervalCoreThrottledCoreSubmitCooldown .
        ' intervalCoreThrottledOther=' . $intervalCoreThrottledOther .
        ' intervalThrottleQueueAdded=' . $intervalThrottleQueueAdded .
        ' intervalThrottleQueueTrimDropped=' . $intervalThrottleQueueTrimDropped .
        ' intervalThrottleQueueStalePurged=' . $intervalThrottleQueueStalePurged .
        ' intervalThrottleQueueCleared=' . $intervalThrottleQueueCleared .
        ' intervalThrottleFlushSubmits=' . $intervalThrottleFlushSubmits .
        ' intervalThrottleFlushAccepted=' . $intervalThrottleFlushAccepted .
        ' intervalThrottleFlushHighHash=' . $intervalThrottleFlushHighHash .
        ' intervalThrottleFlushStale=' . $intervalThrottleFlushStale .
        ' intervalThrottleFlushDuplicate=' . $intervalThrottleFlushDuplicate .
        ' intervalThrottleFlushOther=' . $intervalThrottleFlushOther);

    $miningStats['lastSummaryTime'] = $now;
    $miningStats['lastSummaryTotal'] = $miningStats['total'];
    $miningStats['lastSummaryHighHash'] = $miningStats['highHash'];
    $miningStats['lastSummaryStale'] = $miningStats['stale'];
    $miningStats['lastSummaryAccepted'] = $miningStats['accepted'];
    $miningStats['lastSummaryCoreThrottled'] = $miningStats['coreThrottled'];
    $miningStats['lastSummaryWorkDiffSum'] = $miningStats['workDiffSum'];
    miningStatSnapshotMany($monitorKeys);
    $miningStats['intervalMaxSubmitGap'] = 0;
}

function countActiveWorkers() {
    global $sessions;

    $workers = [];
    foreach ($sessions as $session) {
        if (empty($session['subscribed']) || empty($session['authorized'])) {continue;}
        if (empty($session['worker'])) {continue;}
        $workers[$session['worker']] = true;
    }

    return count($workers);
}

function E($id, $code, $message) {
    return json_encode([
        'id' => $id,
        'result' => null,
        'error' => [$code, $message, null],
    ]);
}

function timestampedLogLine($message) {
    $now = time();

    if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\b/', $message, $m)) {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} ts=\d+\b/', $message)) {
            return $message;
        }
        $lineTs = strtotime($m[1]);
        if ($lineTs === false || $lineTs <= 0) {
            $lineTs = $now;
        }
        return $m[1] . ' ts=' . $lineTs . substr($message, strlen($m[1]));
    }

    return date('Y-m-d H:i:s', $now) . ' ts=' . $now . ' ' . $message;
}

function runtimeLogPath() {
    return logFilePath('stratum.log');
}

function debugTraceLogPath() {
    return logFilePath('stratumDebug.log');
}

function logRuntime($message) {
    appendLogLine(runtimeLogPath(), $message);
}

function logDebug($message) {
    if (defined('DEBUG_STRATUM_DEBUG') && !DEBUG_STRATUM_DEBUG) {
        return;
    }

    appendLogLine(debugTraceLogPath(), $message);
}

if (!function_exists('debugHeaderLine')) {
function debugHeaderLine($label, array $data) {
    if (!defined('DEBUG_HEADER') || !DEBUG_HEADER) {
        return;
    }

    $parts = [];

    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $value = json_encode($value);
        } elseif (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        } elseif ($value === null) {
            $value = 'null';
        }

        $parts[] = $key . '=' . $value;
    }

    logDebug('HEADER_' . $label . ' ' . implode(' ', $parts));
}
}

function startupChecks() {
    logRuntime('STARTUP version=' . (defined('CC_STRATUM_VERSION') ? CC_STRATUM_VERSION : 'unknown') .
        ' pid=' . (function_exists('getmypid') ? getmypid() : 'unknown') .
        ' summary=' . (defined('CC_STRATUM_VERSION_SUMMARY') ? CC_STRATUM_VERSION_SUMMARY : ''));

    $info = daemonRpc('getblockchaininfo', []);

    if (!$info || empty($info['blocks']) || empty($info['headers'])) {
        die("Daemon not ready
");
    }

    if ($info['blocks'] < $info['headers']) {
        die("Daemon not synchronized
");
    }

    if (!refreshTemplate()) {
        die("Could not create initial block template
");
    }

    logEffectiveRuntimeConfig('startup');
    logRuntime('Daemon synchronized at height ' . $info['blocks']);
}
function refreshTemplate() {
    $gbt = daemonRpc('getblocktemplate', []);

    if (!$gbt) {
        $gbt = daemonRpc('getblocktemplate', [[]]);
    }

    if (!$gbt || empty($gbt['previousblockhash'])) {
        logRuntime('Invalid block template');
        return false;
    }

    return refreshTemplateFromGbt($gbt);
}

function refreshTemplateFromGbt($gbt) {
    global $template, $stratum, $oeruShieldConfigured, $oeruShieldConfig;

    $parentOeruHeight = null;
    $oeruMode = 'worker-direct';
    $oeruRequired = false;
    $oeruAddress = '';

    if (!empty($oeruShieldConfigured)) {
        if (!function_exists('oeruTemplateParentHeight') || !function_exists('oeruModeForParentHeight')) {
            logRuntime('OERU_TEMPLATE status=failed reason=oeru_policy_helpers_missing height=' . (isset($gbt['height']) ? $gbt['height'] : 0));
            return false;
        }

        $parentOeruHeight = oeruTemplateParentHeight($gbt);
        if ($parentOeruHeight === null) {
            logRuntime('OERU_TEMPLATE status=failed reason=parent_oeru_height_unavailable height=' . (isset($gbt['height']) ? $gbt['height'] : 0));
            return false;
        }

        $oeruMode = oeruModeForParentHeight($parentOeruHeight);
        if ($oeruMode === false) {
            $error = function_exists('oeruLastError') ? oeruLastError() : 'unknown';
            logRuntime('OERU_TEMPLATE status=failed reason=oeru_mode_unavailable height=' . (isset($gbt['height']) ? $gbt['height'] : 0) . ' detail=' . $error);
            return false;
        }
        $oeruRequired = ($oeruMode === 'certified-pool');
        $oeruAddress = isset($oeruShieldConfig['address']) ? $oeruShieldConfig['address'] : '';
    }

    $jobId = dechex($stratum['nextJobId']);
    $stratum['nextJobId']++;

    $networkDifficulty = getNetworkDifficulty();
    $effectivePoolTarget = updateEffectivePoolTarget($networkDifficulty, 'template');

    $template = [
        'jobId' => $jobId,
        'prevhash' => swapEndian($gbt['previousblockhash']),
        'rpcPrevhash' => strtolower($gbt['previousblockhash']),
        'rpcPrev' => strtolower($gbt['previousblockhash']),
        'coinb1' => '',
        'coinb2' => '',
        'merkleBranch' => [],
        'version' => sprintf('%08x', $gbt['version']),
        'nbits' => $gbt['bits'],
        'ntime' => sprintf('%08x', $gbt['curtime']),
        'target' => isset($gbt['target']) ? $gbt['target'] : '',
        'height' => isset($gbt['height']) ? $gbt['height'] : 0,
        'coinbaseValue' => isset($gbt['coinbasevalue']) ? $gbt['coinbasevalue'] : 0,
        'parentOeruHeight' => $parentOeruHeight,
        'oeruRequired' => $oeruRequired,
        'oeruMode' => $oeruMode,
        'oeruOpReturnScript' => '',
        'oeruCertifiedAddress' => $oeruAddress,
        'networkDifficulty' => $networkDifficulty,
        'transactions' => isset($gbt['transactions']) ? $gbt['transactions'] : [],
        'raw' => $gbt,
        'createdAt' => time(),
    ];

    if (!buildCoinbaseTransaction()) {
        logRuntime('TEMPLATE_BUILD_FAIL height=' . $template['height'] . ' reason=coinbase');
        return false;
    }

    if (!buildMerkleBranch()) {
        logRuntime('TEMPLATE_BUILD_FAIL height=' . $template['height'] . ' reason=merkle');
        return false;
    }

    purgeJobMapForTemplate($template);

    logRuntime('New block template height=' . $template['height'] . ' job=' . $jobId .
        ' parentOeruHeight=' . ($parentOeruHeight === null ? '-' : $parentOeruHeight) .
        ' oeruMode=' . $oeruMode .
        ' networkDifficulty=' . sprintf('%.8f', $networkDifficulty) .
        ' poolTarget=' . sprintf('%.8f', $effectivePoolTarget));

    return true;
}
function daemonRpc($method, $params) {
    $rpc = daemonRpcDetailed($method, $params);

    if (empty($rpc['ok'])) {
        logRuntime('RPC method failed: ' . $method . ' error=' . coreFormatValue(isset($rpc['error']) ? $rpc['error'] : 'unknown'));
        return null;
    }

    return array_key_exists('result', $rpc) ? $rpc['result'] : null;
}

function daemonRpcDetailed($method, $params) {
    global $config;

    $url = 'http://' . $config['daemon']['host'] . ':' . $config['daemon']['port'];

    $payload = json_encode([
        'jsonrpc' => '1.0',
        'id' => 'stratum',
        'method' => $method,
        'params' => $params,
    ]);

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    curl_setopt($ch, CURLOPT_USERPWD, $config['daemon']['user'] . ':' . $config['daemon']['pass']);

    $response = curl_exec($ch);

    if ($response === false) {
        $error = curl_error($ch);
        logRuntime('RPC error: ' . $error);
        curl_close($ch);
        return [
            'ok' => false,
            'result' => null,
            'error' => $error,
            'raw' => null,
        ];
    }

    curl_close($ch);

    $decoded = json_decode($response, true);

    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'result' => null,
            'error' => 'invalid_json_response',
            'raw' => $response,
        ];
    }

    if (!empty($decoded['error'])) {
        return [
            'ok' => false,
            'result' => isset($decoded['result']) ? $decoded['result'] : null,
            'error' => $decoded['error'],
            'raw' => $decoded,
        ];
    }

    return [
        'ok' => true,
        'result' => array_key_exists('result', $decoded) ? $decoded['result'] : null,
        'error' => null,
        'raw' => $decoded,
    ];
}
function validateSubmittedWork($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce) {
    $check = checkSubmitParams($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce);

    if (!$check['valid']) {
        return $check;
    }

    $coinbaseHex = rebuildCoinbaseHex($connectionId, $check['job'], $extranonce2);

    if ($coinbaseHex === false) {
        return ['valid' => false, 'reason' => 'coinbaseRebuildFailed'];
    }

    $coinbaseHash = doubleSha256Hex($coinbaseHex);

    if ($coinbaseHash === false) {
        return ['valid' => false, 'reason' => 'coinbaseHashFailed'];
    }

    $merkleRoot = calculateMerkleRoot($coinbaseHash, $check['job']['merkleBranch']);

    if ($merkleRoot === false) {
        return ['valid' => false, 'reason' => 'merkleRootFailed'];
    }

    $miningHeaderHex = buildMiningHeaderHex($check['job'], $merkleRoot, $ntime, $nonce);
    $submitHeaderHex = buildSubmitHeaderHex($check['job'], $merkleRoot, $ntime, $nonce);

    if ($miningHeaderHex === false) {
        return ['valid' => false, 'reason' => 'miningHeaderFailed'];
    }

    if ($submitHeaderHex === false) {
        return ['valid' => false, 'reason' => 'submitHeaderFailed'];
    }

    $session = isset($GLOBALS['sessions'][$connectionId]) ? $GLOBALS['sessions'][$connectionId] : [];
    debugHeaderLine('SUBMIT_PREBLOCK', [
        'connection' => $connectionId,
        'worker' => $worker,
        'job' => $jobId,
        'jobWorker' => isset($check['job']['worker']) ? $check['job']['worker'] : '',
        'extranonce1' => isset($session['extranonce1']) ? bin2hex($session['extranonce1']) : '',
        'extranonce2' => $extranonce2,
        'ntime' => $ntime,
        'nonce' => $nonce,
        'rpcPrev' => isset($check['job']['rpcPrev']) ? $check['job']['rpcPrev'] : '',
        'stratumPrev' => isset($check['job']['prevhash']) ? $check['job']['prevhash'] : '',
        'version' => isset($check['job']['version']) ? $check['job']['version'] : '',
        'nbits' => isset($check['job']['nbits']) ? $check['job']['nbits'] : '',
        'coinb1' => isset($check['job']['coinb1']) ? $check['job']['coinb1'] : '',
        'coinb2' => isset($check['job']['coinb2']) ? $check['job']['coinb2'] : '',
        'coinbaseHash' => $coinbaseHash,
        'merkleRoot' => $merkleRoot,
        'miningHeaderHex' => $miningHeaderHex,
        'submitHeaderHex' => $submitHeaderHex,
        'parentOeruHeight' => isset($check['job']['parentOeruHeight']) ? ($check['job']['parentOeruHeight'] === null ? '-' : $check['job']['parentOeruHeight']) : '-',
        'oeruMode' => isset($check['job']['oeruMode']) ? $check['job']['oeruMode'] : '',
        'oeruOpReturn' => !empty($check['job']['oeruOpReturnScript']) ? 'yes' : 'no',
        'oeruCertifiedAddress' => isset($check['job']['oeruCertifiedAddress']) ? $check['job']['oeruCertifiedAddress'] : '',
    ]);

    $blockHex = buildBlockHex($check['job'], $merkleRoot, $ntime, $nonce, $coinbaseHex);

    if ($blockHex === false) {
        return ['valid' => false, 'reason' => 'blockRebuildFailed'];
    }

    debugHeaderLine('SUBMIT_BLOCK', [
        'connection' => $connectionId,
        'job' => $jobId,
        'blockBytes' => strlen($blockHex) / 2,
        'blockHexPrefix' => substr($blockHex, 0, 240),
    ]);

    return [
        'valid' => true,
        'job' => $check['job'],
        'coinbaseHex' => $coinbaseHex,
        'coinbaseHash' => $coinbaseHash,
        'merkleRoot' => $merkleRoot,
        'miningHeaderHex' => $miningHeaderHex,
        'submitHeaderHex' => $submitHeaderHex,
        'headerHex' => $submitHeaderHex,
        'blockHex' => $blockHex,
        'subsidy' => isset($check['job']['coinbaseValue']) ? $check['job']['coinbaseValue'] : 0,
    ];
}

function checkSubmitParams($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce) {
    global $sessions, $jobs, $config;

    if (!isset($sessions[$connectionId])) {
        return ['valid' => false, 'reason' => 'unknownConnection'];
    }

    if (empty($sessions[$connectionId]['subscribed'])) {
        return ['valid' => false, 'reason' => 'notSubscribed'];
    }

    if (!isset($sessions[$connectionId]['extranonce1'])) {
        return ['valid' => false, 'reason' => 'missingExtranonce1'];
    }

    if (!is_string($worker) || $worker === '') {
        return ['valid' => false, 'reason' => 'missingWorker'];
    }

    if (!is_string($jobId) && !is_int($jobId)) {
        return ['valid' => false, 'reason' => 'badJobId'];
    }

    $job = null;
    $jobLookupReason = '';
    if (!findSubmitJob($connectionId, $worker, $jobId, $job, $jobLookupReason)) {
        return ['valid' => false, 'reason' => $jobLookupReason];
    }

    if (!isHexString($extranonce2)) {
        addConnectionPenalty($connectionId, 2, 'badExtranonce2');
        return ['valid' => false, 'reason' => 'badExtranonce2Hex'];
    }

    if (strlen($extranonce2) != ($config['extranonce2Size'] * 2)) {
        addConnectionPenalty($connectionId, 2, 'badExtranonce2');
        return ['valid' => false, 'reason' => 'badExtranonce2Size'];
    }

    if (!isHexString($ntime) || strlen($ntime) != 8) {
        addConnectionPenalty($connectionId, 2, 'badNtime');
        return ['valid' => false, 'reason' => 'badNtime'];
    }

    if (!isHexString($nonce) || strlen($nonce) != 8) {
        addConnectionPenalty($connectionId, 2, 'badNonce');
        return ['valid' => false, 'reason' => 'badNonce'];
    }

    $submittedTime = hexdec($ntime);
    $jobTime = isset($job['ntime']) ? hexdec($job['ntime']) : 0;

    if ($jobTime > 0 && $submittedTime < $jobTime) {
        return ['valid' => false, 'reason' => 'ntimeBeforeJob'];
    }

    if ($submittedTime > time() + 7200) {
        return ['valid' => false, 'reason' => 'ntimeTooFarInFuture'];
    }

    $submitKey = $jobId . ':' . strtolower($extranonce2) . ':' . strtolower($ntime) . ':' . strtolower($nonce);

    if (!isset($sessions[$connectionId]['submits'])) {
        $sessions[$connectionId]['submits'] = [];
    }

    if (isset($sessions[$connectionId]['submits'][$submitKey])) {
        logDebug('SUBMIT_DUPLICATE connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId . ' submitKey=' . $submitKey);
        return ['valid' => false, 'reason' => 'duplicateSubmit'];
    }

    $sessions[$connectionId]['submits'][$submitKey] = time();

    if (count($sessions[$connectionId]['submits']) > 1000) {
        $sessions[$connectionId]['submits'] = array_slice($sessions[$connectionId]['submits'], -500, null, true);
    }

    logDebug('SUBMIT_PARAMS_OK connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId .
        ' extranonce2=' . $extranonce2 . ' ntime=' . $ntime . ' nonce=' . $nonce .
        ' parentOeruHeight=' . (isset($job['parentOeruHeight']) ? ($job['parentOeruHeight'] === null ? '-' : $job['parentOeruHeight']) : '-') .
        ' oeruMode=' . (isset($job['oeruMode']) ? $job['oeruMode'] : '') .
        ' oeruOpReturn=' . (!empty($job['oeruOpReturnScript']) ? 'yes' : 'no'));

    return [
        'valid' => true,
        'job' => $job,
    ];
}

function reverseBytesInsideHex32Words($hex) {
    if (!isHexString($hex) || strlen($hex) % 8 !== 0) {
        return '';
    }

    $out = '';
    foreach (str_split(strtolower($hex), 8) as $word) {
        $out .= swapEndian($word);
    }
    return $out;
}

function buildMiningHeaderHex($job, $merkleRoot, $ntime, $nonce) {

    if (empty($job['version']) || empty($job['prevhash']) || empty($job['nbits'])) {
        return false;
    }

    if (!isHexString($job['version']) || strlen($job['version']) != 8) {
        return false;
    }

    if (!isHexString($job['prevhash']) || strlen($job['prevhash']) != 64) {
        return false;
    }

    if (!isHexString($merkleRoot) || strlen($merkleRoot) != 64) {
        return false;
    }

    if (!isHexString($job['nbits']) || strlen($job['nbits']) != 8) {
        return false;
    }

    if (!isHexString($ntime) || strlen($ntime) != 8) {
        return false;
    }

    if (!isHexString($nonce) || strlen($nonce) != 8) {
        return false;
    }

    $headerHex = '';
    $headerHex .= strtolower($job['version']);
    $headerHex .= strtolower($job['prevhash']);
    $headerHex .= swapEndian(strtolower($merkleRoot));
    $headerHex .= strtolower($ntime);
    $headerHex .= strtolower($job['nbits']);
    $headerHex .= strtolower($nonce);

    if (strlen($headerHex) != 160 || !isHexString($headerHex)) {
        return false;
    }

    return $headerHex;
}

function buildSubmitHeaderHex($job, $merkleRoot, $ntime, $nonce) {
    if (empty($job['version']) || empty($job['prevhash']) || empty($job['nbits'])) {
        return false;
    }

    if (!isHexString($job['version']) || strlen($job['version']) != 8) {
        return false;
    }

    if (!isHexString($job['prevhash']) || strlen($job['prevhash']) != 64) {
        return false;
    }

    if (!isHexString($merkleRoot) || strlen($merkleRoot) != 64) {
        return false;
    }

    if (!isHexString($job['nbits']) || strlen($job['nbits']) != 8) {
        return false;
    }

    if (!isHexString($ntime) || strlen($ntime) != 8) {
        return false;
    }

    if (!isHexString($nonce) || strlen($nonce) != 8) {
        return false;
    }

    $headerHex = '';
    $headerHex .= uint32le(hexdec($job['version']));
    $headerHex .= strtolower($job['prevhash']);
    $headerHex .= strtolower($merkleRoot);
    $headerHex .= uint32le(hexdec($ntime));
    $headerHex .= uint32le(hexdec($job['nbits']));
    $headerHex .= uint32le(hexdec($nonce));

    if (strlen($headerHex) != 160 || !isHexString($headerHex)) {
        return false;
    }

    return $headerHex;
}

function buildBlockHex($job, $merkleRoot, $ntime, $nonce, $coinbaseHex) {
    $headerHex = buildSubmitHeaderHex($job, $merkleRoot, $ntime, $nonce);

    if ($headerHex === false) {
        return false;
    }

    if (!isHexString($coinbaseHex)) {
        return false;
    }

    $transactions = isset($job['transactions']) && is_array($job['transactions']) ? $job['transactions'] : [];
    $txCount = 1 + count($transactions);
    $blockHex = strtolower($headerHex) . varInt($txCount) . strtolower($coinbaseHex);

    foreach ($transactions as $tx) {
        if (empty($tx['data']) || !isHexString($tx['data'])) {
            return false;
        }
        $blockHex .= strtolower($tx['data']);
    }

    return $blockHex;
}

function getBlockTransactionCount($job) {
    $transactions = isset($job['transactions']) && is_array($job['transactions']) ? $job['transactions'] : [];
    return 1 + count($transactions);
}

function headerEquivalencePath() {
    return logFilePath('header_equivalence.log');
}

function headerEquivalenceLine($message) {
    if (!defined('DEBUG_HEADER_EQUIVALENCE') || !DEBUG_HEADER_EQUIVALENCE) {
        return;
    }

    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "
")) {
        $extra = "
";
    }

    file_put_contents(headerEquivalencePath(), $message . $extra, FILE_APPEND);
}

function logHeaderEquivalence($connectionId, $worker, $jobId, $result, $ntime, $nonce) {
    if (!defined('DEBUG_HEADER_EQUIVALENCE') || !DEBUG_HEADER_EQUIVALENCE) {
        return;
    }

    $miningHeaderHex = isset($result['miningHeaderHex']) ? strtolower($result['miningHeaderHex']) : '';
    $submitHeaderHex = isset($result['submitHeaderHex']) ? strtolower($result['submitHeaderHex']) : '';
    $blockHeaderHex = '';

    if (isset($result['blockHex']) && isHexString($result['blockHex']) && strlen($result['blockHex']) >= 160) {
        $blockHeaderHex = strtolower(substr($result['blockHex'], 0, 160));
    }

    $wordSwapMiningHeaderHex = '';
    if (isHexString($miningHeaderHex) && strlen($miningHeaderHex) == 160) {
        $wordSwapMiningHeaderHex = reverseBytesInsideHex32Words($miningHeaderHex);
    }

    $submitEqualsBlockHeader = ($submitHeaderHex !== '' && $blockHeaderHex !== '' && $submitHeaderHex === $blockHeaderHex) ? 'yes' : 'no';
    $submitEqualsMining = ($submitHeaderHex !== '' && $miningHeaderHex !== '' && $submitHeaderHex === $miningHeaderHex) ? 'yes' : 'no';
    $submitEqualsWordSwapMining = ($submitHeaderHex !== '' && $wordSwapMiningHeaderHex !== '' && $submitHeaderHex === $wordSwapMiningHeaderHex) ? 'yes' : 'no';

    $job = isset($result['job']) && is_array($result['job']) ? $result['job'] : [];

    $line = date('Y-m-d H:i:s') .
        ' connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' height=' . (isset($job['height']) ? $job['height'] : 0) .
        ' ntime=' . coreFormatValue($ntime) .
        ' nonce=' . coreFormatValue($nonce) .
        ' rpcPrev=' . (isset($job['rpcPrev']) ? strtolower($job['rpcPrev']) : '') .
        ' stratumPrev=' . (isset($job['prevhash']) ? strtolower($job['prevhash']) : '') .
        ' merkleRoot=' . (isset($result['merkleRoot']) ? strtolower($result['merkleRoot']) : '') .
        ' coinbaseHash=' . (isset($result['coinbaseHash']) ? strtolower($result['coinbaseHash']) : '') .
        ' submitEqualsBlockHeader=' . $submitEqualsBlockHeader .
        ' submitEqualsMining=' . $submitEqualsMining .
        ' submitEqualsWordSwapMining=' . $submitEqualsWordSwapMining .
        ' miningHeaderHex=' . $miningHeaderHex .
        ' wordSwapMiningHeaderHex=' . $wordSwapMiningHeaderHex .
        ' submitHeaderHex=' . $submitHeaderHex .
        ' blockHeaderHex=' . $blockHeaderHex;

    headerEquivalenceLine($line);
}

function coreFormatValue($value) {
    if ($value === null) {
        return 'null';
    }
    if ($value === true) {
        return 'true';
    }
    if ($value === false) {
        return 'false';
    }
    if (is_array($value)) {
        return str_replace(["
", "\r", "\t"], ' ', json_encode($value));
    }
    return str_replace(["
", "\r", "\t", ' '], [' ', ' ', ' ', '_'], (string)$value);
}

function classifySubmitBlockResult($submit) {
    if (!is_array($submit)) {
        return 'other';
    }

    if (!empty($submit['accepted'])) {
        return 'accepted';
    }

    $result = isset($submit['result']) ? strtolower((string)$submit['result']) : '';

    if ($result === 'high-hash') {
        return 'high-hash';
    }

    if (strpos($result, 'duplicate') !== false) {
        return 'duplicate';
    }

    if (strpos($result, 'stale') !== false || $result === 'inconclusive-not-best-prevblk') {
        return 'stale';
    }

    return 'other';
}

function rebuildCoinbaseHex($connectionId, $job, $extranonce2) {
    global $sessions;

    if (!isset($sessions[$connectionId]['extranonce1'])) {
        return false;
    }

    if (!isset($job['coinb1']) || !isset($job['coinb2'])) {
        return false;
    }

    $extranonce1Hex = bin2hex($sessions[$connectionId]['extranonce1']);

    $coinbaseHex =
        strtolower($job['coinb1']) .
        strtolower($extranonce1Hex) .
        strtolower($extranonce2) .
        strtolower($job['coinb2']);

    if (!isHexString($coinbaseHex)) {
        return false;
    }

    logDebug('COINBASE connection=' . $connectionId . ' bytes=' . (strlen($coinbaseHex) / 2));
    logDebug('COINBASEHEX ' . $coinbaseHex);

    return $coinbaseHex;
}

function isHexString($value) {
    return is_string($value) && $value !== '' && preg_match('/^[0-9a-fA-F]+$/', $value);
}

function submitBlock($blockHex) {
    global $config;

    $rpc = daemonRpcDetailed($config['coin']['submitBlockRpc'], [$blockHex]);

    if (empty($rpc['ok'])) {
        return [
            'accepted' => false,
            'result' => 'rpc-error:' . coreFormatValue(isset($rpc['error']) ? $rpc['error'] : 'unknown'),
            'rpc' => $rpc,
        ];
    }

    $result = array_key_exists('result', $rpc) ? $rpc['result'] : null;

    return [
        'accepted' => ($result === null),
        'result' => $result,
        'rpc' => $rpc,
    ];
}
function initWorkerIdentity($connectionId, $worker) {
    global $sessions;

    $scriptPubKey = addressToScriptPubKey($worker);
    $valid = ($scriptPubKey !== false);
    $identity = [
        'valid' => $valid,
        'publicKeyId' => $valid ? $worker : '',
        'workerName' => $worker,
        'scriptPubKey' => $valid ? $scriptPubKey : '',
    ];

    $sessions[$connectionId]['workerIdentity'] = $identity;
    attachWorkerProfileToSession($connectionId, $identity);
    $sessions[$connectionId]['workerIdentity'] = $identity;

    $diag = $valid ? '' : addressDecodeDiagnostic($worker);
    logDebug('WORKER_IDENTITY connection=' . $connectionId .
        ' worker=' . $worker .
        ' valid=' . ($valid ? 'yes' : 'no') .
        ' publicKeyId=' . ($identity['publicKeyId'] !== '' ? $identity['publicKeyId'] : '-') .
        ($diag !== '' ? ' diagnostic=' . $diag : ''));

    return $identity;
}

function getWorkerIdentityPublicKeyId($connectionId) {
    global $sessions;

    if (empty($sessions[$connectionId]['workerIdentity']['valid'])) {
        return '';
    }

    return isset($sessions[$connectionId]['workerIdentity']['publicKeyId'])
        ? $sessions[$connectionId]['workerIdentity']['publicKeyId']
        : '';
}

function getWorkerIdentityScriptPubKey($connectionId) {
    global $sessions;

    if (empty($sessions[$connectionId]['workerIdentity']['valid'])) {
        return '';
    }

    return isset($sessions[$connectionId]['workerIdentity']['scriptPubKey'])
        ? $sessions[$connectionId]['workerIdentity']['scriptPubKey']
        : '';
}

function rememberWorkerDifficulty($connectionId, $difficulty, $timestamp = null) {
    global $workers, $sessions;

    $publicKeyId = getWorkerIdentityPublicKeyId($connectionId);
    if ($publicKeyId === '') {
        return false;
    }

    if ($timestamp === null) {
        $timestamp = time();
    }

    if (!isset($workers[$publicKeyId]) || !is_array($workers[$publicKeyId])) {
        $workers[$publicKeyId] = [
            'aggregateCount' => 0,
            'sumSubsidy' => 0,
        ];
    }

    $workers[$publicKeyId]['difficulty'] = $difficulty;
    $workers[$publicKeyId]['lastDifficultySeen'] = $timestamp;

    if (isset($sessions[$connectionId]['workerProfile']) && is_array($sessions[$connectionId]['workerProfile'])) {
        $observedIdeal = workerProfileClampDifficulty($difficulty);
        $capApplied = false;
        $difficultyCap = 0.0;
        $difficultyCapNetwork = 0.0;
        $difficultyCapFraction = 0.0;
        $safeStart = workerProfileSafeStartDifficulty($observedIdeal, $capApplied, $difficultyCap, $difficultyCapNetwork, $difficultyCapFraction);
        $sessions[$connectionId]['workerProfile']['observedIdealDifficulty'] = $observedIdeal;
        $sessions[$connectionId]['workerProfile']['safeStartDifficulty'] = $safeStart;
        $sessions[$connectionId]['workerProfile']['calibratedDifficulty'] = $safeStart;
        $sessions[$connectionId]['workerProfile']['difficultyCapApplied'] = $capApplied ? true : false;
        $sessions[$connectionId]['workerProfile']['difficultyCap'] = $difficultyCap;
        $sessions[$connectionId]['workerProfile']['difficultyCapNetwork'] = $difficultyCapNetwork;
        $sessions[$connectionId]['workerProfile']['difficultyCapFraction'] = $difficultyCapFraction;
        updateWorkerProfileFromSession($connectionId, 'difficulty', true);
    }

    return true;
}

function validPublicKey($worker) {
    static $cache = [];

    $key = is_string($worker) ? $worker : '';
    if ($key === '') {
        return false;
    }

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $ok = (addressToScriptPubKey($key) !== false);

    if (count($cache) > 1024) {
        array_shift($cache);
    }
    $cache[$key] = $ok;

    return $ok;
}

function getRewardScriptPubKey() {
    global $config;

    if (!empty($config['coin']['rewardScriptPubKey'])) {
        return strtolower($config['coin']['rewardScriptPubKey']);
    }

    if (empty($config['coin']['poolRewardAddress'])) {
        return '';
    }

    $script = addressToScriptPubKey($config['coin']['poolRewardAddress']);

    return $script === false ? '' : $script;
}

function addressDecodeDiagnostic($address) {
    global $config;

    if (!is_string($address) || $address === '') {
        return 'empty_address';
    }

    $decoded = decodeBase58Check($address);
    if ($decoded === false) {
        return 'base58check_failed';
    }

    if (strlen($decoded) != 21) {
        return 'payload_len_' . strlen($decoded);
    }

    $version = ord($decoded[0]);
    $versions = isset($config['coin']['addressVersions']) && is_array($config['coin']['addressVersions'])
        ? $config['coin']['addressVersions']
        : [];

    if (array_key_exists('p2pkh', $versions) || array_key_exists('p2sh', $versions)) {
        $p2pkhVersions = isset($versions['p2pkh']) && is_array($versions['p2pkh']) ? array_map('intval', $versions['p2pkh']) : [];
        $p2shVersions = isset($versions['p2sh']) && is_array($versions['p2sh']) ? array_map('intval', $versions['p2sh']) : [];
    } else {
        $p2pkhVersions = array_map('intval', $versions);
        $p2shVersions = [];
    }

    return 'version=' . $version .
        ' configuredP2PKH=' . implode(',', $p2pkhVersions) .
        ' configuredP2SH=' . implode(',', $p2shVersions);
}

function addressToScriptPubKey($address) {
    global $config;

    if (!is_string($address) || $address === '') {
        return false;
    }

    $decoded = decodeBase58Check($address);

    if ($decoded === false || strlen($decoded) != 21) {
        return false;
    }

    $version = ord($decoded[0]);
    $hash160 = bin2hex(substr($decoded, 1, 20));
    $versions = isset($config['coin']['addressVersions']) && is_array($config['coin']['addressVersions'])
        ? $config['coin']['addressVersions']
        : [];

    if (array_key_exists('p2pkh', $versions) || array_key_exists('p2sh', $versions)) {
        $p2pkhVersions = isset($versions['p2pkh']) && is_array($versions['p2pkh']) ? $versions['p2pkh'] : [];
        $p2shVersions = isset($versions['p2sh']) && is_array($versions['p2sh']) ? $versions['p2sh'] : [];
    } else {
        $p2pkhVersions = $versions;
        $p2shVersions = [];
    }

    $p2pkhVersions = array_map('intval', $p2pkhVersions);
    $p2shVersions = array_map('intval', $p2shVersions);

    if (in_array($version, $p2pkhVersions, true)) {
        return '76a914' . $hash160 . '88ac';
    }

    if (in_array($version, $p2shVersions, true)) {
        return 'a914' . $hash160 . '87';
    }

    return false;
}

function decodeBase58Check($address) {
    $decoded = decodeBase58($address);

    if ($decoded === false || strlen($decoded) < 5) {
        return false;
    }

    $payload = substr($decoded, 0, -4);
    $checksum = substr($decoded, -4);
    $expected = substr(doubleSha256Bin($payload), 0, 4);

    if ($checksum !== $expected) {
        return false;
    }

    return $payload;
}
function doubleSha256Bin($bin) {
    return hash('sha256', hash('sha256', $bin, true), true);
}

function doubleSha256Hex($hex) {
    if (!isHexString($hex)) {
        return false;
    }

    return bin2hex(doubleSha256Bin(hex2bin($hex)));
}

function decodeBase58($input) {
    $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    $bytes = [0];

    for ($i = 0; $i < strlen($input); $i++) {
        $carry = strpos($alphabet, $input[$i]);

        if ($carry === false) {
            return false;
        }

        for ($j = 0; $j < count($bytes); $j++) {
            $carry += $bytes[$j] * 58;
            $bytes[$j] = $carry & 0xff;
            $carry >>= 8;
        }

        while ($carry > 0) {
            $bytes[] = $carry & 0xff;
            $carry >>= 8;
        }
    }

    $leadingZeroes = 0;
    for ($i = 0; $i < strlen($input) && $input[$i] === '1'; $i++) {
        $leadingZeroes++;
    }

    $result = str_repeat(chr(0), $leadingZeroes);

    for ($i = count($bytes) - 1; $i >= 0; $i--) {
        $result .= chr($bytes[$i]);
    }

    return $result;
}

function swapEndian($hex) {
    return implode('', array_reverse(str_split($hex, 2)));
}

function buildCoinbaseTransaction() {
    global $template;

    $rewardScriptPubKey = getRewardScriptPubKey();

    if ($rewardScriptPubKey === '') {
        logRuntime('Missing rewardScriptPubKey / poolRewardAddress');
        return false;
    }

    return buildCoinbaseTransactionForJob($template, $rewardScriptPubKey);
}

function buildCoinbaseTransactionForJob(&$job, $rewardScriptPubKey) {
    global $config, $oeruShieldConfigured, $oeruShieldConfig;

    if (!isHexString($rewardScriptPubKey)) {
        return false;
    }

    $height = isset($job['height']) ? $job['height'] : 0;
    $value = isset($job['coinbaseValue']) ? $job['coinbaseValue'] : 0;
    $tag = isset($config['coin']['coinbaseTag']) ? $config['coin']['coinbaseTag'] : '';
    $placeholderBytes = isset($config['coin']['extranoncePlaceholderBytes']) ? $config['coin']['extranoncePlaceholderBytes'] : 8;

    $heightScript = encodeScriptNumber($height);
    $tagHex = bin2hex($tag);
    $placeholderHex = str_repeat('00', $placeholderBytes);

    $scriptSigPrefix = pushData($heightScript) . pushData($tagHex);

    $uniqueHex = isset($job['coinbaseUniqueHex']) ? strtolower($job['coinbaseUniqueHex']) : '';
    $scriptSigSuffix = ($uniqueHex !== '' && isHexString($uniqueHex)) ? pushData($uniqueHex) : '';

    $scriptSigHex = $scriptSigPrefix . $placeholderHex . $scriptSigSuffix;

    $txPrefix = '';
    $txPrefix .= uint32le(1);
    $txPrefix .= '01';
    $txPrefix .= str_repeat('00', 32);
    $txPrefix .= 'ffffffff';
    $txPrefix .= varInt(strlen(hex2bin($scriptSigHex)));
    $txPrefix .= $scriptSigPrefix;

    $oeruCertifiedJob = !empty($oeruShieldConfigured) && function_exists('oeruJobRequiresCertification') && oeruJobRequiresCertification($job);

    if ($oeruCertifiedJob) {
        $certifiedScriptPubKey = function_exists('oeruCertifiedRewardScriptPubKey') ? oeruCertifiedRewardScriptPubKey() : false;
        if ($certifiedScriptPubKey === false || $certifiedScriptPubKey === '') {
            logRuntime('OERU_COINBASE status=failed reason=certified_address_script_failed height=' . $height);
            return false;
        }
        $rewardScriptPubKey = $certifiedScriptPubKey;
        $job['oeruMode'] = 'certified-pool';
        $job['oeruRequired'] = true;
    }

    $outputs = [];
    $outputs[] = [
        'value' => $value,
        'scriptPubKey' => strtolower($rewardScriptPubKey),
    ];

    if ($oeruCertifiedJob) {
        if (!function_exists('oeruOpReturnScript')) {
            logRuntime('OERU_COINBASE status=failed reason=oeru_module_not_loaded height=' . $height);
            return false;
        }

        $privateKey = isset($oeruShieldConfig['privateKey']) ? $oeruShieldConfig['privateKey'] : '';

        $oeruScript = oeruOpReturnScript($height, $privateKey);

        if ($oeruScript === false || !isHexString($oeruScript)) {
            $error = function_exists('oeruLastError') ? oeruLastError() : 'unknown';
            logRuntime('OERU_COINBASE status=failed reason=opreturn_failed height=' . $height . ' detail=' . $error);
            return false;
        }

        $outputs[] = [
            'value' => 0,
            'scriptPubKey' => strtolower($oeruScript),
        ];

        $job['oeruOpReturnScript'] = strtolower($oeruScript);
        $job['oeruCertifiedAddress'] = isset($oeruShieldConfig['address']) ? $oeruShieldConfig['address'] : '';
    } else {
        $job['oeruOpReturnScript'] = '';
    }

    $txSuffix = '';
    $txSuffix .= $scriptSigSuffix;
    $txSuffix .= 'ffffffff';
    $txSuffix .= varInt(count($outputs));

    foreach ($outputs as $out) {
        $outScript = strtolower($out['scriptPubKey']);
        if (!isHexString($outScript)) {
            return false;
        }
        $txSuffix .= uint64le((int)$out['value']);
        $txSuffix .= varInt(strlen($outScript) / 2);
        $txSuffix .= $outScript;
    }

    $txSuffix .= uint32le(0);

    $job['coinb1'] = $txPrefix;
    $job['coinb2'] = $txSuffix;
    $job['coinbasePlaceholderHex'] = $placeholderHex;
    $job['rewardScriptPubKey'] = strtolower($rewardScriptPubKey);
    $job['coinbaseOutputCount'] = count($outputs);

    return true;
}
function buildMerkleBranch() {
    global $template;

    return buildMerkleBranchForJob($template);
}

function buildMerkleBranchForJob(&$job) {
    $hashes = [];

    foreach ($job['transactions'] as $tx) {
        if (isset($tx['hash'])) {
            $hashes[] = strtolower($tx['hash']);
        } elseif (isset($tx['txid'])) {
            $hashes[] = strtolower($tx['txid']);
        }
    }

    $job['merkleBranch'] = buildMerkleBranchFromHashes($hashes);

    return true;
}

function buildMerkleBranchFromHashes($hashes) {

    $branch = [];
    $level = [null];

    foreach ($hashes as $hash) {
        $hash = strtolower($hash);
        if (!isHexString($hash) || strlen($hash) != 64) {
            return [];
        }
        $bin = hex2bin(swapEndian($hash));
        if ($bin === false) {
            return [];
        }
        $level[] = $bin;
    }

    while (count($level) > 1) {
        if (isset($level[1]) && $level[1] !== null) {
            $branch[] = bin2hex($level[1]);
        }

        if ((count($level) % 2) == 1) {
            $level[] = $level[count($level) - 1];
        }

        $next = [null];
        for ($i = 2; $i < count($level); $i += 2) {
            $next[] = doubleSha256Bin($level[$i] . $level[$i + 1]);
        }

        $level = $next;
    }

    return $branch;
}

function calculateMerkleRoot($coinbaseHashHex, $branch) {
    if (!isHexString($coinbaseHashHex)) {
        return false;
    }

    $root = hex2bin(strtolower($coinbaseHashHex));

    foreach ($branch as $step) {
        if (!isHexString($step)) {
            return false;
        }

        $root = doubleSha256Bin($root . hex2bin(strtolower($step)));
    }

    return bin2hex($root);
}

function encodeScriptNumber($value) {
    if ($value == 0) {
        return '';
    }

    $result = '';
    $negative = $value < 0;
    $abs = abs($value);

    while ($abs > 0) {
        $result .= chr($abs & 0xff);
        $abs >>= 8;
    }

    $last = ord($result[strlen($result) - 1]);

    if ($last & 0x80) {
        $result .= $negative ? chr(0x80) : chr(0x00);
    } elseif ($negative) {
        $result[strlen($result) - 1] = chr($last | 0x80);
    }

    return bin2hex($result);
}

function pushData($hex) {
    $bytes = strlen($hex) / 2;

    if ($bytes < 0x4c) {
        return sprintf('%02x', $bytes) . $hex;
    }

    if ($bytes <= 0xff) {
        return '4c' . sprintf('%02x', $bytes) . $hex;
    }

    if ($bytes <= 0xffff) {
        return '4d' . uint16le($bytes) . $hex;
    }

    return '4e' . uint32le($bytes) . $hex;
}

function varInt($value) {
    if ($value < 0xfd) {
        return sprintf('%02x', $value);
    }

    if ($value <= 0xffff) {
        return 'fd' . uint16le($value);
    }

    if ($value <= 0xffffffff) {
        return 'fe' . uint32le($value);
    }

    return 'ff' . uint64le($value);
}

function uint16le($value) {
    return sprintf('%02x%02x', $value & 0xff, ($value >> 8) & 0xff);
}

function uint32le($value) {
    return sprintf(
        '%02x%02x%02x%02x',
        $value & 0xff,
        ($value >> 8) & 0xff,
        ($value >> 16) & 0xff,
        ($value >> 24) & 0xff
    );
}

function uint64le($value) {
    $lo = $value & 0xffffffff;
    $hi = ($value / 4294967296) & 0xffffffff;
    return uint32le($lo) . uint32le($hi);
}

function shouldRunStandalone() {
    if (PHP_SAPI !== 'cli') {
        return false;
    }

    $script = isset($_SERVER['SCRIPT_FILENAME']) ? realpath($_SERVER['SCRIPT_FILENAME']) : '';
    $self = realpath(__FILE__);

    return $script !== false && $self !== false && $script === $self;
}

if (shouldRunStandalone()) {
    if (!defined('ROOT')) {
        define('ROOT', isset($config['root']) ? $config['root'] : (__DIR__ . '/'));
    }

    startupChecks();

    while (true) {
        handleSocketRequests(microtime(true) + 1);
    }
}
