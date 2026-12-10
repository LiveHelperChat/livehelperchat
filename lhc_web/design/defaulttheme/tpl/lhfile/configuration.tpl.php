<h1><?php include(erLhcoreClassDesign::designtpl('lhfile/titles/configuration.tpl.php'));?></h1>

<?php if (isset($errors)) : ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<?php if (isset($updated) && $updated == 'done') : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Settings updated'); ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
<?php endif; ?>

<form action="" ng-non-bindable method="post">

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>
    <input type="hidden" name="active_tab" id="file-config-active-tab" value="<?php echo isset($tab) ? htmlspecialchars($tab) : 'general'; ?>" />

    <div role="tabpanel">
        <ul class="nav nav-tabs mb-3" role="tablist" data-remember="true" id="file-configuration-tabs">
            <li role="presentation" class="nav-item">
                <a class="<?php echo (!isset($tab) || $tab == 'general') ? 'active ' : ''; ?>nav-link" href="#general" aria-controls="general" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Files configuration'); ?></a>
            </li>
            <li role="presentation" class="nav-item">
                <a class="<?php echo (isset($tab) && $tab == 'clamav') ? 'active ' : ''; ?>nav-link" href="#clamav" aria-controls="clamav" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','ClamAV antivirus'); ?></a>
            </li>
        </ul>

        <div class="tab-content">
            <div role="tabpanel" class="tab-pane <?php echo (!isset($tab) || $tab == 'general') ? 'active' : ''; ?>" id="general">

                <div class="row">
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="ActiveFileUploadUser" value="on" <?php isset($file_data['active_user_upload']) && ($file_data['active_user_upload'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Files upload for users is active'); ?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="AllowOnlyOneFileUpload" value="on" <?php isset($file_data['one_file_upload']) && ($file_data['one_file_upload'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Allow visitor to choose only one file for the upload'); ?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="file_preview" value="on" <?php isset($file_data['file_preview']) && ($file_data['file_preview'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Show file preview before uploading file'); ?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="ActiveFileUploadAdmin" value="on" <?php isset($file_data['active_admin_upload']) && ($file_data['active_admin_upload'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Files upload for operators is active'); ?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="removeMetaTag" value="on" <?php isset($file_data['remove_meta']) && ($file_data['remove_meta'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Remove meta information from images'); ?></label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label><input type="checkbox" name="CheckSuspiciousPDF" value="on" <?php isset($file_data['check_suspicious_pdf']) && ($file_data['check_suspicious_pdf'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Check for suspicious PDF files content'); ?></label>
                        </div>
                    </div>
                </div>

                <div class="row form-group">
                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Allowed files types for operators'); ?></label>
                        <input type="text" class="form-control" name="AllowedFileTypes" value="<?php isset($file_data['ft_op']) ? print htmlspecialchars($file_data['ft_op']) : '' ?>" />
                    </div>
                    <div class="col-md-6">
                        <div class="row">
                            <div class="col-6">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Allowed files types for users'); ?></label>
                                <input type="text" class="form-control" name="AllowedFileTypesUser" value="<?php isset($file_data['ft_us']) ? print htmlspecialchars($file_data['ft_us']) : '' ?>" />
                            </div>
                            <div class="col-6">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Allowed files types for users while in bot status. You can have custom file types allowed while chat is in bot status.'); ?></label>
                                <input type="text" class="form-control" name="ft_us_bot" value="<?php isset($file_data['ft_us_bot']) ? print htmlspecialchars($file_data['ft_us_bot']) : '' ?>" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row form-group">
                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Maximum file size in KB'); ?>
                            <span class="badge bg-info me-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Max file size'); ?> - <?php echo ini_get('upload_max_filesize')?></span><span class="badge bg-info"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Max post size'); ?> - <?php echo ini_get('post_max_size')?></span>
                        </label>
                        <input type="text" class="form-control" name="MaximumFileSize" value="<?php isset($file_data['fs_max']) ? print htmlspecialchars($file_data['fs_max']) : '' ?>" />
                    </div>
                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Maximum visitor image resolution. Images will be resized to fit within a square of this many pixels.'); ?></label>
                        <input type="number" class="form-control" placeholder="1024" name="MaximumResolution" value="<?php isset($file_data['max_res']) && (int)$file_data['max_res'] > 10 ? print (int)$file_data['max_res'] : '' ?>" />
                    </div>
                </div>

                <h3><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Files download permissions'); ?></h3>
                <div class="col-md-12">
                    <div class="row">
                        <div class="col-6 mt-2">
                            <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Chat related file can be downloaded by visitors'); ?></h6>
                            <label class="d-block"><input type="radio" name="chat_file_policy_v" <?php if (!isset($file_data['chat_file_policy_v']) || $file_data['chat_file_policy_v'] == 0) : ?>checked="checked"<?php endif;?> value="0"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Always (default), generated link is valid for 5 minutes'); ?></label>
                            <label class="d-block"><input type="radio" name="chat_file_policy_v" <?php if (isset($file_data['chat_file_policy_v']) && $file_data['chat_file_policy_v'] == 2) : ?>checked="checked"<?php endif;?> value="2"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Link is valid indefinitely'); ?></label>
                            <label class="d-block"><input type="radio" name="chat_file_policy_v" <?php if (isset($file_data['chat_file_policy_v']) && $file_data['chat_file_policy_v'] == 1) : ?>checked="checked"<?php endif;?> value="1"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','If chat is in pending/active/bot status'); ?></label>
                            <span class="text-muted d-block fs13"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','For 10 minutes after chat being closed visitor will be able to download a files'); ?></span>

                            <h6 class="mt-4"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Chat related file can be downloaded by operator'); ?></h6>
                            <label class="d-block"><input type="radio" name="chat_file_policy_o" <?php if (!isset($file_data['chat_file_policy_o']) || $file_data['chat_file_policy_o'] == 0) : ?>checked="checked"<?php endif;?> value="0"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Always (default)'); ?></label>
                            <label class="d-block"><input type="radio" name="chat_file_policy_o" <?php if (isset($file_data['chat_file_policy_o']) && $file_data['chat_file_policy_o'] == 1) : ?>checked="checked"<?php endif;?> value="1"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Has permission to related chat'); ?></label>
                            <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','The image file can be downloaded by operator if'); ?> <a target="_blank" href="https://doc.livehelperchat.com/docs/bot/image-file-verification-flow"><span class="material-icons">help</span></a></h6>
                            <select class="form-control form-control-sm" name="img_download_policy">
                                <option value="0" <?php if (!isset($file_data['img_download_policy']) || $file_data['img_download_policy'] == 0) : ?>selected="selected"<?php endif;?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Default, all images files will be downloaded'); ?></option>
                                <option value="1" <?php if (isset($file_data['img_download_policy']) && $file_data['img_download_policy'] == 1) : ?>selected="selected"<?php endif;?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Verified and has permission to download protected images OR has permission to download unprotected files'); ?></option>
                            </select>
                            <label class="d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Minimum image width or height to require verification'); ?></label>
                            <input type="number" class="form-control" min="10" placeholder="100" name="img_verify_min_dim" value="<?php isset($file_data['img_verify_min_dim']) && (int)$file_data['img_verify_min_dim'] > 10 ? print (int)$file_data['img_verify_min_dim'] : '' ?>" />
                        </div>
                        <div class="col-6 mt-2">
                            <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Maximum image resolution for e-mails'); ?></h6>

                            <div class="pb-2">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Maximum mail message image resolution. Images will be resized to fit within a square of this many pixels.'); ?></label>
                                <input type="number" class="form-control" placeholder="1024" name="MaximumResolutionMail" value="<?php isset($file_data['max_res_mail']) && (int)$file_data['max_res_mail'] > 10 ? print (int)$file_data['max_res_mail'] : '' ?>" />
                            </div>

                            <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Mail related file can be downloaded by operator if he'); ?></h6>
                            <label class="d-block"><input type="radio" name="mail_file_policy" <?php if (!isset($file_data['mail_file_policy']) || $file_data['mail_file_policy'] == 0) : ?>checked="checked"<?php endif;?> value="0" > <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Has permission to use mail module (default)'); ?></label>
                            <label class="d-block"><input type="radio" name="mail_file_policy" <?php if (isset($file_data['mail_file_policy']) && $file_data['mail_file_policy'] == 1) : ?>checked="checked"<?php endif;?> value="1"> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Has permission to use mail module and access mail.'); ?></label>

                            <h6><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','The image file can be downloaded by operator if'); ?> <a target="_blank" href="https://doc.livehelperchat.com/docs/bot/image-file-verification-flow"><span class="material-icons">help</span></a></h6>
                            <select class="form-control form-control-sm" name="mail_img_download_policy">
                                <option value="0" <?php if (!isset($file_data['mail_img_download_policy']) || $file_data['mail_img_download_policy'] == 0) : ?>selected="selected"<?php endif;?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Default, all images files will be downloaded'); ?></option>
                                <option value="1" <?php if (isset($file_data['mail_img_download_policy']) && $file_data['mail_img_download_policy'] == 1) : ?>selected="selected"<?php endif;?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Verified and has permission to download protected images OR has permission to download unprotected files'); ?></option>
                            </select>

                            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','By-pass those type of images files from verification'); ?></label>
                            <input type="text" class="form-control" placeholder="heic|webp" name="mail_img_verify_skip" value="<?php isset($file_data['mail_img_verify_skip']) ? print htmlspecialchars($file_data['mail_img_verify_skip']) : ''?>" />

                            <label class="d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Minimum image width or height to require verification'); ?></label>
                            <input type="number" class="form-control" min="10" placeholder="100" name="mail_img_verify_min_dim" value="<?php isset($file_data['mail_img_verify_min_dim']) && (int)$file_data['mail_img_verify_min_dim'] > 10 ? print (int)$file_data['mail_img_verify_min_dim'] : '' ?>" />
                        </div>
                    </div>
                </div>

                <hr>

                <h3><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Voice messages'); ?></h3>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="soundMessages" value="on" <?php isset($file_data['sound_messages']) && ($file_data['sound_messages'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Voice messages for visitors is active'); ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Voice messages engine'); ?></label>
                            <div>
                                <label class="d-block"><input type="radio" name="sound_messages_engine" value="0" <?php if (!isset($file_data['sound_messages_engine']) || $file_data['sound_messages_engine'] == 0) : ?>checked="checked"<?php endif; ?>> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','File'); ?></label>
                                <label class="d-block"><input type="radio" name="sound_messages_engine" value="1" <?php if (isset($file_data['sound_messages_engine']) && $file_data['sound_messages_engine'] == 1) : ?>checked="checked"<?php endif; ?>> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','WebKit dictate'); ?></label>
                                <label class="d-block text-muted"><input type="radio" name="sound_messages_engine" value="2" disabled> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','LLM (Disabled at the moment)'); ?></label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="soundMessagesOp" value="on" <?php isset($file_data['sound_messages_op']) && ($file_data['sound_messages_op'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Voice messages for operators is active'); ?>
                            </label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Voice message max length in seconds'); ?></label>
                        <input type="text" class="form-control" name="soundLength" value="<?php isset($file_data['sound_length']) ? print htmlspecialchars($file_data['sound_length']) : print '30' ?>" />
                    </div>
                </div>

                <hr>

                <h3><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Maintenance'); ?></h3>

                <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Files will be deleted only if days is > 0')?></p>

                <div class="row">
                    <div class="col-4">
                        <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Delete files'); ?></p>
                        <label><input type="checkbox" name="typeDelete[]" <?php if (isset($file_data['mtype_delete']) && in_array('visitors',$file_data['mtype_delete'])) : ?>checked="checked"<?php endif;?> value="visitors"> Visitors</label><br/>
                        <label><input type="checkbox" name="typeDelete[]" <?php if (isset($file_data['mtype_delete']) && in_array('operators',$file_data['mtype_delete'])) : ?>checked="checked"<?php endif;?> value="operators"> Operators</label>
                    </div>
                    <div class="col-4">
                        <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Delete only those type of files. Choose only one or none to delete all files.'); ?></p>
                        <label><input type="checkbox" name="typeChatDelete[]" <?php if (isset($file_data['mtype_cdelete']) && in_array('unassigned',$file_data['mtype_cdelete'])) : ?>checked="checked"<?php endif;?> value="unassigned"> Unassigned to chat</label><br/>
                        <label><input type="checkbox" name="typeChatDelete[]" <?php if (isset($file_data['mtype_cdelete']) && in_array('assigned',$file_data['mtype_cdelete'])) : ?>checked="checked"<?php endif;?> value="assigned"> Assigned to chat</label><br/>
                    </div>
                    <div class="col-4">
                        <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','And operator file is older than n days'); ?></p>
                        <div class="form-group">
                            <input type="text" class="form-control" name="mdays_older" value="<?php if (isset($file_data['mdays_older'])) : ?><?php echo htmlspecialchars($file_data['mdays_older'])?><?php endif?>" />
                        </div>

                        <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','And visitor file is older than n days'); ?></p>
                        <div class="form-group">
                            <input type="text" class="form-control" name="mdays_older_visitor" value="<?php if (isset($file_data['mdays_older_visitor'])) : ?><?php echo htmlspecialchars($file_data['mdays_older_visitor'])?><?php endif?>" />
                        </div>
                    </div>
                </div>

                <input type="submit" class="btn btn-secondary" name="StoreFileConfiguration" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />

            </div>

            <div role="tabpanel" class="tab-pane <?php echo (isset($tab) && $tab == 'clamav') ? 'active' : ''; ?>" id="clamav">

                <h3><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','ClamAV antivirus configuration'); ?></h3>

                <div class="form-group">
                    <label><input type="checkbox" name="AntivirusFileScanEnabled" value="on" <?php isset($file_data['clamav_enabled']) && ($file_data['clamav_enabled'] == true) ? print 'checked="checked"' : '' ?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Uploaded files from visitors are scanned'); ?></label>
                </div>

                <div class="row form-group">
                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','ClamAV socket path'); ?></label>
                        <input type="text" class="form-control" id="clamav-socket-path" name="ClamAVSocketPath" value="<?php isset($file_data['clamd_sock']) ? print htmlspecialchars($file_data['clamd_sock']) : print '/var/run/clamav/clamd.sock' ?>" />
                        <small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Must be an absolute path ending with clamd.sock (e.g. /var/run/clamav/clamd.sock).'); ?></small>
                    </div>
                    <div class="col-md-6">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','ClamAV socket length'); ?></label>
                        <input type="text" class="form-control" id="clamav-socket-length" name="ClamAVSocketLength" value="<?php isset($file_data['clamd_sock_len']) ? print htmlspecialchars($file_data['clamd_sock_len']) : print '20000' ?>" />
                    </div>
                </div>

                <input type="submit" class="btn btn-secondary" name="StoreFileConfiguration" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />

                <hr>

                <h4><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Test ClamAV antivirus'); ?></h4>
                <p class="text-muted small mb-3"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Save your ClamAV settings above before testing. Tests use the saved socket path and length and run against the upload storage directory (var/storage).'); ?></p>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-body">
                                <h6 class="card-title"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Connection & scan diagnostics'); ?></h6>
                                <p class="card-text small text-muted mb-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Checks PHP sockets extension, socket file permissions, PING/VERSION responses, and scans a temporary test file.'); ?></p>
                                <div class="form-group mb-2">
                                    <label class="small">
                                        <input type="checkbox" id="clamav-include-eicar" checked="checked" />
                                        <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Include EICAR test virus signature check'); ?>
                                    </label>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="clamav-test-btn"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Run diagnostics'); ?></button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-body">
                                <h6 class="card-title"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Test with a custom file'); ?></h6>
                                <p class="card-text small text-muted mb-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Upload any file to scan it with ClamAV and inspect the raw daemon response. The file is deleted immediately after scanning.'); ?></p>
                                <input type="file" class="form-control form-control-sm mb-2" id="clamav-test-file" />
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="clamav-scan-file-btn"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Scan file'); ?></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="clamav-test-result" class="mt-3" style="display:none;"></div>

            </div>
        </div>
    </div>

</form>

<script>
(function () {
    var activeTabInput = document.getElementById('file-config-active-tab');
    var tabsEl = document.getElementById('file-configuration-tabs');
    var socketPathEl = document.getElementById('clamav-socket-path');
    var socketLenEl = document.getElementById('clamav-socket-length');
    var includeEicarEl = document.getElementById('clamav-include-eicar');
    var testBtn = document.getElementById('clamav-test-btn');
    var fileInputEl = document.getElementById('clamav-test-file');
    var scanFileBtn = document.getElementById('clamav-scan-file-btn');
    var resultEl = document.getElementById('clamav-test-result');

    var testUrl = <?php echo json_encode(erLhcoreClassDesign::baseurl('file/testclamav')); ?>;
    var savedSocketPath = <?php echo json_encode(isset($file_data['clamd_sock']) ? (string)$file_data['clamd_sock'] : '/var/run/clamav/clamd.sock'); ?>;
    var savedSocketLen = <?php echo json_encode(isset($file_data['clamd_sock_len']) ? (string)$file_data['clamd_sock_len'] : '20000'); ?>;
    var i18n = {
        testing: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Running ClamAV test...')); ?>,
        selectFile: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Please choose a file to scan first.')); ?>,
        requestFailed: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Request failed')); ?>,
        colCheck: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Check')); ?>,
        colStatus: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Status')); ?>,
        colDetails: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Details')); ?>,
        statusOk: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','OK')); ?>,
        statusWarning: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Warning')); ?>,
        statusError: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Error')); ?>,
        rawLabel: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','ClamAV response')); ?>,
        hintLabel: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Hint')); ?>,
        socketLabel: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Socket')); ?>,
        versionLabel: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Version')); ?>,
        unsavedNote: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Note: You have unsaved ClamAV socket changes in the form above. This test ran against the saved settings; click Save to apply your changes.')); ?>,
        disabledNote: <?php echo json_encode(erTranslationClassLhTranslation::getInstance()->getTranslation('file/configuration','Note: Visitor file scanning is currently disabled in saved settings. Enable the checkbox above and click Save to scan visitor uploads.')); ?>
    };

    if (tabsEl && activeTabInput) {
        tabsEl.addEventListener('shown.bs.tab', function (e) {
            if (e.target && e.target.getAttribute('href')) {
                activeTabInput.value = e.target.getAttribute('href').replace('#', '');
            }
        });
    }

    function setButtonsDisabled(disabled) {
        if (testBtn) testBtn.disabled = disabled;
        if (scanFileBtn) scanFileBtn.disabled = disabled;
    }

    function showLoading() {
        if (!resultEl) return;
        resultEl.style.display = 'block';
        resultEl.textContent = '';
        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-info py-2 px-3 small mb-0';
        alertDiv.textContent = i18n.testing;
        resultEl.appendChild(alertDiv);
    }

    function showSimpleError(message) {
        if (!resultEl) return;
        resultEl.style.display = 'block';
        resultEl.textContent = '';
        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-danger py-2 px-3 small mb-0';
        alertDiv.textContent = message;
        resultEl.appendChild(alertDiv);
    }

    function createStatusBadge(status) {
        var badge = document.createElement('span');
        if (status === 'ok') {
            badge.className = 'badge bg-success';
            badge.textContent = i18n.statusOk;
        } else if (status === 'warning') {
            badge.className = 'badge bg-warning text-dark';
            badge.textContent = i18n.statusWarning;
        } else {
            badge.className = 'badge bg-danger';
            badge.textContent = i18n.statusError;
        }
        return badge;
    }

    function renderResult(data) {
        if (!resultEl) return;
        resultEl.style.display = 'block';
        resultEl.textContent = '';

        var alertDiv = document.createElement('div');
        var alertClass = 'alert py-2 px-3 small mb-2 ';
        if (data && data.verdict === 'infected') {
            alertClass += 'alert-warning';
        } else if (data && data.ok) {
            alertClass += 'alert-success';
        } else {
            alertClass += 'alert-danger';
        }
        alertDiv.className = alertClass;

        var summaryText = (data && data.summary) ? data.summary : i18n.requestFailed;
        if (data && typeof data.elapsed_ms === 'number') {
            summaryText += ' (' + data.elapsed_ms + ' ms)';
        }
        var summaryStrong = document.createElement('strong');
        summaryStrong.textContent = summaryText;
        alertDiv.appendChild(summaryStrong);
        resultEl.appendChild(alertDiv);

        if (data && data.config) {
            var metaDiv = document.createElement('div');
            metaDiv.className = 'small text-muted mb-2';
            var parts = [];
            if (data.config.clamd_sock) {
                parts.push(i18n.socketLabel + ': ' + data.config.clamd_sock + ' (len ' + (data.config.clamd_sock_len || 20000) + ')');
            }
            if (data.config.version) {
                parts.push(i18n.versionLabel + ': ' + data.config.version);
            }
            metaDiv.textContent = parts.join(' | ');
            resultEl.appendChild(metaDiv);

            var hasUnsaved = (socketPathEl && socketPathEl.value.trim() !== savedSocketPath.trim()) ||
                (socketLenEl && socketLenEl.value.trim() !== savedSocketLen.trim());
            if (hasUnsaved) {
                var unsavedDiv = document.createElement('div');
                unsavedDiv.className = 'alert alert-info py-1 px-2 small mb-2';
                unsavedDiv.textContent = i18n.unsavedNote;
                resultEl.appendChild(unsavedDiv);
            }

            if (data.ok && data.config.clamav_enabled === false) {
                var noteDiv = document.createElement('div');
                noteDiv.className = 'alert alert-warning py-1 px-2 small mb-2';
                noteDiv.textContent = i18n.disabledNote;
                resultEl.appendChild(noteDiv);
            }
        }

        if (data && Array.isArray(data.checks) && data.checks.length > 0) {
            var table = document.createElement('table');
            table.className = 'table table-sm table-bordered small mb-0';

            var thead = document.createElement('thead');
            var headRow = document.createElement('tr');
            [i18n.colCheck, i18n.colStatus, i18n.colDetails].forEach(function (label, idx) {
                var th = document.createElement('th');
                if (idx === 0) th.style.width = '28%';
                if (idx === 1) th.style.width = '10%';
                th.textContent = label;
                headRow.appendChild(th);
            });
            thead.appendChild(headRow);
            table.appendChild(thead);

            var tbody = document.createElement('tbody');
            data.checks.forEach(function (check) {
                var tr = document.createElement('tr');

                var tdLabel = document.createElement('td');
                tdLabel.textContent = check.label || '';
                tr.appendChild(tdLabel);

                var tdStatus = document.createElement('td');
                tdStatus.appendChild(createStatusBadge(check.status));
                tr.appendChild(tdStatus);

                var tdDetails = document.createElement('td');
                var msgDiv = document.createElement('div');
                msgDiv.textContent = check.message || '';
                tdDetails.appendChild(msgDiv);

                if (check.raw) {
                    var rawDiv = document.createElement('div');
                    rawDiv.className = 'mt-1 text-muted';
                    rawDiv.appendChild(document.createTextNode(i18n.rawLabel + ': '));
                    var codeEl = document.createElement('code');
                    codeEl.textContent = check.raw;
                    rawDiv.appendChild(codeEl);
                    tdDetails.appendChild(rawDiv);
                }

                if (check.hint) {
                    var hintDiv = document.createElement('div');
                    hintDiv.className = 'mt-1 text-primary';
                    hintDiv.textContent = i18n.hintLabel + ': ' + check.hint;
                    tdDetails.appendChild(hintDiv);
                }

                tr.appendChild(tdDetails);
                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            resultEl.appendChild(table);
        }
    }

    function runTest(mode) {
        var csrfInput = document.querySelector('input[name="csfr_token"]');
        var csrfToken = csrfInput ? csrfInput.value : '';

        var formData = new FormData();
        formData.append('mode', mode);

        if (mode === 'diagnostics') {
            formData.append('include_eicar', (includeEicarEl && includeEicarEl.checked) ? '1' : '0');
        } else if (mode === 'file') {
            if (!fileInputEl || !fileInputEl.files || fileInputEl.files.length === 0) {
                showSimpleError(i18n.selectFile);
                return;
            }
            formData.append('test_file', fileInputEl.files[0]);
        }

        setButtonsDisabled(true);
        showLoading();

        fetch(testUrl, {
            method: 'POST',
            headers: {
                'X-CSRFToken': csrfToken
            },
            body: formData
        })
        .then(function (r) {
            return r.text().then(function (text) {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('HTTP ' + r.status + ': ' + (text ? text.substring(0, 200) : r.statusText));
                }
            });
        })
        .then(function (data) {
            renderResult(data);
        })
        .catch(function (err) {
            showSimpleError(i18n.requestFailed + ': ' + err.message);
        })
        .finally(function () {
            setButtonsDisabled(false);
        });
    }

    if (testBtn) {
        testBtn.addEventListener('click', function () {
            runTest('diagnostics');
        });
    }

    if (scanFileBtn) {
        scanFileBtn.addEventListener('click', function () {
            runTest('file');
        });
    }
})();
</script>


