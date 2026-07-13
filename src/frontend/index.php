<?php
/* [CC-MINE-dashboard-010 RC2b]
Dashboard shell for CC-MINE-monitor.php fragments.
In production the name would be index.php which resolves automaticaly, such that users don't need to type the filename

Changes:
- [CC-MINE-dashboard-010 RC2b] Enforces one canonical vocabulary, removes legacy config fallbacks and help-file indirection, and binds Throttle queue directly to overall_throttle_queue.
- [CC-MINE-dashboard-010 RC2a] Fixes generated JavaScript when translated language labels use non-UTF-8 files; language labels now come directly from stable directory keys.
- [CC-MINE-dashboard-010 RC2] Simplified release candidate: conf.php is the only operator configuration, English Markdown is canonical, translated files keep the same tags, and menu/visibility logic is explicit in this PHP file.
- [CC-MINE-dashboard-008] Adds language-aware manual loading from languages/<language>/CC-MINE-dashboard.md, a language menu, and optional dashboard label translation via manual heading titles.
- [CC-MINE-dashboard-007] Converts monitor-provided unix timestamps to each
  visitor's browser-local time.
- [CC-MINE-dashboard-006] Polishes wording/mobile header/status/footer buttons.
  The timer is two-line and calmer; CommunityCoins branding hides on small
  screens; footer has Learn More and Source links.
- [CC-MINE-dashboard-005] Polishes header/status/menu/modal, uses a stable
  CC-MINE-dashboard.md manual URL, adds miner instructions, and interpolates
  coin/host/port/algorithm placeholders in help text.
- [CC-MINE-dashboard-004] Adds PNG hamburger support, larger coin/rooty header logos,
  smaller update status, sticky table headers, and markdown-backed help dialogs for
  clickable section titles and table labels.
- [CC-MINE-dashboard-003] Adds sticky header, hamburger navigation, coin name/logo/link
  from conf.php when available, CommunityCoins/rooty branding, optional Lottie footer,
  six-section layout reorganization, and calmer update-status highlighting.
- [CC-MINE-dashboard-002] Adds version marker, six dashboard panels, brighter
  presentation, and lightweight refresh via monitor/state.check before fetching
  state.json or changed fragments.
- [CC-MINE-dashboard-001] Initial shell for four monitor fragments.
*/
$version = 'CC-MINE-dashboard-010-RC2b';

function dashboardFindConfigPath() {
    // Prefer conf.php outside the web document root. The same-directory path
    // remains a compatibility fallback, but should be blocked from direct HTTP access.
    $candidates = [
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'conf.php',
    ];
    $monitorParent = @realpath(__DIR__ . DIRECTORY_SEPARATOR . 'monitor' . DIRECTORY_SEPARATOR . '..');
    if ($monitorParent !== false) {
        $candidates[] = $monitorParent . DIRECTORY_SEPARATOR . 'conf.php';
    }
    $candidates[] = __DIR__ . DIRECTORY_SEPARATOR . 'conf.php';
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }
    return null;
}

function dashboardLanguageKey($value) {
    $key = strtolower(trim((string)$value));
    $key = preg_replace('/[^a-z0-9_-]+/', '-', $key);
    $key = trim($key, '-_');
    return $key !== '' ? $key : 'english';
}

function dashboardLanguageLabel($key) {
    $key = dashboardLanguageKey($key);
    $known = ['english'=>'English', 'nederlands'=>'Nederlands', 'deutsch'=>'Deutsch', 'francais'=>'Français', 'espanol'=>'Español'];
    return isset($known[$key]) ? $known[$key] : ucwords(str_replace(['_', '-'], ' ', $key));
}

function dashboardLanguageHtmlCode($key) {
    $key = dashboardLanguageKey($key);
    $map = [
        'english' => 'en',
        'en' => 'en',
        'dutch' => 'nl',
        'nederlands' => 'nl',
        'nl' => 'nl',
        'francais' => 'fr',
        'français' => 'fr',
        'french' => 'fr',
        'fr' => 'fr',
        'deutsch' => 'de',
        'german' => 'de',
        'de' => 'de',
        'spanish' => 'es',
        'espanol' => 'es',
        'español' => 'es',
        'es' => 'es',
        'portuguese' => 'pt',
        'portugues' => 'pt',
        'português' => 'pt',
        'pt' => 'pt',
    ];
    return isset($map[$key]) ? $map[$key] : substr($key, 0, 2);
}

