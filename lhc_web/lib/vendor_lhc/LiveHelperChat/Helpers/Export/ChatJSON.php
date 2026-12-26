<?php

namespace LiveHelperChat\Helpers\Export;

/**
 * Full chat export as JSON Lines.
 *
 * The first line (record_type = configuration) holds system wide settings needed to interpret
 * the chats: additional chat variables and start chat form settings (default and per department).
 * Every following line (record_type = chat) is one chat.
 *
 * Each chat record is self-contained and holds everything stored about a chat: the chat row,
 * the visitor's online profile, all messages, attached files (base64 content), the visitor's
 * page footprint around the chat, and every other table row linked to the chat.
 *
 * Intended for offline review (e.g. by an AI model looking for security risks), so data is
 * exported as close to raw as possible. Secrets that are useless for review but would let the
 * holder act as the visitor or operator (chat hash, call tokens, push subscription keys) are
 * removed.
 */
class ChatJSON
{
    const EXPORT_VERSION = 2;

    const DEFAULT_FOOTPRINT_BEFORE = 240; // 4 minutes before chat start

    const DEFAULT_FOOTPRINT_AFTER = 300;  // 5 minutes after chat end

    const DEFAULT_MAX_FILE_SIZE = 10485760; // 10 MB, 0 = no limit

    /**
     * Tables having `chat_id` column that points to lh_chat.id.
     * lh_msg, lh_chat_file, lh_chat_online_user_footprint, lh_group_chat and lh_transfer
     * are exported separately because they need extra handling.
     */
    const RELATED_TABLES = array(
        'lh_chat_action',
        'lh_chat_participant',
        'lh_abstract_subject_chat',
        'lh_abstract_survey_item',
        'lh_abstract_form_collected',
        'lh_abstract_auto_responder_chat',
        'lh_abstract_proactive_chat_campaign_conv',
        'lh_canned_msg_use',
        'lh_chat_incoming',
        'lh_chat_paid',
        'lh_chat_voice_video',
        'lh_chat_blocked_user',
        'lh_chat_accept',
        'lh_speech_chat_language',
        'lh_generic_bot_chat_event',
        'lh_generic_bot_chat_workflow',
        'lh_generic_bot_pending_event',
        'lh_generic_bot_repeat_restrict',
        'lh_notification_subscriber',
    );

    /**
     * Columns never exported. They are authentication secrets, not evidence.
     */
    const SENSITIVE_COLUMNS = array(
        'lh_chat' => array('hash'),
        'lh_chat_accept' => array('hash'),
        'lh_chat_voice_video' => array('token'),
        'lh_notification_subscriber' => array('params', 'subscriber_hash'),
    );

    /**
     * Columns holding JSON which are decoded so the record is readable without double escaping.
     */
    const JSON_COLUMNS = array(
        'chat_variables',
        'additional_data',
        'meta_msg',
        'online_attr',
        'online_attr_system',
        'body',
        'payload',
        'content',
        'custom_fields',
        'collected_data',
    );

    /**
     * Start chat form settings stored as JSON strings.
     */
    const START_SETTINGS_JSON = array(
        'custom_fields',
        'custom_fields_url',
        'pre_conditions',
    );

    const REDACTED = '[redacted]';

    /**
     * Names of settings, custom fields and condition fields whose values are never exported.
     * Matches `custom_fields_encryption` and secrets extensions or admins might have added.
     */
    const SENSITIVE_NAME_PATTERN = '/encryption|secret|passw|token|credential|(api|private|access|auth|encrypt|signing)[_\-\s]?key/i';

    public static function exportChats($chats, $params = array())
    {
        @set_time_limit(0);

        header('Content-type: application/x-ndjson; charset=utf-8');
        header('Content-Disposition: attachment; filename=chats-json-' . date('Y-m-d') . '.jsonl');
        header('X-Content-Type-Options: nosniff');

        $fp = fopen('php://output', 'w');

        fwrite($fp, self::encode(self::buildConfiguration(isset($params['department_ids']) ? $params['department_ids'] : null)) . PHP_EOL);
        fflush($fp);

        foreach ($chats as $chat) {
            $chatId = is_object($chat) ? (int)$chat->id : (int)$chat;

            $record = self::fromChatId($chatId, $params);

            if ($record === null) {
                continue;
            }

            fwrite($fp, self::encode($record) . PHP_EOL);
            fflush($fp);
        }

        fclose($fp);
        exit;
    }

