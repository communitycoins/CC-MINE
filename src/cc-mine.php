<?php
/*[CC-Stratum-2-002]
CommunityCoins Stratum PHP Skeleton

Prototype files, merged in this first release:

1. stratumData.php
   - global configuration
   - global runtime arrays

2. stratumServer.php
   - TCP socket listener
   - persistent client connections
   - JSON line buffering
   - request dispatch

3. stratumMethods.php
   - mining.subscribe
   - mining.authorize
   - mining.submit
   - mining.set_difficulty helper
   - mining.notify helper

4. daemonRpc.php
   - JSON-RPC calls to coin daemon
   - getblockchaininfo
   - getblocktemplate
   - submitblock
   - custom X11 hash RPC

5. templateLogic.php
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

$config = [
    'coin' => [
        'name' => 'eGulden',
        'symbol' => 'EFL',
        'algo' => 'scrypt',
        'powHashRpc' => '',
        'powHashMode' => 'helper',
        'powHashHelper' => __DIR__ . '/hash-scrypt',
        'submitBlockRpc' => 'submitblock',
        'coinbaseMessage' => '/CommunityCoins/',
        'coinbaseTag' => '/CommunityCoins/',
        'extranoncePlaceholderBytes' => 8,
        'poolRewardAddress' => '',
        'rewardScriptPubKey' => '', // optional; if empty, derived from poolRewardAddress
        'addressVersions' => [], // empty = accept any valid Base58Check P2PKH-length address for now
    ],
    'root' => __DIR__ . '/',
    'debug' => true,

    'listenHost' => '0.0.0.0',
    'listenPort' => 3333,

    'closeAfter' => 7200,
    'notifyAfter' => 600,
    'templateCheckEvery' => 15,

    'poolTarget' => 0.001,
    'extranonce2Size' => 4,

    'vardiff' => [
        'enabled' => true,
        'testModeAcceptAllSubmits' => false,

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
];

if (!defined('DEBUG_2')) {
    define('DEBUG_2', true);
}

// DEBUG_2 policy:
// - high-hash submits are normal and can be very frequent, so they are summarized only.
// - accepted/stale/duplicate/other are logged immediately with full details.
if (!defined('DEBUG_2_LOG_HIGH_HASH')) {
    define('DEBUG_2_LOG_HIGH_HASH', false);
}

if (!defined('DEBUG_2_SUMMARY_SECONDS')) {
    define('DEBUG_2_SUMMARY_SECONDS', 300);
}

$stratum = [
    'nextClientId' => 1,
    'nextJobId' => 1,
    'nextExtranonce1' => 1,
];

$sessions = [];
$workers = [];
$jobs = [];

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
        L('Stratum server listening on port ' . $config['listenPort']);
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
                    L('Miner connected: ' . $connectionId);
                }
                continue;
            }

            $connectionId = (int)$sock;
            $chunk = fread($sock, 8192);

            if ($chunk === false || ($chunk === '' && feof($sock))) {
                closeClient($connectionId, $clients, $buffers);
                continue;
            }

            if ($chunk === '') {
                continue;
            }

            touchSession($connectionId);
            $buffers[$connectionId] .= $chunk;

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
                    fwrite($sock, $response . "\n");
                }
                fflush($sock);
            }
        }
    }
}

function createSession($connectionId)
{
    global $sessions, $config;

    $sessions[$connectionId] = [
        'subscribed' => false,
        'extranonce1' => null,
        'difficulty' => isset($config['poolTarget']) ? $config['poolTarget'] : 1,
        'lastSeen' => time(),
        'lastNotify' => 0,
        'worker' => null,
        'shareCount' => 0,
        'lastShareTime' => 0,
        'lastStatsSubmitTime' => 0,
        'lastStatsSubmitInterval' => 0,
        'lastStatsEffectiveHashrate' => 0,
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

    auditTemplatePrevhash($gbt, 'checkForNewTemplate');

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

        // DEBUG POW
        D('NOTIFY connection=' . $connectionId . ' job=' . $GLOBALS['template']['jobId'] . ' clean=' . ($cleanJobs ? 'true' : 'false') . ' diff=' . (isset($GLOBALS['sessions'][$connectionId]['difficulty']) ? $GLOBALS['sessions'][$connectionId]['difficulty'] : '?') . ' prevhash=' . $GLOBALS['template']['prevhash']);

        sendCurrentNotify($sock, $connectionId, $cleanJobs);
        $sessions[$connectionId]['lastNotify'] = time();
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
            closeClient($connectionId, $clients, $buffers);
            continue;
        }

        $lastSeen = isset($sessions[$connectionId]['lastSeen']) ? $sessions[$connectionId]['lastSeen'] : $now;
        $lastNotify = isset($sessions[$connectionId]['lastNotify']) ? $sessions[$connectionId]['lastNotify'] : 0;

        if (!empty($sessions[$connectionId]['bannedUntil']) && $sessions[$connectionId]['bannedUntil'] > $now) {
            L('Miner banned and disconnected: ' . $connectionId);
            closeClient($connectionId, $clients, $buffers);
            continue;
        }

        if (($now - $lastSeen) > $closeAfter) {
            closeClient($connectionId, $clients, $buffers);
            continue;
        }

        /*
        Periodic notify disabled for now.
        New work should be pushed only when refreshTemplate() detects a new template.
        if (($now - $lastNotify) > $notifyAfter && !empty($sessions[$connectionId]['subscribed'])) {
            sendCurrentNotify($sock, $connectionId, false);
            $sessions[$connectionId]['lastNotify'] = $now;
        }
        */
    }
}

