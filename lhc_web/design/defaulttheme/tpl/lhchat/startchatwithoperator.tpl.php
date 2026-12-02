<?php $modalHeaderTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/sendnotice','Start chat with operator') . ' - ' . htmlspecialchars(trim($user->name . ' ' . $user->surname));?>
<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_header.tpl.php'));?>

<?php if (isset($errors)) : ?>
		<?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<?php if (isset($started_chat)) : ?>
<script>
$('#myModal').modal('hide');
lhinst.startChat(<?php echo (int)$started_chat->id?>,$('#tabs'),<?php echo json_encode(erLhcoreClassDesign::shrt($started_chat->nick,10,'...',30,ENT_QUOTES), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)?>);
</script>
<?php endif; ?>

<form action="<?php echo erLhcoreClassDesign::baseurl('chat/startchatwithoperator')?>/<?php echo (int)$user->id?>" method="post" onsubmit="return lhinst.submitModalForm($(this))">

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

    <div class="form-group">
        <textarea class="form-control" name="Message" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/sendnotice','Type your message to the operator');?>"><?php echo htmlspecialchars($msg->msg) ?></textarea>
    </div>
    
    <input type="hidden" value="SendMessage" name="SendMessage" />
    
    <div class="btn-group" role="group" aria-label="...">
		<input type="submit" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/sendnotice','Start chat with operator');?>" class="btn btn-secondary btn-sm">
		<input type="button" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Cancel')?>" class="btn btn-secondary btn-sm" onclick="$('#myModal').modal('hide')">
	</div>
	
</form>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_footer.tpl.php'));?>