    public static function encode($record)
    {
        return json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Builds system configuration record.
     *
     * @param array|null $departmentIds Limit department specific settings to these departments, null - no limit.
     */
    public static function buildConfiguration($departmentIds = null)
    {
        if ($departmentIds !== null) {
            $departmentIds = array_map('intval', $departmentIds);
        }

        // Not translated, see VariableHelper::getDataTypes()
        $variableTypes = array(
            0 => 'string',
            1 => 'integer',
            2 => 'decimal',
            3 => 'encrypted',
            5 => 'cookie',
            6 => 'jwt_content_field',
        );

        $variables = array();
        foreach (\erLhAbstractModelChatVariable::getList(array('limit' => false, 'sort' => 'id ASC')) as $variable) {
            // dep_id = 0 applies to all departments
            if ($departmentIds !== null && (int)$variable->dep_id > 0 && !in_array((int)$variable->dep_id, $departmentIds, true)) {
                continue;
            }
            $item = $variable->getState();
            $item['type_name'] = isset($variableTypes[(int)$variable->type]) ? $variableTypes[(int)$variable->type] : null;
            $variables[] = $item;
        }

        $departmentSettings = array();
        foreach (\erLhcoreClassModelChatStartSettings::getList(array('limit' => false, 'sort' => 'id ASC')) as $settings) {
            $settingsDepartments = array_map('intval', array_merge(array($settings->department_id), $settings->dep_ids_array));
            $settingsDepartments = array_values(array_unique(array_filter($settingsDepartments)));

            if ($departmentIds !== null) {
                $settingsDepartments = array_values(array_intersect($settingsDepartments, $departmentIds));
                if (empty($settingsDepartments)) {
                    continue;
                }
            }

            $data = @unserialize((string)$settings->data, array('allowed_classes' => false));

            $departmentSettings[] = array(
                'id' => (int)$settings->id,
                'name' => $settings->name,
                'created_at' => self::isoTime($settings->created_at),
                'updated_at' => self::isoTime($settings->updated_at),
                'departments' => self::fetchRows('lh_departament', 'id', $settingsDepartments, 'id ASC', array('id', 'name')),
                'settings' => self::prepareStartChatSettings(is_array($data) ? $data : array()),
            );
        }

        return array(
            'record_type' => 'configuration',
            'export_version' => self::EXPORT_VERSION,
            'exported_at' => self::isoTime(time()),
            'chat_variables' => $variables,
            'start_chat_settings' => array(
                'default' => self::prepareStartChatSettings((array)\erLhcoreClassModelChatConfig::fetch('start_chat_data')->data),
                'departments' => $departmentSettings,
            ),
        );
    }

    /**
     * Decodes JSON settings and removes sensitive values. Non-empty secrets are replaced with
     * a marker, so it is still visible that e.g. an encryption key is configured.
     */
    public static function prepareStartChatSettings(array $data)
    {
        foreach (self::START_SETTINGS_JSON as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                $decoded = json_decode($data[$key], true);
                // Content that can't be parsed can't be checked for secrets either
                $data[$key] = is_array($decoded) ? $decoded : self::REDACTED;
            }
        }

        return self::redactSettings($data);
    }

