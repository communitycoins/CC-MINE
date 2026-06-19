<?php
/* [CC-Stratum-3-187-2]
CommunityCoins Stratum PHP Skeleton

Changes:
- [CC-Stratum-3-187] Adds wire SEND logging and optional periodic keepalive mining.notify clean=false for GodMiner/MRR handshake diagnostics; based directly on CC-Stratum-3-172.
- [CC-Stratum-3-172] Adds noSubmitDisconnectEscalation.bulldozerLimit as an absolute share-difficulty ceiling for heavy-rig damping experiments, independent of current network difficulty.
- [CC-Stratum-3-169] Speeds up no-submit startup probing: after coalesced no-submit reconnects, first autoStart can jump to a fraction of current network difficulty instead of crawling from 0.001 by powers of 10.
- [CC-Stratum-3-168] Based on CC-Stratum-3-164; ignores no-submit disconnects from sibling/standby sessions when the same public-key-id has submitted recently on another connection.
- [CC-Stratum-3-164] Coalesces parallel no-submit disconnects and rate-limits auto difficulty escalation, so dual connections from one rig do not multiply difficulty too aggressively.
- [CC-Stratum-3-163] Based on CC-Stratum-3-161; adds anonymous runtime no-submit disconnect escalation. After repeated authorize+notify disconnects without submits, the worker's next initial difficulty is multiplied by 10 up to network difficulty. No per-worker identities are required in config.
- [CC-Stratum-3-161] Allows per-coin coreSubmitThrottle, vardiff and debugSettings in coins[coin] config; debug constants are now derived from config after applyCoinConfigFromMeta().
- [CC-Stratum-3-160] Derives Core accepted-block cooldown from coin targetBlockSeconds; preserves 3-150 submitblock throttle and immediate miner-suggest difficulty handling.
- [CC-Stratum-3-150] Based on CC-Stratum-3-108; honors mining.suggest_difficulty without the initial cap, adds per-worker submitblock throttle/cooldown for Core protection, and fixes worker logging in notify jobs.
- [CC-Stratum-3-108] Based on CC-Stratum-3-102; restores applyCoinConfigFromMeta() lineage while adding minor diagnostics from 3-107.
- [CC-Stratum-3-102] Extends meta.coin / coins[coin] support so per-coin config now derives daemon RPC, stratum port, poolRewardAddress, rewardScriptPubKey, addressVersions, coinbaseTag, algo, submitBlockRpc, powHash settings and optional name/symbol from conf.php.
- Moves worker identity/public-key validation out of the VARDIFF hot path: authorize initializes workerIdentity once; suggest_difficulty and vardiff reuse that cached identity.
- Makes local addressToScriptPubKey coin-prefix aware: configured P2PKH/P2SH addressVersions are now required before Base58 addresses are accepted.
- Removes obsolete coinbaseMessage, keeps coinbaseTag as the only coinbase text hook, and moves name/symbol to optional meta config for conf.php overrides.
- Converts mining_stats.log SUMMARY to true interval telemetry: intervalElapsed, intervalSubmits, intervalAccepted, intervalHighHash, intervalWorkDiff, intervalEstimatedMHs, intervalAvgSubmitTime, activeWorkers.
- Adds timestamp normalization for log helpers so every emitted log line starts with a timestamp without duplicating existing mining-style timestamps.
- Suppresses pre-subscribe connection lifecycle noise: raw TCP connect and disconnect-before-subscribe are no longer written to stratum.log or stratumDebug.log.
- Adds logs/achievements.log for accepted blocks: time, block/height, finder,
  network difficulty, submitted job difficulty, job, ntime and nonce.
- Moves non-high-hash mining events out of mining_stats.log into logs/mining_events.log.
  mining_stats.log now contains only interval SUMMARY lines suitable for feeds/graphs.
- Moves stratum.log and stratumDebug.log into the logs/ subdirectory.
- Adds DEBUG_STRATUM_DEBUG switch for stratumDebug.log output.
- Defaults forensic logs off: DEBUG_CORE_PRECHECK=false and DEBUG_HEADER_EQUIVALENCE=false.
  Their log files are only touched when their switches are enabled.
- Stores pendingSuggestedDifficulty when mining.suggest_difficulty arrives
  before mining.subscribe; the value is applied once the handshake completes
  instead of being overwritten by the subscribe/authorize defaults.
- Single handshake notify: subscribe and authorize no longer each push a job.
  The first mining.notify is sent only when the connection is both subscribed
  and authorized (regardless of message order). This removes the duplicate
  notify after authorize while keeping the worker reward address correct:
  the old subscribe-time job had no worker yet and would pay the pool address.
- Adds vardiff.maxInitialNetworkDifficultyFraction (default 0.10) as a
  stricter cap for the initial/preferred difficulty (suggest_difficulty,
  d= password, remembered values) than the runtime cap of
  maxNetworkDifficultyFraction (0.50), so a fresh session always produces
  early shares before vardiff takes over. Implemented in
  clampInitialDifficulty(), wrapping clampDifficulty().
- Initial difficulty priority at handshake completion:
  password d=/diff= > suggested difficulty > remembered (relieved) > base.
- Adds non-Stratum preamble detection on the first received bytes per connection:
  TLS ClientHello (stratum+ssl attempts), HTTP probes (GET/POST/HEAD/CONNECT),
  and other binary garbage are logged as FIRSTBYTES hex and the connection is
  closed quietly, without JSON error replies and without ban score.
- Honors miner-preferred difficulty: mining.suggest_difficulty value is now
  applied (clamped to vardiff min/max and the network-aware cap) when the new
  config switch vardiff.honorSuggestDifficulty is true (default). Set it to
  false to restore the 3-075 ignore behavior.
- Parses d=N / diff=N from the mining.authorize password field (MRR/NiceHash
  convention, e.g. "x;d=512") and uses it as the session start difficulty,
  taking precedence over the remembered-difficulty logic.
- mining.configure now echoes each requested extension as false (e.g.
  {"version-rolling": false}) instead of returning an empty result.
- mining.extranonce.subscribe now returns false because this server never
  sends mining.set_extranonce; this is more honest toward proxies.
- Adds parsePasswordDifficulty() and clampDifficulty() helpers shared by
  suggest_difficulty handling and authorize password parsing; the existing
  vardiff adjustment logic in updateVardiffOnSubmit() is unchanged.
- Sends Stratum-formatted notify prevhash to miners by reversing bytes inside 32-bit words of the internal prevhash.
- Keeps internal prevhash unchanged for Core submitblock/header reconstruction.
- Replaces merkle branch construction with the Slush/Python steps algorithm that includes the coinbase placeholder.
- Ignores mining.suggest_difficulty without resetting vardiff/session difficulty.
- Restores buildMiningHeaderHex() as Python serialize_header()-style diagnostics while buildSubmitHeaderHex() remains Core wire-format.
- Adds visible startup version/PID logging to make stale PHP processes easier to detect.
- Adds logs/header_equivalence.log to compare miner-facing miningHeaderHex with Core submitHeaderHex per submit.
- Logs word-swapped mining header and equivalence flags so Stratum header/hash representation can be compared against submitblock header serialization.
- Leaves Core proposal/submitblock precheck behavior unchanged.
- Adds logs/core_precheck_trace.log for unconditional submit-flow checkpoints.
- Writes PRECHECK_ENTER immediately when mining.submit is received.
- Writes PRECHECK_VALIDATED, PRECHECK_PROPOSAL_START, PRECHECK_PROPOSAL_DONE, PRECHECK_SUBMITBLOCK_START, PRECHECK_SUBMITBLOCK_DONE, and PRECHECK_LOG_DONE.
- Extends CORE_PRECHECK_INIT with the trace log path.
- Keeps compact core_precheck.log and suspicious-only core_precheck_errors.log from 3-028.
- Adds Core proposal-mode precheck before submitblock.
- Adds compact logs/core_precheck.log with one line per submit.
- Adds logs/core_precheck_errors.log for suspicious proposal/submit results with reconstruction details.
- Adds optional DEBUG_CORE_SUBMITHEADER switch for submitheader diagnostics, disabled by default.
- Adds explicit initial/reconnect difficulty diagnostics for worker validity, remembered difficulty, relief factor, and chosen startup difficulty.
- Tracks submittedJobDiff separately from nextSessionDiff so mining_stats.log no longer confuses the difficulty used for submitted work with the difficulty assigned for the next job.
- Logs vardiff interval/current/new values into session state for later monitoring.
- Removes localPowDebug() from the submit validation flow; Stratum no longer performs algorithm-specific PoW hashing.
- Separates miner/debug header construction from Core submitblock header construction.
- Adds buildMiningHeaderHex() for diagnostics only.
- Adds buildSubmitHeaderHex() for Bitcoin/Litecoin wire-format header serialization.
- Changes buildBlockHex() to construct the submitblock header internally from job + merkleRoot + ntime + nonce.
- Keeps debugging/telemetry, but makes submitblock/Core the validation authority.
- surgical test: merkleRoot is byte-reversed in buildBlockHeaderHex()
- removed old hash-scrypt.c appendix
- added Python hashlib.scrypt one-liner note
- test patch: buildBlockHeaderHex uses Stratum/BFGMiner field hex for version, ntime, nbits, nonce without extra uint32/swapEndian conversion
- Adds DEBUG_LOCAL_POW diagnostics.
- Extends LOCAL_POW with byte-order target comparisons for BFGMiner comparison.
- Embeds a pure-PHP Litecoin-style scrypt_1024_1_1_256 implementation for debugging.
- Logs LOCAL_POW lines with reconstructed header hash, display hash, network target, and approximate achieved difficulty.
- Does not use the local hash to accept/reject shares; Core remains the block-validation authority.
- Adds session lifecycle instrumentation.
- closeClient() logs disconnect reason and session state.
- socket read/write failures are labelled.
- subscribe/authorize lifecycle events are logged.
- sendCurrentNotify() reports write failures.
- mining_stats.log telemetry retained.
- VARDIFF set_difficulty + fresh notify retained.
- unique coinbase/job data retained.
- authorize uses session difficulty.
- restored quiet mining_stats.log telemetry
- keeps periodic SUMMARY logging for mining probability and VARDIFF diagnostics
- keeps EVENT logging for accepted/stale/duplicate/other
- keeps VARDIFF no-notify behavior to avoid duplicate work regeneration
- keeps merkle/header serialization fix from CC-Stratum-2-082
- keeps header debug hooks for BFGMiner/CC-MINE header comparison
- vardiff-no-notify/header-debug synchronized version


Main flow
1. Configuration and data
   - global configuration
   - global runtime arrays

2. Stratum protocol
   - TCP socket listener
   - persistent client connections
   - JSON line buffering
   - request dispatch

3. stratum Methods
   - mining.subscribe
   - mining.authorize
   - mining.submit
   - mining.set_difficulty helper
   - mining.notify helper

4. Core methods
   - JSON-RPC calls to coin daemon
   - getblockchaininfo
   - getblocktemplate
   - submitblock

5. templateLogic
   - refreshTemplate
   - build coinbase
   - build coinb1 / coinb2
   - build merkle branch
   - validate submitted work
   - build block hex

Naming policy:
- no repeated cc_ prefix
- lowerCamelCase function names
- PHP <= 7.3 compatible
- no strict typing
- simple global arrays preferred over classes
*/

/* =========================
   stratumData.php
   ========================= */

define('CC_STRATUM_VERSION', 'CC-Stratum-3-187');
define('CC_STRATUM_VERSION_SUMMARY', 'Adds wire SEND logging and optional periodic keepalive notify diagnostics; based directly on CC-Stratum-3-172.');

$config = [
    'meta' => [
        // Optional display metadata. Set real values in conf.php, not in the
        // generic miner core. These values must never affect consensus logic.
        // coin selects a per-coin entry from $config['coins'] when present.
        'coin' => '',
        'name' => '',
        'symbol' => '',
    ],
    'coin' => [
        'algo' => 'scrypt',
        'powHashRpc' => '',
        'powHashMode' => 'helper',
        'powHashHelper' => __DIR__ . '/hash-scrypt',
        'submitBlockRpc' => 'submitblock',
        'coinbaseTag' => 'https://communitycoins.org/CC-MINE|',
        'extranoncePlaceholderBytes' => 8,
        'poolRewardAddress' => '',
        'rewardScriptPubKey' => '', // optional; if empty, derived from poolRewardAddress
        // Required when CC-MINE locally decodes Base58 payout/worker addresses.
        // Use a flat list for legacy P2PKH-only configs, or p2pkh/p2sh lists.
        // Example for EFL/LTC-style P2PKH: ['p2pkh' => [48], 'p2sh' => []].
        'addressVersions' => [
            'p2pkh' => [],
            'p2sh' => [],
        ],
        // Protocol target block spacing in seconds. Override per coin in
        // conf.php, for example BOLI: 3 * 60.
        'targetBlockSeconds' => 120,
    ],
    'root' => __DIR__ . '/',
    'debug' => true,

    'listenHost' => '0.0.0.0',
    'listenPort' => 3333,

    'closeAfter' => 7200,
    'notifyAfter' => 600,
    // [CC-Stratum-3-187]
    // Optional diagnostic keepalive: send mining.notify clean=false even when
    // the block template did not change. Use to test miners/proxies that close
    // after ~60s of no server-side activity. Disabled by default.
    'periodicNotify' => [
        'enabled' => false,
        'seconds' => 30,
        'cleanJobs' => false,
    ],
    'templateCheckEvery' => 15,

    'poolTarget' => 0.001,
    'extranonce2Size' => 4,

    'vardiff' => [
        'enabled' => true,
        'testModeAcceptAllSubmits' => false,

        // [CC-Stratum-3-075-01]
        // Miner-preferred difficulty. When true, mining.suggest_difficulty and
        // d=N / diff=N in the authorize password are applied (clamped between
        // minDifficulty/maxDifficulty and the network-aware cap). Rented rigs
        // (miningrigrentals/NiceHash) use this to skip the slow vardiff ramp-up
        // from poolTarget. Set to false to ignore miner preferences entirely.
        'honorSuggestDifficulty' => true,

        // [CC-Stratum-3-075-02]
        // Stricter cap for the *initial* difficulty chosen at handshake time
        // (suggest_difficulty, d= password, remembered values). Runtime vardiff
        // may still climb to maxNetworkDifficultyFraction (0.50); a fresh
        // session is capped lower so it always produces early shares and the
        // share/submit dialog can be observed before vardiff takes over.
        'maxInitialNetworkDifficultyFraction' => 0.10,

        // Normal heartbeat: keep miners submitting roughly once per minute.
        'targetSeconds' => 60,
        'minDifficulty' => 0.0001,
        'maxDifficulty' => 1000000,
        'adjustUpAfter' => 30,
        'adjustDownAfter' => 120,
        'factor' => 1.5,

        // Chain-protection layer: fast miners are pushed harder individually.
        'networkAware' => true,
        'targetBlockSeconds' => 120,
        'heavyMinerShareSeconds' => 10,
        'heavyMinerFactor' => 2,
        'maxNetworkDifficultyFraction' => 0.50,
        'reconnectReliefFactor' => 4,
    ],

    // [CC-Stratum-3-150]
    // Core protection is separate from VARDIFF. VARDIFF controls how often
    // miners submit shares/jobs; this layer controls how often CC-MINE sends
    // reconstructed block candidates to the daemon. Shares that are throttled
    // here are still answered as accepted shares to keep miner/proxy behavior
    // stable, but submitblock() is skipped.
    'coreSubmitThrottle' => [
        'enabled' => true,
        // Generic Core noise protection: at most one submitblock attempt per
        // worker in this window. This limits high-hash spam during ramp-up.
        'minSecondsBetweenCoreSubmits' => 10,
        // Chain damping: when null, derive this from coin.targetBlockSeconds.
        // Set an integer here to override per-worker accepted-block cooldown.
        'acceptedBlockCooldownSeconds' => null,
    ],

    // [CC-Stratum-3-163]
    // Adaptive startup protection for rigs that repeatedly receive work but
    // disconnect before submitting. This is runtime-only and keyed in memory;
    // no per-worker identity has to be placed in conf.php.
    'noSubmitDisconnectEscalation' => [
        'enabled' => true,
        'triggerAfter' => 2,
        // First real probe after repeated no-submit cycles. A value of 0.25
        // starts a heavy miner near one quarter of current network difficulty
        // instead of crawling from 0.001.
        'firstProbeNetworkFraction' => 0.25,
        'factor' => 10,
        'maxNetworkFraction' => 1.0,
        // Absolute heavy-rig safety ceiling. When > 0 this overrides the
        // network-derived cap for this no-submit startup/escalation path.
        // Useful when network difficulty falls below a miner's practical
        // minimum share difficulty. Example BOLI test: 50000.
        'bulldozerLimit' => 0,
        // Many rigs/proxies open two parallel connections and close them as a
        // pair. Count that pair as one behavioral attempt.
        'coalesceSeconds' => 20,
        // Do not multiply difficulty more often than this per worker.
        'minSecondsBetweenEscalations' => 60,
        // If the same public-key-id submitted recently on another connection,
        // treat a no-submit disconnect as a standby/sibling session, not a
        // miner failure.
        'ignoreNoSubmitAfterWorkerSubmitSeconds' => 300,
    ],

    // [CC-Stratum-3-161]
    // Debug switches are kept in config so conf.php / coins[coin] can override
    // them before constants are defined. Use the constant names as keys.
    'debugSettings' => [
        'DEBUG_HEADER' => true,
        'DEBUG_HEADER_EQUIVALENCE' => false,
        'DEBUG_2' => true,
        'DEBUG_2_SUMMARY_SECONDS' => 300,
        'DEBUG_CORE_PRECHECK' => false,
        'DEBUG_CORE_SUBMITHEADER' => false,
        'DEBUG_STRATUM_DEBUG' => true,
        'DEBUG_LOCAL_POW' => false,
    ],

    'ban' => [
        'threshold' => 25,
        'decaySeconds' => 3600,
        'banSeconds' => 3600,
    ],

    'daemon' => [
        'host' => '127.0.0.1',
        'port' => 12345,
        'user' => 'rpcuser',
        'pass' => 'rpcpass',
    ],

    // Optional multi-coin map for conf.php. If $config['meta']['coin'] is set
    // and a matching entry exists here, applyCoinConfigFromMeta() derives:
    // - $config['daemon'] from daemon or rpcHost/rpcPort/rpcUser/rpcPassword
    // - $config['listenPort'] from stratumPort/listenPort
    // - $config['coin'] fields such as poolRewardAddress, rewardScriptPubKey,
    //   addressVersions, coinbaseTag, algo, submitBlockRpc and powHash settings.
    'coins' => [],
];

