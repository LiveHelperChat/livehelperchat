<h1 class="attr-header"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Audit Configuration')?></h1>

<form action="" method="post" ng-non-bindable>

    <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

    <?php if (isset($updated) && $updated == 'done') : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Settings updated'); ?>
        <?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
    <?php endif; ?>

    <div class="form-group">
        <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','How many days keep log?')?></label>
        <input type="text" class="form-control" name="days_log" value="<?php isset($audit_options['days_log']) ? print $audit_options['days_log'] : print '90'?>" />
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_js" <?php if (isset($audit_options['log_js']) && $audit_options['log_js'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log javascript errors')?></label>
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_routing" <?php if (isset($audit_options['log_routing']) && $audit_options['log_routing'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log applied routing/chat priority rules')?></label>
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_block" <?php if (isset($audit_options['log_block']) && $audit_options['log_block'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log applied blocks')?></label>
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_user" <?php if (isset($audit_options['log_user']) && $audit_options['log_user'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log users changes')?></label>
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_files" <?php if (isset($audit_options['log_files']) && $audit_options['log_files'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log failed files uploads')?></label>
    </div>

    <div class="form-group">
        <label><input type="checkbox" name="log_custom_reply" <?php if (isset($audit_options['log_custom_reply']) && $audit_options['log_custom_reply'] == true) : ?>checked<?php endif;?> value="on" /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','Log if operator uses not defined mailbox for reply to e-mail.')?></label>
    </div>

    <h5><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('audit/options','What objects changes log?')?></h5>
    <?php $objectsLog = array(
        array('class' => 'AutoResponder' ,'name' => 'Auto Responder'),
        array('class' => 'CannedMsg' ,'name' => 'Canned Message'),
        array('class' => 'CannedMsgReplace' ,'name' => 'Replaceable variable'),
        array('class' => 'Subject' ,'name' => 'Subject'),
        array('class' => 'Departament' ,'name' => 'Department'),
        array('class' => 'ChatConfig' ,'name' => 'Chat configuration'),
        array('class' => 'erLhcoreClassModelRole' ,'name' => 'Role changes'),
        array('class' => 'erLhcoreClassModelGroup' ,'name' => 'Group changes'),
        array('class' => 'ChatFileReveal' ,'name' => 'Chat file reveal'),
        array('class' => 'MailconvMessageFileReveal' ,'name' => 'Mail message file reveal'),
    );
    ?>

    <div class="row">
    <?php foreach ($objectsLog as $objectToLog) : ?>
        <div class="col-3"><label><input <?php if (isset($audit_options['log_objects']) && in_array($objectToLog['class'],$audit_options['log_objects'])) :?>checked="checked"<?php endif;?> type="checkbox" name="log_objects[]" value="<?php echo $objectToLog['class']?>"> <?php echo htmlspecialchars($objectToLog['name'])?></label></div>
    <?php endforeach; ?>
    </div>

    <input type="submit" class="btn btn-sm btn-secondary" name="StoreOptions" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />&nbsp;<input type="submit" class="btn btn-secondary btn-sm" name="ReloadOperatorsBackOffice" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Reload back office for operators. Requires NodeJS'); ?>" />

</form>

<hr>

