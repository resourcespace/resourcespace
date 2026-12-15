<?php

namespace ImageBanks;

require_once 'AbstractProvider.php';
require_once 'NoProvider.php';
require_once 'ProviderResult.php';
require_once 'ProviderSearchResults.php';
require_once 'MultipleInstanceProviderInterface.php';
require_once 'ProviderInstanceInterface.php';
require_once 'ResourceSpaceProviderInstance.php';

/**
 * Apply provider metadata to a newly imported resource after embedded metadata extraction.
 * @param int $resource Resource that received the file.
 * @param array $metadata Provider title and values for the standard metadata field short names.
 * @return void
 */
function apply_import_metadata(int $resource, array $metadata): void
{
    global $view_title_field;

    if ($metadata === [] || !get_edit_access($resource)) {
        return;
    }

    $plain_text_types = [
        FIELD_TYPE_TEXT_BOX_SINGLE_LINE,
        FIELD_TYPE_TEXT_BOX_MULTI_LINE,
        FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE,
    ];
    foreach (get_resource_field_data($resource, translate_value: false) ?: [] as $field) {
        $ref = (int) $field['ref'];
        if (!metadata_field_edit_access($ref)) {
            continue;
        }

        $is_title = $ref === (int) $view_title_field;
        $key = $is_title ? 'title' : $field['name'];
        if ($key === 'title' && !$is_title) {
            continue;
        }
        $value = $metadata[$key] ?? '';
        $type = (int) $field['type'];
        if ($type === FIELD_TYPE_DYNAMIC_KEYWORDS_LIST && $key === 'keywords' && is_array($value) && $value !== []) {
            $keywords = array_merge(array_values($field['nodes_values'] ?? []), $value);
            $keywords = array_unique(str_replace(NODE_NAME_STRING_SEPARATOR, ' ', $keywords));
            $value = count($keywords) === 1
                ? '"' . str_replace('"', '""', reset($keywords)) . '"'
                : implode(NODE_NAME_STRING_SEPARATOR, $keywords);
        } elseif (
            !is_string($value) || !in_array($type, $plain_text_types, true)
            || (!$is_title && trim($field['value'] ?? '') !== '')
        ) {
            continue;
        }

        if ($value !== '' && !update_field($resource, $ref, $value)) {
            debug('[image_banks] Could not apply imported field #' . $ref . ' to resource #' . $resource);
        }
    }
}


/**
 * Autoload providers
 * @return array List of loaded provider names
 */
function autoloadProviders(): array
    {
    $providers_path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'providers';

    if(!file_exists($providers_path) || !is_dir($providers_path))
        {
        return array();
        }

    $loaded_providers = array();

    $files = new \DirectoryIterator($providers_path);
    foreach($files as $file)
        {
        if($file->isDot())
            {
            continue;
            }

        $filename = $file->getFilename();

        require_once $providers_path . DIRECTORY_SEPARATOR . $filename;

        $loaded_providers[] = pathinfo($filename, PATHINFO_FILENAME);
        }

    return $loaded_providers;
    }


/**
 * Get loaded providers
 * @param array $loaded_providers
 * @return array{'providers': list<Provider>, 'errors': list<string>}
 */
function getProviders(array $loaded_providers): array
    {
    global $lang;

    $errors = $providers = [];

    foreach($loaded_providers as $loaded_provider)
        {
        $provider_class = "\ImageBanks\\$loaded_provider";

        $temp_dir_path = get_temp_dir(false, "ImageBanks-{$loaded_provider}");

        $provider = new $provider_class($lang, $temp_dir_path);

        if(!($provider instanceof Provider))
            {
            debug("[image_banks] Provider - {$loaded_provider} - MUST be an instance of Provider");
            continue;
            }

        $provider->registerConfigurationNeeds($GLOBALS);
        if ($provider instanceof MultipleInstanceProviderInterface)
            {
            $parse_errs = array_unique($provider->parseInstancesConfiguration());
            $errors = array_merge($errors, array_map(fn($E) => str_replace('%PROVIDER', $provider->getName(), $E), $parse_errs));
            }

        $providers[$provider->getId()] = $provider;
        }

    return [$providers, $errors];
    }

/**
 * Check that the untrusted file is a valid Providers' (or its instance) source.
 *
 * @param string $file Untrusted file URL
 * @param Provider $provider Image bank Provider
 */
function validFileSource(string $file, Provider $provider): bool
{
    $endpoint = $provider->getAllowedDownloadEndpoint();
    if (!filter_var($endpoint, FILTER_VALIDATE_URL) || !filter_var($file, FILTER_VALIDATE_URL)) {
        return false;
    }

    $base = parse_url($endpoint);
    $url = parse_url($file);
    $ports = ['http' => 80, 'https' => 443];
    $scheme = strtolower($base['scheme'] ?? '');
    if (
        !isset($ports[$scheme], $base['host'], $url['host'])
        || isset($base['user']) || isset($url['user'])
        || isset($base['pass']) || isset($url['pass'])
        || strtolower($url['scheme'] ?? '') !== $scheme
        || strcasecmp($url['host'], $base['host']) !== 0
        || ($url['port'] ?? $ports[$scheme]) !== ($base['port'] ?? $ports[$scheme])
    ) {
        return false;
    }

    $root = rtrim($base['path'] ?? '', '/') . '/';
    $path = $url['path'] ?? '';
    $decoded = rawurldecode($path);
    return str_starts_with($path, $root)
        && !str_contains($decoded, '\\')
        && !in_array('..', explode('/', $decoded), true);
}

/**
 * List providers' (instance) name.
 * @return array Returns an array where the key is the Providers' (or its instance) ID and the value is its name
 */
