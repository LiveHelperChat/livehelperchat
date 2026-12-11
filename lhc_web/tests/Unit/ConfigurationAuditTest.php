<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ConfigurationAuditTest extends TestCase
{
    public function test_configuration_audit_metadata(): void
    {
        $basePath = dirname(__DIR__, 2);

        if (!class_exists('ezcPersistentObjectDefinition', false)) {
            eval('
                #[\AllowDynamicProperties]
                class ezcPersistentObjectDefinition {}
                #[\AllowDynamicProperties]
                class ezcPersistentObjectIdProperty {}
                class ezcPersistentGeneratorDefinition { public function __construct($generator) {} }
                #[\AllowDynamicProperties]
                class ezcPersistentObjectProperty { const PHP_TYPE_INT = 1; const PHP_TYPE_STRING = 2; }
            ');
        }

        $models = [
            'lhchat/erlhcoreclassmodelchatincomingwebhook' => 'erLhcoreClassModelChatIncomingWebhook',
            'lhchat/erlhcoreclassmodelchatwebhook' => 'erLhcoreClassModelChatWebhook',
            'lhchat/erlhcoreclassmodelchatstartsettings' => 'erLhcoreClassModelChatStartSettings',
            'lhdepartament/erlhcoreclassmodeldepartament' => 'erLhcoreClassModelDepartament',
            'lhdepartament/erlhcoreclassmodeldepartamentgroup' => 'erLhcoreClassModelDepartamentGroup',
            'lhmailconv/erlhcoreclassmodelmailconvmailbox' => 'erLhcoreClassModelMailconvMailbox',
            'lhmailconv/erlhcoreclassmodelmailconvresponsetemplate' => 'erLhcoreClassModelMailconvResponseTemplate',
            'lhuser/erlhcoreclassmodelgroup' => 'erLhcoreClassModelGroup',
        ];

        $schema = json_decode(file_get_contents($basePath . '/doc/update_db/structure.json'), true, 512, JSON_THROW_ON_ERROR);
        $migration = file_get_contents($basePath . '/doc/update_db/update_365.sql');
        $installers = [
            file_get_contents($basePath . '/cli/lib/install.php'),
            file_get_contents($basePath . '/modules/lhinstall/install.php'),
        ];

        foreach ($models as $path => $class) {
            $definition = require $basePath . '/pos/' . $path . '.php';
            $object = new $class();
            $table = $class::$dbTable;

            foreach (['created_at', 'updated_at', 'muser_id'] as $field) {
                $this->assertSame(0, $object->getState()[$field], $class . ' defaults ' . $field);
                $this->assertSame(\ezcPersistentObjectProperty::PHP_TYPE_INT, $definition->properties[$field]->propertyType, $class . ' maps ' . $field);
                $this->assertTrue(in_array($field, array_column($schema['tables'][$table], 'field'), true), $table . ' schema contains ' . $field);
                $this->assertNotFalse(strpos($schema['tables_create'][$table], '`' . $field . '`'), $table . ' create contains ' . $field);
            }

            $this->assertNotFalse(strpos($migration, 'ALTER TABLE `' . $table . '`'), $table . ' migration exists');

            foreach ($installers as $installer) {
                $this->assertTrue(
                    (bool)preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`' . $table . '`\s*\([^;]*`created_at`[^;]*`updated_at`[^;]*`muser_id`/s', $installer),
                    $table . ' installer contains audit fields'
                );
            }

            \erLhcoreClassAbstract::setAuditTrail($object, 12);
            $this->assertTrue($object->created_at > 0 && $object->updated_at > 0, $class . ' records timestamps');
            $this->assertSame(12, $object->muser_id, $class . ' records creator');

            $object->created_at = 123;
            \erLhcoreClassAbstract::setAuditTrail($object, 34);
            $this->assertSame(123, $object->created_at, $class . ' preserves creation time');
            $this->assertSame(34, $object->muser_id, $class . ' records modifier');

            $object->created_at = 0;
            \erLhcoreClassAbstract::setAuditTrail($object, 56);
            $this->assertTrue($object->created_at > 0 && $object->muser_id === 56, $class . ' assigns copy metadata');
        }
    }
}
