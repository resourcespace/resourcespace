<?php

use ImageBanks\NoProvider;
use ImageBanks\Openverse;
use ImageBanks\ProviderSearchResults;

use function ImageBanks\getProviders;
use function ImageBanks\getProviderSelectInstance;
use function ImageBanks\providersCheckedAndActive;
use function ImageBanks\render_provider_search_result_link;

$rs_root = dirname(__DIR__, 3);
include_once "{$rs_root}/include/boot.php";
include_once "{$rs_root}/include/authenticate.php";

$search = getval("search", "");
$image_bank_provider_id = (int) getval("image_bank_provider_id", 0, true);
$per_page = (int) getval("per_page", get_per_page_cookie(), false, 'is_positive_int_loose');
$order_by = getval('order_by', '', false);
[$providers] = getProviders($image_banks_loaded_providers);
$providers_select_list = providersCheckedAndActive($providers);
$provider = isset($providers_select_list[$image_bank_provider_id])
    ? getProviderSelectInstance($providers, $image_bank_provider_id)
    : new NoProvider($lang, get_temp_dir(false, 'ImageBanks-NoProvider'));
$per_page = $provider->getSearchPageSize($per_page);
$is_openverse = $provider instanceof Openverse;
$openverse_sources = $is_openverse ? $provider->getSearchSources() : [];
$openverse_licences = $is_openverse ? $provider->getSearchLicences() : [];
$openverse_source = getval('openverse_source', '');
$openverse_licence = getval('openverse_licence', Openverse::DEFAULT_LICENCE);
if (!isset($openverse_sources[$openverse_source])) {
    $openverse_source = '';
}
$search_params = array(
    "search"                 => $search,
    "image_bank_provider_id" => $image_bank_provider_id,
    "search_image_banks"     => true,
    "order_by"               => $order_by,
    "per_page"               => $per_page
);
if ($is_openverse) {
    $search_params['openverse_source'] = $openverse_source;
    $search_params['openverse_licence'] = isset($openverse_licences[$openverse_licence])
        ? $openverse_licence
        : Openverse::DEFAULT_LICENCE;
}

// Paging functionality
$image_bank_search_url = "{$baseurl_short}plugins/image_banks/pages/search.php";
$bank_switch_params = array_diff_key($search_params, [
    'order_by' => true, 'openverse_source' => true, 'openverse_licence' => true,
]);
$url = generateURL($image_bank_search_url, $search_params);
$offset = (int) getval("offset", 0, false, 'is_positive_int_loose');
set_per_page_cookie($per_page);
$curpage = floor($offset / $per_page) + 1;
// End of Paging functionality


$results = new ProviderSearchResults();
if($image_bank_provider_id === 0)
    {
    $results->setError($lang['image_banks_provider_id_required']);
    }
elseif ($provider instanceof NoProvider)
    {
    $results->setError($lang['image_banks_provider_not_found']);
    }

else
    {
    rs_setcookie('image_bank_provider_id', $image_bank_provider_id, 0, '', '', false, false);
    $results = $provider->search($search, $per_page, $curpage, $search_params);
    }

$results_error = $results->getError();
$results_warning = $results->getWarning();
$totalpages = ceil($results->total / $per_page);
$can_import = checkperm('c') || checkperm('d');
$can_import_page = false;
if ($can_import && $provider->allowsPageImport()) {
    foreach ($results as $result) {
        if ($result->getOriginalFileUrl()) {
            $can_import_page = true;
            break;
        }
    }
}

