<?php

declare(strict_types=1);

const RESOURCEBOT_TEST_SETTINGS = [
    'model' => RESOURCEBOT_DEFAULT_MODEL, 'tokens' => 900, 'question' => true, 'rounds' => 4,
];
const RESOURCEBOT_TEST_SHOT = [
    'screen' => 'home', 'id' => '0123456789abcdef',
    'rows' => [[-1, 'header', '', 0, ''], [0, 'button', 'upload', 0, ''], [0, 'button', 'save', 1, '']],
];

/** @return array Example home page available to a user with search permission. */
function resourcebot_test_tree(): array
{
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'link', 'advancedsearch', 0, 'advancedsearch'];
    $context = resourcebot_context($shot, ['advancedsearch' => 'search_advanced.php']);
    $context['guides'] = resourcebot_catalogue($context);
    return $context;
}