function listProviderInstanceNames(Provider $provider): array
    {
    if ($provider instanceof MultipleInstanceProviderInterface)
        {
        $instance_names = [];
        $provider_instances = $provider->getAllInstances();
        foreach ($provider_instances as $id => $instance)
            {
            $instance_names[$id] = sprintf('%s - %s', $provider->getName(), $instance->getName());
            }
        return $instance_names;
        }

    return [$provider->getId() => $provider->getName()];
    }

/**
 * Check if a Provider (or its instance) is selected as active from the plugins' setup page.
 * @param string $provider A providers' (or instance) name
 */
function isProviderActive(string $provider): bool
    {
    return in_array($provider, $GLOBALS['image_banks_selected_providers']);
    }

/**
 * Convert a list of providers to a list of providers (or their instances) that have all dependencies and are currently
 * active.
 *
 * @param list<Provider> $providers
 * @return array Returns an array where the key is the Providers' (or its instance) ID and the value is its name
 */
function providersCheckedAndActive(array $providers): array
    {
    $providers_select_list = [];
    foreach($providers as $provider)
        {
        if ($provider->checkDependencies() === [])
            {
            $providers_select_list += listProviderInstanceNames($provider);
            }
        }
    return array_filter($providers_select_list, 'ImageBanks\isProviderActive');
    }

/**
 * Helper function to generate an instance ID based on its Provider ID.
 */ 
function createProviderInstanceId(Provider $provider): callable
    {
    return fn(int $id) => computeProviderBaseInstanceId($provider) + $id;
    }

/** Helper function to compute a Providers' base ID (for multi-instance) */
function computeProviderBaseInstanceId(Provider $provider): int
    {
    if ($provider instanceof MultipleInstanceProviderInterface)
        {
        return $provider->getId() * IMAGE_BANKS_MAX_INSTANCE_COUNT; 
        }
    return $provider->getId(); 
    }

/**
 * Get a Provider (or its instance if multi-instance supported).
 *
 * @param array<Provider&MultipleInstanceProviderInterface> $providers
 * @param int $selected ID for the selected Provider (or its instance)
 */
function getProviderSelectInstance(array $providers, int $selected): Provider
    {
    // Normal providers
    if (isset($providers[$selected]))
        {
        return $providers[$selected];
        }

    // Multi-instance providers
    /** @var Provider&MultipleInstanceProviderInterface $provider */
    foreach ($providers as $provider_id => $provider)
        {
        if (!($provider instanceof MultipleInstanceProviderInterface))
            {
            continue;
            }

        $base_id = computeProviderBaseInstanceId($provider);
        $instance_id = $selected - $base_id;
        if ($instance_id >= 0 && $instance_id < IMAGE_BANKS_MAX_INSTANCE_COUNT)
            {
            $provider = $providers[$provider_id];
            return $provider->selectSystemInstance($selected);
            }
        }

    return new NoProvider($GLOBALS['lang'], get_temp_dir(false, 'ImageBanks-NoProvider'));
    }

/**
 * Render a Providers' search result link
 *
 * @param ProviderResult $result The search result we're rendering the link for
 * @param callable $content Link content. NEVER input unsafe data!
 * @param array $ctx External contextual info. Supported:
 *                   - class: array
 *                   - title: string
 *                   - force_provider_url: bool
 */
function render_provider_search_result_link(ProviderResult $result, callable $content, array $ctx)
    {
    $class = implode(' ', array_filter($ctx['class'] ?? []));
    $title = $ctx['title'] ?? '';
    $force_provider_url = $ctx['force_provider_url'] ?? false;

    $onclick = '';
    $target = ' target="_blank"';
    $href = $result->getProviderUrl();
    if ($result->getOriginalFileUrl() == '' && is_internal_url($href))
        {
        $onclick = ' onclick="ModalLoad(this.href); return false;"';
        $target = '';
        }

    if (!$force_provider_url && $result->getProvider()->allowViewPage())
        {
        $href = generateURL(
            "{$GLOBALS['baseurl']}/plugins/image_banks/pages/view.php",
            [
                'id' => $result->getId(),
            ]
        );
        $onclick = ' onclick="ModalLoad(this.href); return false;"';
        }
    ?>
    <a
        href="<?php echo escape($href); ?>"
        <?php echo $onclick . $target; ?>
        class="<?php echo escape($class); ?>"
        title="<?php echo escape($title); ?>"
        rel="noopener"
    ><?php $content(); ?></a>
    <?php
    }

/**
 * Render linked attribution and any available licence beneath a search result.
 * @param ProviderResult $result The result being rendered.
 * @return void
 */
function render_provider_attribution(ProviderResult $result): void
{
    $credit = $result->getAttribution();
    if ($credit === []) {
        return;
    }
    $link = static fn(string $url, string $label): string => '<a href="' . escape($url)
        . '" target="_blank" rel="noopener noreferrer">' . escape($label) . '</a>';
    echo '<div class="image-bank-attribution">' . strtr(escape($GLOBALS['lang']['image_banks_attribution']), [
        '%AUTHOR' => $link($credit['author_url'], $credit['author']),
        '%SOURCE' => $link($credit['source_url'], $credit['source']),
    ]);
    if (!empty($credit['license_url'])) {
        echo ' · ' . $link($credit['license_url'], $credit['license']);
    }
    echo '</div>';
}

/** Render information for the remote resource (generic term) view */
function render_view_metadata_item_narrow(string $label, string $value): string
    {
    return sprintf(
        '<div class="itemNarrow"><h3>%s</h3><p>%s</p></div>',
        escape($label),
        escape($value)
    );
    }
