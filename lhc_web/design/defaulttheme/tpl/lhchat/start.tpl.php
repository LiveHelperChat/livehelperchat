<?php if ($leaveamessage === false && $online === false) : ?>
    <?php include(erLhcoreClassDesign::designtpl('lhchat/chat_not_available.tpl.php'));?>
<?php else : ?>
<script>
(function (){

    <?php if (isset($font_size) && $font_size > 0) : ?>
    if (!!window.localStorage && localStorage.setItem) try {
        localStorage.setItem(<?php echo json_encode($app_scope);?>+'_dfs',<?php echo $font_size?>);
    } catch (d) {
    }
    <?php endif; ?>

    var initParams = <?php
        $params = array(
            'mode' => $mode,
            'onlineStatus' => $online,
            'widgetStatus' => true,
            'isMobile' => $isMobile,
            'department' => $department,
            'captcha' => $captcha,
            'theme' => (is_numeric($theme) && $theme > 0 && ($themeObj = erLhAbstractModelWidgetTheme::fetch($theme)) instanceof erLhAbstractModelWidgetTheme ? ($themeObj->alias != '' ? $themeObj->alias : $themeObj->id) : null),
            'domain_lhc' => $domain_lhc,
            'base_url' => erLhcoreClassDesign::baseurldirect(),
            'lang' => erLhcoreClassSystem::instance()->SiteAccess,
            'static_chat' => array(
                'id' => $id,
                'hash' => $hash,
                'vid' => $vid,
            ),
        );

        if ($sound == 1) {
            $params['toggleSound'] = true;
        }

        if ($vars_encrypted === true) {
            $params['vars_encrypted'] = true;
        }

        // Popup opened with do_not_track_url. Do not read opener page location as URLRefer.
        if (erLhcoreClassChatValidator::isDoNotTrackUrl()) {
            $params['do_not_track_url'] = true;
        }

        $params['staticJS']['chunk_js'] = erLhcoreClassDesign::design('js/widgetv2');
        $params['staticJS']['dir'] = erConfigClassLhConfig::getInstance()->getDirLanguage('dir_language');
        $params['staticJS']['cl'] = erConfigClassLhConfig::getInstance()->getDirLanguage('content_language');

        if (isset($prefill)) {
            $params['attr_prefill'] = $prefill;
        }

        if (isset($inv) && $inv != '') {
            $params['proactive'] = array(
                'invitation' => $inv
            );
        }

        // Non numeric values are encrypted arguments. They are decrypted on chat start.
        $popupArgumentValue = function ($value) {
            return is_numeric($value) ? (int)$value : (string)$value;
        };

        if (isset($survey) && $survey != '') {
            $params['survey'] = $popupArgumentValue($survey);
        }

        if (isset($priority) && $priority != '') {
            $params['priority'] = $popupArgumentValue($priority);
        }

        if (isset($operator) && $operator != '') {
            $params['operator'] = $popupArgumentValue($operator);
        }

        if (isset($bot) && $bot != '') {
            $params['bot_id'] = $popupArgumentValue($bot);
        }

        if (isset($trigger) && $trigger != '') {
            $params['trigger_id'] = $popupArgumentValue($trigger);
        }

        if (isset($subject) && $subject != '') {
            $params['subject_id'] = $popupArgumentValue($subject);
        }

        if (isset($custom_fields)) {
            $params['CUSTOM_FIELDS'] = $custom_fields;
        }

        if (isset($jsVars)) {
            $params['jsVars'] = $jsVars;
        }

        if (isset($prefill_admin)) {
            $params['attr_prefill_admin'] = $prefill_admin;
        }
        ?>
        
        <?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/init_params_widget2_js_extension_multiinclude.tpl.php'));?>

        <?php echo json_encode($params); ?>;

    var hash = window.location.hash;
    if (hash != '') {
        var chatParams = hash.replace('#/','').split('/');
        if (typeof chatParams[0] !== 'undefined' && !isNaN(chatParams[0]) && typeof chatParams[1] !== 'undefined' && chatParams[1].length > 20) {
            initParams.static_chat.id = parseInt(chatParams[0]);
            initParams.static_chat.hash = chatParams[1];
        }
    }

    <?php include(erLhcoreClassDesign::designtpl('lhchat/events_tracking.tpl.php'));?>

    window.initializeLHC = "lhc_init:"+JSON.stringify(initParams);
})();
</script>
<?php endif;?>
