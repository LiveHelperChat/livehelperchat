<script>
    var languageDialects = <?php echo json_encode(array_values(erLhcoreClassModelSpeechLanguageDialect::getDialectsGrouped()))?>;
</script>

<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Group');?></label>
    <?php
    $params = array (
        'input_name'     => 'group_id',
        'display_name'   => 'name',
        'css_class'      => 'form-control form-control-sm',
        'selected_id'    => $item->group_id,
        'list_function'  => 'erLhcoreClassModelGenericBotTrGroup::getList',
        'list_function_params'  => array('limit' => false)
    );
    $params['optional_field'] = erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Choose');
    echo erLhcoreClassRenderHelper::renderCombobox( $params ); ?>
</div>

<div class="row">
    <div class="col-md-3">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Identifier');?></label>
            <input type="text" class="form-control form-control-sm" name="identifier" value="<?php echo htmlspecialchars($item->identifier);?>" />
        </div>
    </div>
    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','use_cases') && is_numeric($item->id)) : ?>
    <div class="col-md-3">
        <button type="button" id="btn-use-cases" class="mt-4 btn btn-sm btn-secondary" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Investigate places where this translation is used');?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Use cases');?></button>
    </div>
    <script>
        $('#btn-use-cases').click(function(){
            lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/usecases/tritem/<?php echo $item->id?>'});
        });
    </script>
    <?php endif; ?>
    <div class="col-md-3">
        <input type="number" class="form-control form-control-sm mt-4" name="lhc-test-chat-id" id="test-chat-id" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Chat ID');?>" value="<?php isset($_POST['lhc-test-chat-id']) ? print (int)$_POST['lhc-test-chat-id'] : ''?>" />
        <div id="output-test" class="ps-1 pt-1"></div>
    </div>
    <div class="col-md-3">
        <button type="button" id="check-against-chat" class="btn btn-sm btn-secondary mt-4" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Make sure to save condition first.');?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Check against chat');?></button>
    </div>
</div>

<?php if (is_numeric($item->id)) : ?>
    <script>
        $('#check-against-chat').click(function(){
            $.post(WWW_DIR_JAVASCRIPT + 'genericbot/testpattern/' + $('#test-chat-id').val(), {'translation_id' : <?php echo $item->id?>}, function(data){
                $('#output-test').html(data);
            });
        });
    </script>
<?php endif; ?>

<div class="form-group">
    <label><input type="checkbox" name="auto_translate" <?php $item->auto_translate == 1 ? print 'checked="checked"' : ''?> value="1" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('user/account','If translation is not found use translation service')?></label>
    <p><i><small><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','If you have configured Automatic Translations we will use it for untranslated items.');?></small></i></p>
</div>

<div class="form-group">
    <label><input type="checkbox" name="detect_language" <?php $item->detect_language == 1 ? print 'checked="checked"' : ''?> value="1" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Try detect language using AI service before translating')?></label>
    <p><i><small><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Visitor language is detected with the translation service from the first visitor messages in chat, instead of relying on chat locale. The detected language is used to choose which translation of this identifier to show to the visitor. If no translation matches the detected language and "If translation is not found use translation service" is enabled above, the text is translated into the detected language. Detection is executed only once per chat.');?></small></i></p>
</div>

<div role="tabpanel">
    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-2" role="tablist" data-remember="true" id="autoresponder-tabs">
        <li role="presentation" class="nav-item"><a class="nav-link active" href="#defaulttr" aria-controls="defaulttr" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/widgettheme','Default');?></a></li>
        <lhc-translation-tabs identifier="bot" open_new="false"></lhc-translation-tabs>
    </ul>

    <!-- Tab panes -->
    <div class="tab-content">
        <div role="tabpanel" class="tab-pane active" id="defaulttr">
            <div class="form-group">
                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Translation');?></label>

                <?php $bbcodeOptions = array('selector' => '#default-message-translation'); ?>
                <?php include(erLhcoreClassDesign::designtpl('lhbbcode/toolbar.tpl.php')); ?>

                <textarea class="form-control form-control-sm" id="default-message-translation" name="default_message"><?php echo htmlspecialchars($item->translation_array['default']);?></textarea>

            </div>
        </div>
        <lhc-translation-fields data-lhc-loading
            identifier="bot"
            translations="<?php echo erLhcoreClassRenderHelper::jsonAttribute(array_map(function($translation) {
                return array('content' => $translation['message'] ?? '', 'languages' => $translation['languages'] ?? array());
            }, array_values($item->translation_array['items'] ?? array())))?>"
            languages_name="languages"
            content_name="message_item"
            type="textarea"
            label="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat','Message')?>"
            bbcode="true"></lhc-translation-fields>
    </div>
</div>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
