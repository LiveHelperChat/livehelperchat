<p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Custom fields generator, these fields will be visible in start chat forms')?></p>

<lhc-start-chat-fields data-lhc-loading fields="<?php echo htmlspecialchars(!empty($start_chat_data['custom_fields']) ? $start_chat_data['custom_fields'] : '[]')?>"></lhc-start-chat-fields>
