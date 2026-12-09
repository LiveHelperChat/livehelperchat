<?php
$modalHeaderClass = 'pt-1 pb-1 ps-2 pe-2';
$modalHeaderTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Quick actions').', '. $update_records . ' '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','records will be updated.');
$modalSize = 'lg';
$modalBodyClass = 'p-1';
?>
<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_header.tpl.php'));?>

    <form action="<?php echo htmlspecialchars($action_url)?>/?quick_action=1" method="post" onsubmit="return lhinst.submitModalForm($(this))">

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
                <div role="tabpanel" class="tab-pane pt-2">
                    <div class="row">
                        <div class="col-6">
                            <div class="form-group">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Automatic translation')?></label>
                                <select class="form-control form-control-sm" name="auto_translate">
                                    <option value=""><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Do nothing')?></option>
                                    <option value="check"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Check')?></option>
                                    <option value="uncheck"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Uncheck')?></option>
                                </select>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="form-group">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Chat language detection')?></label>
                                <select class="form-control form-control-sm" name="detect_language">
                                    <option value=""><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Do nothing')?></option>
                                    <option value="check"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Check')?></option>
                                    <option value="uncheck"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Uncheck')?></option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="modal-footer">
            <?php if (!(isset($updated) && $updated == true)) : ?>
                <button type="submit" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save')?></button>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Close')?></button>
        </div>

    </form>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_footer.tpl.php'));?>