function closeClient($connectionId, &$clients, &$buffers)
{
    global $sessions;

    if (isset($clients[$connectionId])) {
        fclose($clients[$connectionId]);
        unset($clients[$connectionId]);
    }
    unset($buffers[$connectionId]);
    unset($sessions[$connectionId]);

    L('Miner disconnected: ' . $connectionId);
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
    $sessions[$connectionId]['difficulty'] = $config['poolTarget'];

    $sessions[$connectionId]['lastNotify'] = time();

    return [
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
        makeSetDifficulty($config['poolTarget']),
        makeCurrentNotify($connectionId, true),
    ];
}

function handleAuthorize($connectionId, $request)
{
    global $sessions, $config;

    $params = isset($request['params']) ? $request['params'] : [];
    $worker = isset($params[0]) ? $params[0] : '';

    $sessions[$connectionId]['worker'] = $worker;
    $sessions[$connectionId]['difficulty'] = getInitialDifficultyForWorker($worker);

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ]),
        makeSetDifficulty($config['poolTarget']),
        makeCurrentNotify($connectionId, true),
    ];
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
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ]),
    ];
}

function handleSuggestDifficulty($connectionId, $request)
{
    global $sessions, $config;

    if (isset($sessions[$connectionId])) {
        $sessions[$connectionId]['difficulty'] = $config['poolTarget'];
    }

    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => true,
            'error' => null,
        ]),
        makeSetDifficulty($config['poolTarget']),
    ];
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
    return [
        json_encode([
            'id' => isset($request['id']) ? $request['id'] : null,
            'result' => [],
            'error' => null,
        ]),
    ];
}