// Local deployment overrides. conf.php may set daemon credentials, payout
// address, addressVersions and optional meta name/symbol without editing this
// generic miner core.
$localConfigFile = __DIR__ . '/conf.php';
if (is_readable($localConfigFile)) {
    require $localConfigFile;
}

applyCoinConfigFromMeta();

// [CC-Stratum-3-161]
// Debug constants are immutable once defined in PHP. Therefore conf.php is
// loaded first, applyCoinConfigFromMeta() merges coins[coin].debugSettings,
// and only now do we define the constants from config.
function normalizeDebugConfigValue($value, $default)
{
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

function defineDebugConfigConstant($name, $default)
{
    global $config;

    $value = $default;
    if (isset($config['debugSettings']) && is_array($config['debugSettings']) && array_key_exists($name, $config['debugSettings'])) {
        $value = normalizeDebugConfigValue($config['debugSettings'][$name], $default);
    }

    if (!defined($name)) {
        define($name, $value);
    }
}

// Header comparison diagnostics for CC-MINE vs BFGMiner.
// Turn off after collecting enough comparison data.
defineDebugConfigConstant('DEBUG_HEADER', true);

// Header equivalence diagnostics. This is intentionally separate from
// stratumDebug.log and Core precheck logs because it targets one question:
// does the miner-facing header transform into the exact Core submit header?
defineDebugConfigConstant('DEBUG_HEADER_EQUIVALENCE', false);

// Quiet mining telemetry. This writes compact interval summaries only.
defineDebugConfigConstant('DEBUG_2', true);
defineDebugConfigConstant('DEBUG_2_SUMMARY_SECONDS', 300);

// Compact Core validation/precheck telemetry.
// Proposal mode is useful because it asks Core to validate the reconstructed block
// without treating this as the final mining submit path.
defineDebugConfigConstant('DEBUG_CORE_PRECHECK', false);

// Optional header-only RPC diagnostic. Disabled by default because ordinary
// vardiff shares normally do not meet network PoW and may add noise.
defineDebugConfigConstant('DEBUG_CORE_SUBMITHEADER', false);

// General stratum debug log. Disable for production/monitor-only mode.
defineDebugConfigConstant('DEBUG_STRATUM_DEBUG', true);

// Expensive but invaluable: local Litecoin-style scrypt PoW diagnostics.
// Intended only during debugging. Does not affect acceptance logic.
defineDebugConfigConstant('DEBUG_LOCAL_POW', false);

$stratum = [
    'nextClientId' => 1,
    'nextJobId' => 1,
    'nextExtranonce1' => 1,
];

$sessions = [];
$workers = [];
$jobs = [];

$miningStats = [
    'startTime' => 0,
    'lastSummaryTime' => 0,
    'total' => 0,
    'highHash' => 0,
    'accepted' => 0,
    'stale' => 0,
    'duplicate' => 0,
    'other' => 0,
    'workDiffSum' => 0.0,
    'expectedBlocks' => 0.0,

    // [CC-Stratum-3-091]
    // Snapshot counters for interval-based SUMMARY lines. Lifetime counters
    // remain useful internally, but mining_stats.log reports only the most
    // recent interval so miner churn does not pollute current telemetry.
    'lastSummaryTotal' => 0,
    'lastSummaryHighHash' => 0,
    'lastSummaryAccepted' => 0,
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
    'transactions' => [],
    'raw' => null,
];


function applyCoinConfigFromMeta()
{
    global $config;

    $coin = '';
    if (isset($config['meta']) && is_array($config['meta']) && !empty($config['meta']['coin'])) {
        $coin = strtolower(trim((string)$config['meta']['coin']));
        $config['meta']['coin'] = $coin;
    }

    if ($coin === '') {
        return;
    }

    if (empty($config['coins']) || !is_array($config['coins']) || empty($config['coins'][$coin]) || !is_array($config['coins'][$coin])) {
        if (function_exists('L')) {
            L('CONFIG coin=' . $coin . ' no per-coin config found; using existing coin/daemon/listen settings');
        }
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

    // Optional display metadata can live in each coin entry.
    foreach (['name', 'symbol'] as $key) {
        if (array_key_exists($key, $coinConfig)) {
            $config['meta'][$key] = $coinConfig[$key];
        }
    }

    // RPC/daemon config: support both nested and flat legacy-friendly forms.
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

    // Coin-specific behavior and address/reward data.
    // Nested 'coin' wins as a grouped style, flat keys are also accepted.
    if (!empty($coinConfig['coin']) && is_array($coinConfig['coin'])) {
        foreach ($coinConfig['coin'] as $key => $value) {
            $config['coin'][$key] = $value;
        }
    }

    $coinKeys = [
        'algo',
        'powHashRpc',
        'powHashMode',
        'powHashHelper',
        'submitBlockRpc',
        'coinbaseTag',
        'extranoncePlaceholderBytes',
        'poolRewardAddress',
        'rewardScriptPubKey',
        'addressVersions',
        'bech32',
        'targetBlockSeconds',
        'targetBlockTime',
    ];

    foreach ($coinKeys as $key) {
        if (array_key_exists($key, $coinConfig)) {
            $config['coin'][$key] = $coinConfig[$key];
        }
    }

    // [CC-Stratum-3-161]
    // Per-coin operational sections. This keeps generic defaults in
    // stratum.php while allowing conf.php coins[coin] to tune runtime policy.
    foreach (['vardiff', 'coreSubmitThrottle', 'debugSettings', 'noSubmitDisconnectEscalation', 'periodicNotify'] as $sectionKey) {
        if (array_key_exists($sectionKey, $coinConfig) && is_array($coinConfig[$sectionKey])) {
            if (!isset($config[$sectionKey]) || !is_array($config[$sectionKey])) {
                $config[$sectionKey] = [];
            }
            $config[$sectionKey] = array_replace_recursive($config[$sectionKey], $coinConfig[$sectionKey]);
        }
    }

    // Normalize numeric values after merging from conf.php.
    if (isset($config['daemon']['port'])) {
        $config['daemon']['port'] = (int)$config['daemon']['port'];
    }
    if (isset($config['coin']['extranoncePlaceholderBytes'])) {
        $config['coin']['extranoncePlaceholderBytes'] = (int)$config['coin']['extranoncePlaceholderBytes'];
    }

    // [CC-Stratum-3-160]
    // Protocol target spacing belongs to the coin. Accept both the new
    // targetBlockSeconds key and the older targetBlockTime alias as seconds.
    $coinTargetSeconds = 0;
    if (isset($config['coin']['targetBlockSeconds']) && is_numeric($config['coin']['targetBlockSeconds'])) {
        $coinTargetSeconds = (int)$config['coin']['targetBlockSeconds'];
    } elseif (isset($config['coin']['targetBlockTime']) && is_numeric($config['coin']['targetBlockTime'])) {
        $coinTargetSeconds = (int)$config['coin']['targetBlockTime'];
    }
    if ($coinTargetSeconds > 0) {
        $config['coin']['targetBlockSeconds'] = $coinTargetSeconds;
        if (!isset($config['vardiff']) || !is_array($config['vardiff'])) {
            $config['vardiff'] = [];
        }
        $config['vardiff']['targetBlockSeconds'] = $coinTargetSeconds;
    }

    if (function_exists('L')) {
        $rewardState = !empty($config['coin']['rewardScriptPubKey']) ? 'script' : (!empty($config['coin']['poolRewardAddress']) ? 'address' : 'missing');
        L('CONFIG coin=' . $coin .
            ' daemon=' . (isset($config['daemon']['host']) ? $config['daemon']['host'] : '?') .
            ':' . (isset($config['daemon']['port']) ? $config['daemon']['port'] : '?') .
            ' rpcUser=' . (isset($config['daemon']['user']) ? $config['daemon']['user'] : '?') .
            ' stratumPort=' . (isset($config['listenPort']) ? $config['listenPort'] : '?') .
            ' reward=' . $rewardState .
            ' p2pkh=' . (isset($config['coin']['addressVersions']['p2pkh']) ? implode(',', (array)$config['coin']['addressVersions']['p2pkh']) : '?'));
    }
}

/* =========================
   stratumServer.php
   ========================= */

function handleSocketRequests($deadline)
{
    static $server = null;
    static $clients = [];
    static $buffers = [];

    global $sessions, $config;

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
        L('Stratum server listening on port ' . $config['listenPort'] .
            ' version=' . (defined('CC_STRATUM_VERSION') ? CC_STRATUM_VERSION : 'unknown') .
            ' pid=' . (function_exists('getmypid') ? getmypid() : 'unknown'));
        initializeCorePrecheckLogs();
    }

    while (microtime(true) < $deadline) {
        maintainTemplate($clients);
        maintainClients($clients, $buffers);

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
            if (strpos(isset($err['message']) ? $err['message'] : '', 'Interrupted system call') !== false) {
                continue;
            }
            L('stream_select failed: ' . (isset($err['message']) ? $err['message'] : 'unknown'));
            break;
        }

        if ($ready === 0) {
            continue;
        }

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

            if ($chunk === '') {
                continue;
            }

            touchSession($connectionId);
            $buffers[$connectionId] .= $chunk;

            // [CC-Stratum-3-075-01]
            // Inspect the first received bytes of every connection exactly once.
            // TLS handshakes (miners trying stratum+ssl), HTTP probes (pool
            // checkers/proxies) and other binary garbage are not Stratum and
            // would otherwise produce JSON error replies plus ban score for
            // clients that legitimately retry in plaintext afterwards.
            if (isset($sessions[$connectionId]) && empty($sessions[$connectionId]['preambleChecked'])) {
                $sessions[$connectionId]['preambleChecked'] = true;
                $preambleReason = detectNonStratumPreamble($buffers[$connectionId]);
                D('FIRSTBYTES connection=' . $connectionId .
                    ' hex=' . bin2hex(substr($buffers[$connectionId], 0, 16)) .
                    ' verdict=' . ($preambleReason === '' ? 'stratum' : $preambleReason));
                if ($preambleReason !== '') {
                    closeClient($connectionId, $clients, $buffers, $preambleReason);
                    continue;
                }
            }

            while (($pos = strpos($buffers[$connectionId], "\n")) !== false) {
                $line = substr($buffers[$connectionId], 0, $pos);
                $buffers[$connectionId] = substr($buffers[$connectionId], $pos + 1);
                $line = rtrim($line, "\r");

                if ($line === '') {
                    continue;
                }

                D('REQ[' . $connectionId . ']: ' . $line);

                $responses = handleClientRequest($connectionId, $line);
                foreach ($responses as $response) {
                    if ($response === null) {
                        continue;
                    }
                    D('SEND[' . $connectionId . ']: ' . $response);
                    $written = @fwrite($sock, $response . "\n");
                    if ($written === false || $written === 0) {
                        D('WRITE_FAIL connection=' . $connectionId . ' bytes=' . strlen($response));
                        closeClient($connectionId, $clients, $buffers, 'write_failed');
                        continue 2;
                    }
                }
                @fflush($sock);
            }
        }
    }
}

function createSession($connectionId)
{
    global $sessions, $config;

    $sessions[$connectionId] = [
        'subscribed' => false,
        'authorized' => false,
        'handshakeNotifySent' => false,
        'preambleChecked' => false,
        'pendingSuggestedDifficulty' => 0.0,
        'extranonce1' => null,
        'difficulty' => isset($config['poolTarget']) ? $config['poolTarget'] : 1,
        'lastSeen' => time(),
        'lastNotify' => 0,
        'worker' => null,
        'shareCount' => 0,
        'lastShareTime' => 0,
        'lastDifficultyChange' => 0,
        'submits' => [],
        'banScore' => 0,
        'banScoreTime' => time(),
        'bannedUntil' => 0,
    ];
}

function touchSession($connectionId)
{
    global $sessions;
    if (isset($sessions[$connectionId])) {
        $sessions[$connectionId]['lastSeen'] = time();
    }
}

function maintainTemplate(&$clients)
{
    static $lastCheck = 0;
    static $lastPrevhash = '';

    global $template, $sessions, $config;

    $now = time();
    $checkEvery = isset($config['templateCheckEvery']) ? $config['templateCheckEvery'] : 15;

    if (($now - $lastCheck) < $checkEvery) {
        return;
    }

    $lastCheck = $now;

    $oldPrevhash = isset($template['raw']['previousblockhash']) ? $template['raw']['previousblockhash'] : '';

    $gbt = daemonRpc('getblocktemplate', []);
    if (!$gbt) {
        $gbt = daemonRpc('getblocktemplate', [[]]);
    }

    if (!$gbt || empty($gbt['previousblockhash'])) {
        return;
    }

    $newPrevhash = $gbt['previousblockhash'];

    if ($lastPrevhash === '') {
        $lastPrevhash = $oldPrevhash !== '' ? $oldPrevhash : $newPrevhash;
    }

    if ($newPrevhash === $lastPrevhash) {
        return;
    }

    // DEBUG POW
    D('TEMPLATE newPrevhash=' . $newPrevhash . ' oldPrevhash=' . $lastPrevhash);
    L('New daemon template detected prevhash=' . $newPrevhash);

    if (!refreshTemplateFromGbt($gbt)) {
        L('Template refresh failed');
        return;
    }

    $lastPrevhash = $newPrevhash;
    broadcastCurrentNotify($clients, true);
}

function broadcastCurrentNotify(&$clients, $cleanJobs)
{
    global $sessions;

    foreach ($clients as $connectionId => $sock) {
        if (empty($sessions[$connectionId]['subscribed'])) {
            continue;
        }

        // [CC-Stratum-3-075-02]
        // Same handshake rule as subscribe/authorize: never push work to a
        // session without a worker, because the job's coinbase reward script
        // would fall back to the pool address.
        if (empty($sessions[$connectionId]['authorized'])) {
            D('NOTIFY_SKIP connection=' . $connectionId . ' reason=not_authorized');
            continue;
        }

        // DEBUG POW
        D('NOTIFY connection=' . $connectionId . ' job=' . $GLOBALS['template']['jobId'] . ' clean=' . ($cleanJobs ? 'true' : 'false') . ' diff=' . (isset($GLOBALS['sessions'][$connectionId]['difficulty']) ? $GLOBALS['sessions'][$connectionId]['difficulty'] : '?') . ' prevhash=' . $GLOBALS['template']['prevhash']);

        if (sendCurrentNotify($sock, $connectionId, $cleanJobs)) {
            $sessions[$connectionId]['lastNotify'] = time();
        }
    }
}

