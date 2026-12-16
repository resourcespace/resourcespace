<?php

// Existing direct resource-share keys were derived from their creation second.
// Widen the key column, then expire those short links so the old keys cannot be guessed.
CheckDBStruct('dbstruct');
ps_query(
    'UPDATE external_access_keys
        SET expires = DATE_SUB(NOW(), INTERVAL 1 SECOND)
      WHERE resource IS NOT NULL
        AND collection IS NULL
        AND CHAR_LENGTH(TRIM(access_key)) <= 10
        AND (expires IS NULL OR expires > NOW())'
);
