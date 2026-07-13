<?php
/* [CC-MINE-Oerushield-36]
CommunityCoins CC-MINE optional Oerushield helper module

Base/canonical source context: CC-Stratum-3-210
Supersedes: CC-MINE-Oerushield-28

Version summary:
- Production-only Oerushield module: build the OERU OP_RETURN script and compact signature.
- Also owns Oerushield Mode B policy helpers so CC-MINE remains coin-agnostic.
- Removed PHP verification path; verification should be done with egulden-cli verifymessage.
- Primary signing helper: oeruOpReturnScript($height, $privateKey).
- Compatibility alias: oeruScriptPubKey($height, $privateKey).
- Uses existing CC-MINE helpers instead of duplicating them:
  isHexString(), decodeBase58Check(), doubleSha256Bin(), pushData(), varInt().
- GMP is required only when Oerushield is enabled and signing is actually used.
- [CC-MINE-Oerushield-36] Hardens RFC6979 nonce generation and parent OERU state checks.

Python source mapping:
- coinbasetx.py: ecdsa_sign(str(height), OERU_PRIVKEY), base64_decode,
  mk_opreturn("OERU" + raw signature), append zero-value vout.
- transaction.py: mk_opreturn(msg) = hex(OP_RETURN + wrap_script(msg)).
- main.py: electrum_sig_hash(), deterministic_generate_k(), ecdsa_raw_sign(),
  encode_sig(v, r, s).

Requirements:
- PHP <= 7.3 compatible.
- Requires PHP GMP extension for signing.
- No classes, no Composer, no framework dependencies.
*/