function maintainClients(&$clients, &$buffers)
{
    global $sessions, $config;

    $now = time();
    $closeAfter = isset($config['closeAfter']) ? $config['closeAfter'] : 7200;
    $notifyAfter = isset($config['notifyAfter']) ? $config['notifyAfter'] : 600;

    foreach ($clients as $connectionId => $sock) {
        if (!isset($sessions[$connectionId])) {
            closeClient($connectionId, $clients, $buffers, 'missing_session');
            continue;
        }

        $lastSeen = isset($sessions[$connectionId]['lastSeen']) ? $sessions[$connectionId]['lastSeen'] : $now;
        $lastNotify = isset($sessions[$connectionId]['lastNotify']) ? $sessions[$connectionId]['lastNotify'] : 0;

        if (!empty($sessions[$connectionId]['bannedUntil']) && $sessions[$connectionId]['bannedUntil'] > $now) {
            L('Miner banned and disconnected: ' . $connectionId);
            closeClient($connectionId, $clients, $buffers, 'banned');
            continue;
        }

        if (($now - $lastSeen) > $closeAfter) {
            closeClient($connectionId, $clients, $buffers, 'idle_timeout');
            continue;
        }

        // [CC-Stratum-3-187]
        // Optional diagnostic keepalive. Some proxies/miners appear to close at
        // ~60 seconds of silence even after a valid handshake. When enabled,
        // send a repeated mining.notify with clean_jobs=false so the miner sees
        // server-side activity without invalidating its current work.
        $periodicNotify = (isset($config['periodicNotify']) && is_array($config['periodicNotify'])) ? $config['periodicNotify'] : [];
        $periodicNotifyEnabled = !empty($periodicNotify['enabled']);
        $periodicNotifySeconds = isset($periodicNotify['seconds']) ? max(1, (int)$periodicNotify['seconds']) : 30;
        $periodicNotifyCleanJobs = !empty($periodicNotify['cleanJobs']);

        if ($periodicNotifyEnabled && !empty($sessions[$connectionId]['subscribed']) && !empty($sessions[$connectionId]['authorized'])) {
            if ($lastNotify > 0 && ($now - $lastNotify) >= $periodicNotifySeconds) {
                D('PERIODIC_NOTIFY connection=' . $connectionId .
                    ' age=' . ($now - $lastNotify) .
                    ' seconds=' . $periodicNotifySeconds .
                    ' clean=' . ($periodicNotifyCleanJobs ? 'true' : 'false'));
                if (sendCurrentNotify($sock, $connectionId, $periodicNotifyCleanJobs)) {
                    $sessions[$connectionId]['lastNotify'] = $now;
                }
            }
        }
    }
}

function closeClient($connectionId, &$clients, &$buffers, $reason = 'unknown')
{
    global $sessions;

    $now = time();
    $state = sessionLifecycleState($connectionId, $now);

    recordNoSubmitDisconnectEscalation($connectionId, $reason, $now);

    if (isset($clients[$connectionId])) {
        @fclose($clients[$connectionId]);
        unset($clients[$connectionId]);
    }
    unset($buffers[$connectionId]);
    unset($sessions[$connectionId]);

    if (shouldLogConnectionLifecycleState($state)) {
        L('Miner disconnected: ' . $connectionId . ' reason=' . $reason . ' ' . $state);
    }
}


function recordNoSubmitDisconnectEscalation($connectionId, $reason = 'unknown', $now = null)
{
    global $sessions, $workers, $config, $template;

    if ($now === null) {
        $now = time();
    }

    if (empty($config['noSubmitDisconnectEscalation']['enabled'])) {
        return;
    }
    if (!isset($sessions[$connectionId])) {
        return;
    }

    $s = $sessions[$connectionId];
    $subscribed = !empty($s['subscribed']);
    $authorized = !empty($s['authorized']);
    $notified = !empty($s['handshakeNotifySent']) || !empty($s['lastNotify']);
    $shares = isset($s['shareCount']) ? (int)$s['shareCount'] : 0;

    // Only learn from real mining sessions that received work and then left
    // before the first submit. Do not learn from probes or half handshakes.
    if (!$subscribed || !$authorized || !$notified || $shares > 0) {
        return;
    }

    $identity = isset($s['workerIdentity']) && is_array($s['workerIdentity']) ? $s['workerIdentity'] : null;
    $publicKeyId = ($identity !== null && !empty($identity['valid']) && !empty($identity['publicKeyId'])) ? (string)$identity['publicKeyId'] : '';
    if ($publicKeyId === '') {
        return;
    }

    if (!isset($workers[$publicKeyId]) || !is_array($workers[$publicKeyId])) {
        $workers[$publicKeyId] = [];
    }

    $ignoreAfterSubmitSeconds = isset($config['noSubmitDisconnectEscalation']['ignoreNoSubmitAfterWorkerSubmitSeconds'])
        ? max(0, (int)$config['noSubmitDisconnectEscalation']['ignoreNoSubmitAfterWorkerSubmitSeconds'])
        : 300;
    $lastWorkerSubmitTime = isset($workers[$publicKeyId]['lastSubmitTime']) ? (int)$workers[$publicKeyId]['lastSubmitTime'] : 0;
    if ($ignoreAfterSubmitSeconds > 0 && $lastWorkerSubmitTime > 0 && ($now - $lastWorkerSubmitTime) <= $ignoreAfterSubmitSeconds) {
        D('NO_SUBMIT_IGNORE_RECENT_SUBMIT worker=' . $publicKeyId .
            ' reason=' . $reason .
            ' age=' . ($now - $lastWorkerSubmitTime) .
            ' ignoreSeconds=' . $ignoreAfterSubmitSeconds .
            ' diff=' . (isset($s['difficulty']) ? sprintf('%.8f', (float)$s['difficulty']) : '?'));
        return;
    }

    $triggerAfter = isset($config['noSubmitDisconnectEscalation']['triggerAfter']) ? max(1, (int)$config['noSubmitDisconnectEscalation']['triggerAfter']) : 5;
    $factor = isset($config['noSubmitDisconnectEscalation']['factor']) ? max(1.0, (float)$config['noSubmitDisconnectEscalation']['factor']) : 10.0;
    $maxNetworkFraction = isset($config['noSubmitDisconnectEscalation']['maxNetworkFraction']) ? max(0.0, (float)$config['noSubmitDisconnectEscalation']['maxNetworkFraction']) : 1.0;
    $bulldozerLimit = isset($config['noSubmitDisconnectEscalation']['bulldozerLimit']) ? max(0.0, (float)$config['noSubmitDisconnectEscalation']['bulldozerLimit']) : 0.0;
    $firstProbeNetworkFraction = isset($config['noSubmitDisconnectEscalation']['firstProbeNetworkFraction']) ? max(0.0, (float)$config['noSubmitDisconnectEscalation']['firstProbeNetworkFraction']) : 0.25;
    $coalesceSeconds = isset($config['noSubmitDisconnectEscalation']['coalesceSeconds']) ? max(0, (int)$config['noSubmitDisconnectEscalation']['coalesceSeconds']) : 20;
    $minEscalationSeconds = isset($config['noSubmitDisconnectEscalation']['minSecondsBetweenEscalations']) ? max(0, (int)$config['noSubmitDisconnectEscalation']['minSecondsBetweenEscalations']) : 60;

    $lastNoSubmitTime = isset($workers[$publicKeyId]['lastNoSubmitDisconnectTime']) ? (int)$workers[$publicKeyId]['lastNoSubmitDisconnectTime'] : 0;
    $currentCount = isset($workers[$publicKeyId]['noSubmitDisconnects']) ? (int)$workers[$publicKeyId]['noSubmitDisconnects'] : 0;
    if ($coalesceSeconds > 0 && $lastNoSubmitTime > 0 && ($now - $lastNoSubmitTime) < $coalesceSeconds) {
        D('NO_SUBMIT_COALESCE worker=' . $publicKeyId .
            ' disconnects=' . $currentCount .
            ' reason=' . $reason .
            ' age=' . ($now - $lastNoSubmitTime) .
            ' coalesceSeconds=' . $coalesceSeconds);
        return;
    }

    $count = $currentCount + 1;
    $workers[$publicKeyId]['noSubmitDisconnects'] = $count;
    $workers[$publicKeyId]['lastNoSubmitDisconnectTime'] = $now;

    $currentDiff = isset($s['difficulty']) ? max(0.0, (float)$s['difficulty']) : (isset($config['poolTarget']) ? (float)$config['poolTarget'] : 1.0);
    $previousAuto = isset($workers[$publicKeyId]['autoStartDifficulty']) ? max(0.0, (float)$workers[$publicKeyId]['autoStartDifficulty']) : 0.0;
    $base = max($currentDiff, $previousAuto, isset($config['poolTarget']) ? (float)$config['poolTarget'] : 1.0);

    $network = isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0.0;
    if ($bulldozerLimit > 0) {
        $cap = $bulldozerLimit;
    } else {
        $cap = $network > 0 && $maxNetworkFraction > 0 ? ($network * $maxNetworkFraction) : (isset($config['vardiff']['maxDifficulty']) ? (float)$config['vardiff']['maxDifficulty'] : 1000000.0);
    }

    if ($count >= $triggerAfter) {
        $lastEscalationTime = isset($workers[$publicKeyId]['lastNoSubmitEscalationTime']) ? (int)$workers[$publicKeyId]['lastNoSubmitEscalationTime'] : 0;
        if ($minEscalationSeconds > 0 && $lastEscalationTime > 0 && ($now - $lastEscalationTime) < $minEscalationSeconds) {
            D('NO_SUBMIT_ESCALATE_WAIT worker=' . $publicKeyId .
                ' disconnects=' . $count .
                ' reason=' . $reason .
                ' age=' . ($now - $lastEscalationTime) .
                ' minSeconds=' . $minEscalationSeconds .
                ' autoStart=' . sprintf('%.8f', $previousAuto));
            return;
        }

        if ($cap > 0 && $previousAuto >= $cap && $currentDiff >= $cap) {
            D('NO_SUBMIT_AT_CAP worker=' . $publicKeyId .
                ' disconnects=' . $count .
                ' reason=' . $reason .
                ' autoStart=' . sprintf('%.8f', $previousAuto) .
                ' network=' . sprintf('%.8f', $network) .
                ' bulldozerLimit=' . sprintf('%.8f', $bulldozerLimit));
            return;
        }

        if ($previousAuto <= 0 && $network > 0 && $firstProbeNetworkFraction > 0) {
            $next = $network * $firstProbeNetworkFraction;
        } else {
            $next = $base * $factor;
        }
        if ($cap > 0 && $next > $cap) {
            $next = $cap;
        }
        $next = clampMinerSuggestedDifficulty($next);
        $workers[$publicKeyId]['autoStartDifficulty'] = $next;
        $workers[$publicKeyId]['lastNoSubmitEscalationTime'] = $now;
        D('NO_SUBMIT_ESCALATE worker=' . $publicKeyId .
            ' disconnects=' . $count .
            ' reason=' . $reason .
            ' currentDiff=' . sprintf('%.8f', $currentDiff) .
            ' previousAuto=' . sprintf('%.8f', $previousAuto) .
            ' nextAuto=' . sprintf('%.8f', $next) .
            ' network=' . sprintf('%.8f', $network) .
            ' bulldozerLimit=' . sprintf('%.8f', $bulldozerLimit) .
            ' firstProbeNetworkFraction=' . sprintf('%.8f', $firstProbeNetworkFraction));
    } else {
        D('NO_SUBMIT_TRACK worker=' . $publicKeyId .
            ' disconnects=' . $count .
            ' triggerAfter=' . $triggerAfter .
            ' reason=' . $reason .
            ' diff=' . sprintf('%.8f', $currentDiff));
    }
}

function shouldLogConnectionLifecycleState($state)
{
    // [CC-Stratum-3-091]
    // Raw internet noise usually connects and closes before mining.subscribe.
    // Keep stratum.log readable by logging disconnect lifecycle only once a
    // real Stratum session has begun, or when useful miner identity/activity
    // exists. This also keeps the same noise out of stratumDebug.log because
    // pre-subscribe connect/session-create debug logging is no longer emitted.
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

function sessionLifecycleState($connectionId, $now = null)
{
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
    $lastSeenAge = isset($s['lastSeen']) ? ($now - $s['lastSeen']) : '?';
    $lastShareAge = !empty($s['lastShareTime']) ? ($now - $s['lastShareTime']) : 'never';
    $lastNotifyAge = !empty($s['lastNotify']) ? ($now - $s['lastNotify']) : 'never';
    $banScore = isset($s['banScore']) ? $s['banScore'] : 0;

    return 'worker=' . $worker .
        ' subscribed=' . $subscribed .
        ' diff=' . $diff .
        ' shares=' . $shareCount .
        ' lastSeenAge=' . $lastSeenAge .
        ' lastShareAge=' . $lastShareAge .
        ' lastNotifyAge=' . $lastNotifyAge .
        ' banScore=' . $banScore;
}

function detectNonStratumPreamble($buffer)
{
    // [CC-Stratum-3-075-01]
    // Classify the very first bytes of a fresh connection. Returns '' when the
    // data looks like (the start of) a Stratum JSON line, otherwise a short
    // close-reason string used by closeClient().
    if ($buffer === '') {
        return '';
    }

    $b0 = ord($buffer[0]);

    // TLS record layer: ContentType=handshake (0x16), major version 0x03.
    // Seen when miners/rentals connect with stratum+ssl:// to a plain port.
    if ($b0 === 0x16 && strlen($buffer) >= 2 && ord($buffer[1]) === 0x03) {
        return 'tls_handshake';
    }

    // Plain HTTP probes (pool checkers, browsers, proxy CONNECT attempts).
    foreach (['GET ', 'POST ', 'HEAD ', 'PUT ', 'CONNECT ', 'OPTIONS '] as $verb) {
        if (strncmp($buffer, $verb, strlen($verb)) === 0) {
            return 'http_probe';
        }
    }

    // Stratum requests are printable JSON lines. Any other control byte at the
    // start of the stream is binary garbage (port scans, wrong protocol).
    if ($b0 < 0x20 && $b0 !== 0x0a && $b0 !== 0x0d && $b0 !== 0x09) {
        return 'binary_garbage';
    }

    return '';
}

function handleClientRequest($connectionId, $line)
{
    if (isConnectionBanned($connectionId)) {
        return [E(null, 20, 'Temporarily banned')];
    }

    $request = json_decode($line, true);

    if (!is_array($request)) {
        addBanScore($connectionId, 1, 'invalidJson');
        return [E(null, 20, 'Invalid JSON')];
    }

    if (isConnectionBanned($connectionId)) {
        return [E(isset($request['id']) ? $request['id'] : null, 20, 'Temporarily banned')];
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

/* =========================
   stratumMethods.php
   ========================= */

function handleSubscribe($connectionId, $request)
{
    global $sessions, $config;

    $extranonce1 = getNewExtranonce1();

    $sessions[$connectionId]['subscribed'] = true;
    $sessions[$connectionId]['extranonce1'] = $extranonce1;

    // [CC-Stratum-3-075-02]
    // Do not blindly reset to poolTarget: a suggest_difficulty or an authorize
    // (with d= password / remembered difficulty) may already have arrived.
    if (empty($sessions[$connectionId]['authorized'])) {
        $pending = isset($sessions[$connectionId]['pendingSuggestedDifficulty']) ? (float)$sessions[$connectionId]['pendingSuggestedDifficulty'] : 0.0;
        $honorPreference = !isset($config['vardiff']['honorSuggestDifficulty']) || !empty($config['vardiff']['honorSuggestDifficulty']);
        if ($honorPreference && $pending > 0) {
            $sessions[$connectionId]['difficulty'] = clampMinerSuggestedDifficulty($pending);
        } else {
            $sessions[$connectionId]['difficulty'] = $config['poolTarget'];
        }
    }

    $sessions[$connectionId]['lastNotify'] = time();

    D('SESSION_SUBSCRIBE connection=' . $connectionId .
        ' extranonce1=' . bin2hex($extranonce1) .
        ' extranonce2Size=' . $config['extranonce2Size'] .
        ' diff=' . $sessions[$connectionId]['difficulty'] .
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

    // [CC-Stratum-3-075-02]
    // Single handshake notify: the first job is sent only when the connection
    // is both subscribed and authorized. The job needs the worker name because
    // the worker address becomes the coinbase reward script; a job built
    // before authorize would pay the pool address instead of the miner.
    return array_merge($responses, makeHandshakeCompletionResponses($connectionId));
}

function makeHandshakeCompletionResponses($connectionId)
{
    global $sessions;

    if (empty($sessions[$connectionId]['subscribed']) || empty($sessions[$connectionId]['authorized'])) {
        D('HANDSHAKE_WAIT connection=' . $connectionId .
            ' subscribed=' . (!empty($sessions[$connectionId]['subscribed']) ? 'yes' : 'no') .
            ' authorized=' . (!empty($sessions[$connectionId]['authorized']) ? 'yes' : 'no'));
        return [];
    }

    // [CC-Stratum-3-083]
    // Guard the one-time initial job. Some miners/proxies repeat subscribe or
    // authorize, or send messages in unusual order. Once a valid first notify
    // has been produced for this connection, further handshake-completion calls
    // must not create another initial job.
    if (!empty($sessions[$connectionId]['handshakeNotifySent'])) {
        D('HANDSHAKE_NOTIFY_SKIPPED connection=' . $connectionId .
            ' reason=already_sent' .
            ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
            ' diff=' . (isset($sessions[$connectionId]['difficulty']) ? $sessions[$connectionId]['difficulty'] : '?'));
        return [];
    }

    D('HANDSHAKE_COMPLETE connection=' . $connectionId .
        ' worker=' . (isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '') .
        ' diff=' . $sessions[$connectionId]['difficulty']);

    $responses = [makeSetDifficulty($sessions[$connectionId]['difficulty'])];

    $notify = makeCurrentNotify($connectionId, true);
    if ($notify !== null) {
        $responses[] = $notify;
        $sessions[$connectionId]['handshakeNotifySent'] = true;
        $sessions[$connectionId]['lastNotify'] = time();
    }

    return $responses;
}

function handleAuthorize($connectionId, $request)
{
    global $sessions, $config;

    $params = isset($request['params']) ? $request['params'] : [];
    $worker = isset($params[0]) ? $params[0] : '';
    $password = isset($params[1]) ? $params[1] : '';

    $sessions[$connectionId]['worker'] = $worker;
    $sessions[$connectionId]['authorized'] = true;
    $identity = initWorkerIdentity($connectionId, $worker);

    // [CC-Stratum-3-075-02]
    // Initial difficulty priority: password d=/diff= > suggested difficulty
    // (possibly received before subscribe) > remembered (relieved) > base.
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

    $sessions[$connectionId]['difficulty'] = $chosen;

    D('SESSION_AUTHORIZE connection=' . $connectionId .
        ' worker=' . $worker .
        ' diff=' . $sessions[$connectionId]['difficulty'] .
        ' reason=' . $reason .
        ' passwordDiff=' . sprintf('%.8f', $passwordDiff) .
        ' pendingSuggested=' . sprintf('%.8f', $pending));

    $responses = [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ]),
    ];

    // [CC-Stratum-3-075-02]
    // No unconditional notify here anymore. The single handshake notify is
    // produced once subscribed+authorized both hold, whichever came last.
    return array_merge($responses, makeHandshakeCompletionResponses($connectionId));
}

function handleGetTransactions($connectionId, $request)
{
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

    // DEBUG POW
    D('GETTX job=' . $jobId . ' count=' . count($txs));

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => $txs,
            'error' => null,
        ]),
    ];
}

