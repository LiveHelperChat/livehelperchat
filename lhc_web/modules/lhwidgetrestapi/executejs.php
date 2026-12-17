<?php

header('P3P:CP="IDC DSP COR ADM DEVi TAIi PSA PSD IVAi IVDi CONi HIS OUR IND CNT"');
header('Content-type: text/javascript');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', time() + 60 * 60 * 8) . ' GMT');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$tpl = erLhcoreClassTemplate::getInstance('lhwidgetrestapi/executejs.tpl.php');

$chatId = $Params['user_parameters_unordered']['id'];
$chatHash = $Params['user_parameters_unordered']['hash'];

// Chat is optional, but once id or hash is passed both must be valid. Before, a non numeric id
// (e.g. `1abc`) was silently ignored and the script was still served.
if ($chatId !== null || $chatHash !== null) {
    if (!is_string($chatId) || !ctype_digit($chatId) || !is_string($chatHash) || $chatHash === '') {
        http_response_code(403);
        exit;
    }

    $chat = erLhcoreClassModelChat::fetch((int)$chatId);
    if (!($chat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::safeHashEquals($chat->hash, $chatHash)) {
        http_response_code(403);
        exit;
    }

    $tpl->set('chat',$chat);
}

if (is_array($Params['user_parameters_unordered']['dep']) && !empty($Params['user_parameters_unordered']['dep'])) {
    $parametersDepartment = erLhcoreClassChat::extractDepartment($Params['user_parameters_unordered']['dep']);
    $Params['user_parameters_unordered']['dep'] = $parametersDepartment['system'];
    $tpl->set('dep',$Params['user_parameters_unordered']['dep']);
}

$tpl->set('ext', is_string($Params['user_parameters_unordered']['ext']) ? $Params['user_parameters_unordered']['ext'] : '');

echo $tpl->fetch();

exit;
?>