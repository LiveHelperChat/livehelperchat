<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Name');?></label>
    <input type="text" class="form-control form-control-sm" name="Name" value="<?php echo htmlspecialchars($item->name);?>" />
</div>

<lhc-brand-members data-lhc-loading
    members="<?php echo erLhcoreClassRenderHelper::jsonAttribute($item->conditions_array)?>"
    roles="<?php echo erLhcoreClassRenderHelper::jsonAttribute((object)$item->conditions_array_roles)?>"
    departments="<?php echo erLhcoreClassRenderHelper::jsonAttribute(erLhcoreClassRenderHelper::getDepartmentOptions())?>"></lhc-brand-members>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
