-- Survey alias. Survey can be passed as widget argument by alias. If alias is set, survey can not be passed by ID.
ALTER TABLE `lh_abstract_survey` ADD `alias` varchar(50) NOT NULL DEFAULT '', COMMENT='';
ALTER TABLE `lh_abstract_survey` ADD INDEX `alias` (`alias`);
-- Form alias. Public form URLs can use alias. If alias is set, form can not be opened by ID.
ALTER TABLE `lh_abstract_form` ADD `alias` varchar(50) NOT NULL DEFAULT '', COMMENT='';
ALTER TABLE `lh_abstract_form` ADD INDEX `alias` (`alias`);
