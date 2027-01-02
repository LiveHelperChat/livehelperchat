<?php $mainAttribute = isset($fields[$translatableItem['identifier']]['main_attr']) ? 'main_attr' : 'main_attr_lang'; ?>

<?php if (!isset($languageDialectsRendered)) : $languageDialectsRendered = true;?>
<script>
    var languageDialects = <?php echo json_encode(array_values(erLhcoreClassModelSpeechLanguageDialect::getDialectsGrouped()))?>;
</script>
<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
<?php endif; ?>

<div class="mt-2">
    <ul class="nav nav-tabs" role="tablist" id="translate-tabs-<?php echo $translatableItem['identifier']?>" >
        <li role="presentation" class="nav-item" ><a class="nav-link active" href="#main-<?php echo $translatableItem['identifier']?>" aria-controls="main-<?php echo $translatableItem['identifier']?>" role="tab" data-bs-toggle="tab" >
                <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Main');?>&nbsp;[<?php
                if (!isset($languageList)) {
                    $config = erConfigClassLhConfig::getInstance();
                    $defaultSiteAccess = $config->getSetting( 'site', 'default_site_access',false);
                    $defaultSiteAccessList = $config->getSetting( 'site', 'default_site_access_list',false);
                    $languageList = implode(',',array_unique(array_merge([$defaultSiteAccess],is_array($defaultSiteAccessList) ? $defaultSiteAccessList : array())));
                }
                echo htmlspecialchars($languageList);
                ?>]</a></li>
        <lhc-translation-tabs identifier="<?php echo $translatableItem['identifier']?>"></lhc-translation-tabs>
        <li class="nav-item ms-auto"><a href="https://doc.livehelperchat.com/docs/theme#multilanguage-flow" target="_blank" class="material-icons">help</a></li>
    </ul>
    <div class="tab-content">
        <div role="tabpanel" class="tab-pane active" id="main-<?php echo $translatableItem['identifier']?>">
            <label>
                <?php echo $fields[$translatableItem['identifier']]['trans'];?>
                <?php if (isset($fields[$translatableItem['identifier']]['help'])) : ?>
                    <a href="#" onclick="lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/help/<?php echo $fields[$translatableItem['identifier']]['help']?>'});" class="material-icons text-muted">help</a>
                <?php endif; ?>
            </label>
            <div class="form-group">
                <?php if (isset($translatableItem['bb_code_selected'])) : ?>
                    <?php $bbcodeOptions = array('selector' => $translatableItem['bb_code_selected']); ?>
                    <?php include(erLhcoreClassDesign::designtpl('lhbbcode/toolbar.tpl.php')); ?>
                <?php endif; ?>
                <?php echo erLhcoreClassAbstract::renderInput($translatableItem['identifier'], $fields[$translatableItem['identifier']], $object, (isset($translatableItem['default_value']) ? $translatableItem['default_value'] : ''))?>
            </div>
        </div>
        <lhc-translation-fields data-lhc-loading
            identifier="<?php echo $translatableItem['identifier']?>"
            translations="<?php echo erLhcoreClassRenderHelper::jsonAttribute($object->{$fields[$translatableItem['identifier']][$mainAttribute]}[$translatableItem['identifier'] . '_lang'] ?? array())?>"
            languages_name="AbstractInput_<?php echo $translatableItem['identifier']?>_languages"
            content_name="AbstractInput_<?php echo $translatableItem['identifier']?>_content"
            type="<?php echo $fields[$translatableItem['identifier']]['type']?>"
            rows="5"
            label="<?php echo htmlspecialchars($fields[$translatableItem['identifier']]['trans'])?>"
            placeholder="<?php echo htmlspecialchars($fields[$translatableItem['identifier']]['placeholder'] ?? '')?>"
            bbcode="<?php echo isset($translatableItem['bb_code_selected']) ? 'true' : 'false'?>"></lhc-translation-fields>
    </div>
</div>
