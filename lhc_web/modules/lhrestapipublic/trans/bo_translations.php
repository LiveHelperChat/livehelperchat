<?php

$transItems = array(
    'add_translation' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg', 'Add translation'),
    'search_language' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg', 'Search for language. Enter * to see all.'),
    'see_all_variations' => erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/widgettheme', 'See all variations'),
);

echo erLhcoreClassChat::safe_json_encode($transItems);