function handleExtranonceSubscribe($connectionId, $request)
{
    // [CC-Stratum-3-075-01] / [CC-Stratum-3-108]
    // This server never sends mining.set_extranonce (every TCP connection gets
    // its own extranonce1 at subscribe), so answer false instead of falsely
    // advertising the capability toward proxies that multiplex sessions.
    // Important: still answer the request. Some proxies disconnect when the
    // request is ignored, but can continue when they receive result=false.
    D('EXTRANONCE_SUBSCRIBE connection=' . $connectionId . ' result=false reason=set_extranonce_not_supported');
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => null,
        ]),
    ];
}

function handleSuggestDifficulty($connectionId, $request)
{
    global $sessions, $config, $workers;

    // [CC-Stratum-3-075-02]
    // Honor the miner-preferred difficulty (clamped) when configured. When the
    // handshake is not complete yet (suggest_difficulty often arrives before
    // mining.subscribe), only remember it as pendingSuggestedDifficulty; it is
    // applied by subscribe/authorize once the session can receive work. When
    // honorSuggestDifficulty=false the 3-075 ignore behavior applies: reply
    // true, do not touch the session, do not send set_difficulty.
    $honorPreference = !isset($config['vardiff']['honorSuggestDifficulty']) || !empty($config['vardiff']['honorSuggestDifficulty']);
    $params = isset($request['params']) ? $request['params'] : [];
    $requested = isset($params[0]) && is_numeric($params[0]) ? (float)$params[0] : 0.0;

    $okResponse = json_encode([
        'id' => isset($request['id']) ? $request['id'] : null,
        'result' => true,
        'error' => null,
    ]);

    if (!$honorPreference || $requested <= 0 || !isset($sessions[$connectionId])) {
        D('SUGGEST_DIFFICULTY_IGNORED connection=' . $connectionId .
            ' requested=' . sprintf('%.8f', $requested) .
            ' honor=' . ($honorPreference ? 'yes' : 'no'));
        return [$okResponse];
    }

    $sessions[$connectionId]['pendingSuggestedDifficulty'] = $requested;

    $handshakeComplete = !empty($sessions[$connectionId]['subscribed']) && !empty($sessions[$connectionId]['authorized']);

    if (!$handshakeComplete) {
        D('SUGGEST_DIFFICULTY_PENDING connection=' . $connectionId .
            ' requested=' . sprintf('%.8f', $requested) .
            ' subscribed=' . (!empty($sessions[$connectionId]['subscribed']) ? 'yes' : 'no') .
            ' authorized=' . (!empty($sessions[$connectionId]['authorized']) ? 'yes' : 'no'));
        return [$okResponse];
    }

    $chosen = clampMinerSuggestedDifficulty($requested);
    $current = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : 0.0;
    $sessions[$connectionId]['difficulty'] = $chosen;
    $sessions[$connectionId]['lastDifficultyChange'] = time();

    // Remember the preference only when authorize has already cached a valid
    // worker identity. No public-key/address validation happens in this path.
    rememberWorkerDifficulty($connectionId, $chosen, time());

    D('SUGGEST_DIFFICULTY_APPLIED connection=' . $connectionId .
        ' requested=' . sprintf('%.8f', $requested) .
        ' previous=' . sprintf('%.8f', $current) .
        ' chosen=' . sprintf('%.8f', $chosen));

    $responses = [$okResponse, makeSetDifficulty($chosen)];

    // Send a fresh job so the new difficulty reliably applies (same rationale
    // as the vardiff notify in updateVardiffOnSubmit()).
    $notify = makeCurrentNotify($connectionId, false);
    if ($notify !== null) {
        $responses[] = $notify;
    }

    return $responses;
}

function parsePasswordDifficulty($password)
{
    // [CC-Stratum-3-075-01]
    // Extract d=N or diff=N from an authorize password like "x;d=512",
    // "d=64,strict" or "diff=0.5". Returns 0.0 when absent/invalid.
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

function clampDifficulty($difficulty)
{
    global $config, $template;

    // [CC-Stratum-3-075-01]
    // Shared clamping for vardiff, suggest_difficulty and password difficulty:
    // bounded by vardiff min/max and the network-aware cap so a miner can
    // never request a difficulty above the chain-protection limit.
    $difficulty = (float)$difficulty;

    $min = isset($config['vardiff']['minDifficulty']) ? (float)$config['vardiff']['minDifficulty'] : 0.0001;
    $max = isset($config['vardiff']['maxDifficulty']) ? (float)$config['vardiff']['maxDifficulty'] : 1000000.0;

    if ($difficulty < $min) {
        $difficulty = $min;
    }
    if ($difficulty > $max) {
        $difficulty = $max;
    }

    if (!empty($config['vardiff']['networkAware'])) {
        $networkDifficulty = isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0.0;
        $fraction = isset($config['vardiff']['maxNetworkDifficultyFraction']) ? (float)$config['vardiff']['maxNetworkDifficultyFraction'] : 0.5;
        $networkCap = $networkDifficulty * $fraction;
        if ($networkCap > 0 && $difficulty > $networkCap) {
            $difficulty = max($min, $networkCap);
        }
    }

    return $difficulty;
}

function clampInitialDifficulty($difficulty)
{
    global $config, $template;

    // [CC-Stratum-3-075-02]
    // Stricter cap for the initial/preferred difficulty at handshake time.
    // Runtime vardiff may climb to maxNetworkDifficultyFraction; a fresh
    // session is capped at maxInitialNetworkDifficultyFraction so the miner
    // produces early shares and the dialog is observable before vardiff
    // takes over.
    $difficulty = clampDifficulty($difficulty);

    $fraction = isset($config['vardiff']['maxInitialNetworkDifficultyFraction']) ? (float)$config['vardiff']['maxInitialNetworkDifficultyFraction'] : 0.10;
    $networkDifficulty = isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0.0;
    $min = isset($config['vardiff']['minDifficulty']) ? (float)$config['vardiff']['minDifficulty'] : 0.0001;

    $initialCap = $networkDifficulty * $fraction;
    if ($initialCap > 0 && $difficulty > $initialCap) {
        $difficulty = max($min, $initialCap);
    }

    return $difficulty;
}

function clampMinerSuggestedDifficulty($difficulty)
{
    global $config;

    // [CC-Stratum-3-150]
    // mining.suggest_difficulty is a miner/proxy preference. Do not apply the
    // startup/network-awareness cap here: rented rigs and proxies use this to
    // tell the pool what they can handle. VARDIFF and coreSubmitThrottle remain
    // responsible for protecting the daemon and chain if reality disagrees.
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

function handleClientGetVersion($connectionId, $request)
{
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => 'CommunityCoins PHP Stratum',
            'error' => null,
        ]),
    ];
}

function handleMiningConfigure($connectionId, $request)
{
    // [CC-Stratum-3-075-01]
    // Echo every requested extension (e.g. "version-rolling",
    // "minimum-difficulty", "subscribe-extranonce") as false. Some firmware
    // mis-handles an empty result object; an explicit per-extension refusal is
    // the documented way to decline.
    $params = isset($request['params']) ? $request['params'] : [];
    $extensions = isset($params[0]) && is_array($params[0]) ? $params[0] : [];

    $result = new stdClass();
    foreach ($extensions as $extension) {
        if (is_string($extension) && $extension !== '') {
            $result->{$extension} = false;
        }
    }

    D('MINING_CONFIGURE connection=' . $connectionId .
        ' extensions=' . json_encode($extensions));

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => $result,
            'error' => null,
        ]),
    ];
}


function getConfiguredTargetBlockSeconds()
{
    global $config;

    $candidates = [];
    if (isset($config['coin']['targetBlockSeconds'])) {
        $candidates[] = $config['coin']['targetBlockSeconds'];
    }
    if (isset($config['coin']['targetBlockTime'])) {
        $candidates[] = $config['coin']['targetBlockTime'];
    }
    if (isset($config['vardiff']['targetBlockSeconds'])) {
        $candidates[] = $config['vardiff']['targetBlockSeconds'];
    }

    foreach ($candidates as $value) {
        if (is_numeric($value) && (int)$value > 0) {
            return (int)$value;
        }
    }

    return 120;
}

function getAcceptedBlockCooldownSeconds()
{
    global $config;

    $cfg = isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])
        ? $config['coreSubmitThrottle']
        : [];

    if (array_key_exists('acceptedBlockCooldownSeconds', $cfg)
        && $cfg['acceptedBlockCooldownSeconds'] !== null
        && $cfg['acceptedBlockCooldownSeconds'] !== '') {
        return max(0, (int)$cfg['acceptedBlockCooldownSeconds']);
    }

    return getConfiguredTargetBlockSeconds();
}

function getCoreThrottleWorkerKey($connectionId, $worker)
{
    $worker = is_string($worker) ? trim($worker) : '';
    return $worker !== '' ? $worker : ('connection:' . $connectionId);
}

function getCoreSubmitThrottleDecision($connectionId, $worker, $jobId)
{
    global $config, $workers;

    $cfg = isset($config['coreSubmitThrottle']) && is_array($config['coreSubmitThrottle'])
        ? $config['coreSubmitThrottle']
        : [];

    if (empty($cfg['enabled'])) {
        return ['throttle' => false, 'reason' => 'disabled', 'remaining' => 0, 'workerKey' => getCoreThrottleWorkerKey($connectionId, $worker), 'acceptedCooldown' => getAcceptedBlockCooldownSeconds()];
    }

    $now = time();
    $workerKey = getCoreThrottleWorkerKey($connectionId, $worker);

    if (!isset($workers[$workerKey]) || !is_array($workers[$workerKey])) {
        $workers[$workerKey] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
    }

    $acceptedCooldown = getAcceptedBlockCooldownSeconds();
    if ($acceptedCooldown > 0 && !empty($workers[$workerKey]['lastAcceptedBlockTime'])) {
        $age = $now - (int)$workers[$workerKey]['lastAcceptedBlockTime'];
        if ($age < $acceptedCooldown) {
            return [
                'throttle' => true,
                'reason' => 'acceptedBlockCooldown',
                'remaining' => $acceptedCooldown - $age,
                'workerKey' => $workerKey,
                'acceptedCooldown' => $acceptedCooldown,
            ];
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
            ];
        }
    }

    return ['throttle' => false, 'reason' => 'allowed', 'remaining' => 0, 'workerKey' => $workerKey, 'acceptedCooldown' => $acceptedCooldown];
}

function rememberCoreSubmitResult($connectionId, $worker, $classification)
{
    global $workers;

    $workerKey = getCoreThrottleWorkerKey($connectionId, $worker);
    if (!isset($workers[$workerKey]) || !is_array($workers[$workerKey])) {
        $workers[$workerKey] = ['aggregateCount' => 0, 'sumSubsidy' => 0];
    }

    $now = time();
    $workers[$workerKey]['lastCoreSubmitTime'] = $now;

    if ($classification === 'accepted') {
        $workers[$workerKey]['lastAcceptedBlockTime'] = $now;
    }
}