<h4>Folders permissions</h4>
<div class="row pb-3">
 
        <div class="col-3">
            <span>I can write to "cache/cacheconfig" directory</span>
            <?php echo is_writable("cache/cacheconfig") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "cache/translations" directory</span>
            <?php echo is_writable("cache/translations") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "cache/userinfo" directory</span>
            <?php echo is_writable("cache/userinfo") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "cache/compiledtemplates" directory</span>
            <?php echo is_writable("cache/compiledtemplates") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "settings/" directory</span>
            <?php echo is_writable("settings/") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storage" directory</span>
            <?php echo is_writable("var/storage") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/userphoto" directory</span>
            <?php echo is_writable("var/userphoto") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storageform" directory</span>
            <?php echo is_writable("var/storageform") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storageadmintheme" directory</span>
            <?php echo is_writable("var/storageadmintheme") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/botphoto" directory</span>
            <?php echo is_writable("var/botphoto") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/bottrphoto" directory</span>
            <?php echo is_writable("var/bottrphoto") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storageinvitation" directory</span>
            <?php echo is_writable("var/storageinvitation") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storagedocshare" directory</span>
            <?php echo is_writable("var/storagedocshare") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/storagetheme" directory</span>
            <?php echo is_writable("var/storagetheme") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
        <div class="col-3">
            <span>I can write to "var/tmpfiles" directory</span>
            <?php echo is_writable("var/tmpfiles") ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'?>
        </div>
  
</div>

<h4>Time Zone</h4>

<ul>
<li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','These hours will be using');?> <b><?php print date_default_timezone_get()?></b> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','time zone');?> <b>[<?php echo (new DateTime('now', new DateTimeZone(date_default_timezone_get())))->format('Y-m-d H:i:s') ?>]</b></li>
<li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Time in database server');?> <b>[<?php
        $db = ezcDbInstance::get();
        $stmt = $db->prepare("SELECT NOW()");
        $stmt->execute();
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        echo $data['now()'];
        ?>]</b></li>
<li><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Time zone used for the visitor will be');?> <b>[<?php
        if (erConfigClassLhConfig::getInstance()->getSetting('site','time_zone', false) != '') : ?>
            <?php echo erConfigClassLhConfig::getInstance()->getSetting('site','time_zone', false).' ' . (new DateTime('now', new DateTimeZone(erConfigClassLhConfig::getInstance()->getSetting('site','time_zone', false))))->format('Y-m-d H:i:s')?>
        <?php else : ?>
            <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit', 'Server default timezone.')?> <?php echo (new DateTime('now', new DateTimeZone(date_default_timezone_get())))->format('Y-m-d H:i:s')?>
            <span class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','If you have set your time zone in account. Make sure you set it in default settings file also.');?></span>
        <?php endif; ?>
        ]</b></li>
        <li>Sever Unix Timestamp: <?php echo time();?></li>
        <li>User Timestamp: <b><script>document.write(Math.round((new Date()).getTime()/1000));</script></b></li>
        <li>Your public IP address: <b><?php echo erLhcoreClassIPDetect::getIP()?></b></li>
</ul>

<?php if (!class_exists('erLhcoreClassInstance') && erLhcoreClassUser::instance()->hasAccessTo('lhaudit','see_system')) : ?>
<?php
$exposeEnvConfig = erConfigClassLhConfig::getInstance()->getSetting('site', 'expose_env', false);
$exposeEnvIps = is_array($exposeEnvConfig) ? $exposeEnvConfig : (is_string($exposeEnvConfig) && trim($exposeEnvConfig) !== '' ? explode(',', $exposeEnvConfig) : array());
$exposeEnvIps = array_filter(array_map('trim', $exposeEnvIps), function ($ip) { return $ip !== ''; });
$exposeEnv = !empty($exposeEnvIps) && erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(), $exposeEnvIps);
?>

<?php if ($exposeEnv) : ?>
<hr>

<h4>Database variables</h4>

<?php
$db = ezcDbInstance::get();
$rows = [];
try {
    $stmt = $db->prepare('SHOW variables');
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo '<div class="text-danger">' . $e->getMessage() . '</div>';
}
?>

<b>Important variables</b>
<ul>
    <li>thread_pool_size - how many threads there are for database</li>
    <li>innodb_buffer_pool_size - database pool size</li>
    <li>Database connection took - <?php echo erLhcoreClassLazyDatabaseConfiguration::$connectionTime !== null ? '<b>' . round(erLhcoreClassLazyDatabaseConfiguration::$connectionTime * 1000, 2) . ' ms</b>' : '<span class="text-muted">already connected (cached)</span>'; ?></li>
    <li>Time taken to render till this moment - <b><?php echo round((microtime(true) - erLhcoreClassLazyDatabaseConfiguration::$connectionStartTime) * 1000, 2)?> ms</b></li>