if (!function_exists('oeruOpReturnScript')) {

function oeruOpReturnScript($height, $privateKey) {
    oeruClearError();

    // Keep the runtime dependency boundary isolated at the production entry point.
    if (!oeruRequireHelpers(['gmp', 'isHexString', 'decodeBase58Check', 'doubleSha256Bin', 'pushData', 'varInt'])) {
        return false;
    }

    $payloadHex = oeruPayloadHex($height, $privateKey);

    if ($payloadHex === false) {
        return false;
    }

    if (!isHexString($payloadHex) || (strlen($payloadHex) % 2) != 0) {
        return oeruFail('OERU payload is not valid even-length hex');
    }

    // Python transaction.py mk_opreturn(): safe_hexlify(b'\x6a' + wrap_script(msg))
    return '6a' . pushData(strtolower($payloadHex));
}

// Compatibility alias. The returned value is a full OP_RETURN scriptPubKey hex string,
// not a P2PK/P2PKH public-key script. Prefer oeruOpReturnScript().
function oeruScriptPubKey($height, $privateKey) {
    return oeruOpReturnScript($height, $privateKey);
}

function oeruSignBase64($msg, $privateKey) {
    oeruClearError();

    if (!oeruRequireHelpers(['gmp', 'isHexString', 'decodeBase58Check', 'doubleSha256Bin', 'varInt'])) {
        return false;
    }

    $rawHex = oeruSignRawHex($msg, $privateKey);

    if ($rawHex === false) {
        return false;
    }

    $raw = hex2bin($rawHex);

    if ($raw === false) {
        return oeruFail('Unable to convert raw signature hex to binary');
    }

    return base64_encode($raw);
}

function oeruMessageHashHex($msg) {
    oeruClearError();

    if (!oeruRequireHelpers(['doubleSha256Bin', 'varInt'])) {
        return false;
    }

    return bin2hex(oeruMessageHashBin((string)$msg));
}

function oeruSignatureBase64FromScript($scriptHex) {
    oeruClearError();

    if (!oeruRequireHelpers(['isHexString'])) {
        return false;
    }

    $rawHex = oeruSignatureRawHexFromScript($scriptHex);

    if ($rawHex === false) {
        return false;
    }

    $raw = hex2bin($rawHex);

    if ($raw === false) {
        return oeruFail('Unable to convert extracted signature hex to binary');
    }

    return base64_encode($raw);
}

function oeruIsAvailable() {
    return function_exists('gmp_init') &&
        function_exists('isHexString') &&
        function_exists('decodeBase58Check') &&
        function_exists('doubleSha256Bin') &&
        function_exists('pushData') &&
        function_exists('varInt');
}

function oeruLastError() {
    global $oeruLastError;

    return isset($oeruLastError) ? $oeruLastError : '';
}

function oeruSetConfig($config) {
    global $oeruConfig;

    $oeruConfig = is_array($config) ? $config : [];
}

function oeruConfig() {
    global $oeruConfig;

    return isset($oeruConfig) && is_array($oeruConfig) ? $oeruConfig : [];
}

function oeruCertificationThreshold() {
    $config = oeruConfig();

    if (isset($config['certifyAtParentOeruHeight']) && is_numeric($config['certifyAtParentOeruHeight'])) {
        return (int)$config['certifyAtParentOeruHeight'];
    }

    // EFL mainnet Oerushield accepts fewer than 6 blocks since the last certified block.
    // Therefore a template whose parent already has oeru_height 5 must be certified;
    // an uncertified child would become oeru_height 6 and be denied by Core.
    return 5;
}

function oeruTemplateParentHeight($gbt) {
    if (!is_array($gbt)) {
        return oeruFail('getblocktemplate result is not an array');
    }

    if (empty($gbt['previousblockhash'])) {
        if (function_exists('L')) {
            L('OERU_PARENT status=failed reason=missing_previousblockhash');
        }
        return null;
    }

    if (!function_exists('daemonRpc')) {
        return oeruFail('daemonRpc helper is not available for Oerushield parent lookup');
    }

    $prevhash = strtolower($gbt['previousblockhash']);
    $parent = daemonRpc('getblock', [$prevhash]);

    if (!is_array($parent) || !array_key_exists('oeru_height', $parent)) {
        if (function_exists('L')) {
            L('OERU_PARENT status=failed prevhash=' . $prevhash . ' reason=oeru_height_missing');
        }
        return null;
    }

    // Fail closed if the parent is not on the active main chain. In Bitcoin-style RPC,
    // stale/orphaned blocks commonly report confirmations=-1. A current tip reports 1;
    // if a new tip arrived after getblocktemplate, the old parent may report >1 and is
    // still main-chain, though the job may soon be replaced by a clean notify.
    if (!array_key_exists('confirmations', $parent)) {
        if (function_exists('L')) {
            L('OERU_PARENT status=failed prevhash=' . $prevhash . ' reason=confirmations_missing');
        }
        return null;
    }

    if ((int)$parent['confirmations'] < 1) {
        if (function_exists('L')) {
            L('OERU_PARENT status=failed prevhash=' . $prevhash . ' reason=parent_not_active confirmations=' . $parent['confirmations']);
        }
        return null;
    }

    return (int)$parent['oeru_height'];
}

function oeruModeForParentHeight($parentOeruHeight) {
    // Fail closed: when Oerushield is configured, unknown parent state must never
    // silently fall back to worker-direct. refreshTemplateFromGbt() should normally
    // catch null before this call; this guard protects that invariant.
    if ($parentOeruHeight === null) {
        return oeruFail('Parent oeru_height is unknown; refusing to choose worker-direct mode');
    }

    return ((int)$parentOeruHeight >= oeruCertificationThreshold()) ? 'certified-pool' : 'worker-direct';
}

function oeruCertifiedRewardScriptPubKey() {
    $config = oeruConfig();
    $address = isset($config['address']) ? $config['address'] : '';

    if ($address === '') {
        return oeruFail('Certified Oerushield address is missing');
    }

    if (!function_exists('addressToScriptPubKey')) {
        return oeruFail('addressToScriptPubKey helper is not available for Oerushield certified address');
    }

    $script = addressToScriptPubKey($address);

    if ($script === false || $script === '') {
        return oeruFail('Certified Oerushield address could not be converted to scriptPubKey');
    }

    return strtolower($script);
}

function oeruJobRequiresCertification($job) {
    return is_array($job) && (!empty($job['oeruRequired']) || (isset($job['oeruMode']) && $job['oeruMode'] === 'certified-pool'));
}

function oeruPayloadHex($height, $privateKey) {
    $signatureRawHex = oeruSignRawHex((string)$height, $privateKey);

    if ($signatureRawHex === false) {
        return false;
    }

    // Python coinbasetx.py: mk_opreturn("OERU" + base64.b64decode(signature))
    return bin2hex('OERU') . $signatureRawHex;
}

function oeruSignRawHex($msg, $privateKey) {
    $decoded = oeruDecodePrivateKey($privateKey);

    if ($decoded === false) {
        return false;
    }

    $d = $decoded['d'];
    $compressed = !empty($decoded['compressed']);
    $n = secpN();

    $msgHashBin = oeruMessageHashBin((string)$msg);
    $z = gmp_init(bin2hex($msgHashBin), 16);
    $k = oeruDeterministicK($msgHashBin, $d);

    $rPoint = secpMultiply(secpG(), $k);

    if ($rPoint === null) {
        return oeruFail('Invalid secp256k1 nonce point');
    }

    // Python egulden.ecdsa_raw_sign() uses the nonce point x coordinate directly as r.
    $r = $rPoint['x'];
    $y = $rPoint['y'];

    $kInv = gmp_invert($k, $n);

    if ($kInv === false) {
        return oeruFail('Unable to invert deterministic nonce');
    }

    $s = secpMod(
        gmp_mul(
            $kInv,
            gmp_add($z, gmp_mul($r, $d))
        ),
        $n
    );

    $isHighS = gmp_cmp(gmp_mul($s, 2), $n) > 0;
    $yOdd = gmp_intval(secpMod($y, 2));
    $v = 27 + ($yOdd ^ ($isHighS ? 1 : 0));

    if ($compressed) {
        $v += 4;
    }

    if ($isHighS) {
        $s = gmp_sub($n, $s);
    }

    $rHex = secpHex32($r);
    $sHex = secpHex32($s);

    if ($rHex === false || $sHex === false) {
        return oeruFail('Signature integer does not fit in 32 bytes');
    }

    // Python encode_sig(): base64(vbyte + r32 + s32). Here we return raw hex.
    return sprintf('%02x', $v) . $rHex . $sHex;
}

function oeruMessageHashBin($msg) {
    // Python main.py electrum_sig_hash():
    // b"\x18" + "Egulden Signed Message:\n" + num_to_var_int(len(msg)) + msg
    $prefix = "Egulden Signed Message:\n";
    $varIntHex = varInt(strlen($msg));
    $varIntBin = hex2bin($varIntHex);

    if ($varIntBin === false) {
        return '';
    }

    $payload = chr(strlen($prefix)) . $prefix . $varIntBin . $msg;

    return doubleSha256Bin($payload);
}

function oeruSignatureRawHexFromScript($scriptHex) {
    $payloadHex = oeruPayloadHexFromScript($scriptHex);

    if ($payloadHex === false) {
        return false;
    }

    $magicHex = bin2hex('OERU');

    if (substr($payloadHex, 0, 8) !== $magicHex) {
        return oeruFail('OERU OP_RETURN payload does not start with OERU magic bytes');
    }

    $signatureRawHex = substr($payloadHex, 8);

    if (strlen($signatureRawHex) != 130) {
        return oeruFail('OERU signature is not 65 bytes');
    }

    return $signatureRawHex;
}

function oeruPayloadHexFromScript($scriptHex) {
    if (!is_string($scriptHex)) {
        return oeruFail('OP_RETURN script is not a string');
    }

    $scriptHex = strtolower(trim($scriptHex));

    if (!isHexString($scriptHex) || (strlen($scriptHex) % 2) != 0) {
        return oeruFail('OP_RETURN script is not valid even-length hex');
    }

    if (substr($scriptHex, 0, 2) !== '6a') {
        return oeruFail('OP_RETURN script does not start with OP_RETURN');
    }

    $offset = 2;
    $payload = oeruReadPushData($scriptHex, $offset);

    if ($payload === false) {
        return false;
    }

    if ($offset != strlen($scriptHex)) {
        return oeruFail('OP_RETURN script contains trailing data after OERU payload');
    }

    return $payload;
}

function oeruReadPushData($scriptHex, &$offset) {
    if ($offset + 2 > strlen($scriptHex)) {
        return oeruFail('Missing pushdata opcode after OP_RETURN');
    }

    $opcode = hexdec(substr($scriptHex, $offset, 2));
    $offset += 2;

    if ($opcode <= 75) {
        $bytes = $opcode;
    } elseif ($opcode == 0x4c) {
        if ($offset + 2 > strlen($scriptHex)) {
            return oeruFail('Truncated OP_PUSHDATA1 length');
        }
        $bytes = hexdec(substr($scriptHex, $offset, 2));
        $offset += 2;
    } elseif ($opcode == 0x4d) {
        if ($offset + 4 > strlen($scriptHex)) {
            return oeruFail('Truncated OP_PUSHDATA2 length');
        }
        $lenHex = substr($scriptHex, $offset, 4);
        $bytes = hexdec(substr($lenHex, 2, 2) . substr($lenHex, 0, 2));
        $offset += 4;
    } elseif ($opcode == 0x4e) {
        if ($offset + 8 > strlen($scriptHex)) {
            return oeruFail('Truncated OP_PUSHDATA4 length');
        }
        $lenHex = substr($scriptHex, $offset, 8);
        $bytes = hexdec(substr($lenHex, 6, 2) . substr($lenHex, 4, 2) . substr($lenHex, 2, 2) . substr($lenHex, 0, 2));
        $offset += 8;
    } else {
        return oeruFail('OP_RETURN data is not encoded as pushdata');
    }

    $hexLen = $bytes * 2;

    if ($offset + $hexLen > strlen($scriptHex)) {
        return oeruFail('Truncated OP_RETURN pushdata payload');
    }

    $payload = substr($scriptHex, $offset, $hexLen);
    $offset += $hexLen;

    return $payload;
}

function oeruDecodePrivateKey($privateKey) {
    if (!is_string($privateKey)) {
        return oeruFail('Private key is not a string');
    }

    $privateKey = trim($privateKey);

    if (isHexString($privateKey) && strlen($privateKey) == 64) {
        return oeruValidatePrivateKey(gmp_init($privateKey, 16), false);
    }

    if (isHexString($privateKey) && strlen($privateKey) == 66 && strtolower(substr($privateKey, -2)) === '01') {
        return oeruValidatePrivateKey(gmp_init(substr($privateKey, 0, 64), 16), true);
    }

    $payload = decodeBase58Check($privateKey);

    if ($payload === false) {
        return oeruFail('Base58Check/WIF private key decode failed');
    }

    // CC-MINE decodeBase58Check() returns payload including version byte.
    if (strlen($payload) == 33) {
        return oeruValidatePrivateKey(gmp_init(bin2hex(substr($payload, 1, 32)), 16), false);
    }

    if (strlen($payload) == 34 && ord($payload[33]) == 1) {
        return oeruValidatePrivateKey(gmp_init(bin2hex(substr($payload, 1, 32)), 16), true);
    }

    return oeruFail('Unsupported private key format');
}

function oeruValidatePrivateKey($d, $compressed) {
    if (gmp_cmp($d, 0) <= 0 || gmp_cmp($d, secpN()) >= 0) {
        return oeruFail('Private key is outside secp256k1 range');
    }

    return [
        'd' => $d,
        'compressed' => $compressed ? true : false,
    ];
}

function oeruDeterministicK($msgHashBin, $d) {
    // Python main.py deterministic_generate_k() used the first HMAC-SHA256 candidate.
    // Production hardening follows RFC6979: reject k == 0 or k >= n and iterate.
    // For normal candidates this produces the same byte-for-byte signatures as Python.
    $v = str_repeat(chr(1), 32);
    $k = str_repeat(chr(0), 32);
    $n = secpN();
    $privBin = hex2bin(secpHex32($d));

    $k = hash_hmac('sha256', $v . chr(0) . $privBin . $msgHashBin, $k, true);
    $v = hash_hmac('sha256', $v, $k, true);
    $k = hash_hmac('sha256', $v . chr(1) . $privBin . $msgHashBin, $k, true);
    $v = hash_hmac('sha256', $v, $k, true);

    while (true) {
        $candidate = hash_hmac('sha256', $v, $k, true);
        $candidateInt = gmp_init(bin2hex($candidate), 16);

        if (gmp_cmp($candidateInt, 0) > 0 && gmp_cmp($candidateInt, $n) < 0) {
            return $candidateInt;
        }

        $k = hash_hmac('sha256', $v . chr(0), $k, true);
        $v = hash_hmac('sha256', $v, $k, true);
    }
}

function oeruRequireHelpers($items) {
    foreach ($items as $item) {
        if ($item === 'gmp') {
            if (!function_exists('gmp_init')) {
                return oeruFail('GMP extension is required for Oerushield signing');
            }
            continue;
        }

        if (!function_exists($item)) {
            return oeruFail('Required helper is missing: ' . $item);
        }
    }

    return true;
}

function oeruFail($message) {
    global $oeruLastError;

    $oeruLastError = $message;

    return false;
}

function oeruClearError() {
    global $oeruLastError;

    $oeruLastError = '';
}

function secpP() {
    static $p = null;

    if ($p === null) {
        $p = gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEFFFFFC2F', 16);
    }

    return $p;
}

function secpN() {
    static $n = null;

    if ($n === null) {
        $n = gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16);
    }

    return $n;
}

