<?php $fields = $object->getFields();?>


<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label><?php echo $fields['dep_id']['trans'];?></label>
            <?php echo erLhcoreClassAbstract::renderInput('dep_id', $fields['dep_id'], $object)?>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erLhcoreClassAbstract::renderInput('skip_bot', $fields['skip_bot'], $object)?> <?php echo $fields['skip_bot']['trans'];?></label>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label><?php echo $fields['priority']['trans'];?></label>
            <?php echo erLhcoreClassAbstract::renderInput('priority', $fields['priority'], $object)?>
        </div>
    </div>
    <div class="col-6">

        <div class="row">
            <div class="col-5">
                <div class="form-group">
                    <label><?php echo $fields['role_destination']['trans'];?></label>
                    <?php echo erLhcoreClassAbstract::renderInput('role_destination', $fields['role_destination'], $object)?>
                    <datalist id="brand-role-list">
                    <?php foreach (\LiveHelperChat\Models\Brand\BrandMember::getList([
                        'select_columns' => ['role'], 
                        'ignore_fields' => ['all_columns'],
                        'group' => ['role','id']]) as $brand) : ?>
                        <option value="<?php echo $brand->role?>">
                    <?php endforeach; ?>
                    </datalist>
                </div>
            </div>
            <div class="col-2 text-center fw-bold">
                <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','OR');?>
            </div>
            <div class="col-5">
                <div class="form-group">
                    <label><?php echo $fields['dest_dep_id']['trans'];?></label>
                    <?php echo erLhcoreClassAbstract::renderInput('dest_dep_id', $fields['dest_dep_id'], $object)?>
                </div>
            </div>
        </div>

    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo $fields['sort_priority']['trans'];?></label>
            <?php echo erLhcoreClassAbstract::renderInput('sort_priority', $fields['sort_priority'], $object)?>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo $fields['present_role_is']['trans'];?></label>
            <?php echo erLhcoreClassAbstract::renderInput('present_role_is', $fields['present_role_is'], $object)?>
        </div>
    </div>
</div>

<div>

    <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Main conditions');?> <a href="#" onclick="lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/help/cannedreplacerules'});" class="material-icons text-muted">help</a></h6>

    <textarea class="hide" name="AbstractInput_value"><?php echo htmlspecialchars($object->value != '' ? $object->value : '[]')?></textarea>

    <?php
    $conditionTools = [];
    if (is_numeric($object->id)) {
        $conditionTools = [
            'placeholder' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Chat ID'),
            'value' => isset($_POST['chat_id_test']) ? (string)(int)$_POST['chat_id_test'] : '',
            'buttons' => [[
                'id' => 'check-against-chat',
                'label' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Check against chat'),
                'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Make sure to save priority rule first.'),
                'payload' => ['priority_id' => (int)$object->id, 'check_priority' => true]
            ]]
        ];
    }
    ?>

    <lhc-condition-list data-lhc-loading input_selector='textarea[name="AbstractInput_value"]' tools="<?php echo erLhcoreClassRenderHelper::jsonAttribute($conditionTools)?>"></lhc-condition-list>

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
</div>

<div class="btn-group btn-group-sm" role="group" aria-label="...">
    <input type="submit" class="btn btn-secondary" name="SaveClient" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save');?>"/>
    <input type="submit" class="btn btn-secondary" name="UpdateClient" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Update');?>"/>
    <input type="submit" class="btn btn-secondary" name="CancelAction" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Cancel');?>"/>
</div>

<?php if (is_numeric($object->id)) : ?>
    <div id="output-test" class="ps-1 mt-2"></div>
<?php endif; ?>