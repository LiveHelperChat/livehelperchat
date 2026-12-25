<?php

// For LHC versions newer than 4.85v
function generateAutoLoginLink($params)
{
    $dataRequest = array();
    $dataRequestAppend = array();

    // Destination URL
    if (!empty($params['r'])) {
        $dataRequest['r'] = $params['r'];
        $dataRequestAppend[] = '/(r)/' . rawurlencode(base64_encode($params['r']));
    }

    // User ID
    if (isset($params['u']) && is_numeric($params['u'])) {
        $dataRequest['u'] = $params['u'];
        $dataRequestAppend[] = '/(u)/' . rawurlencode($params['u']);
    }

    // Username
    if (isset($params['l'])) {
        $dataRequest['l'] = $params['l'];
        $dataRequestAppend[] = '/(l)/' . rawurlencode($params['l']);
    }

    if (!isset($params['l']) && !isset($params['u'])) {
        throw new Exception('Username or User ID has to be provided');
    }

    // Random value, makes every link unique
    $nonce = bin2hex(random_bytes(16));
    $dataRequest['n'] = $nonce;
    $dataRequestAppend[] = '/(n)/' . rawurlencode($nonce);

    // Link lifetime in seconds. Default 300 s, maximum 3600 s
    $ttl = isset($params['t']) && is_numeric($params['t']) ? (int)$params['t'] : 300;
    $ttl = max(1, min($ttl, 3600));
    $ts = time() + $ttl;
    $dataRequest['t'] = $ts;
    $dataRequestAppend[] = '/(t)/' . rawurlencode($ts);

    $hashValidation = hash_hmac('sha256', implode(',', $dataRequest), $params['secret_hash']);

    return "index.php/user/autologin/{$hashValidation}" . implode('', $dataRequestAppend);
}

?>

<a target="_blank" href="http://dev.livehelperchat.com/<?php echo generateAutoLoginLink(array('r' => 'chat/chattabs', 'u' => 1, 't' => 60, 'secret_hash' => 'YOUR_SECRET_HASH'))?>">Login me</a>
