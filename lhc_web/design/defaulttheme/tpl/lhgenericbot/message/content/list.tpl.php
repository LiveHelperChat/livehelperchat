<div class="list-group mb-1 meta-message meta-message-<?php echo $messageId?>">
    <?php $listCompactStyle = $metaMessageData['options']['no_highlight'] == true; ?>

    <?php foreach ($metaMessage['items'] as $index => $item) : ?>
        <div class="list-group-element<?php $listCompactStyle == true ? print ' compact' : print ' large'?>">

            <?php $itemLink = $item; ?>
            <?php include(erLhcoreClassDesign::designtpl('lhgenericbot/message/part/link.tpl.php'));?>

            <?php if ($listCompactStyle == false && $index == 0 && $item['content']['img'] != '') : ?>
                    <div class="element-background" style="background-image: url('<?php echo htmlspecialchars(str_replace(array("'", '\\'), array('%27', '%5C'), $item['content']['img']), ENT_QUOTES, 'UTF-8', false)?>')"></div>
            <?php endif ?>

            <div class="row element-description-row">
                <div class="col-9">
                    <div class="element-description">
                        <h4><?php echo $linkData['start']?><?php echo htmlspecialchars($item['content']['title'])?><?php echo $linkData['end']?></h4>
                        <div><?php echo htmlspecialchars($item['content']['subtitle'])?></div>
                        <?php if (isset($item['buttons']) && !empty($item['buttons'])) : ?>
                            <ul class="quick-replies list-inline">
                                <?php foreach ($item['buttons'] as $itemButton) : ?>
                                    <li class="list-inline-item">
                                        <?php if ($itemButton['type'] == 'url') : ?>
                                        <a tabindex="0" rel="noreferrer" class="btn btn-xs btn-outline-primary btn-bot" data-no-msg="true" <?php if (isset($itemButton['content']['payload_message']) && $itemButton['content']['payload_message'] != '') : ?>data-payload="<?php echo htmlspecialchars($itemButton['content']['payload_message'], ENT_QUOTES)?>" data-id="<?php echo $messageId?>" onclick='lhinst.buttonClicked(<?php echo htmlspecialchars(json_encode($itemButton['content']['payload_message']), ENT_QUOTES)?>,<?php echo $messageId?>,$(this))'<?php endif;?> target="_blank" href="<?php echo htmlspecialchars($itemButton['content']['payload'])?>">
                                        <i class="material-icons"><?php if (isset($react) && $react == true) : ?>&#xf106;<?php else : ?>open_in_new<?php endif; ?></i>
                                        <?php elseif ($itemButton['type'] == 'updatechat') : ?>
                                        <a tabindex="0" rel="noreferrer" class="btn btn-sm btn-outline-primary btn-bot" <?php if (isset($itemButton['content']['no_name']) && $itemButton['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-no-change="true" data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16). '__' . substr(md5($itemButton['content']['name']),0,16))?> data-keep="true" onclick='lhinst.updateChatClicked(<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
                                        <?php elseif ($itemButton['type'] == 'trigger') : ?>
                                        <a tabindex="0" rel="noreferrer" class="btn btn-sm btn-outline-primary btn-bot" <?php if (isset($itemButton['content']['no_name']) && $itemButton['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-no-change="true" data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16). '__' . substr(md5($itemButton['content']['name']),0,16))?> data-keep="true" onclick='lhinst.updateTriggerClicked(<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16). '__' . substr(md5($itemButton['content']['name']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
                                        <?php else : ?>
                                        <a tabindex="0" rel="noreferrer" class="btn btn-sm btn-outline-primary btn-bot" <?php if (isset($itemButton['content']['no_name']) && $itemButton['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-no-change="true" data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16). '__' . substr(md5($itemButton['content']['name']),0,16))?> data-keep="true" onclick='lhinst.buttonClicked(<?php echo json_encode(substr(md5($itemButton['content']['payload']),0,16). '__' . substr(md5($itemButton['content']['name']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
                                        <?php endif?>
                                        <?php echo htmlspecialchars($itemButton['content']['name'])?></a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-3">
                    <?php if ($item['content']['img'] != '' && ($index != 0 || $listCompactStyle == true)) : ?>
                        <?php echo $linkData['start']?><img class="float-end img-fluid" src="<?php echo htmlspecialchars($item['content']['img'], ENT_QUOTES, 'UTF-8', false)?>" /><?php echo $linkData['end']?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (isset($metaMessage['list_quick_replies'])) : foreach ($metaMessage['list_quick_replies'] as $index => $item) : ?>
    <div class="list-group-element button-item <?php $listCompactStyle == true ? print ' compact' : print ' large'?>">
        <?php if ($item['type'] == 'url') : ?>
        <a tabindex="0" rel="noreferrer" target="_blank" data-no-msg="true" <?php if (isset($item['content']['payload_message']) && $item['content']['payload_message'] != '') : ?>onclick='lhinst.buttonClicked(<?php echo htmlspecialchars(json_encode($item['content']['payload_message']), ENT_QUOTES)?>,<?php echo $messageId?>,$(this))'<?php endif;?> href="<?php echo htmlspecialchars($item['content']['payload'])?>">
        <i class="material-icons"><?php if (isset($react) && $react == true) : ?>&#xf106;<?php else : ?>open_in_new<?php endif; ?></i>
        <?php elseif ($item['type'] == 'updatechat') : ?>
        <a tabindex="0" rel="noreferrer" class="btn-link action-image" data-no-change="true" <?php if (isset($item['content']['no_name']) && $item['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($item['content']['payload']),0,16) . '__' . substr(md5($item['content']['name']),0,16))?> data-keep="true" onclick='lhinst.updateChatClicked(<?php echo json_encode(substr(md5($item['content']['payload']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
        <?php elseif ($item['type'] == 'trigger') : ?>
        <a tabindex="0" rel="noreferrer" class="btn-link action-image" data-no-change="true" <?php if (isset($item['content']['no_name']) && $item['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($item['content']['payload']),0,16) . '__' . substr(md5($item['content']['name']),0,16))?> data-keep="true" onclick='lhinst.updateTriggerClicked(<?php echo json_encode(substr(md5($item['content']['payload']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
        <?php else : ?>
        <a tabindex="0" rel="noreferrer" class="btn-link action-image" data-no-change="true" <?php if (isset($item['content']['no_name']) && $item['content']['no_name'] == true) : ?>data-no-msg="true"<?php endif; ?> data-id="<?php echo $messageId?>" data-payload=<?php echo json_encode(substr(md5($item['content']['payload']),0,16) . '__' . substr(md5($item['content']['name']),0,16))?> data-keep="true" onclick='lhinst.buttonClicked(<?php echo json_encode(substr(md5($item['content']['payload']),0,16))?>,<?php echo $messageId?>,$(this),true)'>
        <?php endif?>
        <?php echo htmlspecialchars($item['content']['name'])?></a>
    </div>
    <?php endforeach;endif; ?>
</div>