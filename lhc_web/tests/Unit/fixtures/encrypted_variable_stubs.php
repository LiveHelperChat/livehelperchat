<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

if (!class_exists('erLhcoreClassModelChatConfig', false)) {
    class erLhcoreClassModelChatConfig
    {
        public static $mockData = [];

        public static function fetch($key)
        {
            return (object)['data' => isset(self::$mockData[$key]) ? self::$mockData[$key] : []];
        }
    }
}

if (!class_exists('erLhcoreClassModelChatStartSettings', false)) {
    class erLhcoreClassModelChatStartSettings
    {
        public static $mockDepartmentSettings = null;
        public $data_array = [];

        public static function findOne($params = [])
        {
            return self::$mockDepartmentSettings;
        }
    }
}

if (!class_exists('erLhAbstractModelChatVariable', false)) {
    class erLhAbstractModelChatVariable
    {
        public static $mockList = [];

        public static function getList($params = [])
        {
            return self::$mockList;
        }
    }
}

if (!class_exists('erLhAbstractModelChatPriority', false)) {
    class erLhAbstractModelChatPriority
    {
        public static function getList($params = [])
        {
            return [];
        }
    }
}

if (!class_exists('ezcDbInstance', false)) {
    class ezcDbInstance
    {
        public static function get()
        {
            return new class {
                public function beginTransaction() {}
                public function commit() {}
            };
        }
    }
}

if (!class_exists('erLhcoreClassChatEventDispatcher', false)) {
    class erLhcoreClassChatEventDispatcher
    {
        public static function getInstance()
        {
            return new class {
                public function dispatch($event, $params = []) {}
            };
        }
    }
}

if (!class_exists('erLhcoreClassChat', false)) {
    class erLhcoreClassChat
    {
        public static function getStateDiff($a, $b)
        {
            return [];
        }
    }
}

function make_mock_jsvar(array $props)
{
    return (object)array_merge([
        'id' => 1,
        'dep_id' => 0,
        'js_variable' => '',
        'var_name' => '',
        'var_identifier' => '',
        'type' => 3,
        'persistent' => 0,
        'inv' => 1,
        'try_decrypt' => 0,
        'require_auth_enc' => 0,
        'require_varexp' => 0,
        'require_key_binding' => 0,
        'case_insensitive' => 0,
        'change_message' => '',
        'old_js_id' => '',
        'content_field' => '',
    ], $props);
}

function make_mock_chat(array $props = [])
{
    return new class($props) {
        public $id = 10;
        public $dep_id = 1;
        public $nick = 'Visitor';
        public $email = '';
        public $priority = 0;
        public $operation_admin = '';
        public $additional_data = '';
        public $additional_data_array = [];
        public $chat_variables = '';
        public $chat_variables_array = [];
        public $updatedColumns = [];

        public function __construct($props)
        {
            foreach ($props as $k => $v) {
                $this->{$k} = $v;
            }
        }

        public function updateThis($params = [])
        {
            $this->updatedColumns = isset($params['update']) ? $params['update'] : [];
        }

        public function getState()
        {
            return [];
        }
    };
}

$globalKey = 'global_key_0123456789_0123456789_0123456789';
$depKey = 'depart_key_9876543210_9876543210_9876543210';

