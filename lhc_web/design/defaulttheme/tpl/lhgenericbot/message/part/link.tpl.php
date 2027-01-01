<?php
$linkData = array(
    'start' => '',
    'end' => ''
);

if (isset($itemLink)) {

   if ($itemLink['type'] == 'url') {
        $linkData['start'] = '<a target="_blank" href="' . htmlspecialchars($itemLink['content']['payload']) . '">';
    } elseif ($itemLink['type'] == 'updatechat') {
        $linkData['start'] = '<a data-no-change="true" data-id="'. $messageId .'" data-keep="true" data-payload="'. htmlspecialchars($itemLink['content']['payload'], ENT_QUOTES) .'" onclick=\'lhinst.updateChatClicked(' . htmlspecialchars(json_encode($itemLink['content']['payload']), ENT_QUOTES) .','. $messageId . ',$(this),true)\'>';
    } elseif ($itemLink['type'] == 'button') {
        $linkData['start'] = '<a data-no-change="true" data-id="'. $messageId .'" data-keep="true" data-payload="'. htmlspecialchars($itemLink['content']['payload'], ENT_QUOTES) .'" onclick=\'lhinst.buttonClicked(' . htmlspecialchars(json_encode($itemLink['content']['payload']), ENT_QUOTES). ','. $messageId. ',$(this),true)\'>';
    } elseif ($itemLink['type'] == 'trigger') {
        $linkData['start'] = '<a data-no-change="true" data-id="'. $messageId .'" data-keep="true" data-payload="'. htmlspecialchars($itemLink['content']['payload'], ENT_QUOTES) .'" onclick=\'lhinst.updateTriggerClicked(' . htmlspecialchars(json_encode($itemLink['content']['payload']), ENT_QUOTES). ','.  $messageId. ',$(this),true)\'>';
    }

    if ($linkData['start'] != '') {
        $linkData['end'] = '</a>';
    }
} ?>
