<?php
return array (
    'settings' =>
        array (
            'site' =>
                array (
                    'title' => 'Live helper Chat',
                    'site_admin_email' => '',
                    'locale' => 'en_EN',
                    'theme' => 'defaulttheme',
                    'installed' => false,
                    'secrethash' => '',
                    'debug_output' => false,
                    'log_errors' => false,
                    'debug_view' => false,
                    'expose_env' => '', // Comma separated IPs or IP ranges (e.g. '127.0.0.1,192.168.1.0/24') allowed to view database variables, server info, $_SERVER and phpinfo in audit/configuration
                    'static_version' => 0,
                    'log_slow_request' => false,
                    'templatecache' => false,
                    'templatecompile' => false,
                    'modulecompile' => false,
                    'force_virtual_host' => false,
                    // Works only if force_virtual_host is true. Alternative forms of the same URL e.g. /index.php/site_admin/user/login, only /site_admin/user/login is valid
                    // false - disabled, true - returns 404, 'log' - allows a request and logs it, 'strict_log' - returns 404 and logs it. Logged in audit log (lh_audits), category strict_url
                    'strict_url' => false,
                    'proxy_mode' => false,
                    'trusted_proxies' => [],
                    'proxy_header' => 'HTTP_X_FORWARDED_FOR',
                    'disable_mobile' => false,
                    'disable_rest_api_by_user' => false,
                    'one_login_per_account' => false,
                    'php_session_cookie_name' => '',
                    'time_zone' => 'UTC',
                    'date_format' => 'Y-m-d',
                    'date_hour_format' => 'H:i:s',
                    'date_date_hour_format' => 'Y-m-d H:i:s',
                    'default_site_access' => 'eng',
                    'default_site_access_list' => ['eng'],
                    'default_admin_site_access' => ['site_admin'],
                    'maps_api_key' => false,
                    'default_group' => '',
                    'default_user' => '',
                    'site_address' => '',
                    'allow_iframe' => false,
                    'allow_iframe_domain' => '',
                    'csp' => array(
                        'enabled' => true,
                        'report_only' => false, // false - enforce all, true - all report only, array e.g ['img_src'] - only listed directives are report only
                        'log_violations' => true,
                        'script_src' => "'self' 'unsafe-inline' 'unsafe-eval' https://maps.googleapis.com",
                        'style_src' => "'self' 'unsafe-inline' https://fonts.googleapis.com",
                        'connect_src' => "'self' https://maps.googleapis.com",
                        'worker_src' => "'self' blob:",
                        'img_src' => "'self' data: blob: https://maps.gstatic.com https://maps.googleapis.com",
                        'object_src' => "'none'",
                        'base_uri' => "'self'",
                        'form_action' => "'self'",
                    ),
                    'trusted_host_patterns' => [
                    ],
                    'rest_api_limit' => array(
                        'deny_local' => true,
                        'allow_host' => [
                            // E.g '127.0.0.1' (any port) or '127.0.0.1:990' (that port only)
                        ]
                    ),
                    'extensions' =>
                        array (
                            // 0 => 'customstatus',
                        ),
                    'available_site_access' =>
                        array (
                            0 => 'eng',
                            1 => 'lit',
                            2 => 'hrv',
                            3 => 'esp',
                            4 => 'por',
                            5 => 'nld',
                            6 => 'ara',
                            7 => 'ger',
                            8 => 'pol',
                            9 => 'rus',
                            10 => 'ita',
                            11 => 'fre',
                            12 => 'chn',
                            13 => 'cse',
                            14 => 'nor',
                            15 => 'tur',
                            16 => 'vnm',
                            17 => 'idn',
                            18 => 'sve',
                            19 => 'per',
                            20 => 'ell',
                            21 => 'dnk',
                            22 => 'rou',
                            23 => 'bgr',
                            24 => 'tha',
                            25 => 'geo',
                            26 => 'fin',
                            27 => 'alb',
                            28 => 'heb',
                            29 => 'cat',
                            30 => 'hun',
                            31 => 'svk',
                            32 => 'jpn',
                            33 => 'est',
                            34 => 'lav',
                            35 => 'site_admin'
                        ),
                ),
            'default_url' =>
                array (
                    'module' => 'chat',
                    'view' => 'start',
                ),
            'webhooks' =>
                array(
                    'enabled' => false,
                    'worker' => 'http',
                    'single_event' => false
                ),
            'chat' => array(
                'online_timeout' => 300,
                'back_office_sinterval' => 10,
                'chat_message_sinterval' => 3.5,
                'check_for_operator_msg' => 10,
                'new_chat_sound_enabled' => true,
                'new_message_sound_admin_enabled' => true,
                'new_message_sound_user_enabled' => true,
            ),
            'ai' => array(
                'mcp' => false, // External MCP endpoint (aimcp/mcp) allowed or not, by default false. Set to true for all, or IP/CIDR list and/or user IDs (e.g. '127.0.0.1,192.168.1.0/24', [1, 2], or [1, '127.0.0.1'])
                'ai_help' => false, // Built-in AI Help assistant allowed or not, independent of 'mcp', by default false. Set to true for all, or IP/CIDR list and/or user IDs (e.g. '127.0.0.1,192.168.1.0/24', [1, 2], or [1, '127.0.0.1'])
                'run_select_mcp' => false, // true or false (default). true also exposes the read-only DB tools (run_select, list_tables, get_table_schema) on the external MCP endpoint to anyone holding the MCP token. Still requires "Allow read-only database SELECT queries" in MCP Setup.
                'run_select' => false, // Read-only DB tools (run_select, list_tables, get_table_schema) for the built-in AI Help (requires 'ai_help'). By default false. Set to true for all, or IP/CIDR list and/or user IDs (e.g. '127.0.0.1,192.168.1.0/24', [1, 2], '1,127.0.0.1', or ['ips' => ['127.0.0.1'], 'user_ids' => [1]])
            ),
            'memecache' =>
                array (
                    'servers' =>
                        array (
                            0 =>
                                array (
                                    'host' => '127.0.0.1',
                                    'port' => '11211',
                                    'weight' => 1,
                                ),
                        ),
                ),
            'redis' => array (
                'server' => array (
                    'host' => 'localhost',
                    'port' => 6379,
                    'auth' => null,
                    'database' => 0
                )
            ),
            'db' =>
                array (
                    'host' => getenv('LHC_DB_HOST') ?: '',
                    'user' => getenv('LHC_DB_USERNAME') ?: '',
                    'password' => getenv('LHC_DB_PASSWORD') ?: '',
                    'database' => getenv('LHC_DB_DATABASE') ?: '',
                    'port' => getenv('LHC_DB_PORT') ?: 3306,
                    'use_slaves' => false,
                    'tz' => '',// E.g '+02:00',
                    'db_slaves' =>
                        array (
                            0 =>
                                array (
                                    'host' => '',
                                    'user' => '',
                                    'port' => 3306,
                                    'password' => '',
                                    'database' => '',
                                ),
                        ),
                ),
            'site_access_options' =>
                array (
                    'eng' =>
                        array (
                            'locale' => 'en_EN',
                            'content_language' => 'en',
                            'dir_language' => 'ltr',
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                        ),
                    'lit' =>
                        array (
                            'locale' => 'lt_LT',
                            'content_language' => 'lt',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'svk' =>
                        array (
                            'locale' => 'sk_SK',
                            'content_language' => 'sk',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'hrv' =>
                        array (
                            'locale' => 'hr_HR',
                            'content_language' => 'hr',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'esp' =>
                        array (
                            'locale' => 'es_MX',
                            'content_language' => 'es',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'dnk' =>
                        array (
                            'locale' => 'da_DA',
                            'content_language' => 'da',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'por' =>
                        array (
                            'locale' => 'pt_BR',
                            'content_language' => 'pt',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'nld' =>
                        array (
                            'locale' => 'nl_NL',
                            'content_language' => 'nl',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'ara' =>
                        array (
                            'locale' => 'ar_EG',
                            'content_language' => 'ar',
                            'dir_language' => 'rtl',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'ger' =>
                        array (
                            'locale' => 'de_DE',
                            'content_language' => 'de',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'pol' =>
                        array (
                            'locale' => 'pl_PL',
                            'content_language' => 'pl',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'rus' =>
                        array (
                            'locale' => 'ru_RU',
                            'content_language' => 'ru',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'ita' =>
                        array (
                            'locale' => 'it_IT',
                            'content_language' => 'it',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'tur' =>
                        array (
                            'locale' => 'tr_TR',
                            'content_language' => 'tr',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'fre' =>
                        array (
                            'locale' => 'fr_FR',
                            'content_language' => 'fr',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'chn' =>
                        array (
                            'locale' => 'zh_ZH',
                            'content_language' => 'zh',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'cse' =>
                        array (
                            'locale' => 'cs_CS',
                            'content_language' => 'cs',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'nor' =>
                        array (
                            'locale' => 'no_NO',
                            'content_language' => 'no',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'vnm' =>
                        array (
                            'locale' => 'vi_VN',
                            'content_language' => 'vi',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'tha' =>
                        array (
                            'locale' => 'th_TH',
                            'content_language' => 'th',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'idn' =>
                        array (
                            'locale' => 'id_ID',
                            'content_language' => 'in',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'sve' =>
                        array (
                            'locale' => 'sv_SV',
                            'content_language' => 'sv',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'per' =>
                        array (
                            'locale' => 'fa_FA',
                            'content_language' => 'fa',
                            'dir_language' => 'rtl',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'ell' =>
                        array (
                            'locale' => 'el_EL',
                            'content_language' => 'el',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'rou' =>
                        array (
                            'locale' => 'ro_RO',
                            'content_language' => 'ro',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'bgr' =>
                        array (
                            'locale' => 'bg_BG',
                            'content_language' => 'bg',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'cat' =>
                        array (
                            'locale' => 'ca_ES',
                            'content_language' => 'es',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start',
                                ),
                        ),
                    'geo' =>
                        array (
                            'locale' => 'ka_KA',
                            'content_language' => 'ka',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'fin' =>
                        array (
                            'locale' => 'fi_FI',
                            'content_language' => 'fi',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'alb' =>
                        array (
                            'locale' => 'sq_AL',
                            'content_language' => 'sq',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'heb' => array (
                        'locale' => 'he_HE',
                        'content_language' => 'he',
                        'dir_language' => 'rtl',
                        'title' => '',
                        'description' => '',
                        'theme' =>
                            array (
                                0 => 'customtheme',
                                1 => 'defaulttheme'
                            ),
                        'default_url' =>
                            array (
                                'module' => 'chat',
                                'view' => 'start'
                            ),
                    ),
                    'hun' =>
                        array (
                            'locale' => 'hu_HU',
                            'content_language' => 'hu',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'jpn' =>
                        array (
                            'locale' => 'ja_JP',
                            'content_language' => 'ha',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'est' =>
                        array (
                            'locale' => 'et_EE',
                            'content_language' => 'et',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'lav' =>
                        array (
                            'locale' => 'lv_LV',
                            'content_language' => 'lv',
                            'dir_language' => 'ltr',
                            'title' => '',
                            'description' => '',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme'
                                ),
                            'default_url' =>
                                array (
                                    'module' => 'chat',
                                    'view' => 'start'
                                ),
                        ),
                    'site_admin' =>
                        array (
                            'locale' => 'en_EN',
                            'content_language' => 'en',
                            'dir_language' => 'ltr',
                            'theme' =>
                                array (
                                    0 => 'customtheme',
                                    1 => 'defaulttheme',
                                ),
                            'login_pagelayout' => 'login',
                            'default_url' =>
                                array (
                                    'module' => 'front',
                                    'view' => 'default',
                                ),
                        ),
                ),
            'cacheEngine' =>
                array (
                    'cache_global_key' => 'global_cache_key',
                    'className' => false,
                ),
        ),
    'comments' => NULL,
);
?>