function handleSubmit($connectionId, $request)
{
    global $config, $sessions, $template;
    $params = isset($request['params']) ? $request['params'] : [];

    if (count($params) < 5) {
        return [E(isset($request['id']) ? $request['id'] : null, 20, 'Invalid submit params')];
    }

    $worker = $params[0];
    $jobId = $params[1];
    $extranonce2 = $params[2];
    $ntime = $params[3];
    $nonce = $params[4];

    $shareDifficulty = isset($sessions[$connectionId]['difficulty']) ? (float)$sessions[$connectionId]['difficulty'] : (float)$config['poolTarget'];
    $submitStats = noteSubmitTiming($connectionId, $shareDifficulty);

    $difficultyResponses = updateVardiffOnSubmit($connectionId);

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

    $submit = submitBlock($result['blockHex']);
    $classification = classifySubmitBlockResult($submit);

    if ($classification !== 'high-hash') {
        D('SUBMITBLOCK connection=' . $connectionId .
            ' job=' . $jobId .
            ' classification=' . $classification .
            ' coreResult=' . (isset($submit['result']) && $submit['result'] !== null ? $submit['result'] : 'null'));
    }

    logMiningStats($connectionId, [
        'worker' => $worker,
        'jobId' => $jobId,
        'height' => isset($result['height']) ? $result['height'] : (isset($template['height']) ? $template['height'] : 0),
        'shareDifficulty' => $shareDifficulty,
        'networkDifficulty' => isset($template['networkDifficulty']) ? (float)$template['networkDifficulty'] : 0,
        'interval' => isset($submitStats['interval']) ? $submitStats['interval'] : 0,
        'effectiveHashrate' => isset($submitStats['effectiveHashrate']) ? $submitStats['effectiveHashrate'] : 0,
        'classification' => $classification,
        'coreResult' => isset($submit['result']) && $submit['result'] !== null ? $submit['result'] : 'null',
        'blockBytes' => isset($result['blockBytes']) ? $result['blockBytes'] : (isset($result['blockHex']) ? strlen($result['blockHex']) / 2 : 0),
        'coinbaseHash' => isset($result['coinbaseHash']) ? $result['coinbaseHash'] : '',
        'merkleRoot' => isset($result['merkleRoot']) ? $result['merkleRoot'] : '',
        'prevhash' => isset($result['prevhash']) ? $result['prevhash'] : (isset($template['prevhash']) ? $template['prevhash'] : ''),
        'prevhashRpc' => isset($result['prevhashRpc']) ? $result['prevhashRpc'] : (isset($template['rpcPrevhash']) ? $template['rpcPrevhash'] : ''),
        'ntime' => $ntime,
        'nonce' => $nonce,
    ]);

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



function noteSubmitTiming($connectionId, $shareDifficulty)
{
    global $sessions;

    $now = time();
    $interval = 0;
    $effectiveHashrate = 0;

    if (isset($sessions[$connectionId])) {
        if (!empty($sessions[$connectionId]['lastStatsSubmitTime'])) {
            $interval = $now - $sessions[$connectionId]['lastStatsSubmitTime'];
            if ($interval > 0 && $shareDifficulty > 0) {
                $effectiveHashrate = ($shareDifficulty * 4294967296) / $interval;
            }
        }

        $sessions[$connectionId]['lastStatsSubmitTime'] = $now;
        $sessions[$connectionId]['lastStatsSubmitInterval'] = $interval;
        $sessions[$connectionId]['lastStatsEffectiveHashrate'] = $effectiveHashrate;
    }

    return [
        'interval' => $interval,
        'effectiveHashrate' => $effectiveHashrate,
    ];
}

function D2($what)
{
    if (!defined('DEBUG_2') || !DEBUG_2) {
        return;
    }

    $extra = '';
    if (($what != '.') && (substr($what, -1) != "\n")) {
        $extra = "\n";
    }

    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    file_put_contents($dir . '/mining_stats.log', $what . $extra, FILE_APPEND);
}

function logMiningStats($connectionId, $data)
{
    static $summary = [
        'start' => 0,
        'lastLog' => 0,
        'total' => 0,
        'high-hash' => 0,
        'accepted' => 0,
        'stale' => 0,
        'duplicate' => 0,
        'other' => 0,
        'hashrateSum' => 0.0,
        'hashrateCount' => 0,
        'workDiffSum' => 0.0,
        'expectedBlocksSum' => 0.0,
        'lastNetDiff' => 0.0,
        'lastShareDiff' => 0.0,
    ];

    $now = time();
    if ($summary['start'] === 0) {
        $summary['start'] = $now;
        $summary['lastLog'] = $now;
    }

    $classification = isset($data['classification']) ? $data['classification'] : '';
    $shareDiff = isset($data['shareDifficulty']) ? (float)$data['shareDifficulty'] : 0;
    $netDiff = isset($data['networkDifficulty']) ? (float)$data['networkDifficulty'] : 0;
    $interval = isset($data['interval']) ? (int)$data['interval'] : 0;
    $hashrate = isset($data['effectiveHashrate']) ? (float)$data['effectiveHashrate'] : 0;

    $summary['total']++;
    if (!isset($summary[$classification])) {
        $summary[$classification] = 0;
    }
    $summary[$classification]++;
    // For VARDIFF, do not average per-submit hashrate estimates.
    // A submit found under an older/lower job difficulty may be reported after
    // the session difficulty has already changed. The robust accounting unit is
    // share difficulty itself: each submit at diff D represents D * 2^32 hashes
    // of expected work, and has block probability D / networkDifficulty.
    if ($shareDiff > 0) {
        $summary['workDiffSum'] += $shareDiff;
    }
    if ($netDiff > 0 && $shareDiff > 0) {
        $summary['expectedBlocksSum'] += ($shareDiff / $netDiff);
    }
    if ($hashrate > 0) {
        $summary['hashrateSum'] += $hashrate;
        $summary['hashrateCount']++;
    }
    if ($netDiff > 0) {
        $summary['lastNetDiff'] = $netDiff;
    }
    if ($shareDiff > 0) {
        $summary['lastShareDiff'] = $shareDiff;
    }

    $chancePerSubmit = 0;
    if ($netDiff > 0 && $shareDiff > 0) {
        $chancePerSubmit = $shareDiff / $netDiff;
    }

    $expectedBlockSeconds = 0;
    if ($netDiff > 0 && $hashrate > 0) {
        $expectedBlockSeconds = ($netDiff * 4294967296) / $hashrate;
    }

    $line =
        date('Y-m-d H:i:s') .
        ' connection=' . $connectionId .
        ' worker=' . (isset($data['worker']) ? $data['worker'] : '') .
        ' job=' . (isset($data['jobId']) ? $data['jobId'] : '') .
        ' height=' . (isset($data['height']) ? $data['height'] : 0) .
        ' shareDiff=' . sprintf('%.8f', $shareDiff) .
        ' netDiff=' . sprintf('%.8f', $netDiff) .
        ' interval=' . $interval .
        ' effHashrate=' . round($hashrate) .
        ' effMHs=' . sprintf('%.6f', $hashrate / 1000000) .
        ' chancePerSubmit=' . sprintf('%.10f', $chancePerSubmit) .
        ' expectedBlockSeconds=' . round($expectedBlockSeconds) .
        ' expectedBlockMinutes=' . sprintf('%.2f', $expectedBlockSeconds / 60) .
        ' classification=' . $classification .
        ' coreResult=' . (isset($data['coreResult']) ? $data['coreResult'] : '') .
        ' blockBytes=' . (isset($data['blockBytes']) ? $data['blockBytes'] : 0) .
        ' ntime=' . (isset($data['ntime']) ? $data['ntime'] : '') .
        ' nonce=' . (isset($data['nonce']) ? $data['nonce'] : '') .
        ' coinbaseHash=' . (isset($data['coinbaseHash']) ? $data['coinbaseHash'] : '') .
        ' merkleRoot=' . (isset($data['merkleRoot']) ? $data['merkleRoot'] : '') .
        ' prevhashStratum=' . (isset($data['prevhash']) ? $data['prevhash'] : '') .
        ' prevhashRpc=' . (isset($data['prevhashRpc']) ? $data['prevhashRpc'] : '');

    // Normal high-hash submits are only logged when explicitly requested.
    if ($classification !== 'high-hash' || DEBUG_2_LOG_HIGH_HASH) {
        D2('EVENT ' . $line);
    }

    $summarySeconds = defined('DEBUG_2_SUMMARY_SECONDS') ? (int)DEBUG_2_SUMMARY_SECONDS : 300;
    if ($summarySeconds > 0 && ($now - $summary['lastLog']) >= $summarySeconds) {
        $elapsed = max(1, $now - $summary['start']);
        // VARDIFF-safe hashrate and probability estimate.
        // Total expected hashes = sum(shareDiff) * 2^32.
        // Expected blocks = sum(shareDiff / netDiff_at_submit).
        $avgHashrate = ($summary['workDiffSum'] * 4294967296) / $elapsed;
        $expectedBlocks = $summary['expectedBlocksSum'];
        $chanceAtLeastOne = 1 - exp(-$expectedBlocks);

        D2(
            date('Y-m-d H:i:s') .
            ' SUMMARY elapsed=' . $elapsed .
            ' total=' . $summary['total'] .
            ' highHash=' . (isset($summary['high-hash']) ? $summary['high-hash'] : 0) .
            ' accepted=' . (isset($summary['accepted']) ? $summary['accepted'] : 0) .
            ' stale=' . (isset($summary['stale']) ? $summary['stale'] : 0) .
            ' duplicate=' . (isset($summary['duplicate']) ? $summary['duplicate'] : 0) .
            ' other=' . (isset($summary['other']) ? $summary['other'] : 0) .
            ' avgMHs=' . sprintf('%.6f', $avgHashrate / 1000000) .
            ' workDiffSum=' . sprintf('%.8f', $summary['workDiffSum']) .
            ' lastShareDiff=' . sprintf('%.8f', $summary['lastShareDiff']) .
            ' lastNetDiff=' . sprintf('%.8f', $summary['lastNetDiff']) .
            ' expectedBlocks=' . sprintf('%.6f', $expectedBlocks) .
            ' chanceAtLeastOne=' . sprintf('%.4f', $chanceAtLeastOne)
        );

        $summary['lastLog'] = $now;
    }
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

function getInitialDifficultyForWorker($worker)
{
    global $workers, $config;

    $base = isset($config['poolTarget']) ? $config['poolTarget'] : 1;

    if (!validPublicKey($worker) || !isset($workers[$worker]['difficulty'])) {
        return $base;
    }

    $remembered = $workers[$worker]['difficulty'];
    $reliefFactor = isset($config['vardiff']['reconnectReliefFactor']) ? $config['vardiff']['reconnectReliefFactor'] : 4;
    $relieved = $remembered / $reliefFactor;

    if ($relieved < $base) {
        return $base;
    }

    return $relieved;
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

    if (empty($sessions[$connectionId]['lastShareTime'])) {
        $sessions[$connectionId]['lastShareTime'] = $now;
        return [];
    }

    $interval = $now - $sessions[$connectionId]['lastShareTime'];
    $sessions[$connectionId]['lastShareTime'] = $now;

    $current = isset($sessions[$connectionId]['difficulty']) ? $sessions[$connectionId]['difficulty'] : $config['poolTarget'];
    $new = $current;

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

    if ($new != $current) {
        $sessions[$connectionId]['difficulty'] = $new;

        $worker = isset($sessions[$connectionId]['worker']) ? $sessions[$connectionId]['worker'] : '';
        if (validPublicKey($worker)) {
            if (!isset($workers[$worker])) {
                $workers[$worker] = [
                    'aggregateCount' => 0,
                    'sumSubsidy' => 0,
                ];
            }
            $workers[$worker]['difficulty'] = $new;
            $workers[$worker]['lastDifficultySeen'] = $now;
        }
        $sessions[$connectionId]['lastDifficultyChange'] = $now;
        // DEBUG POW
        D('VARDIFF connection=' . $connectionId . ' interval=' . $interval . ' diff=' . $current . ' -> ' . $new . ' network=' . (isset($template['networkDifficulty']) ? $template['networkDifficulty'] : 0));
        $responses[] = makeSetDifficulty($new);
        $responses[] = makeCurrentNotify($connectionId, false);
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

function makeCurrentNotify($connectionId, $cleanJobs)
{
    global $template, $jobs, $stratum;

    if (empty($template['jobId'])) {
        return null;
    }

    $job = buildConnectionJob($connectionId);
    if ($job === false) {
        return null;
    }

    $job['jobId'] = dechex($stratum['nextJobId']);
    $stratum['nextJobId']++;
    $jobs[$job['jobId']] = $job;

    D('JOB_PREVHASH connection=' . $connectionId .
        ' job=' . $job['jobId'] .
        ' height=' . (isset($job['height']) ? $job['height'] : 0) .
        ' rpcPrev=' . (isset($job['rpcPrevhash']) ? $job['rpcPrevhash'] : '') .
        ' stratumPrev=' . $job['prevhash']);

    return json_encode([
        'id' => null,
        'method' => 'mining.notify',
        'params' => [
            $job['jobId'],
            $job['prevhash'],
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


function buildConnectionJob($connectionId)
{
    global $template, $sessions;

    if (empty($template) || empty($template['prevhash'])) {
        return false;
    }

    $job = $template;

    $worker = '';
    if (isset($sessions[$connectionId]) && !empty($sessions[$connectionId]['worker'])) {
        $worker = $sessions[$connectionId]['worker'];
    }

    $rewardScriptPubKey = getRewardScriptPubKeyForWorker($worker);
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
    $job['worker'] = $worker;

    return $job;
}

function sendCurrentNotify($sock, $connectionId, $cleanJobs)
{
    $notify = makeCurrentNotify($connectionId, $cleanJobs);
    if ($notify === null) {
        return false;
    }
    fwrite($sock, $notify . "\n");
    fflush($sock);
    return true;
}

function E($id, $code, $message)
{
    return json_encode([
        'id' => $id,
        'result' => null,
        'error' => [$code, $message, null],
    ]);
}

function L($what)
{
    $extra = '';
    if (($what != '.') && (substr($what, -1) != "
")) {
        $extra = "
";
    }
    file_put_contents(ROOT . 'stratum.log', $what . $extra, FILE_APPEND);
    echo $what . $extra;
}

function D($what)
{
    $extra = '';
    if (($what != '.') && (substr($what, -1) != "
")) {
        $extra = "
";
    }
    file_put_contents(ROOT . 'stratumDebug.log', $what . $extra, FILE_APPEND);
    echo $what . $extra;
}

/* =========================
   placeholders to complete
   ========================= */

function startupChecks()
{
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
}

function auditTemplatePrevhash($gbt, $source)
{
    if (!is_array($gbt) || empty($gbt['previousblockhash'])) {
        D('TEMPLATE_AUDIT source=' . $source . ' missing previousblockhash');
        return;
    }

    $rpcPrev = strtolower($gbt['previousblockhash']);
    $stratumPrev = swapEndian($rpcPrev);
    $height = isset($gbt['height']) ? $gbt['height'] : '?';

    $block = daemonRpc('getblock', [$rpcPrev]);
    $exists = is_array($block) || is_string($block);

    D('TEMPLATE_AUDIT source=' . $source .
        ' height=' . $height .
        ' rpcPrev=' . $rpcPrev .
        ' stratumPrev=' . $stratumPrev .
        ' exists=' . ($exists ? 'yes' : 'no'));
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

    auditTemplatePrevhash($gbt, 'refreshTemplate');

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
        'rpcPrevhash' => strtolower($gbt['previousblockhash']),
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
    D('TEMPLATE_STORED job=' . $jobId .
        ' height=' . $template['height'] .
        ' rpcPrev=' . (isset($template['rpcPrevhash']) ? $template['rpcPrevhash'] : '') .
        ' stratumPrev=' . $template['prevhash']);

    return true;
}
function daemonRpc($method, $params)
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
        L('RPC error: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }

    curl_close($ch);

    $decoded = json_decode($response, true);

    if (!is_array($decoded)) {
        return null;
    }

    if (!empty($decoded['error'])) {
        L('RPC method failed: ' . $method);
        return null;
    }

    return isset($decoded['result']) ? $decoded['result'] : null;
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

    $headerHex = buildBlockHeaderHex($check['job'], $merkleRoot, $ntime, $nonce);

    if ($headerHex === false) {
        return ['valid' => false, 'reason' => 'blockHeaderFailed'];
    }

    D('HEADER connection=' . $connectionId . ' bytes=' . (strlen($headerHex) / 2) . ' version=' . $check['job']['version'] . ' nbits=' . $check['job']['nbits'] . ' ntime=' . $ntime . ' nonce=' . $nonce);
    D('HEADERHEX ' . $headerHex);

    $blockHex = buildBlockHex($check['job'], $headerHex, $coinbaseHex);

    if ($blockHex === false) {
        return ['valid' => false, 'reason' => 'blockRebuildFailed'];
    }

    D('BLOCKHEX connection=' . $connectionId . ' bytes=' . (strlen($blockHex) / 2) . ' txs=' . getBlockTransactionCount($check['job']));

    return [
        'valid' => true,
        'job' => $check['job'],
        'coinbaseHex' => $coinbaseHex,
        'coinbaseHash' => $coinbaseHash,
        'merkleRoot' => $merkleRoot,
        'headerHex' => $headerHex,
        'blockHex' => $blockHex,
        'height' => isset($check['job']['height']) ? $check['job']['height'] : 0,
        'prevhash' => isset($check['job']['prevhash']) ? $check['job']['prevhash'] : '',
        'prevhashRpc' => isset($check['job']['rpcPrevhash']) ? $check['job']['rpcPrevhash'] : '',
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

function buildBlockHeaderHex($job, $merkleRoot, $ntime, $nonce)
{
    if (empty($job['version']) || empty($job['prevhash']) || empty($job['nbits'])) {
        return false;
    }

    if (!isHexString($merkleRoot) || strlen($merkleRoot) != 64) {
        return false;
    }

    if (!isHexString($ntime) || strlen($ntime) != 8) {
        return false;
    }

    if (!isHexString($nonce) || strlen($nonce) != 8) {
        return false;
    }

    $version = uint32le(hexdec($job['version']));
    $prevhash = strtolower($job['prevhash']);
    $merkle = swapEndian($merkleRoot);
    $time = swapEndian(strtolower($ntime));
    $bits = swapEndian(strtolower($job['nbits']));
    $nonceHex = swapEndian(strtolower($nonce));

    $headerHex = $version . $prevhash . $merkle . $time . $bits . $nonceHex;

    if (strlen($headerHex) != 160 || !isHexString($headerHex)) {
        return false;
    }

    return $headerHex;
}


function buildBlockHex($job, $headerHex, $coinbaseHex)
{
    if (!isHexString($headerHex) || strlen($headerHex) != 160) {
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

    $result = daemonRpc($config['coin']['submitBlockRpc'], [$blockHex]);

    return [
        'accepted' => ($result === null),
        'result' => $result,
    ];
}
function validPublicKey($worker)
{
    return addressToScriptPubKey($worker) !== false;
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

    return getRewardScriptPubKey();
}

function addressToScriptPubKey($address)
{
    global $config;

    $decoded = decodeBase58Check($address);

    if ($decoded === false || strlen($decoded) != 21) {
        return false;
    }

    $version = ord($decoded[0]);
    if (!empty($config['coin']['addressVersions']) && !in_array($version, $config['coin']['addressVersions'])) {
        return false;
    }

    $hash160 = bin2hex(substr($decoded, 1, 20));

    return '76a914' . $hash160 . '88ac';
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
    $scriptSigSuffix = '';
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
    $branch = [];
    $index = 0;

    while (count($hashes) > 0) {
        if ((count($hashes) % 2) == 1) {
            $hashes[] = $hashes[count($hashes) - 1];
        }

        $sibling = ($index % 2 == 0) ? $index + 1 : $index - 1;

        if (isset($hashes[$sibling])) {
            $branch[] = swapEndian($hashes[$sibling]);
        }

        $next = [];

        for ($i = 0; $i < count($hashes); $i += 2) {
            $left = hex2bin(swapEndian($hashes[$i]));
            $right = hex2bin(swapEndian($hashes[$i + 1]));
            $next[] = swapEndian(bin2hex(doubleSha256Bin($left . $right)));
        }

        $hashes = $next;
        $index = (int)floor($index / 2);

        if (count($hashes) == 1) {
            break;
        }
    }

    return $branch;
}

function calculateMerkleRoot($coinbaseHashHex, $branch)
{
    if (!isHexString($coinbaseHashHex)) {
        return false;
    }

    $root = hex2bin(swapEndian($coinbaseHashHex));

    foreach ($branch as $step) {
        if (!isHexString($step)) {
            return false;
        }

        $root = doubleSha256Bin($root . hex2bin($step));
    }

    return swapEndian(bin2hex($root));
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


/* =========================
   hash-scrypt.c
   =========================

Compile on Linux/Debian/Ubuntu:

    gcc -O2 -Wall hash-scrypt.c -o hash-scrypt -lcrypto
    chmod +x hash-scrypt

Usage:

    ./hash-scrypt <160-char-header-hex>

This helper calculates Litecoin/eGulden-style scrypt PoW:

    scrypt_1024_1_1_256(header, header)

It prints the resulting hash in reversed/display order so PHP can compare it
lexicographically against the big-endian target hex.
*/

/*
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <ctype.h>
#include <openssl/evp.h>

static int hexval(char c)
{
    if (c >= '0' && c <= '9') return c - '0';
    if (c >= 'a' && c <= 'f') return c - 'a' + 10;
    if (c >= 'A' && c <= 'F') return c - 'A' + 10;
    return -1;
}

static int hex2bin(const char *hex, unsigned char *out, size_t outlen)
{
    size_t len = strlen(hex);
    size_t i;

    if (len != outlen * 2) return 0;

    for (i = 0; i < outlen; i++) {
        int hi = hexval(hex[i * 2]);
        int lo = hexval(hex[i * 2 + 1]);
        if (hi < 0 || lo < 0) return 0;
        out[i] = (unsigned char)((hi << 4) | lo);
    }

    return 1;
}

int main(int argc, char **argv)
{
    unsigned char header[80];
    unsigned char hash[32];
    int i;

    if (argc != 2) {
        fprintf(stderr, "usage: %s <80-byte-header-hex>
", argv[0]);
        return 1;
    }

    if (!hex2bin(argv[1], header, sizeof(header))) {
        fprintf(stderr, "invalid header hex
");
        return 1;
    }

    if (!EVP_PBE_scrypt(
            (const char *)header,
            sizeof(header),
            header,
            sizeof(header),
            1024,
            1,
            1,
            0,
            hash,
            sizeof(hash))) {
        fprintf(stderr, "EVP_PBE_scrypt failed
");
        return 1;
    }

    for (i = 31; i >= 0; i--) {
        printf("%02x", hash[i]);
    }
    printf("
");

    return 0;
}
*/

