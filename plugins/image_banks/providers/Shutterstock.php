<?php

namespace ImageBanks;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use SplFileInfo;

class Shutterstock extends Provider
{
    private ClientInterface $client;

    /**
     * Initialise the server-side Shutterstock search provider.
     *
     * @param array $lang Translated labels.
     * @param string $temp_dir_path Provider cache directory.
     * @param ClientInterface|null $client Optional HTTP client for local testing.
     */
    public function __construct(array $lang, string $temp_dir_path, ?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client();
        $this->id                = 2;
        $this->name              = "Shutterstock";
        $this->download_endpoint = "https://api.shutterstock.com/v2/images/";
        $this->configs = array(
            "shutterstock_token" => '',
            "shutterstock_result_limit" => "1000");
        $this->warning = "";
        $this->lang = $lang;
        $this->temp_dir_path = $temp_dir_path;
    }

    /** @inheritdoc */
    public function checkDependencies(): array
    {
        return isProviderActive($this->name) && $this->token() === ''
            ? [$this->lang['image_banks_shutterstock_token_required']]
            : [];
    }

    /**
     * @return string Configured bearer token or an empty string for unset or invalid credentials.
     */
    private function token(): string
    {
        $token = $this->configs['shutterstock_token'];
        return is_string($token) && strcasecmp($token, 'enter_token_here') !== 0
            && preg_match('/\A[A-Za-z0-9._~+\/-]+=*\z/', $token) ? $token : '';
    }

    /** @inheritdoc */
    public function buildConfigPageDefinition(array $page_def): array
        {
        $page_def[] = \config_add_text_input('shutterstock_token', $this->lang["image_banks_shutterstock_token"],false,800,true);
        $page_def[] = \config_add_text_input('shutterstock_result_limit', $this->lang["image_banks_shutterstock_result_limit"]);

        return $page_def;
        }

    /** @inheritdoc */
    public function runSearch(string $keywords, int $per_page = 24, int $page = 1, array $ctx = []): ProviderSearchResults
        {
        if($per_page < 3)
            {
            $per_page = 3;
            }
        elseif($per_page > 200)
            {
            $per_page = 200;
            }

        if($page < 1)
            {
            $page = 1;
            }

        $provider_results = new ProviderSearchResults();
        $token = $this->token();
        if ($token === '') {
            $provider_results->setError($this->lang['image_banks_shutterstock_token_required']);
            return $provider_results;
        }
        $search_hash = md5("{$token}--{$keywords}--{$per_page}--{$page}");
        $body = $this->getCache($search_hash, 24);
        if ($body === false) {
            try {
                $response = $this->client->request('GET', 'https://api.shutterstock.com/v2/images/search', [
                    'headers' => ['Authorization' => 'Bearer ' . $token],
                    'query' => [
                        'query' => $keywords,
                        'image_type' => 'photo',
                        'page' => $page,
                        'per_page' => $per_page,
                        'sort' => 'popular',
                        'view' => 'minimal',
                    ],
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => 10,
                    'connect_timeout' => 5,
                ]);
            } catch (GuzzleException $error) {
                $provider_results->setError($this->lang['image_banks_error_unexpected_response']);
                return $provider_results;
            }
            if ($response->getStatusCode() !== 200) {
                $provider_results->setError($this->lang[in_array($response->getStatusCode(), [401, 403], true)
                    ? 'image_banks_shutterstock_token_required'
                    : 'image_banks_error_unexpected_response']);
                return $provider_results;
            }
            $body = (string) $response->getBody();
        }
        $search_results = json_decode($body, true);
        if (!is_array($search_results['data'] ?? null)) {
            $provider_results->setError($this->lang['image_banks_error_unexpected_response']);
            return $provider_results;
        }
        if (isset($response)) {
            $this->setCache($search_hash, $body);
        }

        foreach($search_results["data"] as $result)
            {
            $preview = [];
            foreach (['preview_600_unwatermarked', 'huge_thumb', 'mosaic', 'preview', 'large_thumb'] as $size) {
                if (!empty($result['assets'][$size]['url'])) {
                    $preview = $result['assets'][$size];
                    break;
                }
            }
            $width = (int) ($preview['width'] ?? 0);
            $height = (int) ($preview['height'] ?? 0);

            // Allow for the so-called "whitestrip" which is not included in the returned dimensions.
            $whitestrip_size=17;
            if ($width>$height) {$height+=$whitestrip_size;} else {$width+=$whitestrip_size;}

            global $baseurl_short;
            $provider_result = new \ImageBanks\ProviderResult($result["id"], $this);
            $provider_result
                ->setTitle($result['description'])
                ->setOriginalFileUrl("")
                ->setProviderUrl($baseurl_short . "plugins/image_banks/pages/shutterstock_license.php?id=" . urlencode($result['id']) 
                . "&preview=" . urlencode(isset($result['assets']['preview_1500']['url'])?$result['assets']['preview_1500']['url']:'')
                . "&description=" . urlencode(isset($result['description'])?$result['description']:'')
                . "&filename=" . urlencode(isset($result['original_filename'])?$result['original_filename']:'')
                )
                ->setPreviewUrl($preview['url'] ?? '')
                ->setPreviewWidth($width)
                ->setPreviewHeight($height);

            $provider_results[] = $provider_result;
            }

        if($this->warning != "")
            {
            $provider_results->setWarning($this->warning);

            $this->warning = "";
            }

        $provider_results->total = count($provider_results);
        if(isset($search_results["total_count"]))
            {
            global $shutterstock_result_limit;
            // Cap at the configured total if the results are more than that.
            $provider_results->total = ($search_results["total_count"]>$shutterstock_result_limit?$shutterstock_result_limit:$search_results["total_count"]);
            }

        return $provider_results;
        }

    /** @inheritdoc */
    public function getDownloadFileInfo(string $file): SplFileInfo
        {
        return new SplFileInfo($file);
        }
}
