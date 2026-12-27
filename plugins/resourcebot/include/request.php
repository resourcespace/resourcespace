<?php

declare(strict_types=1);

/**
 * @param array $history Bounded local conversation.
 * @param string $scope Login-specific namespace.
 * @return string Signed continuation. Never trust client-supplied assistant messages.
 */
function resourcebot_sign(array $history, string $scope): string
{
    return hash_hmac('sha256', $scope . json_encode($history, JSON_THROW_ON_ERROR), $GLOBALS['scramble_key']);
}

/**
 * @param array $request Untrusted browser data.
 * @param string $scope Current user's login namespace.
 * @return array Authenticated conversation or empty state.
 */
function resourcebot_history(array $request, string $scope): array
{
    $history = $request['history'] ?? [];
    $signature = $request['signature'] ?? '';
    if (
        !is_array($history) || !is_string($signature)
        || ($history && (!hash_equals(resourcebot_sign($history, $scope), $signature) || $history['expires'] < time()))
    ) {
        throw new InvalidArgumentException();
    }
    return $history ?: ['messages' => [], 'steps' => 0, 'offer' => false];
}

/** @return string ResourceSpace release with working-copy revision when available. */
function resourcebot_version(): string
{
    $version = $GLOBALS['productversion'];
    if (is_dir(RESOURCESPACE_BASE_PATH . '/.svn') && function_exists('proc_open')) {
        $command = 'svn info --show-item revision ' . escapeshellarg(RESOURCESPACE_BASE_PATH);
        $revision = trim(run_command($command, false, [], 2));
        if (ctype_digit($revision)) {
            $version .= ' r' . $revision;
        }
    }
    return $version;
}

/**
 * @param string $json Browser turn.
 * @return array Plain display data and signed local continuation.
 * @throws InvalidArgumentException If malformed, expired or over the step cap.
 */
