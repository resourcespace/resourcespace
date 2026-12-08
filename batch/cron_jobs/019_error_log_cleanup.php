<?php

if (!is_positive_int_loose($error_log_retention_period)) {
    return;
}

ps_query(
    'DELETE FROM `error_log` WHERE `date` < (NOW() - INTERVAL ? DAY)',
    ['i', $error_log_retention_period]
);
