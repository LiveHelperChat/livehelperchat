<?php

$transItems = array(
    'resource_name_for_replacement' => erTranslationClassLhTranslation::getInstance()->getTranslation('icclicktocallform/form', 'Resource name for replacement'),
    'please_enter_resource_identifier' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Please enter resource identifier'),
    'add_resource' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Add resource'),
    'remove' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Remove'),
);

echo erLhcoreClassChat::safe_json_encode($transItems);
