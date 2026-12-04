<?php

namespace DIQA\ChemExtension\Maintenance;

use DIQA\ChemExtension\PublicationImport\AIClientFactory;
use DIQA\ChemExtension\PublicationImport\AIProviderConfig;
use Exception;

/**
 * Load the required class
 */
if (getenv('MW_INSTALL_PATH') !== false) {
    require_once getenv('MW_INSTALL_PATH') . '/maintenance/Maintenance.php';
} else {
    require_once __DIR__ . '/../../../maintenance/Maintenance.php';
}

/**
 * Sends a minimal ping request to the configured AI backend to check that it is reachable and
 * accepts requests (valid key, budget/quota left, ...). Exits with status 1 on failure, so it
 * can be used in health checks.
 *
 *   php aiTest.php
 *   php aiTest.php --provider kit --model azure.gpt-5.4
 */
class aiTest extends \Maintenance
{
    public function __construct()
    {
        parent::__construct();
        $this->addDescription('Ping the configured AI backend to ensure it is available');
        $this->addOption('provider', 'AI provider to test (default: $wgCEAIProvider)', false, true);
        $this->addOption('model', 'Model to use (default: configured model)', false, true);
    }

    public function execute()
    {
        $provider = $this->getOption('provider');
        $model = $this->getOption('model');

        try {
            $config = ($provider !== null || $model !== null)
                ? AIProviderConfig::fromGlobals($provider, $model)
                : null;
            $client = AIClientFactory::create($config);
        } catch (Exception $e) {
            $this->fatalError('Could not create AI client: ' . $e->getMessage());
        }

        $this->output('Pinging ' . $client->describe() . " ...\n");
        $start = microtime(true);
        $result = $client->ping();
        $elapsed = microtime(true) - $start;

        if (!$result['ok']) {
            $this->fatalError(sprintf("FAILED (%.2fs): %s", $elapsed, $result['message']));
        }
        $this->output(sprintf("OK (%.2fs)%s\n", $elapsed,
            $result['message'] !== '' ? ': ' . $result['message'] : ''));
    }
}

$maintClass = aiTest::class;
require_once(RUN_MAINTENANCE_IF_MAIN);
