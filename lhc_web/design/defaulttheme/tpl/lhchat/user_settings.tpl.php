<?php

$soundData = erLhcoreClassModelChatConfig::fetch('sync_sound_settings')->data;

$soundMessageEnabled = erLhcoreClassModelUserSetting::getSetting('chat_message',(int)($soundData['new_message_sound_admin_enabled']));
$soundNewChatEnabled = erLhcoreClassModelUserSetting::getSetting('new_chat_sound',(int)($soundData['new_chat_sound_enabled']));

$canChangeOnlineStatus = false;
$currentUser = erLhcoreClassUser::instance();
if ( $currentUser->hasAccessTo('lhuser','changeonlinestatus') ) {
	$canChangeOnlineStatus = true;
	if ( !isset($UserData) ) {
		$UserData = $currentUser->getUserData(true);
	}
}

$canChangeVisibilityMode = false;
if ( $currentUser->hasAccessTo('lhuser','changevisibility') ) {
	$canChangeVisibilityMode = true;
	if ( !isset($UserData) ) {
		$UserData = $currentUser->getUserData(true);
	}
}

?>

<?php if ($currentUser->hasAccessTo('lhchat','use') && !isset($hideAllULSettings) ) : ?>

<?php if (!isset($hideULSetting)) : ?>
<ul class="list-inline user-settings-list float-end">
<?php endif;?>

	<?php include_once(erLhcoreClassDesign::designtpl('lhchat/user_settings_sound.tpl.php'));?>
		
	<?php if ($canChangeVisibilityMode == true) : ?>
	    <li class="list-inline-item nav-item">
            <change-visibility-mode hide_text="true" css_class="nav-link"></change-visibility-mode>
        </li>
	<?php endif;?>
		
	<?php if ($canChangeOnlineStatus == true) : ?>
		<li class="list-inline-item nav-item">
            <change-online-status></change-online-status>
        </li>
	<?php endif;?>
<?php if (!isset($hideULSetting)) : ?>
</ul>
<?php endif;?>

<?php endif;?>

