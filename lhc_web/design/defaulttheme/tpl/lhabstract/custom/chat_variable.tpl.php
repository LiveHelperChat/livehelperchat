<?php include(erLhcoreClassDesign::designtpl('lhabstract/abstract_form.tpl.php'));?>

<?php if ($object->id > 0) : $sampleCode = \LiveHelperChat\Helpers\Chat\VariableHelper::getSampleCode($object); ?>
<hr class="my-3" />
<div class="card" ng-non-bindable>
    <div class="card-header d-flex justify-content-between align-items-center py-2">
        <span class="fw-bold small"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','Sample integration code (PHP / JS)');?></span>
        <button type="button" id="copy-chat-var-sample" class="btn btn-xs btn-outline-secondary"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Copy');?></button>
    </div>
    <div class="card-body py-2">
        <textarea readonly="readonly" id="chat-var-sample-code" class="form-control form-control-sm font-monospace bg-light" rows="<?php echo max(4, min(substr_count($sampleCode['combined'], "\n") + 1, 18)); ?>"><?php echo htmlspecialchars($sampleCode['combined']); ?></textarea>
        <?php if (!empty($sampleCode['hints'])) : ?>
            <ul class="small text-muted mb-0 mt-2 ps-3">
                <?php foreach ($sampleCode['hints'] as $hintLine) : ?>
                    <li><code><?php echo htmlspecialchars($hintLine); ?></code></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
<script>
    (function(){
        var copyBtn = document.getElementById('copy-chat-var-sample');
        if (copyBtn) {
            copyBtn.addEventListener('click', function(){
                var el = document.getElementById('chat-var-sample-code');
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(el.value);
                } else {
                    el.select();
                    document.execCommand('copy');
                }
            });
        }
    })();
</script>
<?php endif; ?>
