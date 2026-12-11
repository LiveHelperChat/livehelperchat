<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Base TestCase for tests that require Live Helper Chat classes and database
 *
 * Handles loading the eZ Components autoloader, erLhcoreClassSystem, and
 * database configuration from the lhc_web root directory.
 */
abstract class LegacyTestCase extends TestCase
{
    /**
     * @var bool Track if legacy classes have been loaded
     */
    protected static $legacyLoaded = false;

    /**
     * @var string|null The original working directory before tests
     */
    protected static $originalWorkingDirectory = null;

    /**
     * @var string|null The lhc_web base path
     */
    protected static $legacyBasePath = null;

    /**
     * Set up the test case and load legacy classes
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Load legacy classes once per test run
        if (!self::$legacyLoaded) {
            $this->loadLegacyClasses();
            self::$legacyLoaded = true;
            $db = \ezcDbInstance::get();
            $db->query("SET sql_mode='ONLY_FULL_GROUP_BY'");
        }

        // Change to lhc_web directory for each test
        if (self::$legacyBasePath && !self::$originalWorkingDirectory) {
            self::$originalWorkingDirectory = getcwd();
            chdir(self::$legacyBasePath);
        }
    }

    /**
     * Tear down the test case
     */
    protected function tearDown(): void
    {
        // Don't restore directory here - keep it for all tests
        parent::tearDown();
    }

    /**
     * Clean up after all tests in the class
     */
    public static function tearDownAfterClass(): void
    {
        // Restore original directory after all tests
        if (self::$originalWorkingDirectory) {
            chdir(self::$originalWorkingDirectory);
            self::$originalWorkingDirectory = null;
        }

        parent::tearDownAfterClass();
    }

    /**
     * Load the Live Helper Chat autoloader and initialize the system
     *
     * @return void
     */
    protected function loadLegacyClasses(): void
    {
        // Resolve lhc_web base path (two levels up from tests/Unit)
        $legacyBasePath = realpath(__DIR__ . '/../..');

        if (!$legacyBasePath) {
            $this->markTestSkipped(
                'Could not resolve lhc_web directory path'
            );
            return;
        }

        // Store the base path for later use
        self::$legacyBasePath = $legacyBasePath;

        if (!file_exists($legacyBasePath . '/ezcomponents/Base/src/base.php')) {
            $this->markTestSkipped(
                'Live Helper Chat ezcomponents directory not found at ' . $legacyBasePath
            );
            return;
        }

        // Change to lhc_web directory for autoloader and relative config paths
        chdir($legacyBasePath);

        try {
            // Define LHC_AUTOLOADED to prevent duplicate loading
            if (!defined('LHC_AUTOLOADED')) {
                define('LHC_AUTOLOADED', true);
            }

            // Load ezComponents base
            require_once $legacyBasePath . '/ezcomponents/Base/src/base.php';

            // Add class repository
            \ezcBase::addClassRepository($legacyBasePath, './lib/autoloads');

            // Register autoloaders
            spl_autoload_register(['ezcBase', 'autoload'], true, false);
            spl_autoload_register(['erLhcoreClassSystem', 'autoload'], true, false);

            // Initialize the system
            if (class_exists('erLhcoreClassSystem')) {
                \erLhcoreClassSystem::init();

                // Allow environment variables (LHC_DB_*) to override settings.ini.php
                // so tests can target a dedicated test database without modifying local config.
                $cfg = \erConfigClassLhConfig::getInstance();
                if (($envHost = getenv('LHC_DB_HOST')) !== false && $envHost !== '') {
                    $cfg->setSetting('db', 'host', $envHost);
                }
                if (($envUser = getenv('LHC_DB_USERNAME')) !== false) {
                    $cfg->setSetting('db', 'user', $envUser);
                }
                if (($envPass = getenv('LHC_DB_PASSWORD')) !== false) {
                    $cfg->setSetting('db', 'password', $envPass);
                }
                if (($envDb = getenv('LHC_DB_DATABASE')) !== false && $envDb !== '') {
                    $cfg->setSetting('db', 'database', $envDb);
                }
                if (($envPort = getenv('LHC_DB_PORT')) !== false && $envPort !== '') {
                    $cfg->setSetting('db', 'port', (int)$envPort);
                }

                // Set up database configuration callback
                \ezcBaseInit::setCallback(
                    'ezcInitDatabaseInstance',
                    'erLhcoreClassLazyDatabaseConfiguration'
                );
            }
        } catch (\Exception $e) {
            $this->markTestSkipped(
                'Failed to load legacy classes: ' . $e->getMessage()
            );
        }
    }

    /**
     * Check if a legacy class is available
     *
     * @param string $className
     * @return bool
     */
    protected function isLegacyClassAvailable(string $className): bool
    {
        return class_exists($className, false);
    }

    /**
     * Create a mock for erLhcoreClassUser with common expectations
     *
     * @param int $userId The user ID to return (default: 1)
     * @param array $userData Additional user data (default: empty array)
     * @return \Mockery\MockInterface
     */
    protected function createMockUser(int $userId = 1, array $userData = []): \Mockery\MockInterface
    {
        $currentUser = \Mockery::mock('erLhcoreClassUser');

        // On a fresh (e.g. CI) database the user may not exist, in which case
        // fetch() returns null. Fall back to an in-memory instance so that
        // getOnlineOperators() never tries to read properties on null.
        $defaultUserData = \erLhcoreClassModelUser::fetch($userId);

        if (!is_object($defaultUserData)) {
            $defaultUserData = new \erLhcoreClassModelUser();
            $defaultUserData->id = $userId;
        }

        // Allow tests to override individual user properties.
        foreach ($userData as $property => $value) {
            $defaultUserData->{$property} = $value;
        }

        // Configure default expectations - allows() creates expectations that can be called 0+ times
        $currentUser->allows([
            'getUserID' => $userId,
            'getUserData' => $defaultUserData,
        ]);

        // Make it a passive mock to avoid "no expectations specified" errors
        $currentUser->shouldIgnoreMissing();

        return $currentUser;
    }
}
