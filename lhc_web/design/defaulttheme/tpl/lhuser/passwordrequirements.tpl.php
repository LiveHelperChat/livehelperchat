<h1><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Password requirements')?></h1>

<?php if (isset($errors)) : ?>
    <?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<?php if (isset($updated) && $updated == 'done') : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Settings updated'); ?>
    <?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
<?php endif; ?>

<form ng-non-bindable action="" method="post" autocomplete="off">

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','User has to change password every n days');?></label>
        <input type="number" class="form-control form-control-sm" name="expires_in" value="<?php (isset($password_data['expires_in'])) ? print htmlspecialchars($password_data['expires_in']) : print '' ?>" />
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Disable user automatically if from last login passed X number of days');?></label>
        <input type="number" class="form-control form-control-sm" name="disable_after" value="<?php (isset($password_data['disable_after'])) ? print htmlspecialchars($password_data['disable_after']) : print '' ?>" />
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Force user logout if last login was X hours ago');?></label>
        <input type="number" class="form-control form-control-sm" name="logout_after" value="<?php (isset($password_data['logout_after'])) ? print htmlspecialchars($password_data['logout_after']) : print '' ?>" />
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Maximum number of failed logins before account is disabled.');?></label>
        <input type="number" class="form-control form-control-sm" name="max_attempts" value="<?php (isset($password_data['max_attempts'])) ? print htmlspecialchars($password_data['max_attempts']) : print '' ?>" />
        <p class="text-muted fs13 mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','The account stays disabled until an administrator enables it, so anyone who knows a username can lock that operator out. We recommend IP throttling below instead and leaving this at 0.');?></p>
    </div>

    <h5><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Failed login throttling by IP');?></h5>

    <p class="text-muted fs13"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Blocks password logins and password reset requests from an IP address for a while after too many failed logins, or too many password reset requests, from it. Failed logins and reset requests are counted separately, against the same limit. Failed logins count for any username, and reset requests for any e-mail, including ones that do not exist. It applies to the back office login and password reminder, XML and mobile app logins and REST API username/password logins. The account itself is never disabled. Blocks are listed in Audit, Login history.');?></p>

    <div class="row">
        <div class="col-4">
            <div class="form-group">
                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Failed logins or password reset requests from one IP before it is blocked');?></label>
                <input type="number" min="0" placeholder="10" class="form-control form-control-sm" name="ip_throttle_attempts" value="<?php (isset($password_data['ip_throttle_attempts']) && $password_data['ip_throttle_attempts'] > 0) ? print htmlspecialchars($password_data['ip_throttle_attempts']) : print '' ?>" />
                <p class="text-muted fs13 mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Empty or 0 turns throttling off. Recommended: 10.');?></p>
            </div>
        </div>
        <div class="col-4">
            <div class="form-group">
                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Count failed logins in the last X minutes');?></label>
                <input type="number" min="1" max="1440" placeholder="<?php echo erLhcoreClassModelUserLogin::THROTTLE_DEFAULT_WINDOW?>" class="form-control form-control-sm" name="ip_throttle_window" value="<?php (isset($password_data['ip_throttle_window'])) ? print htmlspecialchars($password_data['ip_throttle_window']) : print '' ?>" />
            </div>
        </div>
        <div class="col-4">
            <div class="form-group">
                <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Block the IP for X minutes');?></label>
                <input type="number" min="1" max="1440" placeholder="<?php echo erLhcoreClassModelUserLogin::THROTTLE_DEFAULT_BLOCK?>" class="form-control form-control-sm" name="ip_throttle_block" value="<?php (isset($password_data['ip_throttle_block'])) ? print htmlspecialchars($password_data['ip_throttle_block']) : print '' ?>" />
            </div>
        </div>
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Never throttle these IP addresses');?></label>
        <input placeholder="10.0.0.0/8, 192.168.1.*" name="ip_throttle_whitelist" type="text" class="form-control form-control-sm" value="<?php echo isset($password_data['ip_throttle_whitelist']) ? htmlspecialchars($password_data['ip_throttle_whitelist']) : '';?>" />
        <p class="text-muted fs13 mb-0"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','For example an office network where many operators share one public IP. Uses the IP formats listed under Login restrictions.');?></p>
    </div>

    <div class="form-group">
        <label><input type="checkbox" class="me-1" value="on" <?php (isset($password_data['generate_manually']) && $password_data['generate_manually'] == 1) ? print 'checked="checked"': print '' ?> name="generate_manually" /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','We should generate password for password reminder');?></label>
    </div>

    <h5><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Login restrictions');?></h5>

    <ul>
        <li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('2fa/admin','Wildcard format')?>:     1.2.3.*</li>
        <li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('2fa/admin','CIDR format')?>:         1.2.3/24  OR  1.2.3.4/255.255.255.0</li>
        <li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('2fa/admin','Start-End IP format')?>: 1.2.3.0-1.2.3.255</li>
        <li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('2fa/admin','Your IP')?>: <span class="badge bg-secondary"><?php echo htmlspecialchars(erLhcoreClassIPDetect::getIP());?></span></li>
    </ul>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Allow to login only from these IP');?></label>
        <input placeholder="191.168.1.*" name="allow_login_from_ip" type="text" class="form-control form-control-sm" value="<?php echo isset($password_data['allow_login_from_ip']) ? htmlspecialchars($password_data['allow_login_from_ip']) : '';?>" />
    </div>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation("users/autologin","To these users id's login IP restrictions does not apply");?></label>
        <input placeholder="1,2" name="bypass_ip_user_id" type="text" class="form-control form-control-sm" value="<?php echo isset($password_data['bypass_ip_user_id']) ? htmlspecialchars($password_data['bypass_ip_user_id']) : '';?>" />
    </div>

    <h5><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Password format requirements');?></h5>
    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Minimal password length');?></label>
        <input type="number" class="form-control form-control-sm" name="length" value="<?php (isset($password_data['length'])) ? print htmlspecialchars($password_data['length']) : print '' ?>" />
    </div>
    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Uppercase letters required');?></label>
        <input type="number" class="form-control form-control-sm" name="uppercase_required" value="<?php (isset($password_data['uppercase_required'])) ? print htmlspecialchars($password_data['uppercase_required']) : print '0' ?>" />
    </div>
    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Lowercase characters required');?></label>
        <input type="number" class="form-control form-control-sm" name="lowercase_required" value="<?php (isset($password_data['lowercase_required'])) ? print htmlspecialchars($password_data['lowercase_required']) : print '0' ?>" />
    </div>
    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Numbers required');?></label>
        <input type="number" class="form-control form-control-sm" name="number_required" value="<?php (isset($password_data['number_required'])) ? print htmlspecialchars($password_data['number_required']) : print '0' ?>" />
    </div>
    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Special characters required');?></label>
        <input type="number" class="form-control form-control-sm" name="special_required" value="<?php (isset($password_data['special_required'])) ? print htmlspecialchars($password_data['special_required']) : print '0' ?>" />
    </div>

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

    <div class="btn-group" role="group" aria-label="...">
        <input type="submit" class="btn btn-secondary" name="StorePasswordSettings" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />
    </div>


</form>