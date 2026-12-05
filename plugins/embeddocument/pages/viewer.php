<?php

// Keep links issued before this feature moved to core working, including their access keys.
header('Location: ../../../pages/embeddocument/viewer.php?' . ($_SERVER['QUERY_STRING'] ?? ''), true, 307);
