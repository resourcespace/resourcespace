<?php

$stored_query = ps_value('SELECT query AS value FROM report WHERE ref = 1', [], '');
$old_report = <<<'SQL'
SELECT
TRIM( RIGHT ( diff, LENGTH ( diff ) - LOCATE ( '\n+', diff ) - 2 ) ) AS `Value`,
count(*) AS `Count`
FROM resource_log WHERE type = 'e'

# --- date ranges
# Make sure date is greater than FROM date
and date > DATE('[from-y]-[from-m]-[from-d]')
# Make sure date is less than TO date
and date > DATE('[to-y]-[to-m]-[to-d]')

group by 1 order by 2 desc limit 5000;
SQL;

// Compare the shipped SQL across line-ending and trailing-whitespace variations.
$normalise = static fn (string $sql): string => trim(preg_replace('/[ \t]+$/m', '', str_replace("\r\n", "\n", $sql)));
if ($normalise((string) $stored_query) === $normalise($old_report)) {
    $corrected = str_replace(
        ["and date > DATE('[from-y]-[from-m]-[from-d]')", "and date > DATE('[to-y]-[to-m]-[to-d]')"],
        ["and date >= DATE('[from-y]-[from-m]-[from-d]')", "and date < DATE_ADD(DATE('[to-y]-[to-m]-[to-d]'), INTERVAL 1 DAY)"],
        $stored_query
    );
    ps_query('UPDATE report SET query = ? WHERE ref = 1 AND BINARY query = ?', ['s', $corrected, 's', $stored_query]);
}
