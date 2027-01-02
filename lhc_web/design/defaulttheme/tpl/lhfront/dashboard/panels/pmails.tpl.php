<?php if (erLhcoreClassUser::instance()->hasAccessTo('lhmailconv', 'use_admin')) : ?>

    <?php $optinsPanel = array('panelid' => 'pendingmd','limitid' => 'limitpm', 'userid' => 'pendingmu', 'disable_product' => true); ?>
    <lhc-widget data_panel_id="pmails" no_link="true" column_1_width="60%" column_2_width="20%" column_3_width="20%" no_additional_column="true" <?php if (isset($customCardTitleClass)) : ?>custom_title_class="<?php echo $customCardTitleClass?>"<?php endif; ?> <?php if (isset($customCardNoDuration)) : ?>no_duration="<?php echo $customCardNoDuration?>"<?php endif; ?> column_2_width="25%" card_icon="mail_outline" <?php if (isset($rightPanelMode)) : ?>right_panel_mode="true"<?php endif; ?> <?php if (isset($hideCardHeader)) : ?>hide_header="true"<?php endif;?> icon_class="chat-pending" list_identifier="pending-mails" type="pending_mails" optionsPanel='<?php echo json_encode($optinsPanel)?>' www_dir_flags="<?php echo erLhcoreClassDesign::design('images/flags');?>" expand_identifier="pmails_widget_exp" panel_list_identifier="pendingmd-panel-list"></lhc-widget>


<?php endif; ?>