<?php

# IMPORTANT NOTE: The functionality this script provides is now accessible via the front-end job runner, so 
#                 this script may be deprecated in future versions
#
# Reindex.php
#
# Reindexes all nodes. This should be unnecessary unless the node_keyword table has been corrupted.
#

include "../../include/boot.php";

if (PHP_SAPI != 'cli') {
    include "../../include/authenticate.php";
    if (!checkperm("a")) {
        exit("Permission denied");
    }
    $indexfield = getval('field', 0, true);
} elseif (isset($argv[1]) && is_int_loose($argv[1])) {
    $indexfield = $argv[1];
    if (isset($argv[2]) && $argv[2] == "nodebug") {
        $debug_log = false; // This will hobble performance
    }
}

// Disable sql_logging
$mysql_log_transactions = false;

set_time_limit(0);
echo "<pre>" . PHP_EOL;
$time_start = microtime(true);

// Reindex nodes, by field to minimise chance of memory issues
$allfields = get_resource_type_fields();
foreach ($allfields as $field) {
    if (isset($indexfield) && $indexfield != $field["ref"]) {
        continue;
    }

    if (PHP_SAPI == 'cli') {
        echo "Indexing nodes for field# " . $field["ref"] . " (" . $field["title"] . ")\n";
    }
    foreach (reindex_field_nodes($field) as $indexed => $count) {
        if ($indexed === 0) {
            echo "Found {$count} nodes for field #" . (int) $field['ref'] . " (" . escape($field['title']) . ")\n";
        } elseif (PHP_SAPI === 'cli') {
            echo round($indexed / $count * 100, 2) . "% completed {$indexed}/{$count} nodes for field #"
                . (int) $field['ref'] . " (" . $field['title'] . ")\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
        }
    }
}

$time_end = microtime(true);
$time     = $time_end - $time_start;

echo "Reindex took $time seconds" . PHP_EOL;
