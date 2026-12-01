<h1 class="attr-header"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','E-mail masking options')?></h1>

<form action="" method="post" ng-non-bindable>

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

    <?php if (isset($updated) && $updated == 'done') : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Settings updated'); ?>
        <?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
    <?php endif; ?>

    <?php
    $minLength = isset($masking_options['min_length']) && is_numeric($masking_options['min_length']) ? (int)$masking_options['min_length'] : 3;
    $maxLength = isset($masking_options['max_length']) && is_numeric($masking_options['max_length']) ? (int)$masking_options['max_length'] : 10;
    $mask = isset($masking_options['mask']) && $masking_options['mask'] !== '' ? $masking_options['mask'] : '***';
    $maskDomain = !empty($masking_options['mask_domain']);
    ?>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Minimum local-part length to show prefix')?></label>
        <input type="number" min="0" class="form-control form-control-sm" name="min_length" value="<?php echo $minLength?>" placeholder="3" />
        <small class="form-text text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','If the part before @ has length less than or equal to this value, no characters from it will be shown. Default: 3')?></small>
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Maximum visible characters of local-part')?></label>
        <input type="number" min="0" class="form-control form-control-sm" name="max_length" value="<?php echo $maxLength?>" placeholder="10" />
        <small class="form-text text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Maximum number of leading characters to keep (never more than half of local-part). Set to 0 to hide the entire local-part. Default: 10')?></small>
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Mask string')?></label>
        <input type="text" class="form-control form-control-sm" name="mask" value="<?php echo htmlspecialchars($mask)?>" placeholder="***" />
        <small class="form-text text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Replacement string used for hidden characters. Default: ***')?></small>
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="mask_domain" value="on" <?php if ($maskDomain) : ?>checked="checked"<?php endif;?> />
            <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Mask domain as well')?>
        </label>
        <p class="mb-0"><small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','If checked, the domain part after @ will also be replaced with the mask string.')?></small></p>
    </div>

    <div class="alert alert-info py-2">
        <strong><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvfile','Current masking preview')?>:</strong><br/>
        <code>john.doe@example.com</code> &rarr; <code><?php echo htmlspecialchars(\LiveHelperChat\Helpers\Anonymizer::maskEmail('john.doe@example.com', $minLength, $maxLength, $mask, $maskDomain))?></code><br/>
        <code>ab@example.com</code> &rarr; <code><?php echo htmlspecialchars(\LiveHelperChat\Helpers\Anonymizer::maskEmail('ab@example.com', $minLength, $maxLength, $mask, $maskDomain))?></code>
    </div>

    <input type="submit" class="btn btn-sm btn-secondary" name="StoreOptions" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />

</form>
