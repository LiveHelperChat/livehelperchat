<?php if (isset($error)) : ?>

<div class="alert alert-warning" ng-non-bindable><?php echo htmlspecialchars($error)?></div>

<?php else :

$formatDetails = function ($text) {
    return preg_replace('/`([^`]+)`/', '<code>$1</code>', htmlspecialchars($text));
};

$typeTitles = array(
    'chat_file' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat file'),
    'mail_file' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail file'),
    'chat' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat'),
    'mail' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail'),
    'department' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Department'),
    'user' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','User'),
);

$actionTitles = array(
    'read' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Read'),
    'download' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Download'),
    'edit' => erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Edit'),
);

?>

<div ng-non-bindable>
    <h5>
        <a target="_blank" href="<?php echo erLhcoreClassDesign::baseurl('user/edit')?>/<?php echo (int)$user->id?>"><?php echo htmlspecialchars($user->name_official)?> [<?php echo (int)$user->id?>]</a>
        &raquo; <?php echo htmlspecialchars($typeTitles[$object_type])?> #<?php echo (int)$object_id?>
    </h5>

    <table class="table table-sm">
        <thead>
            <tr>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Action');?></th>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Allowed');?></th>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Explain');?></th>
            </tr>
        </thead>
        <?php foreach ($actionTitles as $action => $actionTitle) : ?>
        <tr>
            <td><?php echo htmlspecialchars($actionTitle)?></td>
            <?php if (!isset($actions[$action])) : ?>
                <td><span class="badge bg-secondary">-</span></td>
                <td class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','This action does not exist for this type of object.');?></td>
            <?php else : ?>
                <td>
                    <?php if ($actions[$action]['allowed']) : ?>
                        <span class="badge bg-success"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Yes');?></span>
                    <?php else : ?>
                        <span class="badge bg-danger"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No');?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!empty($actions[$action]['reasons'])) : ?>
                    <ul class="mb-1">
                        <?php foreach ($actions[$action]['reasons'] as $reason) : ?>
                            <li><?php echo $formatDetails($reason)?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                    <details>
                        <summary><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','All checks');?></summary>
                        <table class="table table-sm mb-0">
                            <?php foreach ($actions[$action]['checks'] as $check) : ?>
                            <tr>
                                <td>
                                    <?php if ($check['allowed']) : ?>
                                        <span class="material-icons text-success me-0" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Yes');?>">check</span>
                                    <?php elseif ($actions[$action]['allowed']) : // Did not affect the result ?>
                                        <span class="material-icons text-muted me-0" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No');?>">remove</span>
                                    <?php else : ?>
                                        <span class="material-icons text-danger me-0" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','No');?>">close</span>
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
                </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<?php endif; ?>
