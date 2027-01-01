<?php if ($currentUser->hasAccessTo('lhgroupchat','use')) : ?>

<?php
$permissionsWidget = [];
if (erLhcoreClassUser::instance()->hasAccessTo('lhgroupchat','public_chat')){
    $permissionsWidget[] = 'lhgroupchat_public_chat';
}
?>

<lhc-widget <?php if (isset($customCardNoId)) : ?>no_panel_id="true"<?php endif;?> <?php if (isset($customCardNoFilter)) : ?>hide_filter_options="true"<?php endif;?>  permissions='<?php echo json_encode($permissionsWidget);?>' <?php if (isset($customCardNoDuration)) : ?>no_duration="<?php echo $customCardNoDuration?>"<?php endif; ?> <?php if (isset($customCardTitleClass)) : ?>custom_title_class="<?php echo $customCardTitleClass?>"<?php endif; ?> no_link="true" card_icon="group" <?php if (isset($customCardClass)) : ?>custom_card_class="<?php echo $customCardClass?>"<?php endif; ?>  <?php if (isset($rightPanelMode)) : ?>right_panel_mode="true"<?php endif; ?> <?php if (isset($hideCardHeader)) : ?>hide_header="true"<?php endif;?> icon_class="chat-active" list_identifier="group-chat" type="group_chats" optionsPanel='<?php echo json_encode(array('panelid' => 'gct','limitid' => 'limitgc','hide_department_filter' => true,'limits_width' => 12))?>' www_dir_flags="<?php echo erLhcoreClassDesign::design('images/flags');?>" expand_identifier="group_chat_widget_exp" panel_list_identifier="gct-panel-list"></lhc-widget>


<?php endif; ?>