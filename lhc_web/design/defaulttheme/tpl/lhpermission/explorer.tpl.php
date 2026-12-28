<div>
<h1 ng-non-bindable><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Permissions explorer');?></h1>

<ul class="nav nav-tabs mb-3" role="tablist" data-remember="true">
    <li role="presentation" class="nav-item"><a href="#permissions-explorer" class="nav-link active" aria-controls="permissions-explorer" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('user/account','Explorer');?></a></li>
    <li role="presentation" class="nav-item"><a href="#permissions-url-explorer" class="nav-link" aria-controls="permissions-url-explorer" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('user/account','URL Explorer');?></a></li>
    <li role="presentation" class="nav-item"><a href="#permissions-user-explorer" class="nav-link" aria-controls="permissions-user-explorer" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('user/account','User permissions');?></a></li>
    <li role="presentation" class="nav-item"><a href="#permissions-object-explorer" class="nav-link" aria-controls="permissions-object-explorer" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Object access');?></a></li>
</ul>

<div class="tab-content">
    <div role="tabpanel" class="tab-pane active" id="permissions-explorer">
        <div class="pb-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?php echo erLhcoreClassDesign::baseurl('permission/explorer')?>/(action)/1">
            <span class="material-icons">file_download</span>
            <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Download as CSV');?>
        </a>
        </div>
        <table class="table table-sm" ng-non-bindable>
            <thead>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Module');?></th>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Permission');?></th>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Explain');?></th>
                <th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Used by URL');?></th>
            </thead>
            <?php foreach (erLhcoreClassModules::getModuleList() as $key => $Module) : ?>
                <?php $moduleFunctions = erLhcoreClassModules::getModuleFunctions($key, array('extract_url' => true)); ?>
                <?php if (count($moduleFunctions) > 0) : ?>
                    <?php foreach ($moduleFunctions as $keyFunction => $function) :?>
                        <tr>
                            <td>[<?php echo $key?>] <?php echo htmlspecialchars($Module['name']);?></td>
                            <td>
                                <?php echo $keyFunction?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($function['explain'])?>
                            </td>
                            <td>
                                <?php if (isset($function['url'])) : ?>
                                <ul class="mb-0">
                                <?php foreach ($function['url'] as $urlData) : ?>
                                    <li><a target="_blank" href="<?php echo erLhcoreClassDesign::baseurl('/')?><?php echo htmlspecialchars(preg_replace('/^lh/','',$urlData))?>"><?php echo htmlspecialchars(preg_replace('/^lh/','',$urlData))?></a></li>
                                <?php endforeach; ?>
                                </ul>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach;?>
                <?php endif; ?>
            <?php endforeach; ?>
        </table>
    </div>
    <div role="tabpanel" class="tab-pane" id="permissions-url-explorer">

        <div class="input-group">
            <input type="text" class="form-control" value="" id="url-permission-explore" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Enter URL to see required permissions');?>" />
            <div class="input-group-text" >
                <button type="button" id="explore-permission-button" class="btn btn-sm m-0 p-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Search');?></button>
            </div>
        </div>

        <div id="permission-url-explore-result" class="pt-3"></div>

    </div>
    <div role="tabpanel" class="tab-pane" id="permissions-user-explorer">

        <div class="input-group">
            <input type="text" class="form-control" value="" id="module-explore" placeholder="lhfront" />
            <input type="text" class="form-control" value="" id="function-explorer" placeholder="use" />
            <div class="input-group-text" >
                <button type="button" id="explore-user-button" class="btn btn-sm m-0 p-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Find users who can use it');?></button>
            </div>
        </div>

        <div id="permission-user-explore-result" class="pt-3"></div>

    </div>
    <div role="tabpanel" class="tab-pane" id="permissions-object-explorer">

        <p class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Check can an operator read, download or edit a specific object.');?> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Choose a chat or mail list to see what an operator would see in it.');?></p>

        <form id="object-access-form" class="input-group">
            <input type="number" min="1" required class="form-control" name="user_id" aria-label="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','User ID');?>" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','User ID');?>" />
            <select class="form-select" name="object_type" aria-label="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Object type');?>">
                <option value="chat_file"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat file');?></option>
                <option value="mail_file"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail file');?></option>
                <option value="chat"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat');?></option>
                <option value="mail"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail');?></option>
                <option value="department"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Department');?></option>
                <option value="user"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','User');?></option>
                <option value="chat_list"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Chat list');?></option>
                <option value="mail_list"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Mail list');?></option>
            </select>
            <input type="number" min="1" required class="form-control" name="object_id" aria-label="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Object ID');?>" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Object ID');?>" />
            <div class="input-group-text">
                <button type="submit" class="btn btn-sm m-0 p-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('permission/explorer','Check access');?></button>
            </div>
        </form>

        <div id="permission-object-explore-result" class="pt-3"></div>

    </div>


</div>
</div>
<script>
    $(function() {
        $('#explore-permission-button').click(function(){
            $.post('<?php echo erLhcoreClassDesign::baseurl('permission/explorer')?>/(action)/2',{url: $('#url-permission-explore').val()}, function(data){
                $('#permission-url-explore-result').html(data);
            })
        });
        $('#explore-user-button').click(function(){
            $.post('<?php echo erLhcoreClassDesign::baseurl('permission/explorer')?>/(action)/3',{
                'module': $('#module-explore').val(),
                'function': $('#function-explorer').val()
            }, function(data){
                $('#permission-user-explore-result').html(data);
            })
        });
        $('#object-access-form select[name="object_type"]').on('change', function(){
            // Lists are checked as a whole, there is no object to choose
            var isList = ['chat_list', 'mail_list'].indexOf($(this).val()) !== -1;
            $('#object-access-form input[name="object_id"]').prop('disabled', isList).toggleClass('d-none', isList);
        }).trigger('change');
        $('#object-access-form').on('submit', function(e){
            e.preventDefault();
            $.post('<?php echo erLhcoreClassDesign::baseurl('permission/explorer')?>/(action)/4', $(this).serialize(), function(data){
                $('#permission-object-explore-result').html(data);
            })
        });
    });
</script>