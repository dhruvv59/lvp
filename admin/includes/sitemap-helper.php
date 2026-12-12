<?php
/**
 * Sitemap Auto-Update Helper
 * Automatically adds/updates/removes blog post URLs in sitemap.xml
 */

function getSitemapPath() {
    return realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . 'sitemap.xml';
}

function getSiteBaseUrl() {
    return 'https://www.lvprenewables.ie/';
}

/**
 * Add or update a blog post URL in sitemap.xml
 */
function sitemapAddOrUpdate($slug, $lastmod = null) {
    $sitemapPath = getSitemapPath();
    if (!file_exists($sitemapPath)) return false;

    $baseUrl = getSiteBaseUrl();
    $postUrl = $baseUrl . $slug;
    $lastmod = $lastmod ?: date('c');

    $xml = simplexml_load_file($sitemapPath);
    if (!$xml) return false;

    $namespaces = $xml->getNamespaces(true);
    $ns = $namespaces[''] ?? 'http://www.sitemaps.org/schemas/sitemap/0.9';

    $found = false;
    foreach ($xml->children($ns) as $urlNode) {
        $loc = (string)$urlNode->children($ns)->loc;
        if (rtrim($loc, '/') === rtrim($postUrl, '/')) {
            $urlNode->children($ns)->lastmod = $lastmod;
            $found = true;
            break;
        }
    }

    if (!$found) {
        $newUrl = $xml->addChild('url', null, $ns);
        $newUrl->addChild('loc', $postUrl, $ns);
        $newUrl->addChild('lastmod', $lastmod, $ns);
        $newUrl->addChild('priority', '0.64', $ns);
    }

    return saveSitemapFormatted($xml, $sitemapPath);
}

/**
 * Remove a blog post URL from sitemap.xml
 */
function sitemapRemove($slug) {
    $sitemapPath = getSitemapPath();
    if (!file_exists($sitemapPath)) return false;

    $baseUrl = getSiteBaseUrl();
    $postUrl = $baseUrl . $slug;

    $xml = simplexml_load_file($sitemapPath);
    if (!$xml) return false;

    $namespaces = $xml->getNamespaces(true);
    $ns = $namespaces[''] ?? 'http://www.sitemaps.org/schemas/sitemap/0.9';

    $dom = dom_import_simplexml($xml);
    foreach ($xml->children($ns) as $urlNode) {
        $loc = (string)$urlNode->children($ns)->loc;
        if (rtrim($loc, '/') === rtrim($postUrl, '/')) {
            $domNode = dom_import_simplexml($urlNode);
            $domNode->parentNode->removeChild($domNode);
            break;
        }
    }

    return saveSitemapFormatted($xml, $sitemapPath);
}

/**
 * Save sitemap with clean indentation
 */
function saveSitemapFormatted($xml, $path) {
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = true;
    $dom->loadXML($xml->asXML());
    return $dom->save($path) !== false;
}
