<?php

$error_log_retention_days = filter_var(
    $error_log_retention_period,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);
if ($error_log_retention_days === false || $error_log_retention_days === 0) {
    return;
}

ps_query(
    'DELETE FROM `error_log` WHERE `date` < (NOW() - INTERVAL ? DAY)',
    ['i', $error_log_retention_days]
);