function handleSubmit($connectionId, $request)
{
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

    initializeCorePrecheckLogs();
    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_ENTER connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' ntime=' . coreFormatValue($ntime) .
        ' nonce=' . coreFormatValue($nonce));

    $difficultyResponses = updateVardiffOnSubmit($connectionId);

    if (!empty($config['vardiff']['testModeAcceptAllSubmits'])) {
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_TESTMODE_SKIP connection=' . $connectionId .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId));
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
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_VALIDATE_FAILED connection=' . $connectionId .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId) .
            ' reason=' . coreFormatValue(isset($result['reason']) ? $result['reason'] : 'Invalid share'));
        logCorePrecheckSkipped($connectionId, $worker, $jobId, isset($result['reason']) ? $result['reason'] : 'Invalid share', $ntime, $nonce);
        return [json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => false,
            'error' => [23, isset($result['reason']) ? $result['reason'] : 'Invalid share', null],
        ])];
    }

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_VALIDATED connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' blockBytes=' . (isset($result['blockHex']) ? (strlen($result['blockHex']) / 2) : 0) .
        ' height=' . (isset($result['job']['height']) ? $result['job']['height'] : 0));

    logHeaderEquivalence($connectionId, $worker, $jobId, $result, $ntime, $nonce);

    $throttle = getCoreSubmitThrottleDecision($connectionId, $worker, $jobId);
    if (!empty($throttle['throttle'])) {
        $classification = 'core-throttled';
        $submit = [
            'result' => null,
            'error' => null,
            'throttled' => true,
            'reason' => $throttle['reason'],
        ];

        D('SUBMITBLOCK_THROTTLED connection=' . $connectionId .
            ' worker=' . $worker .
            ' workerKey=' . $throttle['workerKey'] .
            ' job=' . $jobId .
            ' reason=' . $throttle['reason'] .
            ' remaining=' . $throttle['remaining'] .
            ' acceptedCooldown=' . (isset($throttle['acceptedCooldown']) ? $throttle['acceptedCooldown'] : '?') .
            ' targetBlockSeconds=' . getConfiguredTargetBlockSeconds() .
            ' submittedJobDiff=' . (isset($sessions[$connectionId]['lastSubmittedJobDifficulty']) ? sprintf('%.8f', $sessions[$connectionId]['lastSubmittedJobDifficulty']) : '?'));

        recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce);

        return array_merge([json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ])], $difficultyResponses);
    }

    initializeCorePrecheckLogs();
    $corePrecheck = corePrecheckBlock($result, $connectionId, $worker, $jobId);

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_SUBMITBLOCK_START connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId));

    $submit = submitBlock($result['blockHex']);
    $classification = classifySubmitBlockResult($submit);
    rememberCoreSubmitResult($connectionId, $worker, $classification);

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_SUBMITBLOCK_DONE connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' submitblock=' . (isset($submit['result']) ? coreFormatValue($submit['result']) : 'null') .
        ' classification=' . coreFormatValue($classification));

    logCorePrecheck($connectionId, $worker, $jobId, $result, $corePrecheck, $submit, $classification, $ntime, $nonce);

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_LOG_DONE connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' classification=' . coreFormatValue($classification));

    D('SUBMITBLOCK connection=' . $connectionId .
        ' job=' . $jobId .
        ' classification=' . $classification .
        ' coreResult=' . (isset($submit['result']) && $submit['result'] !== null ? $submit['result'] : 'null'));

    recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce);

    if ($classification === 'accepted') {
        clearBanScore($connectionId);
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


function addBanScore($connectionId, $points, $reason)
{
    global $sessions, $config;

    if (!isset($sessions[$connectionId])) return;

    if (time() - $sessions[$connectionId]['banScoreTime'] > $config['ban']['decaySeconds']) {
        $sessions[$connectionId]['banScore'] = 0;
    }

    $sessions[$connectionId]['banScoreTime'] = time();
    $sessions[$connectionId]['banScore'] += $points;

    D('BANSCORE connection=' . $connectionId . ' +' . $points . ' reason=' . $reason . ' total=' . $sessions[$connectionId]['banScore']);

    if ($sessions[$connectionId]['banScore'] >= $config['ban']['threshold']) {
        $sessions[$connectionId]['bannedUntil'] = time() + $config['ban']['banSeconds'];
        L('BANNED connection=' . $connectionId . ' seconds=' . $config['ban']['banSeconds'] . ' reason=' . $reason);
    }
}

function clearBanScore($connectionId)
{
    global $sessions;

    if (!isset($sessions[$connectionId])) return;

    $sessions[$connectionId]['banScore'] = 0;
    $sessions[$connectionId]['bannedUntil'] = 0;
    $sessions[$connectionId]['banScoreTime'] = time();

    D('BANSCORE connection=' . $connectionId . ' cleared');
}

function isConnectionBanned($connectionId)
{
    global $sessions;

    if (!isset($sessions[$connectionId])) {
        return false;
    }

    if (empty($sessions[$connectionId]['bannedUntil'])) {
        return false;
    }

    if ($sessions[$connectionId]['bannedUntil'] <= time()) {
        $sessions[$connectionId]['bannedUntil'] = 0;
        return false;
    }

    return true;
}

function getInitialDifficultyForWorker($worker, $identity = null)
{
    global $workers, $config;

    // [CC-Stratum-3-091]
    // The hot path must not repeatedly validate worker addresses. Authorize
    // passes the cached workerIdentity created by initWorkerIdentity(). The
    // fallback below is retained only for older internal callers.
    if ($identity === null) {
        $isValid = validPublicKey($worker);
        $identity = [
            'valid' => $isValid,
            'publicKeyId' => $isValid ? $worker : '',
            'workerName' => $worker,
        ];
    }

    $publicKeyId = (!empty($identity['valid']) && !empty($identity['publicKeyId'])) ? $identity['publicKeyId'] : '';

    $base = isset($config['poolTarget']) ? $config['poolTarget'] : 1;
    $reliefFactor = isset($config['vardiff']['reconnectReliefFactor']) ? $config['vardiff']['reconnectReliefFactor'] : 4;
    $isValidWorker = ($publicKeyId !== '');
    $hasRemembered = ($isValidWorker && isset($workers[$publicKeyId]['difficulty']));
    $remembered = $hasRemembered ? (float)$workers[$publicKeyId]['difficulty'] : 0.0;
    $relieved = $hasRemembered ? ($remembered / $reliefFactor) : 0.0;
    $autoStart = ($isValidWorker && isset($workers[$publicKeyId]['autoStartDifficulty'])) ? (float)$workers[$publicKeyId]['autoStartDifficulty'] : 0.0;
    $chosen = $base;
    $reason = 'base';

    if (!$isValidWorker) {
        $reason = 'invalidWorker';
    } elseif ($autoStart > 0 && (!$hasRemembered || $autoStart > $relieved)) {
        $chosen = $autoStart;
        $reason = 'noSubmitAutoStart';
    } elseif (!$hasRemembered) {
        $reason = 'noRememberedDifficulty';
    } elseif ($relieved < $base) {
        $reason = 'relievedBelowBase';
    } else {
        $chosen = $relieved;
        $reason = 'rememberedRelieved';
    }

    D('INITIAL_DIFF worker=' . $worker .
        ' publicKeyId=' . ($publicKeyId !== '' ? $publicKeyId : '-') .
        ' validPublicKey=' . ($isValidWorker ? 'yes' : 'no') .
        ' remembered=' . sprintf('%.8f', $remembered) .
        ' reliefFactor=' . sprintf('%.8f', $reliefFactor) .
        ' relieved=' . sprintf('%.8f', $relieved) .
        ' autoStart=' . sprintf('%.8f', $autoStart) .
        ' base=' . sprintf('%.8f', $base) .
        ' chosen=' . sprintf('%.8f', $chosen) .
        ' reason=' . $reason);

    return $chosen;
}


function resetNoSubmitDisconnectEscalationOnSubmit($connectionId)
{
    global $sessions, $workers;

    if (!isset($sessions[$connectionId]['workerIdentity']) || !is_array($sessions[$connectionId]['workerIdentity'])) {
        return;
    }
    $identity = $sessions[$connectionId]['workerIdentity'];
    if (empty($identity['valid']) || empty($identity['publicKeyId'])) {
        return;
    }
    $publicKeyId = (string)$identity['publicKeyId'];
    if (!isset($workers[$publicKeyId]) || !is_array($workers[$publicKeyId])) {
        return;
    }

    $workers[$publicKeyId]['lastSubmitTime'] = time();

    if (!empty($workers[$publicKeyId]['noSubmitDisconnects']) || !empty($workers[$publicKeyId]['autoStartDifficulty'])) {
        D('NO_SUBMIT_RESET worker=' . $publicKeyId .
            ' disconnects=' . (isset($workers[$publicKeyId]['noSubmitDisconnects']) ? (int)$workers[$publicKeyId]['noSubmitDisconnects'] : 0) .
            ' autoStart=' . (isset($workers[$publicKeyId]['autoStartDifficulty']) ? sprintf('%.8f', (float)$workers[$publicKeyId]['autoStartDifficulty']) : '0.00000000'));
    }

    $workers[$publicKeyId]['noSubmitDisconnects'] = 0;
    $workers[$publicKeyId]['autoStartDifficulty'] = 0.0;
}

function updateVardiffOnSubmit($connectionId)
{
    global $sessions, $config, $template, $workers;

    if (empty($config['vardiff']['enabled']) || !isset($sessions[$connectionId])) {
        return [];
    }

    $now = time();
    $responses = [];

    $sessions[$connectionId]['shareCount']++;
    resetNoSubmitDisconnectEscalationOnSubmit($connectionId);

    $current = isset($sessions[$connectionId]['difficulty']) ? $sessions[$connectionId]['difficulty'] : $config['poolTarget'];
    $new = $current;

    // This is the difficulty that applied to the work just submitted.
    // VARDIFF changes below only apply to the next job/notify.
    $sessions[$connectionId]['lastSubmittedJobDifficulty'] = $current;
    $sessions[$connectionId]['lastNextSessionDifficulty'] = $current;
    $sessions[$connectionId]['lastVardiffInterval'] = null;
    $sessions[$connectionId]['lastVardiffChanged'] = false;

    if (empty($sessions[$connectionId]['lastShareTime'])) {
        $sessions[$connectionId]['lastShareTime'] = $now;
        D('VARDIFF_SAMPLE connection=' . $connectionId .
            ' interval=first' .
            ' submittedJobDiff=' . sprintf('%.8f', $current) .
            ' nextSessionDiff=' . sprintf('%.8f', $new));
        return [];
    }

    $interval = $now - $sessions[$connectionId]['lastShareTime'];
    $sessions[$connectionId]['lastShareTime'] = $now;
    $sessions[$connectionId]['lastVardiffInterval'] = $interval;

    if ($interval < $config['vardiff']['adjustUpAfter']) {
        $new = $current * $config['vardiff']['factor'];
    } elseif ($interval > $config['vardiff']['adjustDownAfter']) {
        $new = $current / $config['vardiff']['factor'];
    }

    if (!empty($config['vardiff']['networkAware']) && $interval > 0) {
        $networkDifficulty = isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0;

        if ($networkDifficulty > 0 && $interval < $config['vardiff']['heavyMinerShareSeconds']) {
            $new = max($new, $current * $config['vardiff']['heavyMinerFactor']);
        }

        if ($networkDifficulty > 0) {
            $networkCap = $networkDifficulty * $config['vardiff']['maxNetworkDifficultyFraction'];
            if ($networkCap > 0) {
                $new = min($new, $networkCap);
            }
        }
    }

    if ($new < $config['vardiff']['minDifficulty']) {
        $new = $config['vardiff']['minDifficulty'];
    }

    if ($new > $config['vardiff']['maxDifficulty']) {
        $new = $config['vardiff']['maxDifficulty'];
    }

    $sessions[$connectionId]['lastNextSessionDifficulty'] = $new;
    $sessions[$connectionId]['lastVardiffChanged'] = ($new != $current);

    if ($new != $current) {
        $sessions[$connectionId]['difficulty'] = $new;

        rememberWorkerDifficulty($connectionId, $new, $now);
        $sessions[$connectionId]['lastDifficultyChange'] = $now;
        // DEBUG POW
        D('VARDIFF connection=' . $connectionId .
            ' interval=' . $interval .
            ' submittedJobDiff=' . sprintf('%.8f', $current) .
            ' nextSessionDiff=' . sprintf('%.8f', $new) .
            ' network=' . (isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0));
        $responses[] = makeSetDifficulty($new);
        // Send a fresh notify so BFGMiner reliably applies the new difficulty.
        // makeCurrentNotify() creates unique coinbase data per job, so this
        // does not restart the same search space under a different job id.
        $responses[] = makeCurrentNotify($connectionId, false);
    } else {
        D('VARDIFF_SAMPLE connection=' . $connectionId .
            ' interval=' . $interval .
            ' submittedJobDiff=' . sprintf('%.8f', $current) .
            ' nextSessionDiff=' . sprintf('%.8f', $new) .
            ' network=' . (isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0));
    }

    return $responses;
}

function getNetworkDifficulty()
{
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

function getNewExtranonce1()
{
    global $stratum;
    $value = $stratum['nextExtranonce1'];
    $stratum['nextExtranonce1']++;
    return pack('N', $value);
}

function makeSetDifficulty($difficulty)
{
    return json_encode([
        'id' => null,
        'method' => 'mining.set_difficulty',
        'params' => [$difficulty],
    ]);
}

function buildConnectionJob($connectionId, $jobId = '')
{
    global $template, $sessions;

    if (empty($template) || empty($template['prevhash'])) {
        return false;
    }

    $job = $template;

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

function makeCurrentNotify($connectionId, $cleanJobs)
{
    global $template, $jobs, $stratum;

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
    $jobs[$job['jobId']] = $job;

    // [CC-Stratum-3-075]
    // $job['prevhash'] is the internal/full-byte-reversed prevhash used for Core
    // submitblock reconstruction. Stratum notify expects word-reversed display
    // format, equivalent to Python util.reverse_hash(previousblockhash).
    $notifyPrevhash = reverseBytesInsideHex32Words($job['prevhash']);
    if ($notifyPrevhash === '') {
        D('NOTIFY_FAIL connection=' . $connectionId . ' reason=bad_notify_prevhash internalPrevhash=' . (isset($job['prevhash']) ? $job['prevhash'] : ''));
        return null;
    }

    $session = isset($GLOBALS['sessions'][$connectionId]) ? $GLOBALS['sessions'][$connectionId] : [];
    debugHeaderLine('NOTIFY', [
        'connection' => $connectionId,
        'job' => $job['jobId'],
        'clean' => $cleanJobs ? 'true' : 'false',
        'worker' => isset($job['worker']) ? $job['worker'] : '',
        'extranonce1' => isset($session['extranonce1']) ? bin2hex($session['extranonce1']) : '',
        'extranonce2Size' => isset($GLOBALS['config']['extranonce2Size']) ? $GLOBALS['config']['extranonce2Size'] : '',
        'rpcPrev' => isset($job['rpcPrev']) ? $job['rpcPrev'] : '',
        'internalPrevhash' => isset($job['prevhash']) ? $job['prevhash'] : '',
        'notifyPrevhash' => $notifyPrevhash,
        'version' => isset($job['version']) ? $job['version'] : '',
        'nbits' => isset($job['nbits']) ? $job['nbits'] : '',
        'ntime' => isset($job['ntime']) ? $job['ntime'] : '',
        'coinb1' => isset($job['coinb1']) ? $job['coinb1'] : '',
        'coinb2' => isset($job['coinb2']) ? $job['coinb2'] : '',
        'merkleBranch' => isset($job['merkleBranch']) ? $job['merkleBranch'] : [],
        'coinbaseUniqueHex' => isset($job['coinbaseUniqueHex']) ? $job['coinbaseUniqueHex'] : '',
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

function sendCurrentNotify($sock, $connectionId, $cleanJobs)
{
    $notify = makeCurrentNotify($connectionId, $cleanJobs);
    if ($notify === null) {
        D('NOTIFY_FAIL connection=' . $connectionId . ' reason=makeCurrentNotify_null');
        return false;
    }
    $written = @fwrite($sock, $notify . "\n");
    if ($written === false || $written === 0) {
        D('NOTIFY_FAIL connection=' . $connectionId . ' reason=write_failed bytes=' . strlen($notify));
        return false;
    }
    @fflush($sock);
    return true;
}


function logDirPath()
{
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

function logFilePath($filename)
{
    return logDirPath() . $filename;
}


function miningStatsPath()
{
    return logFilePath('mining_stats.log');
}

function miningEventsPath()
{
    return logFilePath('mining_events.log');
}

function achievementsPath()
{
    return logFilePath('achievements.log');
}

function appendLogLine($path, $message)
{
    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "\n")) {
        $extra = "\n";
    }
    file_put_contents($path, $message . $extra, FILE_APPEND);
}

function D2($message)
{
    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    appendLogLine(miningStatsPath(), $message);
}

function DEvent($message)
{
    appendLogLine(miningEventsPath(), $message);
}

function DAchievement($message)
{
    appendLogLine(achievementsPath(), $message);
}

function recordMiningStats($connectionId, $worker, $jobId, $result, $submit, $classification, $ntime, $nonce)
{
    global $miningStats, $sessions;

    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    $now = time();

    if (empty($miningStats['startTime'])) {
        $miningStats['startTime'] = $now;
        $miningStats['lastSummaryTime'] = $now;
    }

    $shareDiff = 0.0;
    $nextSessionDiff = 0.0;
    $vardiffInterval = 'unknown';

    if (isset($sessions[$connectionId]['lastSubmittedJobDifficulty'])) {
        $shareDiff = (float)$sessions[$connectionId]['lastSubmittedJobDifficulty'];
    } elseif (isset($sessions[$connectionId]['difficulty'])) {
        $shareDiff = (float)$sessions[$connectionId]['difficulty'];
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
    } elseif ($classification === 'duplicate') {
        $miningStats['duplicate']++;
    } else {
        $miningStats['other']++;
    }

    if ($shareDiff > 0) {
        $miningStats['workDiffSum'] += $shareDiff;
    }

    if ($shareDiff > 0 && $netDiff > 0) {
        $miningStats['expectedBlocks'] += ($shareDiff / $netDiff);
    }

    $elapsed = max(1, $now - $miningStats['startTime']);
    $avgHashrate = ($miningStats['workDiffSum'] * 4294967296) / $elapsed;
    $avgMHs = $avgHashrate / 1000000;
    $chance = 1 - exp(-1 * $miningStats['expectedBlocks']);

    if ($classification !== 'high-hash') {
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
            ' submittedJobDiff=' . sprintf('%.8f', $shareDiff) .
            ' nextSessionDiff=' . sprintf('%.8f', $nextSessionDiff) .
            ' vardiffInterval=' . $vardiffInterval .
            ' netDiff=' . sprintf('%.8f', $netDiff) .
            ' classification=' . $classification .
            ' coreResult=' . $coreResult .
            ' blockBytes=' . $blockBytes .
            ' ntime=' . $ntime .
            ' nonce=' . $nonce .
            ' coinbaseHash=' . $coinbaseHash .
            ' merkleRoot=' . $merkleRoot .
            ' prevhashStratum=' . $prevhashStratum .
            ' prevhashRpc=' . $prevhashRpc;

        DEvent($eventLine);

        if ($classification === 'accepted') {
            DAchievement('ACHIEVEMENT ' . date('Y-m-d H:i:s', $now) .
                ' block=' . $height .
                ' finder=' . $worker .
                ' difficulty=' . sprintf('%.8f', $netDiff) .
                ' submittedJobDiff=' . sprintf('%.8f', $shareDiff) .
                ' job=' . $jobId .
                ' ntime=' . $ntime .
                ' nonce=' . $nonce .
                ' blockBytes=' . $blockBytes);
        }
    }

    $summarySeconds = defined('DEBUG_2_SUMMARY_SECONDS') ? DEBUG_2_SUMMARY_SECONDS : 300;
    if (($now - $miningStats['lastSummaryTime']) >= $summarySeconds) {
        $intervalElapsed = max(1, $now - $miningStats['lastSummaryTime']);
        $intervalSubmits = $miningStats['total'] - (isset($miningStats['lastSummaryTotal']) ? $miningStats['lastSummaryTotal'] : 0);
        $intervalAccepted = $miningStats['accepted'] - (isset($miningStats['lastSummaryAccepted']) ? $miningStats['lastSummaryAccepted'] : 0);
        $intervalHighHash = $miningStats['highHash'] - (isset($miningStats['lastSummaryHighHash']) ? $miningStats['lastSummaryHighHash'] : 0);
        $intervalWorkDiff = $miningStats['workDiffSum'] - (isset($miningStats['lastSummaryWorkDiffSum']) ? $miningStats['lastSummaryWorkDiffSum'] : 0.0);
        $intervalEstimatedHashrate = ($intervalWorkDiff > 0) ? (($intervalWorkDiff * 4294967296) / $intervalElapsed) : 0.0;
        $intervalEstimatedMHs = $intervalEstimatedHashrate / 1000000;
        $intervalAvgSubmitTime = ($intervalSubmits > 0) ? ($intervalElapsed / $intervalSubmits) : 0.0;
        $activeWorkers = countActiveWorkers();

        D2(date('Y-m-d H:i:s', $now) .
            ' SUMMARY' .
            ' intervalElapsed=' . $intervalElapsed .
            ' intervalSubmits=' . $intervalSubmits .
            ' intervalAccepted=' . $intervalAccepted .
            ' intervalHighHash=' . $intervalHighHash .
            ' intervalWorkDiff=' . sprintf('%.8f', $intervalWorkDiff) .
            ' intervalEstimatedMHs=' . sprintf('%.6f', $intervalEstimatedMHs) .
            ' intervalAvgSubmitTime=' . sprintf('%.2f', $intervalAvgSubmitTime) .
            ' activeWorkers=' . $activeWorkers);

        $miningStats['lastSummaryTime'] = $now;
        $miningStats['lastSummaryTotal'] = $miningStats['total'];
        $miningStats['lastSummaryHighHash'] = $miningStats['highHash'];
        $miningStats['lastSummaryAccepted'] = $miningStats['accepted'];
        $miningStats['lastSummaryWorkDiffSum'] = $miningStats['workDiffSum'];
    }
}


function countActiveWorkers()
{
    global $sessions;

    $workers = [];
    foreach ($sessions as $session) {
        if (empty($session['subscribed']) || empty($session['authorized'])) {
            continue;
        }
        if (empty($session['worker'])) {
            continue;
        }
        $workers[$session['worker']] = true;
    }

    return count($workers);
}

function E($id, $code, $message)
{
    return json_encode([
        'id' => $id,
        'result' => null,
        'error' => [$code, $message, null],
    ]);
}


function timestampedLogLine($message)
{
    // [CC-Stratum-3-091]
    // Keep existing mining-style timestamps intact, but ensure every new log
    // line emitted through the common helpers has a timestamp prefix.
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\b/', $message)) {
        return $message;
    }
    return date('Y-m-d H:i:s') . ' ' . $message;
}

function L($what)
{
    $what = timestampedLogLine($what);
    $extra = '';
    if (($what != '.') && (substr($what, -1) != "\n")) {
        $extra = "\n";
    }
    file_put_contents(logFilePath('stratum.log'), $what . $extra, FILE_APPEND);
    echo $what . $extra;
}

function D($what)
{
    if (defined('DEBUG_STRATUM_DEBUG') && !DEBUG_STRATUM_DEBUG) {
        return;
    }

    $what = timestampedLogLine($what);
    $extra = '';
    if (($what != '.') && (substr($what, -1) != "\n")) {
        $extra = "\n";
    }
    file_put_contents(logFilePath('stratumDebug.log'), $what . $extra, FILE_APPEND);
    echo $what . $extra;
}

if (!function_exists('debugHeaderLine')) {
function debugHeaderLine($label, array $data)
{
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

    D('HEADER_' . $label . ' ' . implode(' ', $parts));
}
}


/* =========================
   placeholders to complete
   ========================= */

function startupChecks()
{
    L('STARTUP version=' . (defined('CC_STRATUM_VERSION') ? CC_STRATUM_VERSION : 'unknown') .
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

    L('Daemon synchronized at height ' . $info['blocks']);
    initializeCorePrecheckLogs();
}
function refreshTemplate()
{
    $gbt = daemonRpc('getblocktemplate', []);

    if (!$gbt) {
        $gbt = daemonRpc('getblocktemplate', [[]]);
    }

    if (!$gbt || empty($gbt['previousblockhash'])) {
        L('Invalid block template');
        return false;
    }

    return refreshTemplateFromGbt($gbt);
}

function refreshTemplateFromGbt($gbt)
{
    global $template, $jobs, $stratum;

    $jobId = dechex($stratum['nextJobId']);
    $stratum['nextJobId']++;

    $template = [
        'jobId' => $jobId,
        'prevhash' => swapEndian($gbt['previousblockhash']),
        'coinb1' => '',
        'coinb2' => '',
        'merkleBranch' => [],
        'version' => sprintf('%08x', $gbt['version']),
        'nbits' => $gbt['bits'],
        'ntime' => sprintf('%08x', $gbt['curtime']),
        'target' => isset($gbt['target']) ? $gbt['target'] : '',
        'height' => isset($gbt['height']) ? $gbt['height'] : 0,
        'coinbaseValue' => isset($gbt['coinbasevalue']) ? $gbt['coinbasevalue'] : 0,
        'networkDifficulty' => getNetworkDifficulty(),
        'transactions' => isset($gbt['transactions']) ? $gbt['transactions'] : [],
        'raw' => $gbt,
    ];

    buildCoinbaseTransaction();
    buildMerkleBranch();

    $jobs[$jobId] = $template;

    L('New block template height=' . $template['height'] . ' job=' . $jobId);

    return true;
}
function daemonRpc($method, $params)
{
    $rpc = daemonRpcDetailed($method, $params);

    if (empty($rpc['ok'])) {
        L('RPC method failed: ' . $method . ' error=' . coreFormatValue(isset($rpc['error']) ? $rpc['error'] : 'unknown'));
        return null;
    }

    return array_key_exists('result', $rpc) ? $rpc['result'] : null;
}

function daemonRpcDetailed($method, $params)
{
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
        L('RPC error: ' . $error);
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
function validateSubmittedWork($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce)
{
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

    D('COINBASEHASH connection=' . $connectionId . ' hash=' . $coinbaseHash);

    $merkleRoot = calculateMerkleRoot($coinbaseHash, $check['job']['merkleBranch']);

    if ($merkleRoot === false) {
        return ['valid' => false, 'reason' => 'merkleRootFailed'];
    }

    D('MERKLEROOT connection=' . $connectionId . ' root=' . $merkleRoot . ' branchCount=' . count($check['job']['merkleBranch']));

    $miningHeaderHex = buildMiningHeaderHex($check['job'], $merkleRoot, $ntime, $nonce);
    $submitHeaderHex = buildSubmitHeaderHex($check['job'], $merkleRoot, $ntime, $nonce);

    if ($miningHeaderHex === false) {
        return ['valid' => false, 'reason' => 'miningHeaderFailed'];
    }

    if ($submitHeaderHex === false) {
        return ['valid' => false, 'reason' => 'submitHeaderFailed'];
    }

    D('MINING_HEADER connection=' . $connectionId . ' bytes=' . (strlen($miningHeaderHex) / 2) . ' version=' . $check['job']['version'] . ' nbits=' . $check['job']['nbits'] . ' ntime=' . $ntime . ' nonce=' . $nonce);
    D('MINING_HEADERHEX ' . $miningHeaderHex);
    D('SUBMIT_HEADER connection=' . $connectionId . ' bytes=' . (strlen($submitHeaderHex) / 2) . ' version=' . $check['job']['version'] . ' nbits=' . $check['job']['nbits'] . ' ntime=' . $ntime . ' nonce=' . $nonce);
    D('SUBMIT_HEADERHEX ' . $submitHeaderHex);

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
    ]);

    $blockHex = buildBlockHex($check['job'], $merkleRoot, $ntime, $nonce, $coinbaseHex);

    if ($blockHex === false) {
        return ['valid' => false, 'reason' => 'blockRebuildFailed'];
    }

    D('BLOCKHEX connection=' . $connectionId . ' bytes=' . (strlen($blockHex) / 2) . ' txs=' . getBlockTransactionCount($check['job']));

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

function checkSubmitParams($connectionId, $worker, $jobId, $extranonce2, $ntime, $nonce)
{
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

    if (!isset($jobs[$jobId])) {
        addBanScore($connectionId, 5, 'unknownJob');
        return ['valid' => false, 'reason' => 'unknownJob'];
    }

    if (!isHexString($extranonce2)) {
        addBanScore($connectionId, 2, 'badExtranonce2');
        return ['valid' => false, 'reason' => 'badExtranonce2Hex'];
    }

    if (strlen($extranonce2) != ($config['extranonce2Size'] * 2)) {
        addBanScore($connectionId, 2, 'badExtranonce2');
        return ['valid' => false, 'reason' => 'badExtranonce2Size'];
    }

    if (!isHexString($ntime) || strlen($ntime) != 8) {
        addBanScore($connectionId, 2, 'badNtime');
        return ['valid' => false, 'reason' => 'badNtime'];
    }

    if (!isHexString($nonce) || strlen($nonce) != 8) {
        addBanScore($connectionId, 2, 'badNonce');
        return ['valid' => false, 'reason' => 'badNonce'];
    }

    $job = $jobs[$jobId];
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
        addBanScore($connectionId, 3, 'duplicateSubmit');
        return ['valid' => false, 'reason' => 'duplicateSubmit'];
    }

    $sessions[$connectionId]['submits'][$submitKey] = time();

    if (count($sessions[$connectionId]['submits']) > 1000) {
        $sessions[$connectionId]['submits'] = array_slice($sessions[$connectionId]['submits'], -500, null, true);
    }

    D('SUBMIT ok connection=' . $connectionId . ' worker=' . $worker . ' job=' . $jobId . ' extranonce2=' . $extranonce2 . ' ntime=' . $ntime . ' nonce=' . $nonce);

    return [
        'valid' => true,
        'job' => $job,
    ];
}


function localPowDebug($connectionId, $worker, $jobId, $job, $headerHex, $ntime, $nonce)
{
    global $sessions;

    $empty = [
        'enabled' => false,
        'hashInternal' => '',
        'hashDisplay' => '',
        'networkTarget' => '',
        'meetsNetworkTarget' => false,
        'achievedDiffApprox' => 0.0,
        'assignedDiff' => 0.0,
    ];

    if (!defined('DEBUG_LOCAL_POW') || !DEBUG_LOCAL_POW) {
        return $empty;
    }

    if (!isHexString($headerHex) || strlen($headerHex) != 160) {
        D2('LOCAL_POW_ERROR connection=' . $connectionId . ' job=' . $jobId . ' reason=badHeaderHex');
        return $empty;
    }

    $hashInternal = scrypt1024_1_1_256Hex($headerHex);
    if ($hashInternal === false) {
        D2('LOCAL_POW_ERROR connection=' . $connectionId . ' job=' . $jobId . ' reason=scryptFailed');
        return $empty;
    }

    // Core/debug logs and BFGMiner print hashes in display byte order,
    // but the exact display convention is easy to get wrong. During debugging
    // we log multiple byte-order interpretations and their computed difficulties.
    $hashDisplay = swapEndian($hashInternal);
    $networkTarget = isset($job['nbits']) ? compactBitsToTargetHex($job['nbits']) : '';

    $assignedDiff = 0.0;
    if (isset($sessions[$connectionId]['difficulty'])) {
        $assignedDiff = (float)$sessions[$connectionId]['difficulty'];
    }
    $assignedTarget = difficultyToTargetHexApprox($assignedDiff);

    $meetsNetwork = ($networkTarget !== '') ? hashMeetsTarget($hashDisplay, $networkTarget) : false;
    $meetsAssigned = ($assignedTarget !== '') ? hashMeetsTarget($hashDisplay, $assignedTarget) : false;
    $achievedDiff = estimateDifficultyFromDisplayHash($hashDisplay);
    $diffVariants = localPowDifficultyVariants($hashInternal);

    $variantParts = [];
    foreach ($diffVariants as $name => $variant) {
        $variantHash = $variant['hash'];
        $variantParts[] =
            $name . 'Hash=' . $variantHash .
            ' ' . $name . 'Diff=' . formatDebugFloat($variant['diff']) .
            ' ' . $name . 'MeetsAssigned=' . (($assignedTarget !== '' && hashMeetsTarget($variantHash, $assignedTarget)) ? 'yes' : 'no') .
            ' ' . $name . 'MeetsNetwork=' . (($networkTarget !== '' && hashMeetsTarget($variantHash, $networkTarget)) ? 'yes' : 'no');
    }

    D2('LOCAL_POW ' . date('Y-m-d H:i:s') .
        ' connection=' . $connectionId .
        ' worker=' . $worker .
        ' job=' . $jobId .
        ' height=' . (isset($job['height']) ? $job['height'] : 0) .
        ' assignedDiff=' . formatDebugFloat($assignedDiff) .
        ' assignedTarget=' . $assignedTarget .
        ' achievedDiffApprox=' . formatDebugFloat($achievedDiff) .
        ' nbits=' . (isset($job['nbits']) ? $job['nbits'] : '') .
        ' networkTarget=' . $networkTarget .
        ' displayMeetsAssigned=' . ($meetsAssigned ? 'yes' : 'no') .
        ' displayMeetsNetwork=' . ($meetsNetwork ? 'yes' : 'no') .
        ' ' . implode(' ', $variantParts) .
        ' ntime=' . $ntime .
        ' nonce=' . $nonce .
        ' headerHex=' . $headerHex);

    return [
        'enabled' => true,
        'hashInternal' => $hashInternal,
        'hashDisplay' => $hashDisplay,
        'networkTarget' => $networkTarget,
        'meetsNetworkTarget' => $meetsNetwork,
        'achievedDiffApprox' => $achievedDiff,
        'assignedDiff' => $assignedDiff,
        'difficultyVariants' => $diffVariants,
    ];
}

function scrypt1024_1_1_256Hex($headerHex)
{
    if (!isHexString($headerHex) || strlen($headerHex) != 160) {
        return false;
    }

    $data = hex2bin(strtolower($headerHex));
    if ($data === false) {
        return false;
    }

    // Litecoin-style PoW: scrypt(password=header, salt=header, N=1024, r=1, p=1, dkLen=32).
    $b = hash_pbkdf2('sha256', $data, $data, 1, 128, true);
    $b = scryptSmix1024r1($b);
    return bin2hex(hash_pbkdf2('sha256', $data, $b, 1, 32, true));
}

function scryptU32($value)
{
    return $value & 0xffffffff;
}

function scryptRol32($value, $shift)
{
    $value = $value & 0xffffffff;
    return (($value << $shift) | ($value >> (32 - $shift))) & 0xffffffff;
}

function scryptSalsa208(array $block)
{
    $x = $block;
    $original = $block;

    for ($i = 0; $i < 8; $i += 2) {
        $x[4]  = scryptU32($x[4]  ^ scryptRol32(scryptU32($x[0]  + $x[12]), 7));
        $x[8]  = scryptU32($x[8]  ^ scryptRol32(scryptU32($x[4]  + $x[0]), 9));
        $x[12] = scryptU32($x[12] ^ scryptRol32(scryptU32($x[8]  + $x[4]), 13));
        $x[0]  = scryptU32($x[0]  ^ scryptRol32(scryptU32($x[12] + $x[8]), 18));

        $x[9]  = scryptU32($x[9]  ^ scryptRol32(scryptU32($x[5]  + $x[1]), 7));
        $x[13] = scryptU32($x[13] ^ scryptRol32(scryptU32($x[9]  + $x[5]), 9));
        $x[1]  = scryptU32($x[1]  ^ scryptRol32(scryptU32($x[13] + $x[9]), 13));
        $x[5]  = scryptU32($x[5]  ^ scryptRol32(scryptU32($x[1]  + $x[13]), 18));

        $x[14] = scryptU32($x[14] ^ scryptRol32(scryptU32($x[10] + $x[6]), 7));
        $x[2]  = scryptU32($x[2]  ^ scryptRol32(scryptU32($x[14] + $x[10]), 9));
        $x[6]  = scryptU32($x[6]  ^ scryptRol32(scryptU32($x[2]  + $x[14]), 13));
        $x[10] = scryptU32($x[10] ^ scryptRol32(scryptU32($x[6]  + $x[2]), 18));

        $x[3]  = scryptU32($x[3]  ^ scryptRol32(scryptU32($x[15] + $x[11]), 7));
        $x[7]  = scryptU32($x[7]  ^ scryptRol32(scryptU32($x[3]  + $x[15]), 9));
        $x[11] = scryptU32($x[11] ^ scryptRol32(scryptU32($x[7]  + $x[3]), 13));
        $x[15] = scryptU32($x[15] ^ scryptRol32(scryptU32($x[11] + $x[7]), 18));

        $x[1]  = scryptU32($x[1]  ^ scryptRol32(scryptU32($x[0]  + $x[3]), 7));
        $x[2]  = scryptU32($x[2]  ^ scryptRol32(scryptU32($x[1]  + $x[0]), 9));
        $x[3]  = scryptU32($x[3]  ^ scryptRol32(scryptU32($x[2]  + $x[1]), 13));
        $x[0]  = scryptU32($x[0]  ^ scryptRol32(scryptU32($x[3]  + $x[2]), 18));

        $x[6]  = scryptU32($x[6]  ^ scryptRol32(scryptU32($x[5]  + $x[4]), 7));
        $x[7]  = scryptU32($x[7]  ^ scryptRol32(scryptU32($x[6]  + $x[5]), 9));
        $x[4]  = scryptU32($x[4]  ^ scryptRol32(scryptU32($x[7]  + $x[6]), 13));
        $x[5]  = scryptU32($x[5]  ^ scryptRol32(scryptU32($x[4]  + $x[7]), 18));

        $x[11] = scryptU32($x[11] ^ scryptRol32(scryptU32($x[10] + $x[9]), 7));
        $x[8]  = scryptU32($x[8]  ^ scryptRol32(scryptU32($x[11] + $x[10]), 9));
        $x[9]  = scryptU32($x[9]  ^ scryptRol32(scryptU32($x[8]  + $x[11]), 13));
        $x[10] = scryptU32($x[10] ^ scryptRol32(scryptU32($x[9]  + $x[8]), 18));

        $x[12] = scryptU32($x[12] ^ scryptRol32(scryptU32($x[15] + $x[14]), 7));
        $x[13] = scryptU32($x[13] ^ scryptRol32(scryptU32($x[12] + $x[15]), 9));
        $x[14] = scryptU32($x[14] ^ scryptRol32(scryptU32($x[13] + $x[12]), 13));
        $x[15] = scryptU32($x[15] ^ scryptRol32(scryptU32($x[14] + $x[13]), 18));
    }

    for ($i = 0; $i < 16; $i++) {
        $x[$i] = scryptU32($x[$i] + $original[$i]);
    }

    return $x;
}

function scryptBlockMixSalsa8(array $b)
{
    $x = array_slice($b, 16, 16);
    $y = [];

    for ($i = 0; $i < 2; $i++) {
        for ($k = 0; $k < 16; $k++) {
            $x[$k] = scryptU32($x[$k] ^ $b[$i * 16 + $k]);
        }
        $x = scryptSalsa208($x);
        $y[$i] = $x;
    }

    return array_merge($y[0], $y[1]);
}

function scryptSmix1024r1($bytes)
{
    $unpacked = unpack('V*', $bytes);
    $x = array_values($unpacked);
    $v = [];
    $n = 1024;

    for ($i = 0; $i < $n; $i++) {
        $v[$i] = $x;
        $x = scryptBlockMixSalsa8($x);
    }

    for ($i = 0; $i < $n; $i++) {
        $j = $x[16] & ($n - 1);
        for ($k = 0; $k < 32; $k++) {
            $x[$k] = scryptU32($x[$k] ^ $v[$j][$k]);
        }
        $x = scryptBlockMixSalsa8($x);
    }

    return pack('V*', ...$x);
}

function compactBitsToTargetHex($bitsHex)
{
    if (!isHexString($bitsHex) || strlen($bitsHex) != 8) {
        return '';
    }

    $bitsHex = strtolower($bitsHex);
    $exponent = hexdec(substr($bitsHex, 0, 2));
    $mantissa = substr($bitsHex, 2, 6);

    if ($exponent <= 3) {
        $target = substr($mantissa, 0, max(0, $exponent * 2));
    } else {
        $target = $mantissa . str_repeat('00', $exponent - 3);
    }

    return str_pad(substr(strtolower($target), 0, 64), 64, '0', STR_PAD_LEFT);
}

function hex256ToFloatApprox($hex)
{
    if (!isHexString($hex)) {
        return 0.0;
    }

    $hex = ltrim(strtolower($hex), '0');
    if ($hex === '') {
        return 0.0;
    }

    $len = strlen($hex);
    $take = min(13, $len);
    $mantissa = (float)hexdec(substr($hex, 0, $take));
    return $mantissa * pow(16, $len - $take);
}

function estimateDifficultyFromDisplayHash($hashDisplayHex)
{
    $diff1Target = '00000000ffff0000000000000000000000000000000000000000000000000000';
    $hashValue = hex256ToFloatApprox($hashDisplayHex);
    if ($hashValue <= 0) {
        return 0.0;
    }

    return hex256ToFloatApprox($diff1Target) / $hashValue;
}

function formatDebugFloat($value)
{
    if (!is_numeric($value)) {
        return '0';
    }

    return sprintf('%.12g', (float)$value);
}

function floatToHex256Approx($value)
{
    $value = (float)$value;
    if ($value <= 0 || !is_finite($value)) {
        return str_repeat('0', 64);
    }

    $hex = '';
    for ($pos = 63; $pos >= 0; $pos--) {
        $place = pow(16, $pos);
        if (!is_finite($place) || $place <= 0) {
            $digit = 0;
        } else {
            $digit = (int)floor($value / $place);
            if ($digit < 0) $digit = 0;
            if ($digit > 15) $digit = 15;
            $value -= $digit * $place;
            if ($value < 0) $value = 0;
        }
        $hex .= dechex($digit);
    }

    return strtolower(substr($hex, -64));
}

function difficultyToTargetHexApprox($difficulty)
{
    $difficulty = (float)$difficulty;
    if ($difficulty <= 0) {
        return '';
    }

    $diff1Target = '00000000ffff0000000000000000000000000000000000000000000000000000';
    $targetValue = hex256ToFloatApprox($diff1Target) / $difficulty;

    return floatToHex256Approx($targetValue);
}

function reverseHex32Words($hex)
{
    if (!isHexString($hex) || strlen($hex) % 8 !== 0) {
        return '';
    }

    return implode('', array_reverse(str_split(strtolower($hex), 8)));
}

function reverseBytesInsideHex32Words($hex)
{
    if (!isHexString($hex) || strlen($hex) % 8 !== 0) {
        return '';
    }

    $out = '';
    foreach (str_split(strtolower($hex), 8) as $word) {
        $out .= swapEndian($word);
    }
    return $out;
}

function localPowDifficultyVariants($hashInternal)
{
    $variants = [];

    if (!isHexString($hashInternal) || strlen($hashInternal) !== 64) {
        return $variants;
    }

    $variants['internal'] = strtolower($hashInternal);
    $variants['byteReverse'] = swapEndian($hashInternal);
    $variants['wordReverse'] = reverseHex32Words($hashInternal);
    $variants['wordBytesReverse'] = reverseBytesInsideHex32Words($hashInternal);

    $out = [];
    foreach ($variants as $name => $hashHex) {
        $out[$name] = [
            'hash' => $hashHex,
            'diff' => estimateDifficultyFromDisplayHash($hashHex),
        ];
    }

    return $out;
}

function buildMiningHeaderHex($job, $merkleRoot, $ntime, $nonce)
{
    // [CC-Stratum-3-075]
    // Python BlockTemplate.serialize_header() style for diagnostics/hash-context:
    // version big-endian, prevhash in Stratum/mining context, merkle as ser_uint256_be,
    // ntime raw miner bytes, bits big-endian, nonce raw miner bytes.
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

function buildSubmitHeaderHex($job, $merkleRoot, $ntime, $nonce)
{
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

    // Core submitblock wire-format header, matching the old Python
    // BlockTemplate.serialize(): all uint32 fields little-endian, prevhash and
    // merkle root in serialized internal byte order.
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

// Backward-compatible alias for older debug references. New code should call
// buildMiningHeaderHex() or buildSubmitHeaderHex() explicitly.
function buildBlockHeaderHex($job, $merkleRoot, $ntime, $nonce)
{
    return buildMiningHeaderHex($job, $merkleRoot, $ntime, $nonce);
}

function buildBlockHex($job, $merkleRoot, $ntime, $nonce, $coinbaseHex)
{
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

function getBlockTransactionCount($job)
{
    $transactions = isset($job['transactions']) && is_array($job['transactions']) ? $job['transactions'] : [];
    return 1 + count($transactions);
}


function headerEquivalencePath()
{
    return logFilePath('header_equivalence.log');
}

function headerEquivalenceLine($message)
{
    if (!defined('DEBUG_HEADER_EQUIVALENCE') || !DEBUG_HEADER_EQUIVALENCE) {
        return;
    }

    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "\n")) {
        $extra = "\n";
    }

    file_put_contents(headerEquivalencePath(), $message . $extra, FILE_APPEND);
}

function logHeaderEquivalence($connectionId, $worker, $jobId, $result, $ntime, $nonce)
{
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

    coreTraceLine(date('Y-m-d H:i:s') .
        ' HEADER_EQUIV_WRITTEN connection=' . coreFormatValue($connectionId) .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' submitEqualsWordSwapMining=' . $submitEqualsWordSwapMining .
        ' submitEqualsBlockHeader=' . $submitEqualsBlockHeader);
}

function corePrecheckPath($errorsOnly = false)
{
    return logFilePath($errorsOnly ? 'core_precheck_errors.log' : 'core_precheck.log');
}

function coreLogLine($message, $errorsOnly = false)
{
    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "\n")) {
        $extra = "\n";
    }

    file_put_contents(corePrecheckPath($errorsOnly), $message . $extra, FILE_APPEND);
}

function corePrecheckTracePath()
{
    return logFilePath('core_precheck_trace.log');
}

function coreTraceLine($message)
{
    if (!defined('DEBUG_CORE_PRECHECK') || !DEBUG_CORE_PRECHECK) {
        return;
    }

    $message = timestampedLogLine($message);
    $extra = '';
    if (($message != '.') && (substr($message, -1) != "\n")) {
        $extra = "\n";
    }

    file_put_contents(corePrecheckTracePath(), $message . $extra, FILE_APPEND);
}


function initializeCorePrecheckLogs()
{
    static $done = false;

    if ($done) {
        return;
    }

    $enabled = (defined('DEBUG_CORE_PRECHECK') && DEBUG_CORE_PRECHECK) ? 'yes' : 'no';
    $headerEq = (defined('DEBUG_HEADER_EQUIVALENCE') && DEBUG_HEADER_EQUIVALENCE) ? 'yes' : 'no';
    $submitheader = (defined('DEBUG_CORE_SUBMITHEADER') && DEBUG_CORE_SUBMITHEADER) ? 'yes' : 'no';

    $parts = [
        'CORE_PRECHECK_INIT enabled=' . $enabled,
        'submitheader=' . $submitheader,
        'headerEquivalence=' . $headerEq,
    ];

    if ($enabled === 'yes') {
        $mainPath = corePrecheckPath(false);
        $errorPath = corePrecheckPath(true);
        $tracePath = corePrecheckTracePath();
        @file_put_contents($mainPath, '', FILE_APPEND);
        @file_put_contents($errorPath, '', FILE_APPEND);
        @file_put_contents($tracePath, '', FILE_APPEND);
        $parts[] = 'log=' . $mainPath;
        $parts[] = 'errors=' . $errorPath;
        $parts[] = 'trace=' . $tracePath;
    }

    if ($headerEq === 'yes') {
        $headerEqPath = headerEquivalencePath();
        @file_put_contents($headerEqPath, '', FILE_APPEND);
        $parts[] = 'headerEquivalenceLog=' . $headerEqPath;
    }

    L(implode(' ', $parts));

    if ($enabled === 'yes') {
        $initLine = date('Y-m-d H:i:s') . ' ' . implode(' ', $parts);
        coreLogLine($initLine, false);
        coreTraceLine($initLine);
    }

    $done = true;
}

function logCorePrecheckSkipped($connectionId, $worker, $jobId, $reason, $ntime, $nonce)
{
    if (!defined('DEBUG_CORE_PRECHECK') || !DEBUG_CORE_PRECHECK) {
        return;
    }

    initializeCorePrecheckLogs();

    $line = date('Y-m-d H:i:s') .
        ' PRECHECK_SKIPPED connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' reason=' . coreFormatValue($reason) .
        ' ntime=' . coreFormatValue($ntime) .
        ' nonce=' . coreFormatValue($nonce);

    coreLogLine($line, false);
    coreLogLine($line, true);
}

function coreFormatValue($value)
{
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
        return str_replace(["\n", "\r", "\t"], ' ', json_encode($value));
    }
    return str_replace(["\n", "\r", "\t", ' '], [' ', ' ', ' ', '_'], (string)$value);
}

function coreRpcResultText($rpc)
{
    if (!is_array($rpc)) {
        return 'not-run';
    }

    if (empty($rpc['ok'])) {
        return 'rpc-error:' . coreFormatValue(isset($rpc['error']) ? $rpc['error'] : 'unknown');
    }

    return coreFormatValue(array_key_exists('result', $rpc) ? $rpc['result'] : null);
}

function corePrecheckBlock($result, $connectionId = null, $worker = '', $jobId = '')
{
    $empty = [
        'enabled' => false,
        'proposal' => null,
        'submitheader' => null,
        'proposalText' => 'disabled',
        'submitheaderText' => 'disabled',
    ];

    if (!defined('DEBUG_CORE_PRECHECK') || !DEBUG_CORE_PRECHECK) {
        return $empty;
    }

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_BLOCK_ENTER connection=' . coreFormatValue($connectionId) .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId));

    $blockHex = isset($result['blockHex']) ? $result['blockHex'] : '';
    $headerHex = isset($result['submitHeaderHex']) ? $result['submitHeaderHex'] : (isset($result['headerHex']) ? $result['headerHex'] : '');

    if (!isHexString($blockHex)) {
        $empty['enabled'] = true;
        $empty['proposalText'] = 'local-error:bad-blockhex';
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_BLOCK_BADHEX connection=' . coreFormatValue($connectionId) .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId));
        return $empty;
    }

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_PROPOSAL_START connection=' . coreFormatValue($connectionId) .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' blockBytes=' . (strlen($blockHex) / 2));

    $proposal = daemonRpcDetailed('getblocktemplate', [[
        'mode' => 'proposal',
        'data' => $blockHex,
    ]]);

    coreTraceLine(date('Y-m-d H:i:s') .
        ' PRECHECK_PROPOSAL_DONE connection=' . coreFormatValue($connectionId) .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' proposal=' . coreRpcResultText($proposal));

    $submitheader = null;
    if (defined('DEBUG_CORE_SUBMITHEADER') && DEBUG_CORE_SUBMITHEADER && isHexString($headerHex) && strlen($headerHex) == 160) {
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_SUBMITHEADER_START connection=' . coreFormatValue($connectionId) .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId));
        $submitheader = daemonRpcDetailed('submitheader', [$headerHex]);
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_SUBMITHEADER_DONE connection=' . coreFormatValue($connectionId) .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId) .
            ' submitheader=' . coreRpcResultText($submitheader));
    }

    return [
        'enabled' => true,
        'proposal' => $proposal,
        'submitheader' => $submitheader,
        'proposalText' => coreRpcResultText($proposal),
        'submitheaderText' => ($submitheader === null ? 'disabled' : coreRpcResultText($submitheader)),
    ];
}

function corePrecheckIsSuspicious($proposalText, $submitClassification)
{
    $normalProposal = ['null', 'high-hash', 'duplicate', 'duplicate-invalid', 'duplicate-inconclusive'];

    if (!in_array($proposalText, $normalProposal, true)) {
        return true;
    }

    $normalSubmit = ['accepted', 'high-hash', 'duplicate'];
    return !in_array($submitClassification, $normalSubmit, true);
}

function logCorePrecheck($connectionId, $worker, $jobId, $result, $corePrecheck, $submit, $classification, $ntime, $nonce)
{
    global $sessions;

    if (!is_array($corePrecheck) || empty($corePrecheck['enabled'])) {
        coreTraceLine(date('Y-m-d H:i:s') .
            ' PRECHECK_COMPACT_SKIP connection=' . $connectionId .
            ' worker=' . coreFormatValue($worker) .
            ' job=' . coreFormatValue($jobId) .
            ' reason=precheck-disabled-or-invalid');
        return;
    }

    $now = time();
    $job = isset($result['job']) ? $result['job'] : [];
    $proposalText = isset($corePrecheck['proposalText']) ? $corePrecheck['proposalText'] : 'unknown';
    $submitheaderText = isset($corePrecheck['submitheaderText']) ? $corePrecheck['submitheaderText'] : 'disabled';
    $submitText = isset($submit['result']) ? coreFormatValue($submit['result']) : 'null';

    $submittedJobDiff = 0.0;
    $nextSessionDiff = 0.0;
    $vardiffInterval = 'unknown';

    if (isset($sessions[$connectionId]['lastSubmittedJobDifficulty'])) {
        $submittedJobDiff = (float)$sessions[$connectionId]['lastSubmittedJobDifficulty'];
    }
    if (isset($sessions[$connectionId]['lastNextSessionDifficulty'])) {
        $nextSessionDiff = (float)$sessions[$connectionId]['lastNextSessionDifficulty'];
    }
    if (isset($sessions[$connectionId]) && array_key_exists('lastVardiffInterval', $sessions[$connectionId])) {
        $vardiffInterval = ($sessions[$connectionId]['lastVardiffInterval'] === null) ? 'first' : $sessions[$connectionId]['lastVardiffInterval'];
    }

    $line = date('Y-m-d H:i:s', $now) .
        ' connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' height=' . (isset($job['height']) ? $job['height'] : 0) .
        ' proposal=' . $proposalText .
        ' submitheader=' . $submitheaderText .
        ' submitblock=' . $submitText .
        ' classification=' . $classification .
        ' submittedJobDiff=' . sprintf('%.8f', $submittedJobDiff) .
        ' nextSessionDiff=' . sprintf('%.8f', $nextSessionDiff) .
        ' vardiffInterval=' . $vardiffInterval .
        ' blockBytes=' . (isset($result['blockHex']) ? (strlen($result['blockHex']) / 2) : 0) .
        ' ntime=' . coreFormatValue($ntime) .
        ' nonce=' . coreFormatValue($nonce);

    coreLogLine($line, false);
    coreTraceLine(date('Y-m-d H:i:s', $now) .
        ' PRECHECK_COMPACT_WRITTEN connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' proposal=' . $proposalText .
        ' classification=' . coreFormatValue($classification));

    if (!corePrecheckIsSuspicious($proposalText, $classification)) {
        return;
    }

    $detail = $line .
        ' coinbaseHash=' . (isset($result['coinbaseHash']) ? $result['coinbaseHash'] : '') .
        ' merkleRoot=' . (isset($result['merkleRoot']) ? $result['merkleRoot'] : '') .
        ' rpcPrev=' . (isset($job['rpcPrev']) ? $job['rpcPrev'] : '') .
        ' stratumPrev=' . (isset($job['prevhash']) ? $job['prevhash'] : '') .
        ' version=' . (isset($job['version']) ? $job['version'] : '') .
        ' nbits=' . (isset($job['nbits']) ? $job['nbits'] : '') .
        ' submitHeaderHex=' . (isset($result['submitHeaderHex']) ? $result['submitHeaderHex'] : '') .
        ' miningHeaderHex=' . (isset($result['miningHeaderHex']) ? $result['miningHeaderHex'] : '') .
        ' blockHexPrefix=' . (isset($result['blockHex']) ? substr($result['blockHex'], 0, 240) : '') .
        ' proposalRaw=' . coreFormatValue(isset($corePrecheck['proposal']) ? $corePrecheck['proposal'] : null) .
        ' submitRaw=' . coreFormatValue($submit);

    coreLogLine($detail, true);
    coreTraceLine(date('Y-m-d H:i:s', $now) .
        ' PRECHECK_ERROR_DETAIL_WRITTEN connection=' . $connectionId .
        ' worker=' . coreFormatValue($worker) .
        ' job=' . coreFormatValue($jobId) .
        ' proposal=' . $proposalText .
        ' classification=' . coreFormatValue($classification));
}

function classifySubmitBlockResult($submit)
{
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

function rebuildCoinbaseHex($connectionId, $job, $extranonce2)
{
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

    // DEBUG POW
    D('COINBASE connection=' . $connectionId . ' bytes=' . (strlen($coinbaseHex) / 2));
    D('COINBASEHEX ' . $coinbaseHex);

    return $coinbaseHex;
}

function isHexString($value)
{
    return is_string($value) && $value !== '' && preg_match('/^[0-9a-fA-F]+$/', $value);
}
function getPowHash($headerHex)
{
    global $config;

    if (!isHexString($headerHex) || strlen($headerHex) != 160) {
        return false;
    }

    $mode = isset($config['coin']['powHashMode']) ? $config['coin']['powHashMode'] : 'rpc';

    if ($mode === 'helper') {
        return getPowHashFromHelper($headerHex);
    }

    $method = isset($config['coin']['powHashRpc']) ? $config['coin']['powHashRpc'] : '';

    if ($method === '') {
        return false;
    }

    $result = daemonRpc($method, [$headerHex]);

    if (!is_string($result) || !isHexString($result)) {
        return false;
    }

    return strtolower(str_pad($result, 64, '0', STR_PAD_LEFT));
}

function getPowHashFromHelper($headerHex)
{
    global $config;

    $helper = isset($config['coin']['powHashHelper']) ? $config['coin']['powHashHelper'] : '';

    if ($helper === '' || !is_executable($helper)) {
        D('POWHELPER missing or not executable: ' . $helper);
        return false;
    }

    $cmd = escapeshellarg($helper) . ' ' . escapeshellarg($headerHex);
    $result = trim(shell_exec($cmd));

    if (!is_string($result) || !isHexString($result)) {
        D('POWHELPER invalid result: ' . $result);
        return false;
    }

    return strtolower(str_pad($result, 64, '0', STR_PAD_LEFT));
}

function hashMeetsTarget($hashHex, $targetHex)
{
    if (!isHexString($hashHex) || !isHexString($targetHex)) {
        return false;
    }

    $hash = strtolower(str_pad($hashHex, 64, '0', STR_PAD_LEFT));
    $target = strtolower(str_pad($targetHex, 64, '0', STR_PAD_LEFT));

    return strcmp($hash, $target) <= 0;
}

function submitBlock($blockHex)
{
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
function initWorkerIdentity($connectionId, $worker)
{
    global $sessions;

    // Validate and decode once per authorize. The resulting scriptPubKey is
    // reused for jobs so repeated notify/vardiff cycles do not re-decode the
    // same worker address.
    $scriptPubKey = addressToScriptPubKey($worker);
    $valid = ($scriptPubKey !== false);
    $identity = [
        'valid' => $valid,
        'publicKeyId' => $valid ? $worker : '',
        'workerName' => $worker,
        'scriptPubKey' => $valid ? $scriptPubKey : '',
    ];

    $sessions[$connectionId]['workerIdentity'] = $identity;

    $diag = $valid ? '' : addressDecodeDiagnostic($worker);
    D('WORKER_IDENTITY connection=' . $connectionId .
        ' worker=' . $worker .
        ' valid=' . ($valid ? 'yes' : 'no') .
        ' publicKeyId=' . ($identity['publicKeyId'] !== '' ? $identity['publicKeyId'] : '-') .
        ($diag !== '' ? ' diagnostic=' . $diag : ''));

    return $identity;
}

function getWorkerIdentityPublicKeyId($connectionId)
{
    global $sessions;

    if (empty($sessions[$connectionId]['workerIdentity']['valid'])) {
        return '';
    }

    return isset($sessions[$connectionId]['workerIdentity']['publicKeyId'])
        ? $sessions[$connectionId]['workerIdentity']['publicKeyId']
        : '';
}

function getWorkerIdentityScriptPubKey($connectionId)
{
    global $sessions;

    if (empty($sessions[$connectionId]['workerIdentity']['valid'])) {
        return '';
    }

    return isset($sessions[$connectionId]['workerIdentity']['scriptPubKey'])
        ? $sessions[$connectionId]['workerIdentity']['scriptPubKey']
        : '';
}

function rememberWorkerDifficulty($connectionId, $difficulty, $timestamp = null)
{
    global $workers;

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

    return true;
}

function validPublicKey($worker)
{
    static $cache = [];

    $key = is_string($worker) ? $worker : '';
    if ($key === '') {
        return false;
    }

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    // Cheap syntactic/config validation only. No RPC, no filesystem, no hot-path
    // work. Address-prefix rules are enforced by addressToScriptPubKey().
    $ok = (addressToScriptPubKey($key) !== false);

    if (count($cache) > 1024) {
        array_shift($cache);
    }
    $cache[$key] = $ok;

    return $ok;
}

function getRewardScriptPubKey()
{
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

function getRewardScriptPubKeyForWorker($worker)
{
    $script = addressToScriptPubKey($worker);

    if ($script !== false) {
        return $script;
    }

    $fallback = getRewardScriptPubKey();
    if ($fallback === '') {
        L('WORKER_REWARD_UNUSABLE worker=' . $worker .
            ' diagnostic=' . addressDecodeDiagnostic($worker) .
            ' fallback=no');
    }

    return $fallback;
}

function addressDecodeDiagnostic($address)
{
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

function addressToScriptPubKey($address)
{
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

    // Backward-compatible flat list means P2PKH only. The preferred generic
    // form is ['p2pkh' => [..], 'p2sh' => [..]]. Empty config rejects all
    // Base58 addresses: after conversion to scriptPubKey, Core cannot know
    // whether the original address belonged to the wrong coin.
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

function decodeBase58Check($address)
{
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
function doubleSha256Bin($bin)
{
    return hash('sha256', hash('sha256', $bin, true), true);
}

function doubleSha256Hex($hex)
{
    if (!isHexString($hex)) {
        return false;
    }

    return bin2hex(doubleSha256Bin(hex2bin($hex)));
}

function decodeBase58($input)
{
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

function swapEndian($hex)
{
    return implode('', array_reverse(str_split($hex, 2)));
}

function buildCoinbaseTransaction()
{
    global $template;

    $rewardScriptPubKey = getRewardScriptPubKey();

    if ($rewardScriptPubKey === '') {
        L('Missing rewardScriptPubKey / poolRewardAddress');
        return false;
    }

    return buildCoinbaseTransactionForJob($template, $rewardScriptPubKey);
}

function buildCoinbaseTransactionForJob(&$job, $rewardScriptPubKey)
{
    global $config;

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

    // Optional per-job uniqueness. This is placed after the extranonce
    // placeholder so BFGMiner and CC-MINE both hash the same unique job data.
    $uniqueHex = isset($job['coinbaseUniqueHex']) ? strtolower($job['coinbaseUniqueHex']) : '';
    $scriptSigSuffix = ($uniqueHex !== '' && isHexString($uniqueHex)) ? pushData($uniqueHex) : '';

    $scriptSigHex = $scriptSigPrefix . $placeholderHex . $scriptSigSuffix;

    $txPrefix = '';
    $txPrefix .= uint32le(1);                         // version
    $txPrefix .= '01';                               // vin count
    $txPrefix .= str_repeat('00', 32);               // prev tx hash
    $txPrefix .= 'ffffffff';                         // prev output index
    $txPrefix .= varInt(strlen(hex2bin($scriptSigHex))); // scriptSig length
    $txPrefix .= $scriptSigPrefix;

    $txSuffix = '';
    $txSuffix .= $scriptSigSuffix;
    $txSuffix .= 'ffffffff';                         // sequence
    $txSuffix .= '01';                               // vout count
    $txSuffix .= uint64le($value);                   // reward amount
    $txSuffix .= varInt(strlen(hex2bin($rewardScriptPubKey)));
    $txSuffix .= strtolower($rewardScriptPubKey);
    $txSuffix .= uint32le(0);                        // locktime

    $job['coinb1'] = $txPrefix;
    $job['coinb2'] = $txSuffix;
    $job['coinbasePlaceholderHex'] = $placeholderHex;
    $job['rewardScriptPubKey'] = strtolower($rewardScriptPubKey);

    return true;
}
function buildMerkleBranch()
{
    global $template;

    return buildMerkleBranchForJob($template);
}

function buildMerkleBranchForJob(&$job)
{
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

function buildMerkleBranchFromHashes($hashes)
{
    // [CC-Stratum-3-075]
    // Slush/Python-style merkle steps algorithm. $hashes contains transaction
    // hashes from GBT, without coinbase, in RPC/display order. Insert a null
    // coinbase placeholder at position 0, then record level[1] as the sibling
    // step for the coinbase path at each level. Branch entries are kept in
    // internal byte order, matching calculateMerkleRoot().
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

function calculateMerkleRoot($coinbaseHashHex, $branch)
{
    if (!isHexString($coinbaseHashHex)) {
        return false;
    }

    /*
       Keep merkle hashes in the internal byte order used inside the
       serialized block header.

       doubleSha256Hex($coinbaseTx) already returns the raw digest byte order.
       For a coinbase-only block, the merkle root in the block header must be
       exactly that digest, not swapEndian($digest).

       buildMerkleBranchFromHashes() stores branch entries in internal byte
       order, so they can be concatenated directly here.
    */
    $root = hex2bin(strtolower($coinbaseHashHex));

    foreach ($branch as $step) {
        if (!isHexString($step)) {
            return false;
        }

        $root = doubleSha256Bin($root . hex2bin(strtolower($step)));
    }

    return bin2hex($root);
}

function encodeScriptNumber($value)
{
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

function pushData($hex)
{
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

function varInt($value)
{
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

function uint16le($value)
{
    return sprintf('%02x%02x', $value & 0xff, ($value >> 8) & 0xff);
}

function uint32le($value)
{
    return sprintf(
        '%02x%02x%02x%02x',
        $value & 0xff,
        ($value >> 8) & 0xff,
        ($value >> 16) & 0xff,
        ($value >> 24) & 0xff
    );
}

function uint64le($value)
{
    $lo = $value & 0xffffffff;
    $hi = ($value / 4294967296) & 0xffffffff;
    return uint32le($lo) . uint32le($hi);
}