    private static function redactSettings(array $data)
    {
        // Custom fields and conditions keep the name and the value under separate keys
        $sensitiveItem = false;
        foreach (array('fieldidentifier', 'fieldname', 'field') as $nameKey) {
            if (isset($data[$nameKey]) && is_string($data[$nameKey]) && preg_match(self::SENSITIVE_NAME_PATTERN, $data[$nameKey])) {
                $sensitiveItem = true;
            }
        }

        foreach ($data as $key => $value) {
            $sensitive = preg_match(self::SENSITIVE_NAME_PATTERN, (string)$key) || ($sensitiveItem && in_array($key, array('defaultvalue', 'value', 'options'), true));

            // Flags are not secrets
            if ($sensitive && !is_bool($value) && $value !== null && $value !== '' && $value !== array()) {
                $data[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $data[$key] = self::redactSettings($value);
            }
        }

        return $data;
    }

    /**
     * Builds full export record for a single chat. Returns null if chat does not exist.
     */
    public static function fromChatId($chatId, $params = array())
    {
        $footprintBefore = isset($params['footprint_before']) ? max(0, (int)$params['footprint_before']) : self::DEFAULT_FOOTPRINT_BEFORE;
        $footprintAfter = isset($params['footprint_after']) ? max(0, (int)$params['footprint_after']) : self::DEFAULT_FOOTPRINT_AFTER;
        $maxFileSize = isset($params['max_file_size']) ? max(0, (int)$params['max_file_size']) : self::DEFAULT_MAX_FILE_SIZE;

        $chatRows = self::fetchRows('lh_chat', 'id', array($chatId));

        if (empty($chatRows)) {
            return null;
        }

        $chatRow = $chatRows[0];

        // System messages (user_id = -1) are automatic notices (transfers, closing, accepting etc.) and only add noise
        $messages = self::fetchRows('lh_msg', 'chat_id', array($chatId), 'id ASC', null, '`user_id` != -1');

        $onlineUser = null;
        if ((int)$chatRow['online_user_id'] > 0) {
            $onlineUserRows = self::fetchRows('lh_chat_online_user', 'id', array((int)$chatRow['online_user_id']));
            $onlineUser = !empty($onlineUserRows) ? $onlineUserRows[0] : null;
        }

        $related = array();
        foreach (self::RELATED_TABLES as $table) {
            $related[$table] = self::fetchRows($table, 'chat_id', array($chatId), 'id ASC');
        }

        // lh_transfer chat_id is polymorphic, scope 0 is chat
        $related['lh_transfer'] = array_values(array_filter(self::fetchRows('lh_transfer', 'chat_id', array($chatId), 'id ASC'), function ($row) {
            return !isset($row['transfer_scope']) || (int)$row['transfer_scope'] === 0;
        }));

        $userIds = self::collectUserIds($chatRow, $messages, $related);

        $record = array(
            'record_type' => 'chat',
            'export_version' => self::EXPORT_VERSION,
            'exported_at' => self::isoTime(time()),
            'chat_id' => (int)$chatId,
            'chat' => self::prepareRow('lh_chat', $chatRow),
            'context' => self::buildContext($chatRow, $related, $userIds),
            'online_user' => $onlineUser !== null ? self::prepareRow('lh_chat_online_user', $onlineUser) : null,
            'messages' => self::prepareMessages($messages),
            'files' => self::buildFiles($chatId, $messages, $maxFileSize),
            'footprint' => self::buildFootprint($chatRow, $messages, $footprintBefore, $footprintAfter),
            'related' => array(),
            'internal_chats' => self::buildInternalChats($chatId),
        );

        foreach ($related as $table => $rows) {
            $record['related'][$table] = self::prepareRows($table, $rows);
        }

        return $record;
    }

    /**
     * Human readable helpers so the reviewer does not have to resolve ids.
     */
    private static function buildContext($chatRow, $related, $userIds)
    {
        $statusMap = array(
            \erLhcoreClassModelChat::STATUS_PENDING_CHAT => 'pending',
            \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT => 'active',
            \erLhcoreClassModelChat::STATUS_CLOSED_CHAT => 'closed',
            \erLhcoreClassModelChat::STATUS_CHATBOX_CHAT => 'chatbox',
            \erLhcoreClassModelChat::STATUS_OPERATORS_CHAT => 'operators',
            \erLhcoreClassModelChat::STATUS_BOT_CHAT => 'bot',
        );

        $department = null;
        if ((int)$chatRow['dep_id'] > 0) {
            $rows = self::fetchRows('lh_departament', 'id', array((int)$chatRow['dep_id']));
            if (!empty($rows)) {
                $department = array('id' => (int)$rows[0]['id'], 'name' => $rows[0]['name']);
            }
        }

        $subjects = array();
        $subjectIds = array();
        foreach ($related['lh_abstract_subject_chat'] as $subjectLink) {
            $subjectIds[] = (int)$subjectLink['subject_id'];
        }
        if (!empty($subjectIds)) {
            foreach (self::fetchRows('lh_abstract_subject', 'id', $subjectIds) as $subject) {
                $subjects[] = array('id' => (int)$subject['id'], 'name' => $subject['name']);
            }
        }

        $users = array();
        if (!empty($userIds)) {
            $rows = self::fetchRows('lh_users', 'id', $userIds, 'id ASC', array('id', 'username', 'name', 'surname', 'chat_nickname', 'email', 'disabled'));
            foreach ($rows as $row) {
                $users[] = $row;
            }
        }

        return array(
            'status' => isset($statusMap[(int)$chatRow['status']]) ? $statusMap[(int)$chatRow['status']] : (string)$chatRow['status'],
            'started_at' => self::isoTime($chatRow['time']),
            'pending_at' => self::isoTime($chatRow['pnd_time']),
            'closed_at' => self::isoTime($chatRow['cls_time']),
            'department' => $department,
            'operator_user_id' => (int)$chatRow['user_id'],
            'subjects' => $subjects,
            'users' => $users,
            'message_sender_legend' => array(
                'visitor' => 'user_id = 0',
                'operator' => 'user_id > 0, see context.users',
                'bot' => 'user_id = -2',
            ),
        );
    }

    private static function collectUserIds($chatRow, $messages, $related)
    {
        $ids = array((int)$chatRow['user_id'], (int)$chatRow['transfer_uid'], (int)$chatRow['sender_user_id']);

        foreach ($messages as $message) {
            $ids[] = (int)$message['user_id'];
        }

        foreach (array('lh_chat_participant', 'lh_canned_msg_use', 'lh_chat_blocked_user', 'lh_abstract_form_collected', 'lh_chat_voice_video') as $table) {
            foreach ($related[$table] as $row) {
                if (isset($row['user_id'])) {
                    $ids[] = (int)$row['user_id'];
                }
            }
        }

        foreach ($related['lh_transfer'] as $row) {
            $ids[] = (int)$row['transfer_user_id'];
            $ids[] = (int)$row['transfer_to_user_id'];
        }

        $ids = array_values(array_unique(array_filter($ids, function ($id) {
            return $id > 0;
        })));

        sort($ids);

        return $ids;
    }

    private static function prepareMessages($messages)
    {
        $items = array();

        foreach ($messages as $message) {
            $userId = (int)$message['user_id'];

            if ($userId === 0) {
                $senderType = 'visitor';
            } elseif ($userId > 0) {
                $senderType = 'operator';
            } elseif ($userId === -2) {
                $senderType = 'bot';
            } else {
                $senderType = 'system';
            }

            $item = self::prepareRow('lh_msg', $message);
            $item['sender_type'] = $senderType;
            $item['time_iso'] = self::isoTime($message['time']);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Files uploaded to the chat plus files referenced from chat messages ([file=ID_HASH]),
     * e.g. operator files sent from the persistent files list.
     */
    private static function buildFiles($chatId, $messages, $maxFileSize)
    {
        $files = array();

        foreach (\erLhcoreClassModelChatFile::getList(array('filter' => array('chat_id' => $chatId), 'limit' => false, 'sort' => 'id ASC')) as $file) {
            $files[$file->id] = $file;
        }

        $referencedIds = array();
        foreach ($messages as $message) {
            if (preg_match_all('#\[file="?([0-9]+)_([A-Za-z0-9]+)#i', (string)$message['msg'], $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    if (!isset($files[(int)$match[1]])) {
                        $referencedIds[(int)$match[1]] = $match[2];
                    }
                }
            }
        }

        if (!empty($referencedIds)) {
            foreach (\erLhcoreClassModelChatFile::getList(array('filterin' => array('id' => array_keys($referencedIds)), 'limit' => false)) as $file) {
                // Only files the message is allowed to reference
                if (\erLhcoreClassChat::safeHashEquals($file->security_hash, $referencedIds[$file->id])) {
                    $files[$file->id] = $file;
                }
            }
        }

        ksort($files);

        $items = array();

        foreach ($files as $file) {
            $item = self::prepareRow('lh_chat_file', $file->getState());
            $item['date_iso'] = self::isoTime($file->date);
            $item['referenced_only'] = (int)$file->chat_id !== (int)$chatId;
            $item['content_base64'] = null;
            $item['content_error'] = null;

            if ($maxFileSize > 0 && (int)$file->size > $maxFileSize) {
                $item['content_error'] = 'size_limit_exceeded';
            } else {
                $content = self::readFileContent($file);
                if ($content === null) {
                    $item['content_error'] = 'not_found';
                } else {
                    $item['content_base64'] = base64_encode($content);
                    $item['content_sha256'] = hash('sha256', $content);
                }
            }

            $items[] = $item;
        }

        return $items;
    }

    private static function readFileContent(\erLhcoreClassModelChatFile $file)
    {
        // Remote storage extensions (e.g. S3) serve file content through this event
        $response = \erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.download', array('chat_file' => $file));

        if (is_array($response) && isset($response['filedata'])) {
            return (string)$response['filedata'];
        }

        $path = $file->file_path_server;

        if (is_string($path) && str_starts_with($path, 'var/') && strpos($path, '..') === false && is_file($path)) {
            $content = file_get_contents($path);
            return $content === false ? null : $content;
        }

        return null;
    }

    /**
     * Pages visitor viewed from N seconds before the chat started until N seconds after it ended.
     */
    private static function buildFootprint($chatRow, $messages, $before, $after)
    {
        $chatStart = (int)$chatRow['time'];

        $chatEnd = (int)$chatRow['cls_time'];
        if ($chatEnd <= 0) {
            $chatEnd = $chatStart;
            foreach ($messages as $message) {
                $chatEnd = max($chatEnd, (int)$message['time']);
            }
            $chatEnd = max($chatEnd, (int)$chatRow['last_user_msg_time'], (int)$chatRow['last_op_msg_time']);
        }

        $from = $chatStart - $before;
        $to = $chatEnd + $after;

        $rows = array();

        $sources = array(array('chat_id', (int)$chatRow['id']));
        if ((int)$chatRow['online_user_id'] > 0) {
            $sources[] = array('online_user_id', (int)$chatRow['online_user_id']);
        }

        foreach ($sources as $source) {
            try {
                $db = \ezcDbInstance::get();
                $stmt = $db->prepare('SELECT `id`, `chat_id`, `online_user_id`, `page`, `vtime` FROM `lh_chat_online_user_footprint` WHERE `' . $source[0] . '` = :value AND `vtime` >= :from AND `vtime` <= :to ORDER BY `vtime` ASC, `id` ASC');
                $stmt->bindValue(':value', $source[1], \PDO::PARAM_INT);
                $stmt->bindValue(':from', $from, \PDO::PARAM_INT);
                $stmt->bindValue(':to', $to, \PDO::PARAM_INT);
                $stmt->execute();
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    $rows[(int)$row['id']] = $row;
                }
            } catch (\Exception $e) {
                // Table might be absent on stripped down installs
            }
        }

        uasort($rows, function ($a, $b) {
            return ((int)$a['vtime'] <=> (int)$b['vtime']) ?: ((int)$a['id'] <=> (int)$b['id']);
        });

        $pages = array();
        foreach ($rows as $row) {
            $vtime = (int)$row['vtime'];
            $pages[] = array(
                'url' => $row['page'],
                'time' => $vtime,
                'time_iso' => self::isoTime($vtime),
                'phase' => $vtime < $chatStart ? 'before_chat' : ($vtime > $chatEnd ? 'after_chat' : 'during_chat'),
            );
        }

        return array(
            'window_from' => self::isoTime($from),
            'window_to' => self::isoTime($to),
            'chat_started_at' => self::isoTime($chatStart),
            'chat_ended_at' => self::isoTime($chatEnd),
            'pages' => $pages,
        );
    }

    /**
     * Operator-to-operator support chats opened from this visitor chat.
     */
    private static function buildInternalChats($chatId)
    {
        $items = array();

        foreach (self::fetchRows('lh_group_chat', 'chat_id', array($chatId), 'id ASC') as $groupChat) {
            $groupChat = self::prepareRow('lh_group_chat', $groupChat);
            $groupChat['messages'] = self::prepareRows('lh_group_msg', self::fetchRows('lh_group_msg', 'chat_id', array((int)$groupChat['id']), 'id ASC'));
            $items[] = $groupChat;
        }

        return $items;
    }

    private static function prepareRows($table, $rows)
    {
        $items = array();
        foreach ($rows as $row) {
            $items[] = self::prepareRow($table, $row);
        }
        return $items;
    }

    /**
     * Removes secrets and decodes JSON columns.
     */
    public static function prepareRow($table, $row)
    {
        if (isset(self::SENSITIVE_COLUMNS[$table])) {
            foreach (self::SENSITIVE_COLUMNS[$table] as $column) {
                unset($row[$column]);
            }
        }

        foreach (self::JSON_COLUMNS as $column) {
            if (isset($row[$column]) && is_string($row[$column]) && $row[$column] !== '' && ($row[$column][0] === '{' || $row[$column][0] === '[')) {
                $decoded = json_decode($row[$column], true);
                if (is_array($decoded)) {
                    $row[$column] = $decoded;
                }
            }
        }

        return $row;
    }

    /**
     * Raw rows fetch. Raw rows are used instead of models so columns added by updates or
     * extensions are exported too.
     */
    private static function fetchRows($table, $column, array $values, $sort = null, $columns = null, $condition = null)
    {
        $values = array_values(array_unique(array_map('intval', $values)));

        if (empty($values)) {
            return array();
        }

        $select = '*';
        if (is_array($columns)) {
            $select = '`' . implode('`,`', $columns) . '`';
        }

        try {
            $db = \ezcDbInstance::get();
            $sql = 'SELECT ' . $select . ' FROM `' . $table . '` WHERE `' . $column . '` IN (' . implode(',', $values) . ')';
            if ($condition !== null) {
                $sql .= ' AND ' . $condition;
            }
            if ($sort !== null) {
                $sql .= ' ORDER BY ' . $sort;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            // Table might not exist in older installations
            return array();
        }
    }

    private static function isoTime($timestamp)
    {
        $timestamp = (int)$timestamp;
        return $timestamp > 0 ? gmdate('Y-m-d\TH:i:s\Z', $timestamp) : null;
    }
}
