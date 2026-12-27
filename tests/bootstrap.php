<?php

declare(strict_types=1);

use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;

// PHPUnit loads this file from a method. Keep the definition tables available to the helpers under test.
global $mime_types_by_extension, $permitted_html_tags, $permitted_html_attributes;

include_once dirname(__DIR__) . '/include/definitions.php';

// Load only files that define constants or functions.
include_once RESOURCESPACE_BASE_PATH . '/include/version.php';
include_once RESOURCESPACE_BASE_PATH . '/include/general_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/database_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/search_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/search_conditions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/search_plan.php';
include_once RESOURCESPACE_BASE_PATH . '/include/do_search.php';
include_once RESOURCESPACE_BASE_PATH . '/include/resource_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/collections_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/language_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/message_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/node_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/encryption_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/render_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/user_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/debug_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/log_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/file_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/config_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/plugin_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/migration_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/metadata_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/job_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/tab_functions.php';
include_once RESOURCESPACE_BASE_PATH . '/include/mime_types.php';
include_once RESOURCESPACE_BASE_PATH . '/include/CommandPlaceholderArg.php';
include_once RESOURCESPACE_BASE_PATH . '/include/annotation_functions.php';

// Classes (PSR-4 compliant) get handled by Composer's autoloader
include_once RESOURCESPACE_BASE_PATH . '/vendor/autoload.php';

require_once __DIR__ . '/Support/Browser/playwright_timeouts.php';

// PHPUnit emits this before setup, once per test and dataset, including plugin tests.
if (getenv('RS_PEST_PROGRESS') !== false) {
    Facade::instance()->registerSubscriber(new class implements PreparationStartedSubscriber {
        /**
         * Notify the supervising runner before the test starts.
         *
         * @param PreparationStarted $event Test about to run.
         * @return void
         */
        public function notify(PreparationStarted $event): void
        {
            if (file_put_contents(getenv('RS_PEST_PROGRESS'), $event->test()->id() . PHP_EOL, FILE_APPEND) === false) {
                throw new RuntimeException('Cannot notify the Pest runner of test progress.');
            }
        }
    });
}
