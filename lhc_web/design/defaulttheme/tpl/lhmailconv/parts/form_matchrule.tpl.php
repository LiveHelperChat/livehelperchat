
<h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/webhooks','Do these actions if rule matches');?></h6>

<div class="row">

    <div class="col-12">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Name for personal reasons');?></label>
            <input type="text" maxlength="50" class="form-control form-control-sm" name="name" value="<?php echo htmlspecialchars($item->name)?>" />
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Set department to');?></label>
            <?php
            $params = array (
                'input_name'     => 'dep_id',
                'display_name'   => 'name',
                'css_class'      => 'form-control form-control-sm',
                'selected_id'    => $item->dep_id,
                'list_function'  => 'erLhcoreClassModelDepartament::getList',
                'list_function_params'  => array('limit' => false, 'sort' => '`name` ASC'),
                'optional_field' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Choose')
            );
            echo erLhcoreClassRenderHelper::renderCombobox( $params ); ?>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Priority conversation should get');?></label>
            <input type="text" class="form-control form-control-sm" name="priority" value="<?php echo htmlspecialchars($item->priority)?>" />
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><input type="checkbox" name="close_conversation" value="on" <?php isset($item->options_array['close_conversation']) && $item->options_array['close_conversation'] == 1 ? print ' checked="checked" ' : ''?> > <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Close conversation');?></label>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><input type="checkbox" name="skip_message" value="on" <?php isset($item->options_array['skip_message']) && $item->options_array['skip_message'] == 1 ? print ' checked="checked" ' : ''?> > <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Skip message, messages will not be imported');?></label>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><input type="checkbox" name="block_rule" value="on" <?php isset($item->options_array['block_rule']) && $item->options_array['block_rule'] == 1 ? print ' checked="checked" ' : ''?> > <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Matching rule applies to blocked e-mails');?></label>
        </div>
    </div>
</div>

<hr>

<h6>
    <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/webhooks','Conditions');?>
</h6>

<label><input type="checkbox" onclick="$('#mailbox-list input').prop( 'checked', $(this).is(':checked') );"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Choose all mailbox');?></label>

<div class="form-group" >
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Mail is send to one of these mailbox');?></label>
    <br>
    <div class="row" style="max-height: 500px; overflow: auto" id="mailbox-list">
    <?php echo erLhcoreClassRenderHelper::renderCheckbox( array (
        'input_name'     => 'mailbox_ids[]',
        'optional_field' => erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Select mail'),
        'selected_id'    => $item->mailbox_ids,
        'css_class'      => 'form-control mailbox-item',
        'wrap_prepend'   => '<div class="col-3">',
        'wrap_append'    => '</div>',
        'display_name'   => function($item){
            return $item->name. ' ('. $item->mail.')';
        },
        'list_function_params' => ['limit' => false, 'sort' => '`mail` ASC'],
        'list_function'  => 'erLhcoreClassModelMailconvMailbox::getList'
    )); ?>
    </div>
</div>


<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','From mail');?></label>
    <textarea class="form-control form-control-sm" name="from_mail" placeholder="example1@example.org,example2@example.org"><?php echo htmlspecialchars($item->from_mail)?></textarea>
</div>

<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','From name');?></label>
            <textarea class="form-control form-control-sm" name="from_name" placeholder="Live Helper Chat"><?php echo htmlspecialchars($item->from_name)?></textarea>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Subject contains');?></label>
            <textarea class="form-control form-control-sm" name="subject_contains" placeholder="Live Helper Chat"><?php echo htmlspecialchars($item->subject_contains)?></textarea>
        </div>
    </div>
    <div class="col-12">
        <p><i><small><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Every possible combination should start from a new line.');?><br><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','E.g fish,car && price{2}$ - fish or car word plus price can have two typos.');?></small></i></small></i></p>
    </div>
</div>

<hr class="border-top">

<textarea name="conditions" class="hide"><?php echo erLhcoreClassRenderHelper::jsonAttribute($item->conditions_array)?></textarea>

<h6>
    <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/webhooks','Attributes conditions');?><span class="text-muted fs13 ps-2">(<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/webhooks','optional');?>)</span>
    <a href="#" onclick="lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/help/matchingruleconditions'});" class="material-icons text-muted">help</a>
</h6>

<lhc-webhook-conditions data-lhc-loading input_selector='textarea[name="conditions"]'></lhc-webhook-conditions>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>

<hr class="border-top">


<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Priority of matching rule. Rules with lower number will be checked first.');?></label>
            <input type="text" class="form-control form-control-sm" name="priority_rule" value="<?php echo htmlspecialchars($item->priority_rule)?>" />
        </div>
    </div>
</div>



<div class="form-group">
    <label><input type="checkbox" name="active" value="on" <?php $item->active == 1 ? print ' checked="checked" ' : ''?> > <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvmr','Active');?></label>
</div>