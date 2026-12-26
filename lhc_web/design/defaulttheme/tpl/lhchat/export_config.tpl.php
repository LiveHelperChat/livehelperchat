<?php
$modalHeaderClass = 'pt-1 pb-1 ps-2 pe-2';
$modalHeaderTitle = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export XLS/CSV');
$modalSize = 'xl';
$modalBodyClass = 'p-1';
$appendPrintExportURL = '';
$canExportChats = erLhcoreClassUser::instance()->hasAccessTo('lhchat','export_chats');
$canExportChatsJSON = erLhcoreClassUser::instance()->hasAccessTo('lhchat','export_chats_json');
?>
<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_header.tpl.php'));?>

<?php include(erLhcoreClassDesign::designtpl('lhchat/lists/search_panel_append_print_multiinclude.tpl.php'));?>

<form action="<?php echo htmlspecialchars($action_url)?>/(export)/1?<?php echo htmlspecialchars(isset($query_url) ? $query_url : '')?><?php echo !empty($appendPrintExportURL) ? '&amp;' . $appendPrintExportURL : ''?>" method="post" target="_blank">

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

    <div class="modal-body">
        <?php if (isset($errors)) : ?>
            <div class="alert alert-danger mb-3">
                <?php foreach ($errors as $error) : ?>
                    <div><?php echo htmlspecialchars($error)?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <ul class="nav nav-tabs" id="exportConfigTabs" role="tablist">
            <?php if ($canExportChats) : ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="export-options-tab" data-bs-toggle="tab" data-bs-target="#export-options" type="button" role="tab" aria-controls="export-options" aria-selected="true">
                    <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export options')?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="export-system-tab" data-bs-toggle="tab" data-bs-target="#export-system" type="button" role="tab" aria-controls="export-system" aria-selected="false">
                    <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','ChatML')?>
                </button>
            </li>
            <?php endif; ?>
            <?php if ($canExportChatsJSON) : ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link<?php if (!$canExportChats) : ?> active<?php endif;?>" id="export-json-tab" data-bs-toggle="tab" data-bs-target="#export-json" type="button" role="tab" aria-controls="export-json" aria-selected="<?php echo !$canExportChats ? 'true' : 'false'?>">
                    <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Full JSON')?>
                </button>
            </li>
            <?php endif; ?>
        </ul>

        <div class="tab-content pt-3" id="exportConfigTabsContent">
            <?php if ($canExportChats) : ?>
            <div class="tab-pane fade show active" id="export-options" role="tabpanel" aria-labelledby="export-options-tab">
                <div class="row">
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="exportOptions[]" value="2"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include content')?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="exportOptions[]" value="3"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include survey')?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="exportOptions[]" value="4"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include messages statistic')?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="exportOptions[]" value="5"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include subject')?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="exportOptions[]" value="6"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Include additional chat variables as columns')?></label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="export-system" role="tabpanel" aria-labelledby="export-system-tab">
                <div class="form-group">
                    <label for="system_prompt"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','System prompt (optional)')?></label>
                    <textarea id="system_prompt" name="system_prompt" class="form-control form-control-sm" rows="7" placeholder="<?php echo htmlspecialchars(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','This will be added as a system message for ChatML export only.'))?>"><?php echo htmlspecialchars(isset($system_prompt_value) ? $system_prompt_value : '')?></textarea>
                </div>

                <small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Leave empty to export without a system prompt.')?></small>

                <div class="form-group mt-3">
                    <label for="tools_definitions"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Tools definitions')?></label>
                    <textarea id="tools_definitions" name="tools_definitions" class="form-control form-control-sm" rows="7" placeholder="<?php echo htmlspecialchars(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Provide a JSON array of tool definitions to include in ChatML export.'))?>"><?php echo htmlspecialchars(isset($tools_definitions_value) ? $tools_definitions_value : '')?></textarea>
                    <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','The value must be a valid JSON array. It will be exported as the top-level tools attribute.')?></small>
                </div>

                <div class="form-group mt-2">
                    <label for="last_n_messages"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Skip chats where messages number exceeds')?></label>
                    <input type="number" min="1" step="1" id="last_n_messages" name="last_n_messages" class="form-control form-control-sm" value="<?php echo (int)(isset($last_n_messages_value) ? $last_n_messages_value : 15)?>">
                </div>

                <div class="form-group mt-2">
                    <label><input type="checkbox" name="exclude_operator_messages" value="1"<?php echo !empty($exclude_operator_messages_value) ? ' checked' : ''?>> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Exclude operator messages')?></label>
                    <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export stops at the first operator message. If the chat already contains bot replies, a transfer_to_operator tool call is added before stopping.')?></small>
                </div>

                <div class="form-group mt-2">
                    <label><input type="checkbox" name="only_with_tool_calls" value="1"<?php echo !empty($only_with_tool_calls_value) ? ' checked' : ''?>> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export only chats with tool calls')?></label>
                    <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Chats are skipped completely unless the exported conversation contains at least one tool call or tool result.')?></small>
                </div>

            </div>
            <?php endif; ?>

            <?php if ($canExportChatsJSON) : ?>
            <div class="tab-pane fade<?php if (!$canExportChats) : ?> show active<?php endif;?>" id="export-json" role="tabpanel" aria-labelledby="export-json-tab">
                <p class="text-muted fs13 mb-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Exports a JSON Lines file with one record per chat. Each record contains the chat, visitor online profile, all messages, attached files with base64 content, visitor page footprint around the chat, internal operator chats and all other records linked to the chat.')?></p>
                <p class="text-muted fs13 mb-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','The first line of the file contains additional chat variables and start chat form settings (default and per department). Encryption keys and other secrets are not included.')?></p>
                <div class="row">
                    <div class="col-4">
                        <div class="form-group">
                            <label for="json_footprint_before"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Footprint before chat start (minutes)')?></label>
                            <input type="number" min="0" step="1" id="json_footprint_before" name="json_footprint_before" class="form-control form-control-sm" value="<?php echo (int)(LiveHelperChat\Helpers\Export\ChatJSON::DEFAULT_FOOTPRINT_BEFORE / 60)?>">
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="form-group">
                            <label for="json_footprint_after"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Footprint after chat end (minutes)')?></label>
                            <input type="number" min="0" step="1" id="json_footprint_after" name="json_footprint_after" class="form-control form-control-sm" value="<?php echo (int)(LiveHelperChat\Helpers\Export\ChatJSON::DEFAULT_FOOTPRINT_AFTER / 60)?>">
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="form-group">
                            <label for="json_max_file_size"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Max file size to embed (MB)')?></label>
                            <input type="number" min="0" step="1" id="json_max_file_size" name="json_max_file_size" class="form-control form-control-sm" value="<?php echo (int)(LiveHelperChat\Helpers\Export\ChatJSON::DEFAULT_MAX_FILE_SIZE / 1024 / 1024)?>">
                            <small class="text-muted d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','0 - no limit. Larger files are listed without content.')?></small>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

    </div>
    <input type="hidden" name="export_action" value="doExport">
    <div class="modal-footer">
        <?php if ($canExportChatsJSON) : ?>
        <button type="submit" name="JSON" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export JSON')?></button>
        <?php endif; ?>
        <?php if ($canExportChats) : ?>
        <button type="submit" name="ChatML" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export ChatML')?></button>
        <button type="submit" name="XLS" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export XLS')?></button>
        <button type="submit" name="CSV" class="btn btn-primary btn-sm"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Export CSV')?></button>
        <?php endif; ?>
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Close')?></button>
    </div>
</form>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/modal_footer.tpl.php'));?>