<?php

class erLhcoreClassLog implements ezcBaseConfigurationInitializer {

	// to write to the log put a write statement in the code with the content to log
	//
    // Basic example, where de level=WARNING, category=default and source=default : 
    // erLhcoreClassLog::write(print_r($_POST,true));
	// or: erLhcoreClassLog::write("Log entry");
    // 
    // Output Basic example to default.log file:
    // Jan 05 12:54:10 [Warning] [default] [default] Log entry 
    //
    // Custom level, category and source example: 
    // erLhcoreClassLog::write("Log entry custom level,category and source",
    //                          ezcLog::DEBUG,
    //                          array( "category" => "category debug message",
    //                                  "source" => "source debug message"
    //                               )
    //                       );
    // 
    // Output custom level, category and source example to default.log file
    // Jan 05 13:07:41 [Debug] [source debug message] [category debug message] Log entry custom level,category and show_source
    //
    //
    //
    // Custom Audit level, category, source, line and file example: 
    // $currentUser = erLhcoreClassUser::instance();
    // $userData = $currentUser->getUserData();
    //
    // erLhcoreClassLog::write("user_id: " . $userData->id . " UserName: " . $userData->username . " Objeto Modificado :" . var_export($state, true),
    //                          ezcLog::SUCCESS_AUDIT,
    //                          array(
    //                                  'source' => $class,
    //                                  'category' => 'updateInternal',
    //                                  'line' => __LINE__,
    //                                  'file' => __FILE__
    //                              )
    //                      );
    //
    // Output custom Audit level, category, source, line and file to table 'audits' in DB: 
    //mysql> select * from audits\G;
    //*************************** 1. row ***************************
    //category: updateInternal
    //file: lhc_web/ezcomponents/PersistentObject/src/handlers/save_handler.php
    //id: 1
    //line: 408
    //message: id_usuario: 1 UserName: lhc Object Updated: array (
    //  'id' => 36,
    //  'question' => 'teet',
    //  'answer' => ' es respuesta del bot',
    //  'context_id' => 1,
    //  'was_used' => 0,
    //  'confirmed' => 1,
    //  'answer_id' => '5c2392e17c4093455b4d780f',
    //  'name' => 'tetst feedback',
    //)
    //severity: Success audit
    //source: erLhcoreClassModelLHCChatBotQuestion
    //time: 2019-01-05 12:17:15
    //1 row in set (0.00 sec)

    /**
     * Assumed MySQL `max_allowed_packet` value is 16 MB.
     *
     * Audit records are written to the database (lh_audits table) and a single record
     * bigger than that limit fails with
     * "Got a packet bigger than 'max_allowed_packet' bytes" error.
     * 1 MB is reserved for the rest of the query itself.
     */
    const MAX_AUDIT_LOG_LENGTH = 15728640; // 16 MB - 1 MB

    // Records written while serving a web request
    const LOG_FILE_WEB = 'default.log';

    // Records written from a command line (cronjobs, resque workers, cli scripts)
    const LOG_FILE_CLI = 'default_cli.log';

	static function write($msg, $level=ezcLog::WARNING, $attributes = array()) {
		// Use log
        static $logFileWriterAdded = false;

        // API keys, tokens and passwords should never reach log storage.
        // Has to be done before truncating, so a partially cut key is not missed
        $msg = \LiveHelperChat\Helpers\LogSanitizer::sanitize($msg);

        // Oversized messages are truncated to a safe size
        if (is_string($msg) && in_array($level, [ezcLog::FAILED_AUDIT, ezcLog::SUCCESS_AUDIT], true) && strlen($msg) > self::MAX_AUDIT_LOG_LENGTH) {
            $msg = self::truncateLogMessage($msg, self::MAX_AUDIT_LOG_LENGTH);
        }

		$log = ezcLog::getInstance ();

        if (!in_array($level,[ezcLog::FAILED_AUDIT,ezcLog::SUCCESS_AUDIT]) && $logFileWriterAdded === false) {
            $logFileWriterAdded = true;
            self::addLogFileWrite($log);
        }

        try {
            $log->log ( $msg, $level, $attributes);
        } catch (Exception $e) {
            // Failing to write a log record should not break the actual flow
            $cfg = erConfigClassLhConfig::getInstance();
            if ($cfg->getSetting( 'site', 'debug_output', false ) === true) {
                throw $e;
            } else {
                error_log("erLhcoreClassLog::write failed: " . $e->getMessage());
            }
        }
	}

