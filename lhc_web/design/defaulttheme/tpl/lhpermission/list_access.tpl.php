<?php

$formatDetails = function ($text) {
    return preg_replace('/`([^`]+)`/', '<code>$1</code>', htmlspecialchars($text));
};

$isMail = $object_type == 'mail_list';

if ($isMail) {
    $listTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail list');
    $statusTitles = array(
        erLhcoreClassModelMailconvConversation::STATUS_PENDING => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Pending'),
        erLhcoreClassModelMailconvConversation::STATUS_ACTIVE => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Active'),
        erLhcoreClassModelMailconvConversation::STATUS_CLOSED => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Closed'),
    );
} else {
    $listTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat list');
    $statusTitles = array(
        erLhcoreClassModelChat::STATUS_PENDING_CHAT => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Pending'),
        erLhcoreClassModelChat::STATUS_ACTIVE_CHAT => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Active'),
        erLhcoreClassModelChat::STATUS_CLOSED_CHAT => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Closed'),
        erLhcoreClassModelChat::STATUS_BOT_CHAT => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Bot'),
        erLhcoreClassModelChat::STATUS_OPERATORS_CHAT => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Operators chat'),
    );
}

$ownerTitles = array(
    'own' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Assigned to this operator'),
    'unassigned' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Unassigned'),
    'other' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Assigned to other operators'),
);

$pendingScope = $access['statuses'][0]; // Pending status is the same for chats and mails

if (!$access['visible']) {
    $summary = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Operator would not see any records in this list.');
} elseif ($pendingScope['other']) {
    $summary = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Operator would see all records of the departments below, independently of owner and status.');
} elseif ($pendingScope['unassigned']) {
    $summary = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Operator would see only records assigned to them and unassigned pending records of the departments below.');
} else {
    $summary = erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Operator would see only records assigned to them in the departments below.');
}

?>

<div ng-non-bindable>
    <h5>
        <a target="_blank" href="<?php echo erLhcoreClassDesign::baseurl('user/edit')?>/<?php echo (int)$user->id?>"><?php echo htmlspecialchars($user->name_official)?> [<?php echo (int)$user->id?>]</a>
        &raquo; <?php echo htmlspecialchars($listTitle)?>
    </h5>

    <div class="alert <?php echo $access['visible'] ? 'alert-success' : 'alert-warning'?>">
        <?php echo htmlspecialchars($summary)?>
        <?php if (!empty($access['reasons'])) : ?>
        <ul class="mb-0">
            <?php foreach ($access['reasons'] as $reason) : ?>
                <li><?php echo $formatDetails($reason)?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

    <table class="table table-sm">
        <thead>
            <tr>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Status');?></th>
                <?php foreach ($ownerTitles as $ownerTitle) : ?>
                <th><?php echo htmlspecialchars($ownerTitle)?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <?php foreach ($access['statuses'] as $status => $owners) : ?>
        <tr>
            <td><?php echo htmlspecialchars($statusTitles[$status])?></td>
            <?php foreach ($ownerTitles as $owner => $ownerTitle) : ?>
            <td>
                <?php if ($owners[$owner]) : ?>
                    <span class="badge bg-success"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Yes');?></span>
                <?php else : ?>
                    <span class="badge bg-danger"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No');?></span>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
    </table>

    <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Departments');?></h6>
    <p>
        <?php if ($access['all_departments']) : ?>
            <span class="badge bg-success"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','All departments');?></span>
        <?php elseif (empty($departments)) : ?>
            <span class="badge bg-danger"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No departments assigned');?></span>
        <?php else : ?>
            <?php foreach ($departments as $department) : ?>
                <a target="_blank" class="badge bg-secondary me-1" href="<?php echo erLhcoreClassDesign::baseurl('department/edit')?>/<?php echo (int)$department->id?>"><?php echo htmlspecialchars($department->name)?> [<?php echo (int)$department->id?>]<?php if (in_array((int)$department->id, $access['read_only_department_ids'], true)) : ?> - <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','read only');?><?php endif; ?></a>
            <?php endforeach; ?>
        <?php endif; ?>
    </p>

    <p class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','This is what the list shows. Opening a record has its own permissions, choose a Chat or Mail type to check a specific one.');?></p>

    <details>
        <summary><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','All checks');?></summary>
        <table class="table table-sm mb-0">
            <?php foreach ($access['checks'] as $check) : ?>
            <tr>
                <td>
                    <?php if ($check['allowed']) : ?>
                        <span class="material-icons text-success me-0" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Yes');?>">check</span>
                    <?php else : ?>
                        <span class="material-icons text-muted me-0" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No');?>">remove</span>
                    <?php endif; ?>
                </td>
                <td><code><?php echo htmlspecialchars($check['requirement'])?></code></td>
                <td>
                    <?php echo $formatDetails($check['details'])?>
                    <?php if ($check['explain'] != '') : ?><div class="text-muted"><?php echo $formatDetails($check['explain'])?></div><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </details>
</div>
