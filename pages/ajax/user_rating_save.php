<?php

# AJAX ratings save

include "../../include/boot.php";
include "../../include/authenticate.php";

enforcePostRequest(true);

if (!save_current_user_rating((int) getval('ref', 0, false, is_positive_int_loose(...)), getval('rating', ''))) {
    http_response_code(403);
}
