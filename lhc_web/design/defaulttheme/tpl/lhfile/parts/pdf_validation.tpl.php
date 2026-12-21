<?php if (strtolower((string)$item->extension) == 'pdf') : ?>
<div class="form-group">
    <label><strong><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/new','PDF validation');?></strong></label>
    <?php $pdfInvalidReason = null; if (\LiveHelperChat\mailConv\helpers\ValidationHelper::isValidPDF($item->file_path_server, $pdfInvalidReason)) : ?>
        <p class="text-success"><span class="material-icons">verified_user</span><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/new','Valid PDF, no suspicious content found');?></p>
    <?php else : ?>
        <p class="text-danger"><span class="material-icons">warning</span><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/new','Suspicious PDF');?><?php if ($pdfInvalidReason !== null) : ?> - <?php echo htmlspecialchars($pdfInvalidReason)?><?php endif; ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>
