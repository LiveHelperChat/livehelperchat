<?php if (erLhcoreClassUser::instance()->hasAccessTo('lhmailconv', 'use_alarms')) : ?>

    <?php $optinsPanel = array('panelid' => 'alarmmd','limitid' => 'limitalm', 'userid' => 'alarmmu', 'disable_product' => true); ?>
    <lhc-widget data_panel_id="malarms" custom_settings_url="mailconv/notifications" no_link="true" no_additional_column="true" <?php if (isset($customCardTitleClass)) : ?>custom_title_class="<?php echo $customCardTitleClass?>"<?php endif; ?> <?php if (isset($customCardNoDuration)) : ?>no_duration="<?php echo $customCardNoDuration?>"<?php endif; ?> column_2_width="25%" card_icon="mail_outline" <?php if (isset($rightPanelMode)) : ?>right_panel_mode="true"<?php endif; ?> <?php if (isset($hideCardHeader)) : ?>hide_header="true"<?php endif;?> icon_class="chat-closed" list_identifier="alarm-mails" type="alarm_mails" optionsPanel='<?php echo json_encode($optinsPanel)?>' www_dir_flags="<?php echo erLhcoreClassDesign::design('images/flags');?>" expand_identifier="malarms_widget_exp" panel_list_identifier="alarmmd-panel-list"></lhc-widget>


<?php endif; ?>