function secpG() {
    static $g = null;

    if ($g === null) {
        $g = [
            'x' => gmp_init('79BE667EF9DCBBAC55A06295CE870B07029BFCDB2DCE28D959F2815B16F81798', 16),
            'y' => gmp_init('483ADA7726A3C4655DA4FBFC0E1108A8FD17B448A68554199C47D08FFB10D4B8', 16),
        ];
    }

    return $g;
}

function secpMultiply($point, $k) {
    $k = secpMod($k, secpN());

    if (gmp_cmp($k, 0) == 0 || $point === null) {
        return null;
    }

    $result = null;
    $addend = $point;

    while (gmp_cmp($k, 0) > 0) {
        if (gmp_testbit($k, 0)) {
            $result = secpAdd($result, $addend);
        }

        $addend = secpDouble($addend);
        $k = gmp_div_q($k, 2);
    }

    return $result;
}

function secpAdd($p, $q) {
    if ($p === null) {
        return $q;
    }

    if ($q === null) {
        return $p;
    }

    $prime = secpP();

    if (gmp_cmp($p['x'], $q['x']) == 0) {
        if (gmp_cmp(secpMod(gmp_add($p['y'], $q['y']), $prime), 0) == 0) {
            return null;
        }

        return secpDouble($p);
    }

    $den = secpMod(gmp_sub($q['x'], $p['x']), $prime);
    $denInv = gmp_invert($den, $prime);

    if ($denInv === false) {
        return null;
    }

    $lambda = secpMod(gmp_mul(gmp_sub($q['y'], $p['y']), $denInv), $prime);
    $x3 = secpMod(gmp_sub(gmp_sub(gmp_powm($lambda, 2, $prime), $p['x']), $q['x']), $prime);
    $y3 = secpMod(gmp_sub(gmp_mul($lambda, gmp_sub($p['x'], $x3)), $p['y']), $prime);

    return [
        'x' => $x3,
        'y' => $y3,
    ];
}

