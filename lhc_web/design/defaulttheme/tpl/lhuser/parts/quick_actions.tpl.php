<?php
$modalHeaderClass = 'pt-1 pb-1 ps-2 pe-2';
$modalHeaderTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Quick actions').', '. $update_records . ' '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','records will be updated.');
$modalSize = 'lg';
$modalBodyClass = 'p-1';
?>
<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_header.tpl.php'));?>

    <form action="<?php echo htmlspecialchars($action_url)?>/(export)/quick_actions" method="post" target="_blank" onsubmit="return lhinst.submitModalForm($(this))">
        <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

        <?php if (isset($errors)) : ?>
            <?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
        <?php endif; ?>

        <?php if (isset($updated) && $updated == true) : ?>
            <div role="alert" class="alert alert-info alert-dismissible fade show m-3">
                <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/dashboardwidgets','Updated!') ?>
            </div>
            <script>
                setTimeout(function (){
                    document.location.reload();
                },2000);
            </script>
        <?php else : ?>
            <div class="modal-body">
                    <div role="tabpanel" class="tab-pane pt-2" >
                        <div class="row">
                            <div class="col-6">
                                <label><input type="checkbox" name="disable_operators" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Disable operators')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="force_logout" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Force logout')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="change_password" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Force change password')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="auto_preload" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Auto preload previous visitor chat messages')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="chat_tabs_on" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Show chat tabs')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="chat_tabs_off" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Hide chat tabs')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="auto_accept_on" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Automatically accept assigned chats')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="auto_accept_off" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Do not automatically accept assigned chats')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="show_alert_transfer_on" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Show alerts for transferred chats')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="show_alert_transfer_off" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Do not show alerts for transferred chats')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="exclude_auto_assign" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Exclude from chats auto assign workflow')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="include_auto_assign" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include to auto assign workflow')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="notification_only_assigned_on" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Show notifications only for pending chats assigned to the operator')?></label>
                            </div>
                            <div class="col-6">
                                <label><input type="checkbox" name="notification_only_assigned_off" value="on"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Show notifications for all pending chats')?></label>
                            </div>
                        </div>
                    </div>
            </div>
        <?php endif; ?>

        <div class="modal-footer">
            <?php if (!(isset($updated) && $updated == true)) : ?>
                <button type="submit" name="XLS" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Save')?></button>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Close')?></button>
        </div>

    </form>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_footer.tpl.php'));?>