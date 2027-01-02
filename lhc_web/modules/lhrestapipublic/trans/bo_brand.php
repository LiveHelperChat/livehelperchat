<?php

$transItems = array(
    'brand_members' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel', 'Brand members'),
    'choose_department' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel', 'Choose department'),
    'click_to_remove' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit', 'Click to remove'),
    'role' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit', 'Role'),
);

echo erLhcoreClassChat::safe_json_encode($transItems);