</ul>

<div class="mx550">

<table class="table table-sm table-hover">
    <tr>
        <th width="1%">Variables</th>
        <th>Value</th>
    </tr>
    <?php foreach ($rows as $row) : ?>
        <tr>
            <td><?php echo htmlspecialchars($row['variable_name'])?></td>
            <td><span class="d-inline-block text-truncate" style="max-width: 500px;"><?php echo htmlspecialchars($row['value'])?></span></td>
        </tr>
    <?php endforeach;?>
</table>

</div>
<?php endif; ?>

<hr>

<h4>Running queries</h4>

<?php
$db = ezcDbInstance::get();
$rows = [];
try {
    $stmt = $db->prepare('SHOW FULL PROCESSLIST');
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo '<div class="text-danger">' . $e->getMessage() . '</div>';
}

?>

<table class="table table-sm table-hover table-xs" ng-non-bindable>
    <tr>
        <th>Id</th>
        <th>User</th>
        <th>Host</th>
        <th>db</th>
        <th>Command</th>
        <th>Time</th>
        <th>State</th>
        <th>Info</th>
        <th>Progress</th>
        <th>&nbsp;</th>
    </tr>
    <?php foreach ($rows as $row) : ?>
    <tr>
        <td><?php echo htmlspecialchars($row['id'])?></td>
        <td><?php echo htmlspecialchars((string)$row['user'])?></td>
        <td><?php echo htmlspecialchars((string)$row['host'])?></td>
        <td><?php echo htmlspecialchars((string)$row['db'])?></td>
        <td><?php echo htmlspecialchars((string)$row['command'])?></td>
        <td><?php echo htmlspecialchars((string)$row['time'])?></td>
        <td><?php echo htmlspecialchars((string)$row['state'])?></td>
        <td><?php echo htmlspecialchars((string)$row['info'])?></td>
        <td><?php echo htmlspecialchars(isset($row['progress']) ? (string)$row['progress'] : '');?></td>
        <td><a class="btn btn-danger btn-xs csfr-required csfr-post" data-trans="delete_confirm" href="<?php echo erLhcoreClassDesign::baseurl('audit/configuration')?>/(action)/kill/(id)/<?php echo htmlspecialchars($row['id'])?>">Kill</a></td>
    </tr>
    <?php endforeach; ?>
</table>

<?php include(erLhcoreClassDesign::designtpl('lhkernel/secure_links.tpl.php')); ?>

<h4>System load</h4>

<?php $sysLoad = sys_getloadavg(); ?>
<div class="row">
    <div class="col-6">
        <ul>
            <li>1 min - <?php echo $sysLoad[0] ?></li>
            <li>5 min - <?php echo $sysLoad[1] ?></li>
            <li>15 min - <?php echo $sysLoad[2] ?></li>
        </ul>
    </div>
</div>

