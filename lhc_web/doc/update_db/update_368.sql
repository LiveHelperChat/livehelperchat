ALTER TABLE `lh_abstract_chat_variable` ADD `require_auth_enc` tinyint(1) unsigned NOT NULL DEFAULT '0', COMMENT='';
ALTER TABLE `lh_abstract_chat_variable` ADD `require_varexp` tinyint(1) unsigned NOT NULL DEFAULT '0', COMMENT='';
ALTER TABLE `lh_abstract_chat_variable` ADD `require_key_binding` tinyint(1) unsigned NOT NULL DEFAULT '0', COMMENT='';
