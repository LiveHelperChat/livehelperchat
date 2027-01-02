<div class="row">
    <div class="col-8">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Identifier, use it like {identifier} in canned responses, or bot. Use {{replaceable.<identifier>}} in Rest API');?>. </label>
            <input maxlength="50" type="text" placeholder="E.g brand_name. Do not enter brackets" class="form-control form-control-sm" name="identifier" value="<?php echo htmlspecialchars($item->identifier);?>" />
        </div>
    </div>
    <div class="col-4">
        <div class="btn-group w-100 btn-group-sm me-2 mb-2 mt-4" role="group">
            <div class="input-group input-group-sm">
                <?php if (is_numeric($item->id)) : ?>
                    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','test_pattern')) : ?>
                    <input type="text" class="form-control form-control-sm" id="test-chat-id" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Chat ID');?>" value="">
                    <button type="button" id="check-against-chat" class="btn btn-sm btn-secondary" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Make sure to save condition first.');?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Check against chat');?></button>
                    <?php endif; ?>
                    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','use_cases')) : ?>
                        <button type="button" id="btn-use-cases" class="btn btn-sm btn-secondary" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Investigate places where this variable is used');?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('bot/conditions','Use cases');?></button>
                    <?php endif; ?>
                    <code id="output-test" class="w-100 mt-1 ps-1 pt-1"></code>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12 form-group">
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" name="hide_in_list" value="1" <?php (!empty($item->configuration_array['hide_in_list'])) ? print 'checked="checked"' : ''?> id="hide-in-list">
            <label class="form-check-label" for="hide-in-list">
                <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Hide value in list');?>
                <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Variable value will not be shown in the replaceable variables list.');?></small>
            </label>
        </div>
        <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhcannedmsg','use_replace_sensitive')) : ?>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" name="restricted_access" value="1" <?php (!empty($item->configuration_array['restricted_access'])) ? print 'checked="checked"' : ''?> id="restricted-access">
            <label class="form-check-label" for="restricted-access">
                <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Restricted access');?>
                <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Only operators with special permission can manage this variable.');?></small>
            </label>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (is_numeric($item->id)) : ?>
    <script>
        $('#check-against-chat').click(function(){
            $.post(WWW_DIR_JAVASCRIPT + 'genericbot/testpattern/' + $('#test-chat-id').val(), {'replaceable_id' : <?php echo $item->id?>}, function(data){
                $('#output-test').html(data);
            });
        });
        $('#btn-use-cases').click(function(){
           lhc.revealModal({'url':WWW_DIR_JAVASCRIPT+'genericbot/usecases/replace/<?php echo $item->id?>'});
        });
    </script>
<?php endif; ?>

<?php
$replaceVariable = [
    'default' => (string)$item->default,
    'cannedRepeatPeriod' => (string)$item->repetitiveness,
    'time_zone' => (string)$item->time_zone,
    'active_from' => $item->active_from_edit,
    'active_to' => $item->active_to_edit,
];

foreach (\LiveHelperChat\Validators\DepartmentValidator::getWeekDays() as $dayShort => $dayLong) {
    $replaceVariable['OnlineHoursDayActive' . $dayShort] = isset($item->days_activity_array[$dayShort]);
    foreach (['start' => 'StartTime', 'end' => 'EndTime'] as $timeKey => $timeField) {
        $timeValue = str_pad((string)($item->days_activity_array[$dayShort][$timeKey] ?? '0'), 4, '0', STR_PAD_LEFT);
        $replaceVariable[$dayShort . $timeField] = substr($timeValue, 0, -2) . ':' . substr($timeValue, -2);
    }
}

$replaceOptions = [
    'time_zone' => date_default_timezone_get(),
    'time' => date('Y-m-d H:i:s'),
    'time_zones' => DateTimeZone::listIdentifiers(DateTimeZone::ALL),
    'week_days' => \LiveHelperChat\Validators\DepartmentValidator::getWeekDays(),
];
?>

<textarea class="hide" name="conditions"><?php echo erLhcoreClassRenderHelper::jsonAttribute($item->conditions_array)?></textarea>

<lhc-canned-replace data-lhc-loading
    variable="<?php echo erLhcoreClassRenderHelper::jsonAttribute($replaceVariable)?>"
    options="<?php echo erLhcoreClassRenderHelper::jsonAttribute($replaceOptions)?>"
    departments="<?php echo erLhcoreClassRenderHelper::jsonAttribute(erLhcoreClassRenderHelper::getDepartmentOptions())?>"></lhc-canned-replace>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
