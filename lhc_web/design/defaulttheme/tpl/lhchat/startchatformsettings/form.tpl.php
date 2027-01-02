<?php if (isset($startchatoption['show_department']) && $startchatoption['show_department'] == true) : ?>

<div class="form-group">
    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Name');?></label>		
    <input type="text" class="form-control form-control-sm" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('user/account','Name');?>" name="name" value="<?php echo htmlspecialchars($start_chat_item->name);?>" />
</div>

<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','Department');?></label>
            <?php
            $params = array (
                'input_name'     => 'DepartmentID',
                'display_name'   => 'name',
                'css_class'      => 'form-control form-control-sm',
                'selected_id'    => $start_chat_item->department_id,
                'list_function'  => 'erLhcoreClassModelDepartament::getList',
                'list_function_params'  => array('limit' => false,'sort' => '`name` ASC')
            );
            echo erLhcoreClassRenderHelper::renderCombobox( $params ); ?>
        </div>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Apply this configuration also to these departments');?></label>
            <?php echo erLhcoreClassRenderHelper::renderMultiDropdown( array (
                'input_name'     => 'dep_ids[]',
                'optional_field' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/lists/search_panel','Choose department'),
                'selected_id'    => $start_chat_item->dep_ids_array,
                'ajax'           => 'deps',
                'css_class'      => 'form-control',
                'display_name'   => 'name',
                'list_function_params' => ['sort' => '`name` ASC', 'limit' => 50],
                'list_function'  => 'erLhcoreClassModelDepartament::getList'
            )); ?>
        </div>
    </div>
</div>
<script>
    $(function() {
        $('.btn-block-department').makeDropdown();
    });
</script>
<?php endif; ?>

