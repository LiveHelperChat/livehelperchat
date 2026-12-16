<?php

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class erLhcoreClassNotifications {

    public static $defaultAllowedPushHosts = array(
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        '*.push.services.mozilla.com',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.notify.windows.com',
    );

    public static function getAllowedPushHosts(array $extraHosts = []): array
    {
        $hosts = self::$defaultAllowedPushHosts;

        if (!empty($extraHosts)) {
            $hosts = array_merge($hosts, $extraHosts);
        }

        if (class_exists('erLhcoreClassChatEventDispatcher')) {
            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('notifications.allowed_push_hosts', array('hosts' => & $hosts));
        }

        return array_values(array_unique(array_filter(array_map(function ($host) {
            return strtolower(trim((string)$host));
        }, $hosts))));
    }

    public static function isAllowedPushHost(string $host, array $allowedHosts): bool
    {
        $host = strtolower(trim($host));

        if ($host === '' || strlen($host) > 253) {
            return false;
        }

        // Strict ASCII DNS hostname with at least two labels, no trailing dot, no IP literals
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $host)) {
            return false;
        }

        foreach ($allowedHosts as $pattern) {
            $pattern = strtolower(trim((string)$pattern));
            if ($pattern === '') {
                continue;
            }

            if (strncmp($pattern, '*.', 2) === 0) {
                $suffix = substr($pattern, 1); // includes leading dot
                if (strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix) {
                    return true;
                }
            } elseif ($host === $pattern) {
                return true;
            }
        }

        return false;
    }

    public static function resolveHostIps(string $host): array
    {
        $ips = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ip']) && is_string($record['ip'])) {
                        $ips[] = $record['ip'];
                    } elseif (!empty($record['ipv6']) && is_string($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        if (empty($ips)) {
            $ipv4s = @gethostbynamel($host);
            if (is_array($ipv4s)) {
                foreach ($ipv4s as $ip) {
                    if (is_string($ip)) {
                        $ips[] = $ip;
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    public static function validateEndpointUrl(string $endpoint, bool $resolveDns = true, array $allowedHosts = [], ?callable $dnsResolver = null): array
    {
        if (
            $endpoint === '' ||
            strlen($endpoint) > 2048 ||
            preg_match('/[\x00-\x1F\x7F\s]/', $endpoint) ||
            strpos($endpoint, '\\') !== false
        ) {
            throw new \Exception('Invalid push notification endpoint URL.');
        }

        if (filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            throw new \Exception('Invalid push notification endpoint URL.');
        }

        $urlParts = parse_url($endpoint);

        if (!is_array($urlParts) || !isset($urlParts['scheme'], $urlParts['host'])) {
            throw new \Exception('Invalid push notification endpoint URL.');
        }

        if (strtolower((string)$urlParts['scheme']) !== 'https') {
            throw new \Exception('Push notification endpoint must use HTTPS.');
        }

        if (isset($urlParts['user']) || isset($urlParts['pass'])) {
            throw new \Exception('Push notification endpoint must not contain credentials.');
        }

        if (isset($urlParts['port']) && (int)$urlParts['port'] !== 443) {
            throw new \Exception('Push notification endpoint must use standard HTTPS port 443.');
        }

        $host = strtolower((string)$urlParts['host']);
        $port = 443;

        // Cross-check with PSR-7 Uri parser used by Guzzle to prevent parser differentials
        if (class_exists('\GuzzleHttp\Psr7\Uri')) {
            try {
                $psrUri = new \GuzzleHttp\Psr7\Uri($endpoint);
            } catch (\Throwable $e) {
                throw new \Exception('Invalid push notification endpoint URL.');
            }

            if (
                strtolower($psrUri->getScheme()) !== 'https' ||
                strtolower($psrUri->getHost()) !== $host ||
                $psrUri->getUserInfo() !== '' ||
                ($psrUri->getPort() !== null && (int)$psrUri->getPort() !== 443)
            ) {
                throw new \Exception('Invalid push notification endpoint URL.');
            }
        }

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            throw new \Exception('Push notification endpoint must not use an IP address.');
        }

        $effectiveAllowedHosts = !empty($allowedHosts) ? $allowedHosts : self::getAllowedPushHosts();

        if (!self::isAllowedPushHost($host, $effectiveAllowedHosts)) {
            throw new \Exception('Push notification endpoint host is not allowed.');
        }

        $resolvedIps = [];

        if ($resolveDns) {
            $ips = $dnsResolver !== null ? $dnsResolver($host) : self::resolveHostIps($host);

            if (!is_array($ips) || empty($ips)) {
                throw new \Exception('Push notification endpoint host could not be resolved.');
            }

            foreach ($ips as $ip) {
                if (!is_string($ip) || !erLhcoreClassIPDetect::isPublicIP($ip)) {
                    throw new \Exception('Push notification endpoint resolved to a blocked IP address.');
                }
                $resolvedIps[] = $ip;
            }

            $resolvedIps = array_values(array_unique($resolvedIps));
        }

        return [
            'endpoint' => $endpoint,
            'host' => $host,
            'port' => $port,
            'ips' => $resolvedIps,
        ];
    }

    public static function validateSubscriptionPayload($subscription, bool $resolveDns = true, array $allowedHosts = [], ?callable $dnsResolver = null): array
    {
        if (!is_string($subscription) || trim($subscription) === '') {
            throw new \Exception('Invalid push subscription payload.');
        }

        if (strlen($subscription) > 4096) {
            throw new \Exception('Push subscription payload is too large.');
        }

        $decoded = json_decode($subscription, true);
        if (!is_array($decoded) || !isset($decoded['endpoint']) || !is_string($decoded['endpoint'])) {
            throw new \Exception('Invalid push subscription format.');
        }

        if (isset($decoded['keys'])) {
            if (!is_array($decoded['keys'])) {
                throw new \Exception('Invalid push subscription keys.');
            }
            if (isset($decoded['keys']['p256dh']) && !is_string($decoded['keys']['p256dh'])) {
                throw new \Exception('Invalid push subscription public key.');
            }
            if (isset($decoded['keys']['auth']) && !is_string($decoded['keys']['auth'])) {
                throw new \Exception('Invalid push subscription auth token.');
            }
        }

        if (isset($decoded['publicKey']) && !is_string($decoded['publicKey'])) {
            throw new \Exception('Invalid push subscription public key.');
        }

        if (isset($decoded['authToken']) && !is_string($decoded['authToken'])) {
            throw new \Exception('Invalid push subscription auth token.');
        }

        if (isset($decoded['contentEncoding']) && (!is_string($decoded['contentEncoding']) || !in_array($decoded['contentEncoding'], ['aesgcm', 'aes128gcm'], true))) {
            throw new \Exception('Unsupported push subscription content encoding.');
        }

        $validatedEndpoint = self::validateEndpointUrl($decoded['endpoint'], $resolveDns, $allowedHosts, $dnsResolver);

        return [
            'subscription' => $decoded,
            'endpoint' => $validatedEndpoint,
        ];
    }

    public static function buildWebPushClientOptions(array $validatedEndpoint): array
    {
        $curlOptions = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => 0,
        ];

        if (!empty($validatedEndpoint['ips']) && !empty($validatedEndpoint['host']) && !empty($validatedEndpoint['port'])) {
            $formattedIps = array_map(function ($ip) {
                return strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip;
            }, $validatedEndpoint['ips']);

            $curlOptions[CURLOPT_RESOLVE] = [
                $validatedEndpoint['host'] . ':' . (int)$validatedEndpoint['port'] . ':' . implode(',', $formattedIps)
            ];
        }

        return [
            'allow_redirects' => false,
            'verify' => true,
            'curl' => $curlOptions,
        ];
    }

    public static function getSession()
    {
        if ( !isset( self::$persistentSession ) )
        {
            self::$persistentSession = new ezcPersistentSession(
                ezcDbInstance::get(),
                new ezcPersistentCodeManager( './pos/lhnotifications' )
            );
        }
        return self::$persistentSession;
    }

    public static function validateTestNotification(& $input, $subscriber) {

        $definition = array(
            'chat_id' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1)
            )
        );

        $form = new ezcInputForm( INPUT_POST, $definition );
        $Errors = array();

        if ( !$form->hasValidData( 'chat_id' ) ) {
            $Errors[] =  erTranslationClassLhTranslation::getInstance()->getTranslation('departament/edit','Please enter chat id!');
        } else {
            $input->chat_id = $form->chat_id;
        }

        if (empty($Errors)) {
            try {
                $report = self::sendNotification(erLhcoreClassModelChat::fetch($input->chat_id), $subscriber);

                $endpoint = $report->getRequest()->getUri()->__toString();

                if (!$report->isSuccess()) {
                    $Errors[] = "[x] Message failed to sent for subscription {$endpoint}: {$report->getReason()}";
                }

            } catch (Exception $e) {
                $Errors[] = $e->getMessage();
            }

        }

        return $Errors;
    }
    public static function validateTestNotificationOp(& $input, $subscriber) {

        $definition = array(
            'chat_id' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
            ),
            'test_message' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'url' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            )
        );

        $form = new ezcInputForm( INPUT_POST, $definition );
        $Errors = array();

        if ( $form->hasValidData( 'chat_id' ) ) {
            $input->chat_id = $form->chat_id;
        }

        if ( $form->hasValidData( 'test_message' ) ) {
            $input->test_message = $form->test_message;
        }

        if ( $form->hasValidData( 'url' ) ) {
            $input->url = $form->url;
        }

        if (!($input->chat_id > 0 || $input->test_message != '' )) {
            $Errors[] = "Please enter message or chat ID";
        }

        if (empty($Errors)) {
            try {

                if (is_numeric($input->chat_id) && $input->chat_id > 0) {
                    $report = self::sendNotificationOpChat(erLhcoreClassModelChat::fetch($input->chat_id), $subscriber, ['ignore_active' => true]);
                } else {
                    $report = self::sendNotificationOpMessage($input->test_message, $subscriber, ['ignore_active' => true, 'data' => ['url' => $input->url]]);
                }

                $endpoint = $report->getRequest()->getUri()->__toString();

                if (!$report->isSuccess()) {
                    $Errors[] = "[x] Message failed to sent for subscription {$endpoint}: {$report->getReason()}";
                }

            } catch (Exception $e) {
                $Errors[] = $e->getMessage();
            }

        }

        return $Errors;
    }

    public static function sendNotificationOpChat($item, $subscriber, $paramsExecution = [])
    {
        $validated = self::validateSubscriptionPayload($subscriber->params, true);

        $messages = array_reverse(erLhcoreClassModelmsg::getList(array('limit' => 4, 'sort' => 'id DESC','filter' => array('chat_id' => $item->id))));
        $messagesContent = '';
        foreach ($messages as $msg ) {
            if ($msg->user_id != -1) {
                $messagesContent .= ($msg->user_id == 0 ? htmlspecialchars($item->nick) : htmlspecialchars($msg->name_support)).': '.htmlspecialchars(trim($msg->msg))."\n";
            }
        }

        $subscriptionDestination = Subscription::create($validated['subscription']);

        $nSettings = erLhcoreClassModelChatConfig::fetch('notifications_settings_op');
        $data = (array)$nSettings->data;

        $auth = array(
            'VAPID' => array(
                'subject' => $data['subject'],
                'publicKey' => $data['public_key'],
                'privateKey' =>  $data['private_key'] // in the real world, this would be in a secret file
            ),
        );

        $webPush = new WebPush($auth, [], 30, self::buildWebPushClientOptions($validated['endpoint']));
        $webPush->setAutomaticPadding(2000);

        if ($item->user_id == 0) {
            $title = erTranslationClassLhTranslation::getInstance()->getTranslation('notifications/list','New chat') . ' #' . (string)$item->id .' ['. (string)$item->department .']';
        } else {
            $title = erTranslationClassLhTranslation::getInstance()->getTranslation('notifications/list','Assigned chat') . ' #' . (string)$item->id .' ['. (string)$item->department .']';
        }

        $payload = array(
            'renotify' => $data['renotify'],
            'rinteraction' => $data['require_interaction'],
            'icon' =>  $data['icon'],
            'badge' =>  $data['badge'],
            'tag' => 'lhc_chat_' . $item->id,
            'msg' => trim($messagesContent),
            'title' => $title,
            'data' => array(
                'type' => 'lhc_open_chat',
                'cid' => $item->id,
                'url' => 'https://' . $data['http_host'] . erLhcoreClassDesign::baseurldirect('front/default') . '/(cid)/' . $item->id . '/#!#chat-id-' . $item->id
            )
        );

        $payload = array_merge_recursive($payload, $paramsExecution);

        if (isset($data['vibrate']) && $data['vibrate'] != '') {
            $payload['vibrate'] = explode(',',$data['vibrate']);
        }

        return $webPush->sendOneNotification(
            $subscriptionDestination,
            json_encode($payload),
            ['topic' => 'lhc_chat_' . $item->id, 'TTL' => 5000]
        );
    }

    public static function sendNotificationOpMessage($message, $subscriber, $paramsExecution = [])
    {
        $validated = self::validateSubscriptionPayload($subscriber->params, true);

        $subscriptionDestination = Subscription::create($validated['subscription']);

        $nSettings = erLhcoreClassModelChatConfig::fetch('notifications_settings_op');
        $data = (array)$nSettings->data;

        $auth = array(
            'VAPID' => array(
                'subject' => $data['subject'],
                'publicKey' => $data['public_key'],
                'privateKey' =>  $data['private_key']
            ),
        );

        $webPush = new WebPush($auth, [], 30, self::buildWebPushClientOptions($validated['endpoint']));
        $webPush->setAutomaticPadding(2000);

        $title = erTranslationClassLhTranslation::getInstance()->getTranslation('notifications/index', 'Notification');

        $payload = array(
            'renotify' => $data['renotify'],
            'rinteraction' => $data['require_interaction'],
            'icon' =>  $data['icon'],
            'badge' =>  $data['badge'],
            'tag' => 'lhc_op_' . $subscriber->id . '_' . time(),
            'msg' => trim($message),
            'title' => $title,
            'data' => array(
                'type' => 'lhc_open_url'
            )
        );

        $payload = array_merge_recursive($payload, $paramsExecution);

        if (isset($data['vibrate']) && $data['vibrate'] != '') {
            $payload['vibrate'] = explode(',', $data['vibrate']);
        }

        return $webPush->sendOneNotification(
            $subscriptionDestination,
            json_encode($payload),
            ['topic' => 'lhc_op_' . $subscriber->id . '_' . time(), 'TTL' => 5000]
        );
    }

    public static function validateSubscriber(& $bot) {

        $definition = array(
            'Name' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'Nick' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
        );

        $form = new ezcInputForm( INPUT_POST, $definition );
        $Errors = array();

        if ( !$form->hasValidData( 'Name' ) || $form->Name == '' ) {
            $Errors[] =  erTranslationClassLhTranslation::getInstance()->getTranslation('departament/edit','Please enter bot name!');
        } else {
            $bot->name = $form->Name;
        }

        if ( !$form->hasValidData( 'Nick' ) || $form->Nick == '' ) {
            $Errors[] =  erTranslationClassLhTranslation::getInstance()->getTranslation('departament/edit','Please enter bot nick!');
        } else {
            $bot->nick = $form->Nick;
        }

        return $Errors;
    }

    public static function sendNotification($item, $subscriber)
    {
        $validated = self::validateSubscriptionPayload($subscriber->params, true);

        $messages = array_reverse(erLhcoreClassModelmsg::getList(array('limit' => 4, 'sort' => 'id DESC','filter' => array('chat_id' => $item->id))));
        $messagesContent = '';
        foreach ($messages as $msg ) {
            if ($msg->user_id != -1) {
                $messagesContent .= ($msg->user_id == 0 ? htmlspecialchars($item->nick) : htmlspecialchars($msg->name_support)).': '.htmlspecialchars(trim($msg->msg))."\n";
            }
        }

        $subscriptionDestination = Subscription::create($validated['subscription']);

        $nSettings = erLhcoreClassModelChatConfig::fetch('notifications_settings');
        $data = (array)$nSettings->data;

        $auth = array(
            'VAPID' => array(
                'subject' => $data['subject'],
                'publicKey' => $data['public_key'],
                'privateKey' =>  $data['private_key'] // in the real world, this would be in a secret file
            ),
        );

        $webPush = new WebPush($auth, [], 30, self::buildWebPushClientOptions($validated['endpoint']));
        $webPush->setAutomaticPadding(2000);

        $title = (string)$item->department;

        $themeAppend = '';

        // Set icon from theme if required
        if ($subscriber->theme instanceof erLhAbstractModelWidgetTheme) {

            $notificationConfiguration = $subscriber->theme->notification_configuration_array;

            if (isset($notificationConfiguration['ndomain']) && !empty($notificationConfiguration['ndomain'])) {
                $data['http_host'] = $notificationConfiguration['ndomain'];
            }

            $icon = $subscriber->theme->notification_icon_url;
            if ($icon != '') {
                $data['badge'] = $data['icon'] = (strpos($icon,'http') === false) ? 'https://' . $data['http_host'] . $icon : $icon;
            }

            if (isset($notificationConfiguration['ntitle']) && !empty($notificationConfiguration['ntitle'])) {
                $title = $notificationConfiguration['ntitle'];
            }

            $themeAppend = '/(theme)/' . $subscriber->theme_id;
        }

        $payload = array(
            'renotify' => $data['renotify'],
            'rinteraction' => $data['require_interaction'],
            'icon' =>  $data['icon'],
            'badge' =>  $data['badge'],
            'tag' => 'lhc_chat_' . $item->id,
            'msg' => trim($messagesContent),
            'title' => $title,
            'data' => array(
                'cid' => $item->id,
                'ch' => $item->hash,
                'url' => 'https://' . $data['http_host'] . erLhcoreClassDesign::baseurldirect('notifications/read') . $themeAppend
            )
        );

        if (isset($data['vibrate']) && $data['vibrate'] != '') {
            $payload['vibrate'] = explode(',',$data['vibrate']);
        }

        return $webPush->sendOneNotification(
            $subscriptionDestination,
            json_encode($payload),
            ['topic' => 'lhc_chat_' . $item->id, 'TTL' => 5000]
        );
    }

    public static function informAboutUnreadMessages()
    {
        $items = erLhcoreClassModelChat::getList(array( 'filtergt' => array('last_op_msg_time' => (time() - (3600))), 'filterlt' => array('last_op_msg_time' => (time() - (90))), 'filter' => array('has_unread_op_messages' => 1, 'unread_op_messages_informed' => 0)));

        foreach ($items as $item) {
            $item->has_unread_op_messages = 0;
            $item->unread_op_messages_informed = 1;
            $item->updateThis();
        }

        $stats = array();

        foreach ($items as $item) {

            $subscriber = erLhcoreClassModelNotificationSubscriber::findOne(array('sort' => 'id DESC', 'filter_custom' => array('`chat_id` = ' . (int)$item->id . ($item->online_user_id > 0 ? ' OR `online_user_id` = ' . (int)$item->online_user_id : ''))));

            if ($subscriber instanceof erLhcoreClassModelNotificationSubscriber) {
                try {
                    self::sendNotification($item, $subscriber);
                    $stats[] = $item->id;
                } catch (Exception $e) {
                    $subscriber->last_error = $e->getMessage();
                    $subscriber->saveThis();
                }
            }
        }

        return $stats;
    }

    private static $persistentSession;
    private static $instance = null;
}

?>