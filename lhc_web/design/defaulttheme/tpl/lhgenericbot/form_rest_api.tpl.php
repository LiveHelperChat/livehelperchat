<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/restapi','Name');?></label>
    <input type="text" class="form-control" name="name"  value="<?php echo htmlspecialchars($item->name);?>" />
</div>

<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/restapi','Description');?></label>
    <input type="text" class="form-control" name="description"  value="<?php echo htmlspecialchars($item->description);?>" />
</div>

<?php
$restAPIConfiguration = $item->configuration_array;

$restAPIData = array(
    'host' => isset($restAPIConfiguration['host']) ? $restAPIConfiguration['host'] : '',
    'log_code' => isset($restAPIConfiguration['log_code']) ? $restAPIConfiguration['log_code'] : '',
    'sr_body' => !empty($restAPIConfiguration['sr_body']),
    'log_audit' => !empty($restAPIConfiguration['log_audit']),
    'log_system' => !empty($restAPIConfiguration['log_system']),
    'ecache' => !empty($restAPIConfiguration['ecache']),
    'parameters' => \LiveHelperChat\Helpers\Bot\Validator::sanitizeRestAPIParametersForForm(
        isset($restAPIConfiguration['parameters']) ? $restAPIConfiguration['parameters'] : array(),
        // Secrets are saved only in an existing record
        $item->id > 0 ? (isset($stored_rest_api_parameters) ? $stored_rest_api_parameters : null) : array()
    ),
);

$restAPICached = null;

if ($item->id > 0) {
    $db = ezcDbInstance::get();
    $stmt = $db->prepare('SELECT COUNT(*) FROM (SELECT 1 FROM lh_generic_bot_rest_api_cache WHERE rest_api_id = :rest_api_id LIMIT 100) as limited_count');
    $stmt->bindValue(':rest_api_id', $item->id, PDO::PARAM_INT);
    $stmt->execute();
    $restAPICached = (int)$stmt->fetchColumn();
}
?>

<textarea name="configuration" class="hide"><?php echo htmlspecialchars(json_encode($restAPIData))?></textarea>

<lhc-rest-api data-lhc-loading
    <?php if ($restAPICached !== null) : ?>cached="<?php echo $restAPICached >= 100 ? '100+' : $restAPICached?>"<?php endif; ?>
    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhgenericbot','use_cases')) : ?>use_cases="<?php echo (int)$item->id > 0 ? (int)$item->id : ''?>"<?php endif; ?>
    spelling="<?php echo function_exists('pspell_new') ? 'true' : 'false'?>"></lhc-rest-api>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>

<br>
<br>