<?php if ($exposeEnv) : ?>
<h4>Server info</h4>
<ul>
    <li>Server address (SERVER_ADDR) - <b><?php echo isset($_SERVER['SERVER_ADDR']) ? htmlspecialchars($_SERVER['SERVER_ADDR']) : '<span class="text-muted">N/A</span>'; ?></b></li>
    <li>Server name (SERVER_NAME) - <b><?php echo isset($_SERVER['SERVER_NAME']) ? htmlspecialchars($_SERVER['SERVER_NAME']) : '<span class="text-muted">N/A</span>'; ?></b></li>
    <li>Server port (SERVER_PORT) - <b><?php echo isset($_SERVER['SERVER_PORT']) ? htmlspecialchars($_SERVER['SERVER_PORT']) : '<span class="text-muted">N/A</span>'; ?></b></li>
    <li>Server software - <b><?php echo isset($_SERVER['SERVER_SOFTWARE']) ? htmlspecialchars($_SERVER['SERVER_SOFTWARE']) : '<span class="text-muted">N/A</span>'; ?></b></li>
    <li>Server uptime -
        <b><?php
            $uptime = '<span class="text-muted">N/A</span>';
            if (PHP_OS_FAMILY === 'Linux' || PHP_OS_FAMILY === 'BSD') {
                $uptimeRaw = @file_get_contents('/proc/uptime');
                if ($uptimeRaw !== false) {
                    $uptimeSeconds = (int)trim(explode(' ', $uptimeRaw)[0]);
                    $days = floor($uptimeSeconds / 86400);
                    $hours = floor(($uptimeSeconds % 86400) / 3600);
                    $minutes = floor(($uptimeSeconds % 3600) / 60);
                    $uptime = '';
                    if ($days > 0) $uptime .= $days . 'd ';
                    $uptime .= $hours . 'h ' . $minutes . 'm';
                }
            } elseif (PHP_OS_FAMILY === 'Windows') {
                $uptimeRaw = @shell_exec('net statistics workstation 2>nul | find "Statistics since"');
                if ($uptimeRaw !== false && $uptimeRaw !== null) {
                    $uptime = htmlspecialchars(trim($uptimeRaw));
                }
            }
            echo $uptime;
        ?></b>
    </li>
</ul>

<pre style="max-width: 1000px; overflow: auto" ng-non-bindable>
<?php print_r(htmlspecialchars(json_encode($_SERVER, JSON_PRETTY_PRINT)))?>
</pre>
<?php endif; ?>

