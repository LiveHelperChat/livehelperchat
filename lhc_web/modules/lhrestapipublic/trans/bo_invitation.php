<?php

$transItems = array(
    'add_event' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Add event'),
    'event' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Event'),
    'select_event' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel', 'Select event'),
    'min_number_of_times' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Min number of times.'),
    'during_last_n_seconds' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'During last N seconds.'),
    'remove' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings', 'Remove'),
);

echo erLhcoreClassChat::safe_json_encode($transItems);