function dashboardFindLanguageManuals($languagesDir) {
    $languages = [];
    if (!is_dir($languagesDir)) {
        return $languages;
    }

    $items = @scandir($languagesDir);
    if (!is_array($items)) {
        return $languages;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $dir = rtrim($languagesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $item;
        $key = dashboardLanguageKey($item);
        $manual = $dir . DIRECTORY_SEPARATOR . 'CC-MINE-dashboard.md';
        if ($key === '' || !is_file($manual) || !is_readable($manual)) {
            continue;
        }

        // Directory names are the stable language identifiers. Visible labels and
        // HTML language codes are derived here so no metadata files or encodings
        // can break the generated JavaScript.
        $label = dashboardLanguageLabel($key);
        $code = dashboardLanguageHtmlCode($key);
        $languages[$key] = [
            'key' => $key,
            'label' => $label,
            'code' => $code,
            'manualPath' => $manual,
            'manualUrl' => 'languages/' . rawurlencode($item) . '/CC-MINE-dashboard.md',
        ];
    }

    uasort($languages, function($a, $b) {
        return strcasecmp($a['label'], $b['label']);
    });
    return $languages;
}


$config = [];
$configPath = dashboardFindConfigPath();
if ($configPath !== null) {
    @include $configPath;
    if (!isset($config) || !is_array($config)) {
        $config = [];
    }
}

$coinKey = '';
if (isset($config['meta']['coin'])) {
    $coinKey = (string)$config['meta']['coin'];
}
$coin = [];
if ($coinKey !== '' && isset($config['coins'][$coinKey]) && is_array($config['coins'][$coinKey])) {
    $coin = $config['coins'][$coinKey];
}
$coinName = isset($coin['name']) && $coin['name'] !== '' ? (string)$coin['name'] : ($coinKey !== '' ? strtoupper($coinKey) : 'CommunityCoins');
$coinUrl = isset($coin['url']) && $coin['url'] !== '' ? (string)$coin['url'] : 'https://communitycoins.org';
$coinLogo = '';
if ($coinKey !== '') {
    $candidateLogo = 'img/' . preg_replace('/[^A-Za-z0-9_-]/', '', $coinKey) . '.png';
    if (is_file(__DIR__ . DIRECTORY_SEPARATOR . $candidateLogo)) {
        $coinLogo = $candidateLogo;
    }
}
$hamburgerIcon = is_file(__DIR__ . DIRECTORY_SEPARATOR . 'img/hamburger.png') ? 'img/hamburger.png' : '';
$rootyLogo = is_file(__DIR__ . DIRECTORY_SEPARATOR . 'img/rooty.png') ? 'img/rooty.png' : '';
$hasLottie = is_file(__DIR__ . DIRECTORY_SEPARATOR . 'img/cc.json');
$minerHost = isset($config['stratumHost']) && $config['stratumHost'] !== '' ? (string)$config['stratumHost'] : '';
if ($minerHost === '' && isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
    $minerHost = (string)$_SERVER['SERVER_NAME'];
}
if ($minerHost === '' && isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
    $minerHost = preg_replace('/:\\d+$/', '', (string)$_SERVER['HTTP_HOST']);
}
if ($minerHost === '' || $minerHost === '0.0.0.0' || $minerHost === '127.0.0.1') {
    $minerHost = 'your-pool-host';
}
$minerPort = '';
if (isset($coin['stratumPort'])) {
    $minerPort = (string)$coin['stratumPort'];
} elseif (isset($coin['listenPort'])) {
    $minerPort = (string)$coin['listenPort'];
} elseif (isset($config['listenPort'])) {
    $minerPort = (string)$config['listenPort'];
} else {
    $minerPort = '3333';
}
$miningAlgorithm = '';
foreach (['algorithm', 'algo', 'miningAlgorithm', 'powAlgorithm'] as $algoKey) {
    if ($miningAlgorithm === '' && isset($coin[$algoKey]) && $coin[$algoKey] !== '') {
        $miningAlgorithm = (string)$coin[$algoKey];
    }
    if ($miningAlgorithm === '' && isset($config[$algoKey]) && $config[$algoKey] !== '') {
        $miningAlgorithm = (string)$config[$algoKey];
    }
}
if ($miningAlgorithm === '') {
    $miningAlgorithm = 'scrypt';
}

$dashboardConfig = isset($config['dashboard']) && is_array($config['dashboard']) ? $config['dashboard'] : [];
$availableLanguages = dashboardFindLanguageManuals(__DIR__ . DIRECTORY_SEPARATOR . 'languages');
$defaultLanguage = isset($dashboardConfig['language']) ? dashboardLanguageKey($dashboardConfig['language']) : 'english';
$requestedLanguage = isset($_GET['lang']) ? dashboardLanguageKey($_GET['lang']) : '';
if ($requestedLanguage !== '' && isset($availableLanguages[$requestedLanguage])) {
    $dashboardLanguage = $requestedLanguage;
} elseif (isset($availableLanguages[$defaultLanguage])) {
    $dashboardLanguage = $defaultLanguage;
} elseif (isset($availableLanguages['english'])) {
    $dashboardLanguage = 'english';
} elseif (!empty($availableLanguages)) {
    $dashboardLanguage = array_keys($availableLanguages)[0];
} else {
    $dashboardLanguage = 'english';
}
$manualFiles = [];
if (isset($availableLanguages['english'])) {
    $manualFiles[] = $availableLanguages['english']['manualUrl'];
}
if ($dashboardLanguage !== 'english' && isset($availableLanguages[$dashboardLanguage])) {
    $manualFiles[] = $availableLanguages[$dashboardLanguage]['manualUrl'];
}
$dashboardHtmlLang = isset($availableLanguages[$dashboardLanguage]['code']) ? $availableLanguages[$dashboardLanguage]['code'] : dashboardLanguageHtmlCode($dashboardLanguage);
$dashboardBrand = isset($dashboardConfig['brand']) && trim((string)$dashboardConfig['brand']) !== '' ? (string)$dashboardConfig['brand'] : $coinName . ' CC-MINE Dashboard';
$donationText1 = isset($dashboardConfig['donationText1']) ? (string)$dashboardConfig['donationText1'] : '';
$donationText2 = isset($dashboardConfig['donationText2']) ? (string)$dashboardConfig['donationText2'] : '';
$brandColor = isset($dashboardConfig['brandColor']) ? (string)$dashboardConfig['brandColor'] : '#0e66b7';
$brandColorEnd = isset($dashboardConfig['brandColorEnd']) ? (string)$dashboardConfig['brandColorEnd'] : '#123c71';
$accentColor = isset($dashboardConfig['accentColor']) ? (string)$dashboardConfig['accentColor'] : '#54b9ff';
$liveColor = isset($dashboardConfig['liveColor']) ? (string)$dashboardConfig['liveColor'] : '#22ff82';
$warningColor = isset($dashboardConfig['warningColor']) ? (string)$dashboardConfig['warningColor'] : '#fff24a';
$dangerColor = isset($dashboardConfig['dangerColor']) ? (string)$dashboardConfig['dangerColor'] : '#ff5d73';
$oeruConfig = isset($coin['oeruShield']) && is_array($coin['oeruShield']) ? $coin['oeruShield'] : [];
$oeruEnabled = !empty($oeruConfig['enabled']) || (!empty($oeruConfig['address']) && !empty($oeruConfig['privateKey']));

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="<?php echo h($dashboardHtmlLang); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($dashboardBrand); ?></title>
<style>
:root{--bg:#07111f;--panel:#0f2136;--panel2:#122942;--line:#21476e;--text:#eef7ff;--muted:#86a4bf;--blue:<?php echo h($accentColor); ?>;--green:<?php echo h($liveColor); ?>;--yellow:<?php echo h($warningColor); ?>;--orange:#ffc857;--red:<?php echo h($dangerColor); ?>;--white:#eef7ff;--shadow:rgba(0,0,0,.35);--brand-start:<?php echo h($brandColor); ?>;--brand-end:<?php echo h($brandColorEnd); ?>}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{font-family:Arial,Helvetica,sans-serif;margin:0;background:radial-gradient(circle at top left,#12365a 0,#07111f 42%,#04070d 100%);color:var(--text)}
a{color:inherit}.topbar{position:sticky;top:0;z-index:1000;padding:8px 14px;background:linear-gradient(90deg,var(--brand-start),var(--brand-end));display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #3a78b4;box-shadow:0 6px 24px var(--shadow);min-height:88px}.brand{display:flex;align-items:center;gap:12px;min-width:0}.hamburger{width:48px;height:48px;border:1px solid rgba(255,255,255,.35);background:rgba(3,15,30,.3);color:white;border-radius:12px;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:8px}.hamburger:hover{background:rgba(255,255,255,.12)}.hamburger img{width:100%;height:100%;object-fit:contain}.hamburger-lines{width:28px;height:20px;display:flex;flex-direction:column;justify-content:space-between}.hamburger-lines span{display:block;height:3px;border-radius:4px;background:#eef7ff;box-shadow:0 0 8px rgba(84,185,255,.7)}.coin-title{display:flex;align-items:center;gap:12px;min-width:0}.coin-logo{width:76px;height:76px;object-fit:contain;border-radius:50%;background:rgba(255,255,255,.09);padding:3px;box-shadow:0 0 18px rgba(84,185,255,.34)}.coin-title h1{font-size:21px;margin:0;letter-spacing:.45px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.coin-title .sub{font-size:12px;color:#cce9ff;margin-top:2px}.coin-title .support{font-size:11px;color:#e7f5ff;margin-top:2px;line-height:1.15;opacity:.92}.status{display:flex;align-items:center;justify-content:flex-end;gap:12px;color:var(--white);text-align:right;min-width:330px}.status-info{font-family:ui-monospace,Consolas,monospace;font-size:12px;line-height:1.15;color:var(--white);max-width:115px;overflow:hidden;text-overflow:ellipsis;white-space:pre;text-align:right}.status.fresh .status-info{color:var(--green);text-shadow:0 0 12px rgba(34,255,130,.8)}.status.warm .status-info{color:var(--yellow);text-shadow:0 0 10px rgba(255,242,74,.55)}.status.error .status-info{color:var(--red);white-space:normal}.cc-link{display:flex;align-items:center;justify-content:flex-end;gap:8px;text-decoration:none;color:#dbefff;min-width:145px;background:rgba(155,215,255,.18);border:1px solid rgba(210,240,255,.28);border-radius:14px;padding:6px 10px;box-shadow:inset 0 1px 0 rgba(255,255,255,.12)}.cc-link span{font-size:12px;line-height:1.05}.rooty-small{height:72px;width:72px;object-fit:contain;border-radius:50%;filter:drop-shadow(0 0 12px rgba(84,185,255,.32))}.drawer{position:fixed;z-index:1100;top:84px;left:12px;width:300px;max-width:calc(100vw - 24px);background:rgba(8,23,39,.98);border:1px solid var(--line);border-radius:14px;box-shadow:0 20px 50px rgba(0,0,0,.55);padding:10px;display:none}.drawer.open{display:block}.drawer-separator{height:1px;background:rgba(120,170,220,.28);margin:8px 6px}.drawer-title{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:1px;padding:8px 10px}.drawer button{display:block;width:100%;text-align:left;background:transparent;color:var(--text);border:0;border-radius:9px;padding:11px 12px;font-size:15px;cursor:pointer}.drawer button:hover,.drawer button.active{background:rgba(84,185,255,.18)}.grid{display:grid;grid-template-columns:1.05fr .95fr;gap:12px;padding:12px}.panel{background:linear-gradient(180deg,var(--panel),#0b1828);border:1px solid var(--line);border-radius:10px;padding:12px;min-height:190px;overflow:auto;box-shadow:0 10px 28px rgba(0,0,0,.28);scroll-margin-top:92px}.panel h2{font-size:16px;margin:0 0 10px 0;color:#9fd7ff;display:flex;align-items:center;gap:8px}.panel h2:before{content:"";width:8px;height:8px;border-radius:50%;background:var(--blue);box-shadow:0 0 12px var(--blue)}.wide{grid-column:1 / -1}table{border-collapse:collapse;width:100%;font-size:12px}th,td{border-bottom:1px solid rgba(120,170,220,.22);padding:5px 7px;text-align:left;white-space:nowrap}th{color:#b7cee4;font-weight:600;background:#10263e}thead th{position:sticky;top:0;z-index:3;box-shadow:0 1px 0 rgba(120,170,220,.25)}.kv th{width:190px;position:static;background:transparent}.kv td{white-space:normal}.helpable{cursor:help;text-decoration:underline;text-decoration-style:dotted;text-underline-offset:3px}.helpable:hover{color:#fff;text-shadow:0 0 8px rgba(84,185,255,.8)}.bigline{font-size:19px;font-weight:bold;letter-spacing:.8px;padding:8px 10px;border-radius:8px;margin:2px 0 10px 0}.ok{background:rgba(55,214,122,.16);color:var(--green);border:1px solid rgba(55,214,122,.45)}.warn{background:rgba(255,200,87,.14);color:var(--orange);border:1px solid rgba(255,200,87,.45)}.bad{background:rgba(255,93,115,.15);color:var(--red);border:1px solid rgba(255,93,115,.45)}#summary_5min{max-height:430px}#live_events,#explorer{max-height:390px}#workers{max-height:420px}.initiative{margin:0 12px 14px;border:1px solid var(--line);border-radius:14px;overflow:hidden;background:linear-gradient(135deg,rgba(15,33,54,.92),rgba(5,13,22,.98));box-shadow:0 10px 28px rgba(0,0,0,.28)}.initiative-inner{display:grid;grid-template-columns:minmax(230px,.8fr) 1.2fr;align-items:center;gap:20px;padding:18px}.lottie-box{height:260px;max-height:36vh;display:flex;align-items:center;justify-content:center}.lottie-box canvas{max-width:100%;max-height:100%}.rooty-hero{max-height:240px;max-width:100%;object-fit:contain}.initiative h1{font-size:42px;margin:0 0 4px 0;letter-spacing:2px}.initiative h2{font-size:22px;margin:0 0 8px 0;color:#bfe3ff}.initiative h3{font-size:16px;margin:0 0 16px 0;color:var(--muted);font-weight:normal}.btn{display:inline-block;text-decoration:none;background:#eef7ff;color:#07111f;padding:10px 16px;border-radius:9px;font-weight:bold;margin-right:8px}.btn-source{background:#163b61;color:#e8f6ff;border:1px solid rgba(210,240,255,.35)}.footer-note{padding:0 12px 14px;color:var(--muted);font-size:12px;text-align:center}.modal-backdrop{position:fixed;z-index:2000;inset:0;background:rgba(0,0,0,.68);display:none;align-items:center;justify-content:center;padding:16px}.modal-backdrop.open{display:flex}.modal{width:min(760px,96vw);max-height:88vh;background:linear-gradient(180deg,#102842,#07111f);border:1px solid var(--line);border-radius:16px;box-shadow:0 28px 80px rgba(0,0,0,.7);overflow:hidden}.modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 16px;background:#123c71;border-bottom:1px solid var(--line)}.modal-title{font-weight:bold;color:#dff2ff}.modal-close{background:#d6263a;color:white;border:1px solid rgba(255,255,255,.55);border-radius:8px;font:bold 18px/22px Arial,Helvetica,sans-serif;width:34px;height:34px;cursor:pointer;box-shadow:0 0 14px rgba(255,93,115,.42)}.modal-close:hover{background:#ff4056}.modal-body{padding:16px;overflow:auto;max-height:calc(88vh - 125px);line-height:1.5}.modal-body p{margin:0 0 10px}.modal-body ul{margin:0 0 12px 22px;padding:0}.modal-body code{background:rgba(255,255,255,.08);padding:1px 4px;border-radius:4px}.modal-nav{display:flex;justify-content:space-between;gap:10px;padding:12px 16px;border-top:1px solid var(--line);background:rgba(0,0,0,.15)}.modal-nav button{background:#eef7ff;color:#07111f;border:0;border-radius:8px;padding:8px 12px;cursor:pointer;font-weight:bold}.modal-nav button:disabled{opacity:.35;cursor:not-allowed}@media(max-width:1000px){.grid{grid-template-columns:1fr}.kv th{width:130px}.wide{grid-column:auto}.status{min-width:230px}.coin-title h1{font-size:17px}.coin-logo{width:50px;height:50px}.rooty-small{width:50px;height:50px}.initiative-inner{grid-template-columns:1fr}.lottie-box{height:180px}}@media(max-width:650px){.topbar{align-items:flex-start;min-height:64px}.status{font-size:10px;min-width:82px;gap:6px}.status-info{max-width:82px;font-size:11px}.coin-title .sub{display:none}.cc-link{display:none}.coin-logo{width:38px;height:38px}.hamburger{width:40px;height:40px}.rooty-small{width:38px;height:38px}.initiative h1{font-size:30px}.initiative h2{font-size:18px}}
</style>
</head>
<body>
<header class="topbar">
  <div class="brand">
    <button class="hamburger" id="menuButton" aria-label="Open dashboard menu">
      <?php if ($hamburgerIcon !== ''): ?><img src="<?php echo h($hamburgerIcon); ?>" alt="Menu"><?php else: ?><span class="hamburger-lines"><span></span><span></span><span></span></span><?php endif; ?>
    </button>
    <div class="coin-title">
      <a href="<?php echo h($coinUrl); ?>" title="Open coin website">
        <?php if ($coinLogo !== ''): ?><img class="coin-logo" src="<?php echo h($coinLogo); ?>" alt="<?php echo h($coinName); ?> logo"><?php endif; ?>
      </a>
      <div>
        <h1><?php echo h($dashboardBrand); ?></h1>
        <div class="sub">Solo mining router</div>
        <?php if ($donationText1 !== '' || $donationText2 !== ''): ?><div class="support"><?php echo h($donationText1); ?><?php if ($donationText1 !== '' && $donationText2 !== ''): ?><br><?php endif; ?><?php echo h($donationText2); ?></div><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="status" id="statusBox">
    <div class="status-info" id="status">starting</div>
    <a class="cc-link" href="https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE" target="_blank" rel="noopener" title="Open CC-MINE project">
      <?php if ($rootyLogo !== ''): ?><img class="rooty-small" src="<?php echo h($rootyLogo); ?>" alt="Rooty"><?php endif; ?>
      <span>Community<br>Coins</span>
    </a>
  </div>
</header>
<nav class="drawer" id="drawer" aria-label="Dashboard sections">
  <div class="drawer-title" data-label-tag="ui_sections" data-label-fallback="Sections">Sections</div>
<button data-scroll="overall" data-label-tag="section_overall" data-label-fallback="Overall summary">Overall summary</button>
<button data-scroll="current_block" data-label-tag="section_round" data-label-fallback="Current block / round">Current block / round</button>
<button data-scroll="workers" data-label-tag="section_workers" data-label-fallback="Workers & achievements">Workers & achievements</button>
<button data-scroll="summary_5min" data-label-tag="section_summary" data-label-fallback="5-minute summaries">5-minute summaries</button>
<button data-scroll="explorer" data-label-tag="section_explorer" data-label-fallback="Compact explorer">Compact explorer</button>
<button data-scroll="live_events" data-label-tag="section_events" data-label-fallback="Live events">Live events</button>
<div class="drawer-separator"></div>
<button data-help="instructions_miners" data-label-tag="instructions_miners" data-label-fallback="Instructions for miners">Instructions for miners</button>
<button data-help="section_overall" data-label-tag="ui_manual_help" data-label-fallback="Manual / dashboard help">Manual / dashboard help</button>
<?php if (count($availableLanguages) > 1): ?>
<div class="drawer-separator"></div>
<div class="drawer-title" data-label-tag="ui_language" data-label-fallback="Language">Language</div>
<?php foreach ($availableLanguages as $langKey => $lang): ?>
<button data-language="<?php echo h($langKey); ?>"<?php echo $langKey === $dashboardLanguage ? ' class="active"' : ''; ?>><?php echo h($lang['label']); ?></button>
<?php endforeach; endif; ?>
</nav>
<div class="grid">
  <section class="panel" id="overall">loading…</section>
  <section class="panel" id="current_block">loading…</section>
  <section class="panel wide" id="workers">loading…</section>
  <section class="panel wide" id="summary_5min">loading…</section>
  <section class="panel" id="explorer">loading…</section>
  <section class="panel" id="live_events">loading…</section>
</div>
<footer class="initiative" id="communitycoins">
  <div class="initiative-inner">
    <div class="lottie-box" id="lottie">
      <?php if (!$hasLottie && $rootyLogo !== ''): ?><img class="rooty-hero" src="<?php echo h($rootyLogo); ?>" alt="Rooty"><?php endif; ?>
    </div>
    <div>
      <h1>ROOTY</h1>
      <h2>Cryptos Empowering People and Communities</h2>
      <h3>A Decentralized Initiative of Crypto Enthusiasts</h3>
      <a href="https://communitycoins.org" class="btn" target="_blank" rel="noopener">Learn More</a>
      <a href="https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE" class="btn btn-source" target="_blank" rel="noopener">Source</a>
    </div>
  </div>
</footer>
<div class="footer-note">CommunityCoins explores practical cryptocurrency tools that empower people and local communities while keeping infrastructure transparent, observable, and open.</div>
<div class="modal-backdrop" id="helpModal" role="dialog" aria-modal="true" aria-hidden="true">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title" id="helpTitle">Dashboard help</div>
      <button class="modal-close" id="helpClose" aria-label="Close help">X</button>
    </div>
    <div class="modal-body" id="helpBody">Loading manual…</div>
    <div class="modal-nav">
      <button id="helpPrev" aria-label="">&lt;</button>
      <button id="helpNext" aria-label="">&gt;</button>
    </div>
  </div>
</div>
<?php if ($hasLottie): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie_canvas.min.js" integrity="sha512-89UesjjGg8z9yeEODKvql4RxpS1V1WF62R4sOqG3vf1lJb5fw3ol0R25T0RXZYbwBvtfq8IIky/fTSEQlXmLPA==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js" integrity="sha512-yAr4fN9WZH6hESbOwoFZGtSgOP+LSZbs/JeoDr02pOX4yUFfI++qC9YwIQXIGffhnzliykJtdWTV/v3PxSz8aw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
window.addEventListener('load', function(){
  if (window.bodymovin && document.getElementById('lottie')) {
    bodymovin.loadAnimation({container: document.getElementById('lottie'), path: 'img/cc.json', renderer: 'canvas', loop: true, autoplay: true, name: 'CommunityCoins'});
  }
});
</script>
<?php endif; ?>
<script>
const DASHBOARD_VERSION = <?php echo json_encode($version); ?>;
const manualUrls = <?php echo json_encode($manualFiles); ?>;
const selectedLanguage = <?php echo json_encode($dashboardLanguage); ?>;
const helpContext = <?php echo json_encode(['coinName'=>$coinName, 'coinKey'=>$coinKey, 'coin'=>$coinKey, 'stratumHost'=>$minerHost, 'stratumPort'=>$minerPort, 'miningAlgorithm'=>$miningAlgorithm, 'coinUrl'=>$coinUrl, 'brand'=>$dashboardBrand, 'oeruEnabled'=>$oeruEnabled]); ?>;
const fragments = ['overall','current_block','workers','summary_5min','explorer','live_events'];
const sectionHelp = {overall:'section_overall', current_block:'section_round', workers:'section_workers', summary_5min:'section_summary', explorer:'section_explorer', live_events:'section_events'};
let revisions = {};
let lastCheck = '';
let lastState = null;
let statusTimers = [];
let manualLoaded = false;
let manualBlocks = {};
let manualOrder = [];
let currentHelpTag = null;
const statusBox = document.getElementById('statusBox');
const statusLine = document.getElementById('status');
const drawer = document.getElementById('drawer');
const helpModal = document.getElementById('helpModal');
const helpTitle = document.getElementById('helpTitle');
const helpBody = document.getElementById('helpBody');
const helpPrev = document.getElementById('helpPrev');
const helpNext = document.getElementById('helpNext');

document.getElementById('menuButton').addEventListener('click', function(){
  drawer.classList.toggle('open');
});
drawer.querySelectorAll('button[data-scroll]').forEach(function(btn){
  btn.addEventListener('click', function(){
    drawer.classList.remove('open');
    const target = document.getElementById(btn.getAttribute('data-scroll'));
    if (target) target.scrollIntoView({behavior:'smooth', block:'start'});
  });
});
drawer.querySelectorAll('button[data-language]').forEach(function(btn){
  btn.addEventListener('click', function(){
    const lang = btn.getAttribute('data-language');
    const url = new URL(window.location.href);
    url.searchParams.set('lang', lang);
    window.location.href = url.toString();
  });
});
drawer.querySelectorAll('button[data-help]').forEach(function(btn){
  btn.addEventListener('click', function(){
    drawer.classList.remove('open');
    openHelp(btn.getAttribute('data-help'));
  });
});
document.addEventListener('click', function(ev){
  if (!drawer.contains(ev.target) && !document.getElementById('menuButton').contains(ev.target)) drawer.classList.remove('open');
});
document.getElementById('helpClose').addEventListener('click', closeHelp);
helpModal.addEventListener('click', function(ev){ if(ev.target === helpModal) closeHelp(); });
helpPrev.addEventListener('click', function(){ pageHelp(-1); });
helpNext.addEventListener('click', function(){ pageHelp(1); });
document.addEventListener('keydown', function(ev){
  if(ev.key === 'Escape') closeHelp();
  if(helpModal.classList.contains('open') && ev.key === 'ArrowLeft') pageHelp(-1);
  if(helpModal.classList.contains('open') && ev.key === 'ArrowRight') pageHelp(1);
});

async function fetchText(url){
  const r = await fetch(url + (url.includes('?') ? '&' : '?') + 't=' + Date.now(), {cache:'no-store'});
  if(!r.ok) throw new Error(url + ' ' + r.status);
  return await r.text();
}
function clearStatusTimers(){
  while(statusTimers.length){ clearTimeout(statusTimers.pop()); }
}
function localClockFromUnix(ts){
  const n = Number(ts || 0);
  if(!n) return '-';
  return new Date(n * 1000).toLocaleTimeString([], {hour:'2-digit', minute:'2-digit', second:'2-digit'});
}
function localDateTimeFromUnix(ts){
  const n = Number(ts || 0);
  if(!n) return '-';
  return new Date(n * 1000).toLocaleString();
}
function updateLocalTimes(root){
  (root || document).querySelectorAll('.local-time[data-ts]').forEach(function(el){
    const ts = Number(el.getAttribute('data-ts') || 0);
    if(!ts) return;
    el.textContent = localClockFromUnix(ts);
    el.title = 'Your local time: ' + localDateTimeFromUnix(ts) + ' / ' + (el.getAttribute('title') || '');
  });
}
function renderStatus(updated){
  if(!lastState){
    statusLine.textContent = 'starting';
    return;
  }
  const age = lastState.generatedUnix ? Math.max(0, Math.round(Date.now()/1000 - lastState.generatedUnix)) : '?';
  const ageText = String(age).padStart(4, ' ');
  const updatedAt = String(lastState.generatedAt || '-');
  const clock = lastState.generatedUnix ? localClockFromUnix(lastState.generatedUnix) : updatedAt;
  statusLine.title = 'Your local time: ' + (lastState.generatedUnix ? localDateTimeFromUnix(lastState.generatedUnix) : updatedAt) + ' / server time ' + updatedAt + ' / age ' + age + 's';
  statusLine.textContent = clock + '\n' + ageText + 's';
  statusBox.classList.remove('error');
  if(updated){
    clearStatusTimers();
    statusBox.classList.remove('warm');
    statusBox.classList.add('fresh');
    statusTimers.push(setTimeout(function(){ statusBox.classList.remove('fresh'); statusBox.classList.add('warm'); }, 2000));
    statusTimers.push(setTimeout(function(){ statusBox.classList.remove('warm'); }, 4000));
  }
}
function normalizeLabel(text){
  return String(text || '').toLowerCase().replace(/&/g,' and ').replace(/[^a-z0-9]+/g,'_').replace(/^_+|_+$/g,'');
}

function helpTagForHeader(sectionName, label){
  const prefix = sectionName === 'current_block' ? 'round' : (sectionName === 'summary_5min' ? 'summary' : sectionName);
  return prefix + '_' + normalizeLabel(label);
}
function labelForTag(tag, fallback){
  if(tag && manualBlocks[tag] && manualBlocks[tag].title) return manualBlocks[tag].title;
  return fallback || '';
}
function applyStaticLabels(){
  document.querySelectorAll('[data-label-tag]').forEach(function(el){
    const fallback = el.getAttribute('data-label-fallback') || el.textContent;
    el.textContent = labelForTag(el.getAttribute('data-label-tag'), fallback);
  });
}

function findKvRow(panel, label){
  const wanted = normalizeLabel(label);
  let found = null;
  panel.querySelectorAll('table.kv tr').forEach(function(tr){
    const th = tr.querySelector('th');
    if(th && normalizeLabel(th.textContent) === wanted) found = tr;
  });
  return found;
}
function ensureOverallReconnect(panel){
  if(!lastState || !lastState.config) return;
  let row = findKvRow(panel, 'Reconnect');
  if(!row){
    const periodic = findKvRow(panel, 'Periodic');
    const table = panel.querySelector('table.kv');
    if(!table) return;
    row = document.createElement('tr');
    row.innerHTML = '<th>Reconnect</th><td>-</td>';
    if(periodic && periodic.nextSibling) table.insertBefore(row, periodic.nextSibling); else table.appendChild(row);
  }
  const raw = String(lastState.config.noSubmitReconnect || '');
  const seconds = (raw.match(/\bseconds=([^\s]+)/) || [,'-'])[1];
  row.querySelector('td').textContent = 'timeout=' + seconds + 's';
}
function normalizeOverallPresentation(panel){
  ensureOverallReconnect(panel);
  const cc = findKvRow(panel, 'CC-MINE');
  if(cc) cc.querySelector('td').textContent = 'coin=' + (helpContext.coin || '-') + ' url=stratum+tcp://' + helpContext.stratumHost + ':' + helpContext.stratumPort;
  const periodic = findKvRow(panel, 'Periodic');
  if(periodic){
    periodic.querySelector('td').textContent = periodic.querySelector('td').textContent.replace(/\s*cleanJobs=[^\s]+/g,'');
  }
  const submits = findKvRow(panel, 'Submits');
  if(submits){
    let text = submits.querySelector('td').textContent;
    text = text.replace(/\btotal=/,'submits=').replace(/\bcore=/,'direct+\=').replace(/\bthrottled=/,'throttled+\=');
    submits.querySelector('td').textContent = text;
  }
  const queue = findKvRow(panel, 'Queue') || findKvRow(panel, 'Throttle queue');
  if(queue){
    const th = queue.querySelector('th');
    th.setAttribute('data-help-tag', 'overall_throttle_queue');
    th.textContent = labelForTag('overall_throttle_queue','Throttle queue');
  }
  const connections = findKvRow(panel, 'Connections');
  if(connections && lastState){
    const connected = lastState.activeConnections ? Object.keys(lastState.activeConnections).length : 0;
    const counters = lastState.counters || {};
    connections.querySelector('td').textContent = 'connected=' + connected + ' disconnects=' + (counters.disconnects || 0) + ' reconnects=' + (counters.noSubmitReconnects || 0);
  }
  const summary = findKvRow(panel, 'Last summary');
  if(summary && lastState && lastState.lastSummary){
    const s = lastState.lastSummary;
    const timestamp = s.timeUnix ? localClockFromUnix(s.timeUnix) : (s.time || '-');
    summary.querySelector('td').textContent = 'time=' + timestamp + ' MH/s=' + (s.intervalNominalMHs || s.mhs || '-') + ' maxGap=' + (s.intervalMaxSubmitGap || s.maxGap || '-');
  }
}
function fillExplorerDifficulty(panel){
  const table = panel.querySelector('table');
  if(!table) return;
  const headers = Array.from(table.querySelectorAll('thead th')).map(function(th){ return normalizeLabel(th.textContent); });
  const idx = headers.indexOf('difficulty');
  if(idx < 0) return;
  let last = '';
  table.querySelectorAll('tbody tr').forEach(function(tr){
    const cells = tr.querySelectorAll('td');
    if(!cells[idx]) return;
    const value = cells[idx].textContent.trim();
    if(value && value !== '-') last = value;
    else if(last) cells[idx].textContent = last;
  });
}
function enhanceFragment(name){
  const panel = document.getElementById(name);
  if(!panel) return;
  updateLocalTimes(panel);
  if(name === 'overall') normalizeOverallPresentation(panel);
  if(name === 'current_block' && !helpContext.oeruEnabled){ const row=findKvRow(panel,'OERU mode'); if(row) row.style.display='none'; }
  if(name === 'explorer') fillExplorerDifficulty(panel);
  const h2 = panel.querySelector('h2');
  if(h2 && sectionHelp[name]){
    const fallback = h2.getAttribute('data-original-label') || h2.textContent.trim();
    h2.setAttribute('data-original-label', fallback);
    h2.textContent = labelForTag(sectionHelp[name], fallback);
    markHelpable(h2, sectionHelp[name]);
  }
  panel.querySelectorAll('th').forEach(function(th){
    const fallback = th.getAttribute('data-original-label') || th.textContent.trim();
    th.setAttribute('data-original-label', fallback);
    const label = normalizeLabel(fallback);
    if(!label) return;
    if(name === 'workers' && label === 'last') th.setAttribute('data-label-fallback','last classification');
    const tag = th.getAttribute('data-help-tag') || helpTagForHeader(name, fallback);
    th.setAttribute('data-help-fallback', label);
    th.textContent = labelForTag(tag, fallback);
    markHelpable(th, tag);
  });
}
function markHelpable(el, tag){
  el.classList.add('helpable');
  el.setAttribute('data-help-tag', tag);
  el.title = labelForTag('ui_click_for_help', 'Click for an explanation');
  if(el.dataset.helpBound === '1') return;
  el.dataset.helpBound = '1';
  el.addEventListener('click', function(ev){
    ev.stopPropagation();
    const primary = el.getAttribute('data-help-tag');
    const fallback = el.getAttribute('data-help-fallback') || primary;
    openHelp(primary, fallback);
  });
}
async function loadManual(){
  if(manualLoaded) return;
  manualLoaded = true;
  if(!manualUrls || manualUrls.length === 0){
    manualBlocks._missing = {title:'Manual not installed', body:'Place languages/english/CC-MINE-dashboard.md next to CC-MINE-dashboard.php to enable inline explanations.'};
    manualOrder = ['_missing'];
    return;
  }
  try{
    const texts = [];
    for(const url of manualUrls){
      texts.push(await fetchText(url));
    }
    parseManual(texts.join('\n\n'));
  }catch(e){
    manualBlocks._missing = {title:'Manual not available', body:'Could not load the selected language files: ' + e.message};
    manualOrder = ['_missing'];
  }
}
function parseManual(md){
  manualBlocks = {};
  manualOrder = [];
  const lines = md.split(/\r?\n/);
  let current = null;
  let buf = [];
  function flush(){
    if(!current) return;
    const rawBody = buf.join('\n').trim();
    if(!manualBlocks[current.tag]) manualOrder.push(current.tag);
    manualBlocks[current.tag] = {title: current.title, body: rawBody};
  }
  lines.forEach(function(line){
    const m = line.match(/^##\s+\[([^\]]+)\]\s*(.*)$/);
    if(m){
      flush();
      current = {tag:m[1].trim(), title:(m[2] || m[1]).trim()};
      buf = [];
    }else if(current){
      buf.push(line);
    }
  });
  flush();
  if(manualOrder.length === 0){
    manualBlocks._missing = {title:'Manual has no help blocks', body:'Use headings like ## [section_overall] Overall summary.'};
    manualOrder = ['_missing'];
  }
}
function escapeHtml(s){
  return String(s).replace(/[&<>"']/g, function(ch){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]; });
}
function inlineMarkdown(s){
  return escapeHtml(s).replace(/`([^`]+)`/g,'<code>$1</code>').replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>');
}
function applyHelpContext(text){
  return String(text || '').replace(/\{\{([A-Za-z0-9_]+)\}\}/g, function(_, key){
    return Object.prototype.hasOwnProperty.call(helpContext, key) ? helpContext[key] : '{{' + key + '}}';
  });
}
function markdownToHtml(md){
  const lines = String(md || '').split(/\r?\n/);
  let html = '';
  let inList = false;
  lines.forEach(function(line){
    if(/^\s*-\s+/.test(line)){
      if(!inList){ html += '<ul>'; inList = true; }
      html += '<li>' + inlineMarkdown(line.replace(/^\s*-\s+/,'')) + '</li>';
    }else{
      if(inList){ html += '</ul>'; inList = false; }
      if(line.trim() === '') return;
      html += '<p>' + inlineMarkdown(line.trim()) + '</p>';
    }
  });
  if(inList) html += '</ul>';
  return html;
}
async function openHelp(tag, fallback){
  await loadManual();
  let useTag = tag;
  if(!manualBlocks[useTag] && fallback && manualBlocks[fallback]) useTag = fallback;
  if(!manualBlocks[useTag]) useTag = '_missing';
  currentHelpTag = useTag;
  const block = manualBlocks[useTag] || {title:'No help text yet', body:'No text exists for tag `' + tag + '` yet.'};
  helpTitle.textContent = block.title;
  helpBody.innerHTML = markdownToHtml(applyHelpContext(block.body || 'No text yet.'));
  updateHelpNav();
  helpModal.classList.add('open');
  helpModal.setAttribute('aria-hidden','false');
}
function closeHelp(){
  helpModal.classList.remove('open');
  helpModal.setAttribute('aria-hidden','true');
}
function updateHelpNav(){
  const idx = manualOrder.indexOf(currentHelpTag);
  helpPrev.disabled = idx <= 0;
  helpNext.disabled = idx < 0 || idx >= manualOrder.length - 1;
}
function pageHelp(delta){
  const idx = manualOrder.indexOf(currentHelpTag);
  if(idx < 0) return;
  const next = idx + delta;
  if(next < 0 || next >= manualOrder.length) return;
  openHelp(manualOrder[next]);
}
async function refresh(force=false){
  try{
    const check = await fetchText('monitor/state.check');
    if(!force && check === lastCheck){
      renderStatus(false);
      return;
    }
    lastCheck = check;
    const stateText = await fetchText('monitor/state.json');
    lastState = JSON.parse(stateText);
    for(const name of fragments){
      const rev = lastState.fragments && lastState.fragments[name] ? lastState.fragments[name] : 0;
      if(force || revisions[name] !== rev){
        document.getElementById(name).innerHTML = await fetchText('monitor/' + name + '.html');
        revisions[name] = rev;
        enhanceFragment(name);
      }
    }
    renderStatus(true);
  }catch(e){
    statusBox.classList.remove('fresh','warm');
    statusBox.classList.add('error');
    statusLine.textContent = 'dashboard error: ' + e.message;
  }
}
loadManual().then(function(){ applyStaticLabels(); refresh(true); });
setInterval(function(){ refresh(false); }, 2000);
setInterval(function(){ renderStatus(false); }, 1000);
</script>
</body>
</html>