<h4>Extensions check</h4>
<ul>
    <li>Is the php_curl extension installed - <?php echo extension_loaded ('curl' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the mbstring extension installed - <?php echo extension_loaded ('mbstring' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the php-pdo extension installed - <?php echo extension_loaded ('pdo_mysql' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the gd extension installed - <?php echo extension_loaded ('gd' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the json extension detected - <?php echo function_exists('json_encode') ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the bcmath extension detected - <?php echo extension_loaded('bcmath') ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-warning">No, GEO detection will be disabled</span>'; ?></li>
    <li>Is the php-xml extension detected - <?php echo function_exists('simplexml_load_string') ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-warning">No</span>'; ?></li>
    <li>Is the fileinfo extension detected - <?php echo extension_loaded ('fileinfo' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the ldap extension detected - <?php echo function_exists ('ldap_search' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-warning">No, required only if you use `lhldap` extension</span>'; ?></li>
    <li>Is the imap extension detected - <?php echo extension_loaded ('imap' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the redis or phpiredis extension detected - <?php echo extension_loaded ('phpiredis' ) || extension_loaded('redis') ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the soap extension detected - <?php echo extension_loaded ('soap' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the zlib extension detected - <?php echo extension_loaded ('zlib' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
    <li>Is the zip extension detected - <?php echo extension_loaded ('zip' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?></li>
</ul>

<?php
$logFiles = array(
    'workflow.log' => 'workflow.log',
    'transfer.log' => 'transfer.log',
    'webhook.log' => 'webhook.log',
    'cron_1m.log' => 'cron_1m.log',
    'cron_5m.log' => 'cron_5m.log',
    'cron_6h.log' => 'cron_6h.log',
    'cron_8h.log' => 'cron_8h.log',
    'cron_30m.log' => 'cron_30m.log',
    'cron_7h_7m_daily.log' => 'cron_7h_7m_daily.log',
    'resque.log' => 'resque.log'
);

if (erConfigClassLhConfig::getInstance()->getSetting('site','debug_view', false) === true) {
    $logFiles['default.log'] = 'default.log';
    $logFiles['default.log.1'] = 'default.log.1';
    $logFiles['default.log.2'] = 'default.log.2';
    $logFiles['default.log.3'] = 'default.log.3';
    $logFiles['default.log.4'] = 'default.log.4';
    $logFiles['default.log.5'] = 'default.log.5';
    $logFiles['default_cli.log'] = 'default_cli.log';
    $logFiles['default_cli.log.1'] = 'default_cli.log.1';
    $logFiles['default_cli.log.2'] = 'default_cli.log.2';
    $logFiles['default_cli.log.3'] = 'default_cli.log.3';
    $logFiles['default_cli.log.4'] = 'default_cli.log.4';
    $logFiles['default_cli.log.5'] = 'default_cli.log.5';
}

$availableLogs = array();
foreach ($logFiles as $file => $label) {
    if (file_exists('cache/' . $file)) {
        $availableLogs[$file] = $label;
    }
}

if (!empty($availableLogs)) : ?>
    <h4>Log files</h4>
    <ul class="nav nav-tabs" role="tablist">
        <?php $first = true; foreach ($availableLogs as $file => $label) : $tabId = 'log-'.md5($file); ?>
            <li class="nav-item">
                <a class="nav-link <?php if ($first) { echo 'active'; $first = false; } ?>" data-bs-toggle="tab" href="#<?php echo $tabId?>" role="tab"><?php echo htmlspecialchars($label)?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="tab-content p-3 border border-top-0">
        <?php $first = true; foreach ($availableLogs as $file => $label) : $tabId = 'log-'.md5($file); ?>
            <div class="tab-pane fade <?php if ($first) { echo 'show active'; $first = false; } ?>" id="<?php echo $tabId?>" role="tabpanel">
                <h5><?php echo htmlspecialchars($label)?></h5>
                <?php $logFileSize = (int)@filesize('cache/' . $file); if ($logFileSize > 10 * 1024 * 1024) : ?>
                    <div class="alert alert-warning">File size is <?php echo round($logFileSize / 1024 / 1024, 2)?> MB. It is too big to be displayed.</div>
                <?php else : ?>
                    <textarea rows="20" class="fs12 mb-4 form-control"><?php echo htmlspecialchars((string)file_get_contents('cache/' . $file))?></textarea>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>



<?php if ($exposeEnv) : ?>
<h4>phpinfo</h4>
    <?php

    function embedded_phpinfo()
    {
        ob_start();
        phpinfo();
        $phpinfo = ob_get_contents();
        ob_end_clean();
        $phpinfo = preg_replace('%^.*<body>(.*)</body>.*$%ms', '$1', $phpinfo);
        echo "
        <style type='text/css'>
            #phpinfo {}
            #phpinfo pre {margin: 0; }
            #phpinfo a:link {color: #009; text-decoration: none; background-color: #fff;}
            #phpinfo a:hover {text-decoration: underline;}
            #phpinfo table {border-collapse: collapse; border: 0; width: 934px; box-shadow: 1px 2px 3px #ccc;}
            #phpinfo .center {text-align: left;}
            #phpinfo .center table {margin: 1em auto; text-align: left;}
            #phpinfo .center th {text-align: left !important;}
            #phpinfo td, #phpinfo th {border: 1px solid #666; font-size: 12px; vertical-align: baseline; padding: 4px 5px;}
            #phpinfo h1 {font-size: 150%;text-align: center}
            #phpinfo h2 {font-size: 125%;text-align: center}
            #phpinfo .p {text-align: left;}
            #phpinfo .e {background-color: #ccf; width: 300px; font-weight: bold;}
            #phpinfo .h {background-color: #99c; font-weight: bold;}
            #phpinfo .v {background-color: #ddd; max-width: 300px; overflow-x: auto; word-wrap: break-word;}
            #phpinfo .v i {color: #999;}
            #phpinfo img {float: right; border: 0;}
            #phpinfo hr {width: 934px; background-color: #ccc; border: 0; height: 1px;}
        </style>
        <div id='phpinfo'>
            $phpinfo
        </div>
        ";
    }
    embedded_phpinfo();
    endif;
    endif;
    ?>
