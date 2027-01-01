<?php

$transItems = array(
    'my_views' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'My views'),
    'shared_views' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'You have shared views with you!'),
    'live_updating' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Live updating'),
    'updated_ago' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Updated ago'),
    'view_is_passive' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'This view is passive and is not updated live'),
    'share' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Share'),
    'edit' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Edit'),
    'export' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Export'),
    'view_passive_help' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'View is passive and is not updated in the background'),
    'make_active' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Make active'),
    'view_active_help' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'View is active and is updated in the background'),
    'make_passive' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Make passive'),
    'delete' => erTranslationClassLhTranslation::getInstance()->getTranslation('views/view', 'Delete'),
);

echo erLhcoreClassChat::safe_json_encode($transItems);
