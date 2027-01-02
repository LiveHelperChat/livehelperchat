<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Name');?>*</label>
    <input type="text" class="form-control form-control-sm" name="name" value="<?php echo htmlspecialchars($item->name);?>" />
</div>

<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Identifier');?>*</label>
    <input type="text" class="form-control form-control-sm" name="identifier" value="<?php echo htmlspecialchars($item->identifier);?>" />
</div>

<div>

    <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Main conditions');?> <a href="#" onclick="lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/help/cannedreplacerules'});" class="material-icons text-muted">help</a></h6>

    <p class="text-muted fs13"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','If no conditions are defined, it is considered as invalid.');?></p>

    <textarea class="hide" name="configuration"><?php echo htmlspecialchars($item->configuration != '' ? $item->configuration : '[]')?></textarea>

    <?php
    $conditionTools = [];
    if (is_numeric($item->id)) {
        if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','test_pattern')) {
            $conditionTools['placeholder'] = erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Chat ID');
            $conditionTools['value'] = isset($_POST['chat_id_test']) ? (string)(int)$_POST['chat_id_test'] : '';
            $conditionTools['buttons'][] = [
                'id' => 'check-against-chat',
                'label' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Check against chat'),
                'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Make sure to save condition first.'),
                'payload' => ['condition_id' => (int)$item->id]
            ];
        }
        if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','use_cases')) {
            $conditionTools['buttons'][] = [
                'id' => 'btn-use-cases',
                'label' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Use cases'),
                'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Investigate places where this condition is used'),
                'modal' => 'genericbot/usecases/condition/' . (int)$item->id
            ];
        }
    }
    ?>

    <lhc-condition-list data-lhc-loading extended="true" tools="<?php echo erLhcoreClassRenderHelper::jsonAttribute($conditionTools)?>"></lhc-condition-list>

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
</div>

<?php if (is_numeric($item->id)) : ?>
    <div id="output-test" class="ps-1 pt-1"></div>
<?php endif; ?>