include_once "{$rs_root}/include/header.php";
?>
<div class="BasicsBox image-bank-toolbar">
    <div class="TopInpageNav">
        <div class="TopInpageNavLeft">
            <div id="SearchResultFound" class="InpageNavLeftBlock">
                <span class="Selected"><?php echo number_format($results->total); ?></span> <?php echo escape($lang["youfoundresults"]); ?>
            </div>
            <?php if ($providers_select_list !== []) { ?>
                <div class="InpageNavLeftBlock image-bank-picker">
                    <label for="image-bank-provider"><?php echo escape($lang['image_banks_image_bank']); ?>:</label>
                    <select id="image-bank-provider" name="image_bank_provider_id"
                        onchange="CentralSpaceLoad(this.value, true);">
                        <?php if ($provider instanceof NoProvider) { ?>
                            <option value="" disabled selected><?php echo escape($lang['unknown']); ?></option>
                        <?php } ?>
                        <?php foreach ($providers_select_list as $provider_id => $name) {
                            echo render_dropdown_option(
                                generateURL($image_bank_search_url, $bank_switch_params, [
                                    'image_bank_provider_id' => $provider_id,
                                ]),
                                $name,
                                [],
                                $image_bank_provider_id === $provider_id ? ' selected' : ''
                            );
                        } ?>
                    </select>
                </div>
            <?php } ?>
            <?php
            $sort_options = $provider->getSortOptions();
            if ($sort_options !== []) {
            ?>
            <div id="searchSortOrderContainer" class="InpageNavLeftBlock ">
                <select
                    name="order_by"
                    onchange="CentralSpaceLoad(this.value, true);"
                    aria-label="<?php echo escape($lang["sortorder"]); ?>"
                >
                    <?php
                    foreach ($sort_options as $sort_by => $name) {
                        echo render_dropdown_option(
                            generateURL($image_bank_search_url, $search_params, ['order_by' => $sort_by]),
                            $name,
                            [],
                            $order_by === $sort_by ? ' selected' : ''
                        );
                    }
                    ?>
                </select>
            </div>
            <?php
            }
            ?>
            <?php if ($is_openverse) { ?>
            <div class="InpageNavLeftBlock">
                <select name="openverse_source" onchange="CentralSpaceLoad(this.value, true);"
                    aria-label="<?php echo escape($lang['image_banks_openverse_source']); ?>">
                    <?php
                    foreach ($openverse_sources as $source => $label) {
                        echo render_dropdown_option(
                            generateURL($image_bank_search_url, $search_params, ['openverse_source' => $source]),
                            $label,
                            [],
                            $openverse_source === $source ? ' selected' : ''
                        );
                    }
                    ?>
                </select>
            </div>
            <div class="InpageNavLeftBlock">
                <select name="openverse_licence" onchange="CentralSpaceLoad(this.value, true);"
                    aria-label="<?php echo escape($lang['image_banks_openverse_licence']); ?>">
                    <?php foreach ($openverse_licences as $licence => $label) {
                        echo render_dropdown_option(
                            generateURL($image_bank_search_url, $search_params, ['openverse_licence' => $licence]),
                            $label,
                            [],
                            $search_params['openverse_licence'] === $licence ? ' selected' : ''
                        );
                    } ?>
                </select>
            </div>
            <?php } ?>
            <div class="InpageNavLeftBlock">
                <select
                    name="per_page"
                    onchange="CentralSpaceLoad(this.value, true);"
                    aria-label="<?php echo escape($lang['perpage']); ?>"
                >
                    <?php
                    $page_sizes = $is_openverse ? [10, 20] : $results_display_array;
                    $page_sizes = array_unique(array_map($provider->getSearchPageSize(...), $page_sizes));
                    if (!in_array($per_page, $page_sizes, true)) {
                        array_unshift($page_sizes, $per_page);
                    }
                    foreach ($page_sizes as $results_display_per_page) {
                        echo render_dropdown_option(
                            generateURL(
                                $image_bank_search_url,
                                $search_params,
                                ['per_page' => $results_display_per_page]
                            ),
                            str_replace('?', $results_display_per_page, $lang['perpage_option']),
                            [],
                            $results_display_per_page === $per_page ? ' selected' : ''
                        );
                    }
                    ?>
                </select>
            </div>
            <?php if ($can_import_page) { ?>
                <div class="InpageNavLeftBlock">
                    <button type="button" id="image-bank-import-all" onclick="importImageBankPage(this);">
                        <i class="icon-copy" aria-hidden="true"></i>
                        <?php echo escape($lang['image_banks_import_all']); ?>
                    </button>
                </div>
            <?php } ?>
            <?php
            if($results_warning !== "")
                {
                ?>
                <div class="InpageNavLeftBlock image-bank-warning">
                    <strong><?php echo escape($lang['image_banks_warning']); ?></strong>
                    <?php echo escape($results_warning); ?>
                </div>
                <?php
                }
                ?>
        </div>
        <div class="TopInpageNavRight">
            <?php pager(false); ?>
        </div>
        <div class="clearerleft"></div>
    </div>