function resourcebot_request(string $json): array
{
    global $resourcebot_key, $resourcebot_user_limit, $resourcebot_site_limit, $resourcebot_tokens,
        $resourcebot_rounds, $userref, $language;

    if (strlen($json) > 320000 || empty($resourcebot_key)) {
        throw new InvalidArgumentException();
    }
    $data = json_decode($json, true, 12);
    $event = $data['event'] ?? '';
    $interaction = $data['interaction'] ?? '';
    $question = $data['question'] ?? '';
    $asking = in_array($event, ['question', 'onboarding'], true);
    if (
        !is_array($data['context'] ?? null) || !is_string($question) || mb_strlen($question) > 1000
        || !in_array($interaction, ['', 'activate', 'submit', 'input', 'refresh', 'other'], true)
        || ($asking ? trim($question) === '' : $question !== '')
        || (!$asking && !in_array($event, ['show', 'resume', 'screen', 'input', 'action'], true))
    ) {
        throw new InvalidArgumentException();
    }
    $scope = resourcebot_scope();
    if (($data['scope'] ?? null) !== $scope) {
        throw new InvalidArgumentException();
    }
    $history = resourcebot_history($data, $scope);
    if ($asking) {
        unset($history['previous_step'], $history['guide'], $history['visited'], $history['field_label']);
        $history['steps'] = 0;
        $history['goal'] = $question;
        $history['onboarding'] = $event === 'onboarding';
    } elseif (!$history['offer'] || $history['steps'] >= 12) {
        throw new InvalidArgumentException();
    }
    $caps = resourcebot_capabilities();
    $extensions = resourcebot_extensions();
    $routes = resourcebot_routes($caps) + array_column($extensions, 'route', 'page');
    $context = resourcebot_context($data['context'], $routes, $caps, $extensions);
    $step = null;
    $local = $asking ? null : resourcebot_next(
        $history['guide'] ?? '',
        $context,
        $history['previous_step'] ?? [],
        $interaction
    );
    $step_key = '';
    if (isset($local['step'])) {
        // Never send someone back around a completed menu or form after a redirect or detour.
        $step_key = $context['screen'] . '/' . $local['message'];
        if (in_array($step_key, $history['visited'] ?? [], true)) {
            $local = null;
        } elseif ($interaction === 'activate' && isset($history['previous_step']['key'])) {
            $history['visited'][] = $history['previous_step']['key'];
        }
    }
    if ($local !== null) {
        $step = $local['step'] ?? null;
        $result = [
            'answer' => resourcebot_instruction($local, $context, $history['guide']),
            'sources' => [],
            'complete' => $step === null,
        ];
        if ($step) {
            $history['previous_step'] = ['screen' => $context['screen'], 'key' => $step_key] + $step;
            $history['steps']++;
        } elseif (!empty($history['field_label'])) {
            $result['field_label'] = $history['field_label'];
            unset($history['field_label']);
        }
    } else {
        // New question or an unexpected screen. Only these turns use the provider.
        $key = resourcebot_api_key();
        if (!$key) {
            throw new InvalidArgumentException();
        }
        if (!resourcebot_reserve((int) $userref, (int) $resourcebot_user_limit, (int) $resourcebot_site_limit)) {
            throw new RuntimeException('limit', 429);
        }
        $context['guides'] = $asking ? resourcebot_catalogue($context, $question) : [];
        resourcebot_field_labels($context, $data['context']['fields'] ?? []);
        // Keep the latest question distinct from untrusted page data and completed conversations.
        $background = [
            'recent_conversation' => $history['messages'],
            'version' => resourcebot_version(),
            'language' => $language,
            'capabilities' => $caps,
            'mode' => $asking ? 'question' : 'recovery',
            'onboarding' => $history['onboarding'],
            'event' => $event,
            'interaction' => $interaction,
            'previous_step' => $asking ? null : ($history['previous_step'] ?? null),
            'page' => resourcebot_slice($context),
        ];
        $target = $asking ? resourcebot_setting_target($question) : null;
        if ($asking) {
            $background['settings'] = resourcebot_settings($routes);
            if ($target !== null) {
                [$section, $caption_key] = $target;
                $caption = $GLOBALS['lang'][$caption_key] ?? '';
                $labels = array_map(
                    static fn($entry) => is_array($entry) ? $entry[0] : $entry,
                    $background['settings'][$section] ?? []
                );
                if (isset($context['guides'][$section]) && in_array($caption, $labels, true)) {
                    $background['requested_setting'] = $caption;
                } else {
                    unset($context['guides'][$section], $background['page']['guides'][$section]);
                }
            }
        }
        $input = [
            ['role' => 'user', 'content' => json_encode($background, JSON_THROW_ON_ERROR)],
            ['role' => 'user', 'content' => $history['goal']],
        ];
        $transport = defined('RS_TEST_MODE') ? $GLOBALS['resourcebot_fixture'] : resourcebot_transport($key);
        $result = resourcebot_respond($input, $context, $transport, [
            'model' => $GLOBALS['resourcebot_model'], 'tokens' => $resourcebot_tokens,
            'rounds' => $resourcebot_rounds, 'question' => $asking,
        ], defined('RS_TEST_MODE') ? null : get_temp_dir(false, 'resourcebot_kb'));

        $history['guide'] = $result['guide'];
        $history['field_label'] = $result['field_label'] ?? '';
        if (isset($background['requested_setting'])) {
            $history['guide'] = $target[0];
            $history['field_label'] = $background['requested_setting'];
        }
        unset($result['guide'], $result['field_label'], $history['previous_step']);
        $history['steps'] = 0;
    }
    $result['step'] = $step;
    if ($asking) {
        // Guide instructions belong in the visible transcript only. They aren't questions or model answers.
        $history['messages'][] = ['role' => 'user', 'content' => $question];
        $history['messages'][] = ['role' => 'assistant', 'content' => $result['answer']];
        $history['messages'] = array_slice($history['messages'], -8);
    }
    $history['expires'] = time() + 3600;
    $history['offer'] = $step !== null || ($local === null && isset($history['guide']));
    if (!$history['offer']) {
        unset($history['guide'], $history['previous_step']);
    }
    return $result + ['history' => $history, 'signature' => resourcebot_sign($history, $scope)];
}