function secpDouble($p) {
    if ($p === null) {
        return null;
    }

    $prime = secpP();

    if (gmp_cmp($p['y'], 0) == 0) {
        return null;
    }

    $den = secpMod(gmp_mul(2, $p['y']), $prime);
    $denInv = gmp_invert($den, $prime);

    if ($denInv === false) {
        return null;
    }

    $lambda = secpMod(gmp_mul(gmp_mul(3, gmp_powm($p['x'], 2, $prime)), $denInv), $prime);
    $x3 = secpMod(gmp_sub(gmp_powm($lambda, 2, $prime), gmp_mul(2, $p['x'])), $prime);
    $y3 = secpMod(gmp_sub(gmp_mul($lambda, gmp_sub($p['x'], $x3)), $p['y']), $prime);

    return [
        'x' => $x3,
        'y' => $y3,
    ];
}

function secpMod($value, $modulus) {
    $result = gmp_mod($value, $modulus);

    if (gmp_cmp($result, 0) < 0) {
        $result = gmp_add($result, $modulus);
    }

    return $result;
}

function secpHex32($n) {
    if ($n === false) {
        return false;
    }

    $hex = gmp_strval($n, 16);

    if (strlen($hex) > 64) {
        return false;
    }

    return str_pad(strtolower($hex), 64, '0', STR_PAD_LEFT);
}

}
