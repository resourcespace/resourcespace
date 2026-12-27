<?php

declare(strict_types=1);

const RESOURCEBOT_KB = 'https://www.resourcespace.com/knowledge-base/';

/**
 * Keep short public search terms, including new product names. Drop whole tokens that look like
 * URLs, file paths, filenames, email addresses or identifiers. Never substitute the user's question.
 *
 * @param string $query Model-generated topic words.
 * @return string Up to four terms for the English public search.
 */
function resourcebot_topics(string $query): string
{
    $terms = preg_split('/\s+/u', strtolower($query), -1, PREG_SPLIT_NO_EMPTY);
    $words = preg_grep('/^(?:[a-z][a-z0-9]{0,29}(?:-[a-z0-9]{1,15})?|[0-9]{1,4})$/D', $terms);
    return implode(' ', array_slice($words, 0, 4));
}

/**
 * @param string $html Public KB response, never customer content.
 * @param bool $search Whether the page is a search result list.
 * @return array Public titles, safe article paths and bounded excerpts.
 */
function resourcebot_extract(string $html, bool $search): array
{
    if ($html === '' || strlen($html) > 600000) {
        return [];
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('//script|//style|//form|//nav|//noscript|//iframe') as $node) {
        $node->parentNode->removeChild($node);
    }
    $clean = static fn(string $s, int $limit) => mb_substr(trim(preg_replace('/\s+/u', ' ', $s)), 0, $limit);
    if (!$search) {
        $body = $xpath->query('//*[@role="main"]//div[contains(@class,"knowledge-base-content")][h2]')->item(0);
        if (!$body) {
            return [];
        }
        $parts = [];
        foreach ($xpath->query('.//p|.//h2|.//h3|.//li[not(.//p or .//li)]', $body) as $part) {
            $parts[] = $part->textContent;
        }
        return ['excerpt' => $clean(implode(' ', $parts), 2800)];
    }

    $results = [];
    foreach ($xpath->query('//*[@role="main"]//h3/a[@href]') as $link) {
        $path = $link->getAttribute('href');
        if (!preg_match('~^/knowledge-base/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+/?$~D', $path) || strlen($path) > 200) {
            continue;
        }
        $excerpt = $xpath->query('../following-sibling::p[1]', $link)->item(0);
        $results[] = [
            'title' => $clean($link->textContent, 110),
            'url' => 'https://www.resourcespace.com' . $path,
            'excerpt' => $clean($excerpt?->textContent ?? '', 380),
        ];
        if (count($results) === 4) {
            break;
        }
    }
    return $results;
}

/**
 * @param string $url Fixed public search URL or validated article from this turn.
 * @param callable $transport Bounded HTTPS transport.
 * @param string|null $directory Local temporary directory, null for uncached fixtures.
 * @return array Parsed public data. Failures leave answer-only assistance available.
 */
function resourcebot_kb(string $url, callable $transport, ?string $directory): array
{
    if (!resourcebot_public_url($url)) {
        return [];
    }
    $path = $directory . '/' . hash('sha256', $url) . '.json';
    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        if ($directory !== null && is_file($path) && filemtime($path) > time() - 3600) {
            $cached = json_decode((string) file_get_contents($path), true);
            if (is_array($cached)) {
                return $cached;
            }
        }
        $data = resourcebot_extract($transport($url, null), str_contains($url, '?'));
        if ($directory !== null && $data !== []) {
            file_put_contents($path, json_encode($data), LOCK_EX);
        }
        return $data;
    } catch (Exception $e) {
        debug('ResourceBot public Knowledge Base unavailable.');
        return $data ?? [];
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }
}

/**
 * @param string $url Candidate KB destination.
 * @return bool Only the public KB host, fixed search path or clean article slugs.
 */
function resourcebot_public_url(string $url): bool
{
    return str_starts_with($url, RESOURCEBOT_KB)
        && strlen($url) <= 250
        && preg_match(
            '~^(?:search\.php\?search=[a-z0-9-]+(?:\+[a-z0-9-]+){0,3}|(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+/?)$~D',
            substr($url, strlen(RESOURCEBOT_KB))
        ) === 1;
}