    /**
     * Truncates log message to the given byte size without breaking UTF-8 sequences
     */
    public static function truncateLogMessage($msg, $maxLength)
    {
        $originalLength = strlen($msg);

        if (function_exists('mb_strcut')) {
            $msg = mb_strcut($msg, 0, $maxLength, 'UTF-8');
        } else {
            $msg = substr($msg, 0, $maxLength);

            // Remove an incomplete multi-byte UTF-8 sequence from the end
            while ($msg !== '' && (ord($msg[strlen($msg) - 1]) & 0xC0) === 0x80) {
                $msg = substr($msg, 0, -1);
            }
        }

        return $msg . ' ... [log record truncated, original size: ' . $originalLength . ' bytes]';
    }

    /**
     * Log file name in the cache folder for the current process
     */
    public static function getLogFileName()
    {
        return PHP_SAPI === 'cli' ? self::LOG_FILE_CLI : self::LOG_FILE_WEB;
    }

    public static function addLogFileWrite($log) {
        #Rule for log write to a file
        #For INFO,NOTICE,WARNING,ERROR,FATAL and DEBUG severities;
        $filter = new ezcLogFilter();
        $filter->severity = ezcLog::INFO | ezcLog::NOTICE | ezcLog::WARNING | ezcLog::ERROR | ezcLog::FATAL | ezcLog::DEBUG;

        $cfg = erConfigClassLhConfig::getInstance();
        $defaultGroup = $cfg->getSetting( 'site', 'default_group', false );
        $defaultUser = $cfg->getSetting( 'site', 'default_user', false );
        try {
            $writeAll = new ezcLogUnixFileWriter ( "cache", self::getLogFileName(), 204800, 5, $defaultUser, $defaultGroup);
            $log->getMapper ()->appendRule ( new ezcLogFilterRule ( $filter, $writeAll, true ) );
        } catch (Exception $e) {
            if ($cfg->getSetting( 'site', 'debug_output', false ) === true) {
                throw $e;
            } else {
                error_log($e->getMessage() . "\n" . $e->getTraceAsString());
            }
        }
    }

    //Set de write destination in relation to the level of message.
    // For INFO,NOTICE,WARNING,ERROR,FATAL and DEBUG severitis the 
    // default log location is CACHE/DEFAULT.LOG (CACHE/DEFAULT_CLI.LOG for a command line) since it is writable Change below.
    //
    // For SUCCESS_AUDIT and FAILED_AUDIT the write destination is "audits" table in DB.
    // The "audits" table must be create before.
	public static function configureObject($log) {
		#Rule for log write to a table in db
		#For SUCCESS_AUDIT and FAILED_AUDIT severities;
		$filter_audit = new ezcLogFilter();
 		$filter_audit->severity = ezcLog::SUCCESS_AUDIT | ezcLog::FAILED_AUDIT;
		$db = ezcDbInstance::get();
		$log->getMapper()->appendRule( new ezcLogFilterRule( $filter_audit, new ezcLogDatabaseWriter( $db, "lh_audits" ), true ) );
	}

	public static function logObjectChange($params)
    {
        $className = str_replace(array('erLhcoreClassModel','erLhAbstractModel'),'',get_class($params['object'])) . ($params['action_class'] ?? '');

        if (isset($params['check_log']) && $params['check_log'] == true) {
            $auditOptions = erLhcoreClassModelChatConfig::fetch('audit_configuration');
            $data = (array)$auditOptions->data;
            if (!(isset($data['log_objects']) && is_array($data['log_objects']) && in_array($className,$data['log_objects']))){
                return;
            }
        }

        if (isset($params['action'])) {
            $className .= $params['action'];
        }

        $details = array(
            'source' => 'lhc',
            'category' => $className,
            'line' => __LINE__,
            'file' => __FILE__,
            'object_id' => (isset($params['object_id']) ? $params['object_id'] : $params['object']->id)
        );

        if (isset($params['user_id'])) {
            $details['user_id'] = $params['user_id'];
        }

        erLhcoreClassLog::write((is_string($params['msg']) || is_numeric($params['msg']) ? $params['msg'] : json_encode($params['msg'],JSON_PRETTY_PRINT)),
            ezcLog::SUCCESS_AUDIT,
            $details
        );
    }
}

ezcBaseInit::setCallback ( 'ezcInitLog', 'erLhcoreClassLog' );

?>
