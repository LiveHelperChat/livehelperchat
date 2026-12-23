-- Visitors statistic counts per period by first_visit/last_visit ranges. Covering indexes avoid full index scans.
-- Running the UPGRADE page also applies these changes (structure.json tables_indexes).
ALTER TABLE `lh_chat_online_user` DROP INDEX `first_visit`, ADD INDEX `first_visit_last_visit` (`first_visit`,`last_visit`), ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `lh_chat_online_user` DROP INDEX `last_visit_dep_id`, ADD INDEX `last_visit_dep_id_first_visit` (`last_visit`,`dep_id`,`first_visit`), ALGORITHM=INPLACE, LOCK=NONE;
-- XMPP support was removed.
-- Running the UPGRADE page also applies these changes (structure.json tables_drop_column, tables_drop_data).
ALTER TABLE `lh_users` DROP COLUMN `xmpp_username`;
ALTER TABLE `lh_departament` DROP COLUMN `xmpp_recipients`, DROP COLUMN `xmpp_group_recipients`;
DELETE FROM `lh_chat_config` WHERE `identifier` = 'xmp_data';
DELETE FROM `lh_rolefunction` WHERE `module` = 'lhxmp';
