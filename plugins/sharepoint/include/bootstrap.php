<?php

declare(strict_types=1);

const SHAREPOINT_BATCH_BYTES = 256 * 1024 * 1024;
const SHAREPOINT_DEFAULT_FILE_LIMIT = 8 * 1024 * 1024 * 1024;
const SHAREPOINT_BATCH_SECONDS = 45;

// Shared definitions for plugin entry points and offline tests.
require_once __DIR__ . '/GraphException.php';
require_once __DIR__ . '/SyncException.php';
require_once __DIR__ . '/GraphClient.php';
require_once __DIR__ . '/graph.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/locations.php';
require_once __DIR__ . '/scheduler.php';
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/publish.php';
require_once __DIR__ . '/preview.php';
