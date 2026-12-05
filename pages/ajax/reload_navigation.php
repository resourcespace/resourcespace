<?php

use Montala\ResourceSpace\UserInterfaceComponents\Icon;

include_once '../../include/boot.php';
include_once '../../include/authenticate.php';

$k = getval('k', '');
if (!isset($username) || ($k !== '' && !internal_share_access())) {
    http_response_code(403);
    exit;
}

render_header_links(['button' => Icon::EllipsisVertical]);
render_header_links(['button' => Icon::Menu, 'force_overflow' => true]);