</div>
<div id="CentralSpaceResources" class="image-bank-results">
    <?php if (count($results) === 0) { ?>
        <div class="BasicsBox">
            <div class="NoFind">
                <p><?php echo escape($lang['searchnomatches']); ?></p>
                <?php if ($results_error !== '') { ?>
                    <p><?php echo escape($results_error); ?></p>
                <?php } ?>
            </div>
        </div>
    <?php } ?>

    <?php
    foreach ($results as $result) {
        $title = trim(strip_tags($result->getTitle()));
        $preview = $result->getPreviewUrl();
        $file = $result->getOriginalFileUrl();
        ?>
        <article class="resource-card normal ImageBanksResourcePanel">
            <?php
            render_provider_search_result_link($result, static function () use ($preview, $title, $result): void {
                if ($preview !== null && $preview !== '') {
                    echo render_preview_image($preview, [
                        'alt' => $title,
                        'data-preview-fallback' => $result->getPreviewFallbackUrl(),
                    ]);
                    echo '<i class="image-bank-preview-placeholder icon-images" aria-hidden="true"></i>';
                } else {
                    echo '<i class="icon-images" aria-hidden="true"></i>';
                }
            }, ['class' => ['resource-card-image', 'normal'], 'title' => $title]);
            ?>
            <div class="resource-card-content">
                <div class="resource-card-content-top">
                    <div class="resource-card-title">
                        <?php render_provider_search_result_link($result, static function () use ($title): void {
                            echo escape($title);
                        }, ['title' => $title]); ?>
                    </div>
                    <?php ImageBanks\render_provider_attribution($result); ?>
                </div>
                <?php if ($file !== null && $file !== '') {
                    $download_url = generateURL("{$baseurl_short}plugins/image_banks/pages/download.php", [
                        'file' => $file,
                        'id' => $result->getId(),
                        'image_bank_provider_id' => $image_bank_provider_id,
                    ]);
                    ?>
                    <div class="resource-card-content-bottom">
                        <div class="image-bank-actions">
                            <a href="<?php echo escape($download_url); ?>">
                                <i class="icon-download" aria-hidden="true"></i>
                                <?php echo escape($lang['download']); ?>
                            </a>
                            <?php if ($can_import) { ?>
                                <a href="<?php echo escape($file); ?>"
                                    class="image-bank-import"
                                    title="<?php echo escape($lang['image_banks_create_new_resource']); ?>"
                                    data-id="<?php echo escape($result->getId()); ?>"
                                    onclick="createNewResource(event, this);">
                                    <i class="icon-copy" aria-hidden="true"></i>
                                    <?php echo escape($lang['image_banks_import_resource']); ?>
                                </a>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </article>
    <?php } ?>
</div>
<?php if (!$provider instanceof NoProvider) { ?>
    <script>
        (() => {
            const headerBank = document.getElementById('SearchImageBanks');
            const selectedBank = <?php echo encode_js_value((string) $image_bank_provider_id); ?>;
            if (headerBank && headerBank.value !== selectedBank
                && Array.from(headerBank.options).some(option => option.value === selectedBank)) {
                headerBank.value = selectedBank;
                headerBank.dispatchEvent(new Event('change', {bubbles: true}));
            }
        })();
    </script>
<?php } ?>
<?php
include_once dirname(__DIR__) . '/include/image_banks_javascript.php';
include_once "{$rs_root}/include/footer.php";