<div class="row">
    <div class="col-6">
        <label><input type="checkbox" name="ForceLeaveMessage" value="on" <?php (isset($start_chat_data['force_leave_a_message']) && $start_chat_data['force_leave_a_message'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Enable leave a message functionality automatically if there are no online operators');?></label><br/>
    </div>
    <div class="col-6">
        <label><input type="checkbox" name="AutoStartChat" value="on" <?php (isset($start_chat_data['auto_start_chat']) && $start_chat_data['auto_start_chat'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Auto start chat if there is no required fields. Usefull in case bot handles chat.');?></label>
    </div>
    <div class="col-6">
        <label><input type="checkbox" name="MobilePopup" value="on" <?php (isset($start_chat_data['mobile_popup']) && $start_chat_data['mobile_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Open popup on mobile devices using mobile layout.');?></label>
    </div>
    <div class="col-6">
        <label><input type="checkbox" name="DontAutoProcess" value="on" <?php (isset($start_chat_data['dont_auto_process']) && $start_chat_data['dont_auto_process'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Do not process internal pages and use redirects.');?></label>
    </div>
    <div class="col-6">
        <label><input type="checkbox" name="DisableStartChat" value="on" <?php (isset($start_chat_data['disable_start_chat']) && $start_chat_data['disable_start_chat'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Disable start chat URL');?></label>
    </div>
</div>

<div role="tabpanel">
	<!-- Nav tabs -->
	<ul class="nav nav-tabs" role="tablist" data-remember="true">
		<li role="presentation" class="active nav-item"><a class="nav-link active" href="#panel1" aria-controls="panel1" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Online form settings');?></a></li>
		<li role="presentation" class="nav-item"><a href="#panel2" class="nav-link" aria-controls="panel12" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Offline form settings');?></a></li>
		<li role="presentation" class="nav-item"><a href="#panel3" class="nav-link" aria-controls="panel13" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Additional form settings');?></a></li>
		<li role="presentation" class="nav-item"><a href="#customfields" class="nav-link" aria-controls="customfields" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Custom fields');?></a></li>
		<li role="presentation" class="nav-item"><a href="#urlfields" class="nav-link" aria-controls="urlfields" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','URL Arguments');?></a></li>
		<li role="presentation" class="nav-item"><a href="#prechat" class="nav-link" aria-controls="prechat" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Pre chat');?></a></li>
		<li role="presentation" class="nav-item"><a href="#prechatconditions" class="nav-link" aria-controls="prechatconditions" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Pre chat conditions');?></a></li>
	</ul>

	<!-- Tab panes -->
	<div class="tab-content">
		<div role="tabpanel" class="tab-pane active" id="panel1">
			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Name');?></legend>

						<label><input type="checkbox" value="on" name="NameVisibleInPopup" <?php (isset($start_chat_data['name_visible_in_popup']) && $start_chat_data['name_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="NameVisibleInPageWidget" <?php (isset($start_chat_data['name_visible_in_page_widget']) && $start_chat_data['name_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="NameHidden" <?php (isset($start_chat_data['name_hidden']) && $start_chat_data['name_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="NameHiddenBot" <?php (isset($start_chat_data['name_hidden_bot']) && $start_chat_data['name_hidden_bot'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is hidden if chat is started with bot');?></label><br />
                        <label><input type="checkbox" value="on" name="NameHiddenPrefilled" <?php (isset($start_chat_data['name_hidden_prefilled']) && $start_chat_data['name_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="NameRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['name_require_option']) && $start_chat_data['name_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['name_require_option']) && $start_chat_data['name_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                    <input type="text" name="OnlineNameWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['name_width'])) ? print htmlspecialchars($start_chat_data['name_width']) : ''?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                    <input type="text" name="OnlineNamePriority" class="form-control form-control-sm" placeholder="10" value="<?php (isset($start_chat_data['name_priority'])) ? print htmlspecialchars($start_chat_data['name_priority']) : print '10'?>">
                                </div>
                            </div>
                        </div>


					</fieldset>
				</div>
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','E-mail');?></legend>

						<label><input type="checkbox" value="on" name="EmailVisibleInPopup" <?php (isset($start_chat_data['email_visible_in_popup']) && $start_chat_data['email_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="EmailVisibleInPageWidget" <?php (isset($start_chat_data['email_visible_in_page_widget']) && $start_chat_data['email_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="EmailHidden" <?php (isset($start_chat_data['email_hidden']) && $start_chat_data['email_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="EmailHiddenBot" <?php (isset($start_chat_data['email_hidden_bot']) && $start_chat_data['email_hidden_bot'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is hidden if chat is started with bot');?></label><br />
                        <label><input type="checkbox" value="on" name="EmailHiddenPrefilled" <?php (isset($start_chat_data['email_hidden_prefilled']) && $start_chat_data['email_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="EmailRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['email_require_option']) && $start_chat_data['email_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['email_require_option']) && $start_chat_data['email_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                    <input type="text" name="OnlineEmailWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['email_width'])) ? print htmlspecialchars($start_chat_data['email_width']) : ''?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                    <input type="text" name="OnlineEmailPriority" class="form-control form-control-sm" placeholder="20" value="<?php (isset($start_chat_data['email_priority'])) ? print htmlspecialchars($start_chat_data['email_priority']) : print '20'?>">
                                </div>
                            </div>
                        </div>


					</fieldset>
				</div>
			</div>
			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Message');?></legend>

						<label><input type="checkbox" value="on" name="MessageVisibleInPopup" <?php (isset($start_chat_data['message_visible_in_popup']) && $start_chat_data['message_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label>
						<br /> <label><input type="checkbox" value="on" name="MessageVisibleInPageWidget" <?php (isset($start_chat_data['message_visible_in_page_widget']) && $start_chat_data['message_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label>
						<br /> <label><input type="checkbox" value="on" name="MessageHidden" <?php (isset($start_chat_data['message_hidden']) && $start_chat_data['message_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label>
						<br /> <label><input type="checkbox" value="on" name="MessageHiddenBot" <?php (isset($start_chat_data['message_hidden_bot']) && $start_chat_data['message_hidden_bot'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is hidden if chat is started with bot');?></label>
						<br /> <label><input type="checkbox" value="on" name="MessageAutoStartOnKeyPress" <?php (isset($start_chat_data['message_auto_start_key_press']) && $start_chat_data['message_auto_start_key_press'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Automatically start chat then user starts typing. Only message field has to be required');?></label>
						<br /> <label><input type="checkbox" value="on" name="MessageAutoStart" <?php (isset($start_chat_data['message_auto_start']) && $start_chat_data['message_auto_start'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Start chat process in the background as soon user submits form. Only message field has to be required');?></label>
                        <br /> <label><input type="checkbox" value="on" name="MessageHiddenPrefilled" <?php (isset($start_chat_data['message_hidden_prefilled']) && $start_chat_data['message_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="MessageRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['message_require_option']) && $start_chat_data['message_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['message_require_option']) && $start_chat_data['message_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                    <input type="text" name="MessagePriority" class="form-control form-control-sm" placeholder="40" value="<?php (isset($start_chat_data['message_priority'])) ? print htmlspecialchars($start_chat_data['message_priority']) : print '40'?>">
                                </div>
                            </div>
                        </div>

					</fieldset>
				</div>
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Phone');?></legend>

						<label><input type="checkbox" value="on" name="PhoneVisibleInPopup" <?php (isset($start_chat_data['phone_visible_in_popup']) && $start_chat_data['phone_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="PhoneVisibleInPageWidget" <?php (isset($start_chat_data['phone_visible_in_page_widget']) && $start_chat_data['phone_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="PhoneHidden" <?php (isset($start_chat_data['phone_hidden']) && $start_chat_data['phone_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="PhoneHiddenBot" <?php (isset($start_chat_data['phone_hidden_bot']) && $start_chat_data['phone_hidden_bot'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is hidden if chat is started with bot');?></label><br />
                        <label><input type="checkbox" value="on" name="PhoneHiddenPrefilled" <?php (isset($start_chat_data['phone_hidden_prefilled']) && $start_chat_data['phone_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="PhoneRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['phone_require_option']) && $start_chat_data['phone_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['phone_require_option']) && $start_chat_data['phone_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                   <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                   <input type="text" name="PhoneWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['phone_width'])) ? print htmlspecialchars($start_chat_data['phone_width']) : ''?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                   <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                   <input type="text" name="PhonePriority" class="form-control form-control-sm" placeholder="30" value="<?php (isset($start_chat_data['phone_priority'])) ? print htmlspecialchars($start_chat_data['phone_priority']) : print '30'?>">
                                </div>
                            </div>
                        </div>

					</fieldset>
				</div>
			</div>

			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Terms of service acceptance checkbox');?></legend>
						<label><input type="checkbox" value="on" name="TOSVisibleInPopup" <?php (isset($start_chat_data['tos_visible_in_popup']) && $start_chat_data['tos_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br /> 
						<label><input type="checkbox" value="on" name="TOSVisibleInPageWidget" <?php (isset($start_chat_data['tos_visible_in_page_widget']) && $start_chat_data['tos_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
						<label><input type="checkbox" value="on" name="TOSCheckByDefaultOnline" <?php (isset($start_chat_data['tos_checked_online']) && $start_chat_data['tos_checked_online'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Checked by default');?></label><br />
					</fieldset>
                    <div class="form-group">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                        <input type="text" name="TOSPriority" class="form-control form-control-sm" placeholder="50" value="<?php (isset($start_chat_data['tos_priority'])) ? print htmlspecialchars($start_chat_data['tos_priority']) : print '50'?>">
                    </div>
				</div>
			</div>

		</div>
		<div role="tabpanel" class="tab-pane" id="panel2">
			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Name');?></legend>

						<label><input type="checkbox" value="on" name="OfflineNameVisibleInPopup" <?php (isset($start_chat_data['offline_name_visible_in_popup']) && $start_chat_data['offline_name_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineNameVisibleInPageWidget" <?php (isset($start_chat_data['offline_name_visible_in_page_widget']) && $start_chat_data['offline_name_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineNameHidden" <?php (isset($start_chat_data['offline_name_hidden']) && $start_chat_data['offline_name_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineNameHiddenPrefilled" <?php (isset($start_chat_data['offline_name_hidden_prefilled']) && $start_chat_data['offline_name_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control" name="OfflineNameRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['offline_name_require_option']) && $start_chat_data['offline_name_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['offline_name_require_option']) && $start_chat_data['offline_name_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                <input type="text" name="OfflineNameWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['offline_name_width'])) ? print htmlspecialchars($start_chat_data['offline_name_width']) : ''?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                <input type="text" name="OfflineNamePriority" class="form-control form-control-sm" placeholder="10" value="<?php (isset($start_chat_data['offline_name_priority'])) ? print htmlspecialchars($start_chat_data['offline_name_priority']) : print '10'?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Field custom location')?></label>
                                <input type="text" name="off_name_location" class="form-control form-control-sm" placeholder="{lhc.nick} or {args.chat...}" value="<?php (isset($start_chat_data['off_name_location'])) ? print htmlspecialchars($start_chat_data['off_name_location']) : print ''?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Field can be prefilled if this condition is met')?></label>
                                <input type="text" name="off_name_cond" class="form-control form-control-sm" placeholder="is_verified" value="<?php (isset($start_chat_data['off_name_cond'])) ? print htmlspecialchars($start_chat_data['off_name_cond']) : print ''?>">
                            </div>
                        </div>

					</fieldset>
				</div>
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','E-mail');?></legend>
                        <label><input type="checkbox" value="on" name="OfflineEmailVisibleInPopup" <?php (isset($start_chat_data['offline_email_visible_in_popup']) && $start_chat_data['offline_email_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineEmailVisibleInPageWidget" <?php (isset($start_chat_data['offline_email_visible_in_page_widget']) && $start_chat_data['offline_email_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineEmailHidden" <?php (isset($start_chat_data['offline_email_hidden']) && $start_chat_data['offline_email_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineEmailHiddenPrefilled" <?php (isset($start_chat_data['offline_email_hidden_prefilled']) && $start_chat_data['offline_email_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="OfflineEmailRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['offline_email_require_option']) && $start_chat_data['offline_email_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['offline_email_require_option']) && $start_chat_data['offline_email_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                    <input type="text" name="OfflineEmailWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['offline_email_width'])) ? print htmlspecialchars($start_chat_data['offline_email_width']) : ''?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                <input type="text" name="OfflineEmailPriority" class="form-control form-control-sm" placeholder="20" value="<?php (isset($start_chat_data['offline_email_priority'])) ? print htmlspecialchars($start_chat_data['offline_email_priority']) : print '20'?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Field can be prefilled if this condition is met')?></label>
                                <input type="text" name="off_email_cond" class="form-control form-control-sm" placeholder="is_verified" value="<?php (isset($start_chat_data['off_email_cond'])) ? print htmlspecialchars($start_chat_data['off_email_cond']) : print ''?>">
                            </div>
                        </div>

					</fieldset>
				</div>
			</div>
			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Message');?></legend>

						<label><input type="checkbox" value="on" name="OfflineMessageVisibleInPopup" <?php (isset($start_chat_data['offline_message_visible_in_popup']) && $start_chat_data['offline_message_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineMessageVisibleInPageWidget" <?php (isset($start_chat_data['offline_message_visible_in_page_widget']) && $start_chat_data['offline_message_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineMessageHidden" <?php (isset($start_chat_data['offline_message_hidden']) && $start_chat_data['offline_message_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflineMessageHiddenPrefilled" <?php (isset($start_chat_data['offline_message_hidden_prefilled']) && $start_chat_data['offline_message_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-6">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                <select class="form-control form-control-sm" name="OfflineMessageRequireOption">
                                    <option value="required" <?php (isset($start_chat_data['offline_message_require_option']) && $start_chat_data['offline_message_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                    <option value="optional" <?php (isset($start_chat_data['offline_message_require_option']) && $start_chat_data['offline_message_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                </select>
                            </div>

                            <div class="col-6">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                <input type="text" name="OfflineMessagePriority" class="form-control form-control-sm" placeholder="40" value="<?php (isset($start_chat_data['offline_message_priority'])) ? print htmlspecialchars($start_chat_data['offline_message_priority']) : print '40'?>">
                            </div>
                        </div>

					</fieldset>
				</div>
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Phone');?></legend>

						<label><input type="checkbox" value="on" name="OfflinePhoneVisibleInPopup" <?php (isset($start_chat_data['offline_phone_visible_in_popup']) && $start_chat_data['offline_phone_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflinePhoneVisibleInPageWidget" <?php (isset($start_chat_data['offline_phone_visible_in_page_widget']) && $start_chat_data['offline_phone_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflinePhoneHidden" <?php (isset($start_chat_data['offline_phone_hidden']) && $start_chat_data['offline_phone_hidden'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is invisible but prefilled data is collected');?></label><br />
                        <label><input type="checkbox" value="on" name="OfflinePhoneHiddenPrefilled" <?php (isset($start_chat_data['offline_phone_hidden_prefilled']) && $start_chat_data['offline_phone_hidden_prefilled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide if prefilled');?></label><br />

                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is');?></label>
                                    <select class="form-control form-control-sm" name="OfflinePhoneRequireOption">
                                        <option value="required" <?php (isset($start_chat_data['offline_phone_require_option']) && $start_chat_data['offline_phone_require_option'] == 'required') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Required');?></option>
                                        <option value="optional" <?php (isset($start_chat_data['offline_phone_require_option']) && $start_chat_data['offline_phone_require_option'] == 'optional') ? print 'selected="selected"' : ''?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Optional');?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Column width, 1-12')?></label>
                                <input type="text" name="OfflinePhoneWidth" class="form-control form-control-sm" placeholder="6" value="<?php (isset($start_chat_data['offline_phone_width'])) ? print htmlspecialchars($start_chat_data['offline_phone_width']) : ''?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                                <input type="text" name="OfflinePhonePriority" class="form-control form-control-sm" placeholder="30" value="<?php (isset($start_chat_data['offline_phone_priority'])) ? print htmlspecialchars($start_chat_data['offline_phone_priority']) : print '30'?>">
                            </div>
                            <div class="col-4">
                                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Field can be prefilled if this condition is met')?></label>
                                <input type="text" name="off_phone_cond" class="form-control form-control-sm" placeholder="is_verified" value="<?php (isset($start_chat_data['off_phone_cond'])) ? print htmlspecialchars($start_chat_data['off_phone_cond']) : print ''?>">
                            </div>
                        </div>

					</fieldset>
				</div>
			</div>
			<div class="row">
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Terms of service acceptance checkbox');?></legend>
						<label><input type="checkbox" value="on" name="OfflineTOSVisibleInPopup" <?php (isset($start_chat_data['offline_tos_visible_in_popup']) && $start_chat_data['offline_tos_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br /> <label><input type="checkbox" value="on" name="OfflineTOSVisibleInPageWidget" <?php (isset($start_chat_data['offline_tos_visible_in_page_widget']) && $start_chat_data['offline_tos_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
						<label><input type="checkbox" value="on" name="TOSCheckByDefaultOffline" <?php (isset($start_chat_data['tos_checked_offline']) && $start_chat_data['tos_checked_offline'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Checked by default');?></label><br />
					</fieldset>
                    <div class="form-group">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                        <input type="text" name="OfflineTOSPriority" class="form-control form-control-sm" placeholder="60" value="<?php (isset($start_chat_data['offline_tos_priority'])) ? print htmlspecialchars($start_chat_data['offline_tos_priority']) : print '60'?>">
                    </div>
				</div>
				<div class="col-md-6">
					<fieldset>
						<legend><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Allow to attach a file');?></legend>
						<label><input type="checkbox" value="on" name="OfflineFileVisibleInPopup" <?php (isset($start_chat_data['offline_file_visible_in_popup']) && $start_chat_data['offline_file_visible_in_popup'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the popup');?></label><br /> <label><input type="checkbox" value="on" name="OfflineFileVisibleInPageWidget" <?php (isset($start_chat_data['offline_file_visible_in_page_widget']) && $start_chat_data['offline_file_visible_in_page_widget'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','This field is visible in the page widget');?></label><br />
					</fieldset>
                    <div class="form-group">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Priority')?></label>
                        <input type="text" name="OfflineFilePriority" class="form-control form-control-sm" placeholder="50" value="<?php (isset($start_chat_data['offline_file_priority'])) ? print htmlspecialchars($start_chat_data['offline_file_priority']) : print '50'?>">
                    </div>
				</div>
			</div>
		</div>
		<div role="tabpanel" class="tab-pane pt-2" id="panel3">

            <div class="bg-light p-2 border mb-2">
                <h4 class="fs16"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Deprecated - Migrated to Widget Theme');?></h4>
                
                <label><input disabled type="checkbox" value="on" name="ShowOperatorProfile" <?php (isset($start_chat_data['show_operator_profile']) && $start_chat_data['show_operator_profile'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Show operator profile above input fields');?></label>
                
                <br />
                <label><input disabled type="checkbox" value="on" name="HideMessageLabel" <?php (isset($start_chat_data['hide_message_label']) && $start_chat_data['hide_message_label'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide message label');?></label>
                
                <br />
                <label><input disabled type="checkbox" value="on" name="ShowMessagesBox" <?php (isset($start_chat_data['show_messages_box']) && $start_chat_data['show_messages_box'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Show messages box above input fields, useful for UX combinations.');?></label>

                <br />
                <label><input disabled type="checkbox" value="on" name="HideStartButton" <?php (isset($start_chat_data['hide_start_button']) && $start_chat_data['hide_start_button'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Hide start chat button. Useful if in the theme you choose bot and trigger with a buttons.');?></label>

                <br />
                <label><input disabled type="checkbox" value="on" name="NoProfileBorder" <?php (isset($start_chat_data['np_border']) && $start_chat_data['np_border'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','No border under a profile');?></label>

                <div class="form-group">
                    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Initial user message height in pixels');?></label> <input disabled class="form-control" type="text" name="UserMessageHeight" value="<?php (isset($start_chat_data['user_msg_height'])) ? print htmlspecialchars($start_chat_data['user_msg_height']) : ''?>" />
                </div>

            </div>
         
			<label><input type="checkbox" value="on" name="LazyLoad" <?php (isset($start_chat_data['lazy_load']) && $start_chat_data['lazy_load'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Lazy load widget content. Widget content will be loaded only if visitor clicks a status icon.');?></label>

            <h4><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Department settings')?></h4>

            <label><input type="checkbox" value="on" name="RequiresPrefilledDepartment" <?php (isset($start_chat_data['requires_dep']) && $start_chat_data['requires_dep'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Requires pre-filled department');?></label>
            <br/>
            <label><input type="checkbox" value="on" name="RequireLockForPassedDepartment" <?php (isset($start_chat_data['requires_dep_lock']) && $start_chat_data['requires_dep_lock'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','User can not change passed department.');?></label>

            <h4><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Custom JS attributes')?></h4>

            <div class="form-group">
                <label><input type="checkbox" value="on" name="CustomAttrEnabled" <?php (isset($start_chat_data['custom_attr_enabled']) && $start_chat_data['custom_attr_enabled'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Enable custom variables passing (LHCChatOptions.attr)');?></label>
                <p class="small text-muted mb-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Unchecked - all attributes passed by LHCChatOptions.attr are ignored. Checked and list below is empty - any attribute is accepted. Checked and list is not empty - only listed attributes are accepted.');?></p>
                <label class="d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Allowed attribute names, one per line. Case insensitive.');?></label>
                <textarea class="form-control form-control-sm" rows="3" name="CustomAttrAllowed" placeholder="Bet ID"><?php (isset($start_chat_data['custom_attr_allowed'])) ? print htmlspecialchars($start_chat_data['custom_attr_allowed']) : ''?></textarea>
                <p class="small text-muted mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Fields defined in this form (attr_prefill_admin) and Chat variables (jsvar) are always limited to the ones defined in back office.');?></p>
            </div>

            <div class="form-group">
                <label class="d-block"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Widget arguments which have to be passed encrypted (LHC_API.args)');?></label>
                <?php $protectedArgsSelected = (isset($start_chat_data['protected_args']) && is_array($start_chat_data['protected_args'])) ? $start_chat_data['protected_args'] : array(); ?>
                <?php foreach (erLhcoreClassChatValidator::getProtectableWidgetArguments() as $protectableArg) : ?>
                    <label class="me-3"><input type="checkbox" name="ProtectedArgs[]" value="<?php echo htmlspecialchars($protectableArg)?>" <?php in_array($protectableArg, $protectedArgsSelected, true) ? print 'checked="checked"' : ''?> /> <?php echo htmlspecialchars($protectableArg)?></label>
                <?php endforeach; ?>
                <p class="small text-muted mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Checked arguments are accepted only if they are encrypted with AES-256-GCM (v2), have an expiration time (__varex) and are bound to the argument name (use argument name as variable identifier, e.g. priority). Plain or invalid values are ignored. Use the test tool below to generate a value.');?><br><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','ignore_bot - encrypt value 1.');?><br><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','trigger_args - encrypt every value separately with its own name as variable identifier, e.g. the value of {message_invisible_1} with message_invisible_1.');?></p>
            </div>

            <h4><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Encryption')?></h4>

            <div class="row">
                <div class="col-4">
                    <div class="form-group">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Encryption key, min length 40');?></label>
                        <?php $encryptionKeyIsSet = isset($start_chat_data['custom_fields_encryption']) && $start_chat_data['custom_fields_encryption'] != ''; ?>
                        <div class="input-group">
                            <input class="form-control" type="password" autocomplete="new-password" id="encryption-key" name="CustomFieldsEncryption" value="" placeholder="<?php if ($encryptionKeyIsSet) : ?><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Key is set. Leave empty to keep the current key.');?><?php endif; ?>" />
                            <button class="btn btn-outline-secondary" type="button" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Show/hide');?>" onclick="var i=document.getElementById('encryption-key');var s=i.type==='password';i.type=s?'text':'password';this.querySelector('.material-icons').textContent=s?'visibility_off':'visibility';"><span class="material-icons me-0">visibility</span></button>
                        </div>
                        <?php if ($encryptionKeyIsSet) : ?>
                        <label class="mt-2 small d-block"><input type="checkbox" value="on" name="CustomFieldsEncryptionRemove" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Remove encryption key');?></label>
                        <?php endif; ?>
                        <label class="mt-2 small"><input type="checkbox" value="on" id="custom-fields-require-auth-enc" name="CustomFieldsRequireAuthEnc" <?php (isset($start_chat_data['custom_fields_require_auth_enc']) && $start_chat_data['custom_fields_require_auth_enc'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Require AES-256-GCM (v2) for custom/legacy encrypted fields');?></label>
                    </div>
                </div>
                <div class="col-8">
                    <div class="form-group">
                        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Test encrypt/decrypt');?></label>
                        <div class="input-group mb-2">
                            <input type="text" class="form-control" id="encrypted-val" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Encrypted text or text to encrypt');?>" aria-describedby="basic-addon2">
                            <input type="text" class="form-control" id="encrypted-aad" list="encrypted-aad-list" autocomplete="off" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Variable identifier (optional key binding)');?>" aria-describedby="basic-addon2">
                            <datalist id="encrypted-aad-list">
                                <?php
                                $chatVarsFilter = array('limit' => false, 'sort' => 'var_identifier ASC');
                                if (isset($start_chat_item) && $start_chat_item instanceof erLhcoreClassModelChatStartSettings) {
                                    $allowedDepIds = array(0);
                                    if ($start_chat_item->department_id > 0) {
                                        $allowedDepIds[] = (int)$start_chat_item->department_id;
                                    }
                                    foreach ($start_chat_item->dep_ids_array as $depIdItem) {
                                        if ((int)$depIdItem > 0) {
                                            $allowedDepIds[] = (int)$depIdItem;
                                        }
                                    }
                                    $chatVarsFilter['filterin'] = array('dep_id' => array_unique($allowedDepIds));
                                }
                                $seenAadIdentifiers = array();
                                foreach (erLhAbstractModelChatVariable::getList($chatVarsFilter) as $chatVarItem) :
                                    if ($chatVarItem->var_identifier != '' && !isset($seenAadIdentifiers[$chatVarItem->var_identifier])) :
                                        $seenAadIdentifiers[$chatVarItem->var_identifier] = true;
                                ?>
                                    <option value="<?php echo htmlspecialchars($chatVarItem->var_identifier)?>" data-js-var="<?php echo htmlspecialchars($chatVarItem->js_variable)?>" data-require-auth="<?php echo (int)$chatVarItem->require_auth_enc?>" data-require-varexp="<?php echo (int)$chatVarItem->require_varexp?>" data-require-key-binding="<?php echo (int)$chatVarItem->require_key_binding?>"><?php echo htmlspecialchars($chatVarItem->var_name)?></option>
                                <?php endif; endforeach; ?>
                                <?php foreach (erLhcoreClassChatValidator::getProtectableWidgetArguments() as $protectableArg) : if ($protectableArg == 'trigger_args') : ?>
                                    <?php // Every trigger argument value is bound to its own slot name ?>
                                    <?php for ($triggerArgSlot = 1; $triggerArgSlot <= 10; $triggerArgSlot++) : ?>
                                    <option value="message_invisible_<?php echo $triggerArgSlot?>" data-js-var="" data-require-auth="1" data-require-varexp="1" data-require-key-binding="1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Widget argument');?> - trigger_args {message_invisible_<?php echo $triggerArgSlot?>}</option>
                                    <?php endfor; ?>
                                <?php elseif (!isset($seenAadIdentifiers[$protectableArg])) : ?>
                                    <option value="<?php echo htmlspecialchars($protectableArg)?>" data-js-var="" data-require-auth="1" data-require-varexp="1" data-require-key-binding="1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Widget argument');?> - <?php echo htmlspecialchars($protectableArg)?></option>
                                <?php endif; endforeach; ?>
                            </datalist>
                            <input type="number" min="0" class="form-control" id="encrypted-ttl" style="max-width: 160px;" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','TTL sec (__varex)');?>" aria-describedby="basic-addon2">
                            <select class="form-select" id="encrypted-mode" style="max-width: 190px;">
                                <option value="v2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','AES-256-GCM (v2)');?></option>
                                <option value="legacy"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Legacy AES-256-CBC');?></option>
                            </select>
                        </div>
                        <div class="input-group mb-2">
                            <button id="decrypt-action" class="btn btn-outline-secondary border-secondary-control" type="button"><span class="material-icons">key</span><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Decrypt');?></button>
                            <button id="encrypt-action" class="btn btn-outline-secondary border-secondary-control" type="button"><span class="material-icons">encrypted</span><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Encrypt');?></button>
                            <input type="text" readonly="readonly" id="encrypted-output" class="form-control bg-light" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Result');?>..." aria-describedby="basic-addon2">
                        </div>
                        <div class="small text-muted">
                            <label class="me-3"><input type="checkbox" id="test-require-authenticated-encryption" <?php (isset($start_chat_data['custom_fields_require_auth_enc']) && $start_chat_data['custom_fields_require_auth_enc'] == true) ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Test: Require AES-256-GCM (v2)');?></label>
                            <label class="me-3"><input type="checkbox" id="test-require-varexp" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Test: Require __varex');?></label>
                            <label><input type="checkbox" id="test-require-key-binding" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Test: Require key binding');?></label>
                        </div>
                        <div id="encrypted-php-code-wrap" class="mt-2 d-none">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="small fw-bold mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','PHP code example');?></label>
                                <button type="button" id="copy-encrypted-php-code" class="btn btn-xs btn-outline-secondary"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchatformsettings','Copy');?></button>
                            </div>
                            <textarea readonly="readonly" id="encrypted-php-code" class="form-control form-control-sm font-monospace bg-light" rows="4"></textarea>
                        </div>
                        <script>
                            (function(){
                                $('#encrypted-aad').on('change input', function(){
                                    var val = $(this).val();
                                    var match = $('#encrypted-aad-list option').filter(function(){
                                        return $(this).val() === val;
                                    }).first();
                                    if (match.length) {
                                        $('#test-require-authenticated-encryption').prop('checked', match.attr('data-require-auth') === '1');
                                        $('#test-require-varexp').prop('checked', match.attr('data-require-varexp') === '1');
                                        $('#test-require-key-binding').prop('checked', match.attr('data-require-key-binding') === '1');
                                    }
                                });

                                $('#copy-encrypted-php-code').click(function(){
                                    var el = document.getElementById('encrypted-php-code');
                                    if (navigator.clipboard && navigator.clipboard.writeText) {
                                        navigator.clipboard.writeText(el.value);
                                    } else {
                                        el.select();
                                        document.execCommand('copy');
                                    }
                                });

                                $('#decrypt-action, #encrypt-action').click(function(){
                                    var operation = $(this).attr('id').split('-')[0]; // 'decrypt' or 'encrypt'
                                    var aadVal = $('#encrypted-aad').val();
                                    var match = $('#encrypted-aad-list option').filter(function(){
                                        return $(this).val() === aadVal;
                                    }).first();
                                    var jsVarName = match.length ? match.attr('data-js-var') : '';

                                    $.post(WWW_DIR_JAVASCRIPT + 'chatsettings/testencryption', {
                                        'op': operation,
                                        'format': 'json',
                                        'key': $('#encryption-key').val(),
                                        'settings_id': <?php echo isset($start_chat_item) ? ($start_chat_item->id > 0 ? (int)$start_chat_item->id : -1) : 0?>,
                                        'val': $('#encrypted-val').val(),
                                        'aad': aadVal,
                                        'js_var': jsVarName,
                                        'ttl': $('#encrypted-ttl').val(),
                                        'mode': $('#encrypted-mode').val(),
                                        'require_auth': $('#test-require-authenticated-encryption').is(':checked') ? 1 : 0,
                                        'require_varexp': $('#test-require-varexp').is(':checked') ? 1 : 0,
                                        'require_key_binding': $('#test-require-key-binding').is(':checked') ? 1 : 0
                                    }, function(data){
                                        $('#encrypted-output').val(data.result);
                                        if (data.php_code) {
                                            var lineCount = data.php_code.split("\n").length;
                                            $('#encrypted-php-code').attr('rows', Math.max(3, Math.min(lineCount, 10))).val(data.php_code);
                                            $('#encrypted-php-code-wrap').removeClass('d-none');
                                        }
                                    }, 'json');
                                });
                            })();
                        </script>
                    </div>
                </div>
            </div>
		</div>
		
		<div role="tabpanel" class="tab-pane pt-2" id="customfields">
            <?php include(erLhcoreClassDesign::designtpl('lhchat/startchatformsettings/custom_fields.tpl.php'));?>
		</div>

		<div role="tabpanel" class="tab-pane pt-2" id="urlfields">
            <?php include(erLhcoreClassDesign::designtpl('lhchat/startchatformsettings/url_fields.tpl.php'));?>
		</div>
        
		<div role="tabpanel" class="tab-pane pt-2" id="prechat">
            <?php include(erLhcoreClassDesign::designtpl('lhchat/startchatformsettings/prechat.tpl.php'));?>
		</div>

        <div role="tabpanel" class="tab-pane" id="prechatconditions">
            <?php include(erLhcoreClassDesign::designtpl('lhchat/startchatformsettings/prechatconditions.tpl.php'));?>
        </div>


	</div>
</div>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/component_guard.tpl.php'));?>
