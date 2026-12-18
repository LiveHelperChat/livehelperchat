<?php
$isEvaluation = (int)$form->agent_evaluation === 1;
$canEditUsers = erLhcoreClassUser::instance()->hasAccessTo('lhuser', 'edituser');
?>
<h1 ng-non-bindable><?php echo htmlspecialchars($form)?></h1>

<div class="row pb-2">
	<?php if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_PUBLIC || $isEvaluation) : ?>
    <div class="col-6">
        <div class="input-group">
        <span class="input-group-text"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','URL');?></span>
        <input type="text" class="form-control" value="<?php if ($isEvaluation) : ?><?php echo erLhcoreClassSystem::getHost()?><?php echo erLhcoreClassDesign::baseurl('form/fill')?>/<?php echo htmlspecialchars($form->getUrlArgument())?><?php else : ?><?php echo erLhcoreClassSystem::getHost()?><?php echo erLhcoreClassDesign::baseurldirect('form/fill')?>/<?php echo htmlspecialchars($form->getUrlArgument())?><?php endif; ?>">
        <?php if ($isEvaluation && erLhcoreClassUser::instance()->hasAccessTo('lhform', 'fill_private')) : ?>
            <a class="btn btn-secondary" href="<?php echo erLhcoreClassDesign::baseurl('form/fill')?>/<?php echo htmlspecialchars($form->getUrlArgument())?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Fill');?></a>
        <?php endif; ?>
        </div>
	</div>
    <?php endif; ?>
</div>

<?php include(erLhcoreClassDesign::designtpl('lhform/search_panel.tpl.php')); ?>

<table class="table table-sm" cellpadding="0" cellspacing="0" ng-non-bindable>
<thead>
<tr>
    <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Name');?></th>
    <?php if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_INTERNAL) : ?>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Creator');?></th>
    <?php else : ?>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Identifier');?></th>
    <?php endif; ?>
    <?php if ($isEvaluation) : ?>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Object ID');?></th>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Agent');?></th>
    <?php else : ?>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Chat');?></th>
        <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Chat Operator');?></th>
    <?php endif; ?>
    <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Department');?></th>
    <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Intro');?></th>
    <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Created at');?></th>
    <?php if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_PUBLIC) : ?>
    <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','IP');?></th>
    <?php endif; ?>
    <th width="1%">&nbsp;</th>
    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhform', 'delete_collected')) : ?>
    <th width="1%">&nbsp;</th>
    <?php endif; ?>
</tr>
</thead>
<?php foreach ($items as $item) : ?>
    <tr>
    	<td><?php echo htmlspecialchars($item->getAttrValue($form->name_attr))?></td>
    	<?php if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_INTERNAL) : ?>
        	<td><?php echo $item->user instanceof erLhcoreClassModelUser ? htmlspecialchars($item->user->name_official) : htmlspecialchars((string)$item->user_id)?></td>
        <?php else : ?>
        	<td>
        	<div class="page-url"><span><?php echo htmlspecialchars($item->identifier)?></span></div>
        	</td>
        <?php endif; ?>
        <td>
            <?php if ($item->chat_id > 0) : ?>
                <a onclick="lhc.previewChat(<?php echo $item->chat_id?>)"><span class="material-icons">info_outline</span><?php echo $item->chat_id;?></a>
            <?php else : ?>
                <i class="material-icons">remove_circle_outline</i>
            <?php endif; ?>
    	</td>
        <td>
            <?php if ($isEvaluation) : ?>
                <?php if ($item->evaluated_user instanceof erLhcoreClassModelUser) : ?>
                    <?php if ($canEditUsers) : ?><a href="<?php echo erLhcoreClassDesign::baseurl('user/edit')?>/<?php echo $item->evaluated_user->id?>"><?php endif; ?><?php echo htmlspecialchars($item->evaluated_user->name_official)?><?php if ($canEditUsers) : ?></a><?php endif; ?>
                <?php elseif ($item->evaluated_user_id > 0) : ?>
                    <?php echo htmlspecialchars((string)$item->evaluated_user_id)?>
                <?php else : ?>
                    n/a
                <?php endif; ?>
            <?php elseif ($item->chat_id > 0 && is_object($item->chat)) : ?>
                <?php echo htmlspecialchars($item->chat->n_official); ?>
            <?php else : ?>
                n/a
            <?php endif; ?>
        </td>
        <td>
            <?php if ($item->chat_id > 0 && is_object($item->chat) && $item->chat->department instanceof erLhcoreClassModelDepartament) : ?>
                <?php echo htmlspecialchars($item->chat->department->name); ?>
            <?php else : ?>
                n/a
            <?php endif; ?>
        </td>
        <td><?php echo $form->intro_attr != '' ? htmlspecialchars($item->getAttrValue($form->intro_attr)) : ''?></td>
        <td><?php echo $item->ctime_front?></td>
        <?php if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_PUBLIC) : ?>
        <td><?php echo htmlspecialchars($item->ip)?></td>
        <?php endif; ?>
        <td nowrap>
            <div class="btn-group" role="group" aria-label="...">
                <?php if ($isEvaluation && erLhcoreClassUser::instance()->hasAccessTo('lhform', 'fill_private')) : ?>
                <a class="btn btn-secondary btn-xs" href="<?php echo erLhcoreClassDesign::baseurl('form/fill')?>/<?php echo htmlspecialchars($form->getUrlArgument())?>/(collected_id)/<?php echo $item->id?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Fill');?></a>
                <?php endif; ?>
                <a class="btn btn-secondary btn-xs" href="<?php echo erLhcoreClassDesign::baseurl('form/viewcollected')?>/<?php echo $item->id?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','View');?></a>
                <a class="btn btn-secondary btn-xs" href="<?php echo erLhcoreClassDesign::baseurl('form/downloaditem')?>/<?php echo $item->id?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Download');?></a>
            </div>
        </td>
        <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhform', 'delete_collected')) : ?>
        <td nowrap><a data-trans="delete_confirm" class="csfr-post csfr-required btn btn-danger btn-xs" href="<?php echo erLhcoreClassDesign::baseurl('form/collected')?>/<?php echo $form->id?>/(action)/delete/(id)/<?php echo $item->id?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected','Delete');?></a></td>
        <?php endif; ?>
    </tr>
<?php endforeach; ?>
</table>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/secure_links.tpl.php')); ?>

<?php if (isset($pages)) : ?>
    <?php include(erLhcoreClassDesign::designtpl('lhkernel/paginator.tpl.php')); ?>
<?php endif;?>