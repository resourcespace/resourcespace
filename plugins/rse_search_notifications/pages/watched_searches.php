<?php

// Keep links in existing search notifications usable after upgrading.
header('Location: ../../../pages/user/watched_searches.php?' . ($_SERVER['QUERY_STRING'] ?? ''), true, 307);
exit();
