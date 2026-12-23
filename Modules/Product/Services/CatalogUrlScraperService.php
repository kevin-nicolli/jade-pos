<?php

namespace Modules\Product\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CatalogUrlScraperService
{
    private const MAX_HTML_BYTES = 3000000;
    private const MAX_IMAGES = 3;
    private const DEFAULT_LIST_LIMIT = 25;
    private const MAX_LIST_LIMIT = 100;
    private const MAX_LINK_CANDIDATES = 400;

    private const GENERIC_CATEGORY_NAMES = [
        'home', 'homepage', 'shop', 'store', 'products', 'product', 'all', 'all products',
        'catalog', 'catalogue', 'category', 'categories', 'collections', 'collection',
        'items', 'item', 'new', 'new arrivals', 'sale', 'deals', 'best sellers',
    ];

    public function scrape(string $url): array
    {
        $page = $this->loadPage($url);
        $product = $this->findProductNode($page['blocks']) ?? [];

        return $this->buildItem(
            $product,
            $page['meta'],
            $this->findBreadcrumbs($page['blocks']),
            $page['xpath'],
            $page['final_url']
        );
    }

    /**
     * Scrape a single product page or a category/product list page.
     *
     * @return array{type: string, items: array<int, array<string, mixed>>, found: int, skipped: int, truncated: bool, limit: int}
     */
    public function scrapeUrl(string $url, ?int $limit = null): array
    {
        $limit = $this->listLimit($limit);
        $page = $this->loadPage($url);
        $structured = $this->extractStructuredData($page['blocks']);

        if (count($structured['products']) > 1) {
            $found = count($structured['products']);
            $truncated = $found > $limit;
            $items = [];
            $breadcrumbs = $this->findBreadcrumbs($page['blocks']);

            foreach (array_slice($structured['products'], 0, $limit) as $index => $product) {
                $entryUrl = $this->absoluteHttpUrl((string) ($product['url'] ?? ''), $page['final_url']);
                $sourceUrl = $entryUrl !== '' ? $entryUrl : $page['final_url'];
                $items[] = $this->buildItem(
                    $product,
                    $page['meta'],
                    $breadcrumbs,
                    $page['xpath'],
                    $sourceUrl,
                    $sourceUrl,
                    $entryUrl !== '' ? $entryUrl : $page['final_url'] . '#item-' . ($index + 1)
                );
            }

            return [
                'type' => 'list',
                'items' => $items,
                'found' => $found,
                'skipped' => 0,
                'truncated' => $truncated,
                'limit' => $limit,
            ];
        }

        if ($structured['products'] !== []) {
            $item = $this->buildItem(
                $structured['products'][0],
                $page['meta'],
                $this->findBreadcrumbs($page['blocks']),
                $page['xpath'],
                $page['final_url']
            );

            return [
                'type' => 'product',
                'items' => [$item],
                'found' => 1,
                'skipped' => 0,
                'truncated' => false,
                'limit' => $limit,
            ];
        }

        $entries = $structured['entries'];
        if ($entries !== []) {
            $found = count($entries);
            $truncated = $found > $limit;
            $items = [];
            $skipped = 0;
            $seenUrls = [];
            $breadcrumbs = $this->findBreadcrumbs($page['blocks']);

            foreach (array_slice($entries, 0, $limit) as $index => $entry) {
                $entryUrl = $this->absoluteHttpUrl((string) ($entry['url'] ?? ''), $page['final_url']);
                $product = $entry['product'] ?? null;

                if (is_array($product) && $this->shouldUseStructuredProduct($product)) {
                    $items[] = $this->buildItem(
                        $product,
                        $page['meta'],
                        $breadcrumbs,
                        $page['xpath'],
                        $entryUrl !== '' ? $entryUrl : $page['final_url'],
                        $entryUrl !== '' ? $entryUrl : $page['final_url'],
                        $entryUrl !== '' ? $entryUrl : $page['final_url'] . '#item-' . ($index + 1)
                    );
                    continue;
                }

                if ($entryUrl === '') {
                    if (is_array($product) && $product !== []) {
                        $items[] = $this->buildItem(
                            $product,
                            $page['meta'],
                            $breadcrumbs,
                            $page['xpath'],
                            $page['final_url'],
                            $page['final_url'],
                            $page['final_url'] . '#item-' . ($index + 1)
                        );
                    } else {
                        $skipped++;
                    }
                    continue;
                }

                if (isset($seenUrls[$entryUrl])) {
                    continue;
                }
                $seenUrls[$entryUrl] = true;

                try {
                    $items[] = $this->scrape($entryUrl);
                } catch (RuntimeException) {
                    $skipped++;
                }
            }

            if ($items === []) {
                throw new RuntimeException('Could not scrape any products from the list page.');
            }

            return [
                'type' => 'list',
                'items' => $items,
                'found' => $found,
                'skipped' => $skipped,
                'truncated' => $truncated,
                'limit' => $limit,
            ];
        }

        $links = $this->collectProductLinks($page['xpath'], $page['final_url']);
        if ($links === []) {
            $item = $this->buildItem(
                [],
                $page['meta'],
                $this->findBreadcrumbs($page['blocks']),
                $page['xpath'],
                $page['final_url']
            );

            return [
                'type' => 'product',
                'items' => [$item],
                'found' => 1,
                'skipped' => 0,
                'truncated' => false,
                'limit' => $limit,
            ];
        }

        $found = count($links);
        $truncated = $found > $limit;
        $items = [];
        $skipped = 0;

        foreach (array_slice($links, 0, $limit) as $link) {
            try {
                $items[] = $this->scrape($link);
            } catch (RuntimeException) {
                $skipped++;
            }
        }

        if ($items === []) {
            throw new RuntimeException('Could not scrape any products from the product links on this page.');
        }

        return [
            'type' => 'list',
            'items' => $items,
            'found' => $found,
            'skipped' => $skipped,
            'truncated' => $truncated,
            'limit' => $limit,
        ];
    }

    /**
     * @return array{final_url: string, xpath: DOMXPath, meta: array<string, array<int, string>>, blocks: array<int, mixed>}
     */
    private function loadPage(string $url): array
    {
        $url = trim($url);
        if (!$this->isHttpUrl($url)) {
            throw new RuntimeException('Enter a valid product page URL starting with http:// or https://.');
        }

        $response = $this->fetch($url);
        $finalUrl = trim((string) ($response->effectiveUri() ?? '')) ?: $url;
        $html = $response->body();

        if (strlen($html) > self::MAX_HTML_BYTES) {
            throw new RuntimeException('The product page is too large to scrape.');
        }

        [, $xpath] = $this->parseHtml($html);

        return [
            'final_url' => $finalUrl,
            'xpath' => $xpath,
            'meta' => $this->metaTags($xpath),
            'blocks' => $this->jsonLdBlocks($xpath),
        ];
    }

    /**
     * @return array{products: array<int, array<string, mixed>>, entries: array<int, array{product: ?array, url: string}>}
     */
    private function extractStructuredData(array $blocks): array
    {
        $products = [];
        $entries = [];

        foreach ($blocks as $block) {
            $this->walkStructuredData($block, $products, $entries, 0, false);
        }

        return ['products' => $products, 'entries' => $entries];
    }

    private function walkStructuredData(mixed $value, array &$products, array &$entries, int $depth, bool $insideItemList): void
    {
        if (!is_array($value) || $depth > 8) {
            return;
        }

        $type = $value['@type'] ?? null;

        if ($type !== null && $this->typeContains($type, ['itemlist'])) {
            $elements = $value['itemListElement'] ?? null;
            if (is_array($elements)) {
                foreach ($elements as $element) {
                    $entry = $this->listEntry($element);
                    if ($entry !== null) {
                        $entries[] = $entry;
                    }
                }
            }

            foreach ($value as $key => $child) {
                if ($key === 'itemListElement') {
                    continue;
                }
                if (is_array($child)) {
                    $this->walkStructuredData($child, $products, $entries, $depth + 1, true);
                }
            }

            return;
        }

        if ($type !== null && $this->typeContains($type, ['product', 'productgroup', 'individualproduct'])) {
            if (!$insideItemList) {
                $products[] = $value;
            }

            return;
        }

        foreach ($value as $child) {
            if (is_array($child)) {
                $this->walkStructuredData($child, $products, $entries, $depth + 1, $insideItemList);
            }
        }
    }

    /**
     * @return array{product: ?array, url: string}|null
     */
    private function listEntry(mixed $element): ?array
    {
        if (is_string($element)) {
            $url = trim($element);

            return $this->looksLikeUrl($url) ? ['product' => null, 'url' => $url] : null;
        }

        if (!is_array($element)) {
            return null;
        }

        $type = $element['@type'] ?? null;
        $item = $element['item'] ?? null;
        $product = null;

        if ($type !== null && $this->typeContains($type, ['product', 'productgroup', 'individualproduct'])) {
            $product = $element;
        } elseif (is_array($item) && isset($item['@type']) && $this->typeContains($item['@type'], ['product', 'productgroup', 'individualproduct'])) {
            $product = $item;
        } elseif (is_array($item) && (isset($item['name']) || isset($item['sku']) || isset($item['offers']))) {
            $product = $item;
        }

        $url = '';
        $candidates = [
            is_array($product) ? ($product['url'] ?? null) : null,
            $element['url'] ?? null,
            is_array($item) ? ($item['url'] ?? null) : null,
            is_string($item) ? $item : null,
            is_array($item) ? ($item['@id'] ?? null) : null,
            $element['@id'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $this->looksLikeUrl(trim($candidate))) {
                $url = trim($candidate);
                break;
            }
        }

        if ($product === null && $url === '') {
            return null;
        }

        return ['product' => $product, 'url' => $url];
    }

    private function looksLikeUrl(string $value): bool
    {
        if ($value === '') {
            return false;
        }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
            return true;
        }

        return $this->isHttpUrl($value) || str_starts_with($value, '//');
    }

    private function shouldUseStructuredProduct(array $product): bool
    {
        foreach (['offers', 'price', 'sku', 'mpn', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14', 'ean', 'upc', 'image', 'description'] as $key) {
            if (!empty($product[$key])) {
                return true;
            }
        }

        return false;
    }

    private function buildItem(
        array $product,
        array $meta,
        array $breadcrumbs,
        DOMXPath $xpath,
        string $baseUrl,
        ?string $sourceUrl = null,
        ?string $skuKey = null
    ): array {
        $sourceUrl = $sourceUrl ?? $baseUrl;

        $name = $this->firstNonEmpty([
            $this->scalarText($product['name'] ?? null),
            $this->meta($meta, 'og:title'),
            $this->meta($meta, 'twitter:title'),
            $this->firstNodeText($xpath, '//h1'),
            $this->firstNodeText($xpath, '//title'),
        ]);
        $siteName = $this->firstNonEmpty([
            $this->meta($meta, 'og:site_name'),
            $this->meta($meta, 'application-name'),
        ]);
        $brand = $this->firstNonEmpty([
            $this->scalarText($product['brand'] ?? null),
            $this->scalarText($product['manufacturer'] ?? null),
            $this->meta($meta, 'product:brand'),
            $this->meta($meta, 'og:brand'),
            $this->meta($meta, 'brand'),
            $this->firstNodeText($xpath, '//*[@itemprop="brand"]'),
        ]);
        $barcode = $this->barcode($product, $meta);
        $sku = $this->firstNonEmpty([
            $this->scalarText($product['sku'] ?? null),
            $this->scalarText($product['mpn'] ?? null),
            $this->scalarText($product['productID'] ?? null),
            $this->scalarText($product['productId'] ?? null),
            $this->meta($meta, 'product:retailer_item_id'),
            $this->meta($meta, 'product:sku'),
            $this->meta($meta, 'sku'),
            $this->meta($meta, 'mpn'),
            $barcode,
        ]);
        if ($sku === '') {
            $sku = 'URL-' . strtoupper(substr(sha1($skuKey ?? $sourceUrl), 0, 10));
        }

        $category = $this->category($product, $meta, $breadcrumbs, $xpath, $name, $siteName, $sku, $sourceUrl);
        $description = $this->firstNonEmpty([
            $this->scalarText($product['description'] ?? null),
            $this->meta($meta, 'og:description'),
            $this->meta($meta, 'twitter:description'),
            $this->meta($meta, 'description'),
            $this->firstParagraphText($xpath),
        ]);
        if (mb_strlen($description) > 2000) {
            $description = mb_substr($description, 0, 2000);
        }

        $price = $this->price($product, $meta);
        $packInfo = $this->packInfo($product, $meta);
        $images = $this->images($product, $meta, $xpath, $baseUrl);

        return [
            'source_sku' => $sku,
            'barcode' => $barcode,
            'name' => $name !== '' ? $name : $sku,
            'brand' => $brand,
            'category' => $category,
            'unit' => '',
            'pack_info' => $packInfo,
            'description' => $description,
            'retail_price' => $price,
            'wholesale_price' => null,
            'image_url' => $images[0] ?? '',
            'image_urls' => $images,
            'source_url' => $sourceUrl,
            'status' => 'pending',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function collectProductLinks(DOMXPath $xpath, string $baseUrl): array
    {
        $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $baseKey = $this->urlKey($baseUrl);
        $links = [];
        $seen = [];

        foreach ($xpath->query('//a[@href]') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if ($this->insideChrome($node)) {
                continue;
            }

            $href = trim($node->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('/^(javascript|mailto|tel|data):/i', $href) === 1) {
                continue;
            }

            $resolved = $this->absoluteHttpUrl($href, $baseUrl);
            if ($resolved === '') {
                continue;
            }

            $parts = parse_url($resolved);
            if (!is_array($parts)) {
                continue;
            }
            if (strtolower((string) ($parts['host'] ?? '')) !== $baseHost) {
                continue;
            }

            $path = (string) ($parts['path'] ?? '');
            if ($path === '' || $path === '/') {
                continue;
            }
            if ($this->urlKey($resolved) === $baseKey) {
                continue;
            }
            if (preg_match('/\.(?:jpe?g|png|gif|webp|svg|ico|pdf|zip|css|js|xml|json|mp4)$/i', $path) === 1) {
                continue;
            }
            if (preg_match('/(?:^|\/)(?:cart|checkout|account|login|logout|register|signup|wishlist|compare|search|blog|news|about|about-us|contact|contact-us|faq|privacy|privacy-policy|terms|shipping|returns?)(?:\/|$)/i', $path) === 1) {
                continue;
            }

            $query = (string) ($parts['query'] ?? '');
            if (preg_match('/(?:^|&)(?:page|paged|sort|orderby|filter|add-to-cart)=/i', $query) === 1) {
                continue;
            }

            $context = strtolower($this->linkContext($node));
            $text = strtolower($this->cleanText($node->textContent));
            if (preg_match('/\b(add to cart|add to bag|buy now|quick view|wishlist|compare|view all|load more|next|previous)\b/i', $text . ' ' . $context) === 1) {
                continue;
            }

            $score = 0;
            if (preg_match('/(product|item|card|grid|collection|catalog|tile|goods|shop-item|loop)/i', $context) === 1) {
                $score += 2;
            }
            if (preg_match('#/(?:product|products|item|items|p|dp|goods|catalog|shop)/#i', strtolower($path) . '/') === 1) {
                $score += 2;
            }
            if ($xpath->query('.//img', $node)->length > 0) {
                $score += 1;
            }
            if ($score < 1) {
                continue;
            }

            $key = $this->urlKey($resolved);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $links[] = $resolved;

            if (count($links) >= self::MAX_LINK_CANDIDATES) {
                break;
            }
        }

        return $links;
    }

    private function insideChrome(DOMElement $node): bool
    {
        for ($parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
            $tag = strtolower($parent->tagName);
            if (in_array($tag, ['nav', 'header', 'footer'], true)) {
                return true;
            }
            $role = strtolower($parent->getAttribute('role'));
            if (in_array($role, ['navigation', 'banner', 'contentinfo'], true)) {
                return true;
            }
        }

        return false;
    }

    private function linkContext(DOMElement $node): string
    {
        $parts = [
            $node->getAttribute('class'),
            $node->getAttribute('id'),
            $node->getAttribute('data-testid'),
            $node->getAttribute('aria-label'),
            $node->getAttribute('title'),
        ];

        $parent = $node->parentNode;
        for ($depth = 0; $depth < 2 && $parent instanceof DOMElement; $depth++, $parent = $parent->parentNode) {
            $parts[] = $parent->getAttribute('class');
            $parts[] = $parent->getAttribute('id');
        }

        return implode(' ', array_filter($parts, fn ($part) => trim((string) $part) !== ''));
    }

    private function urlKey(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return strtolower($url);
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $query = (string) ($parts['query'] ?? '');

        if ($query !== '') {
            parse_str($query, $params);
            foreach (array_keys($params) as $key) {
                if (preg_match('/^(utm_|fbclid|gclid|mc_)/i', (string) $key) === 1) {
                    unset($params[$key]);
                }
            }
            ksort($params);
            $query = http_build_query($params);
        }

        return $host . $path . ($query !== '' ? '?' . $query : '');
    }

    private function absoluteHttpUrl(string $value, string $baseUrl): string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value === '' || str_starts_with($value, '#') || preg_match('/^(javascript|mailto|tel|data):/i', $value) === 1) {
            return '';
        }

        if (str_starts_with($value, '//')) {
            $value = $this->baseScheme($baseUrl) . ':' . $value;
        } elseif (!preg_match('/^https?:\/\//i', $value)) {
            $value = $this->resolveRelative($baseUrl, $value);
        }

        return preg_match('/^https?:\/\//i', $value) === 1 ? $value : '';
    }

    private function listLimit(?int $limit): int
    {
        $value = $limit ?? (int) config('catalog_import.max_list_items', self::DEFAULT_LIST_LIMIT);
        if ($value < 1) {
            $value = self::DEFAULT_LIST_LIMIT;
        }

        return min($value, self::MAX_LIST_LIMIT);
    }

    private function isHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    private function fetch(string $url): Response
    {
        try {
            $response = Http::timeout(20)
                ->connectTimeout(10)
                ->withHeaders([
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                ->withUserAgent('Mozilla/5.0 (compatible; JadePOS-CatalogImport/1.0)')
                ->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not load the product URL: ' . $e->getMessage(), 0, $e);
        }

        if (!$response->successful()) {
            throw new RuntimeException('Could not load the product URL (HTTP ' . $response->status() . ').');
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        if ($contentType !== '' && !str_contains($contentType, 'html')) {
            throw new RuntimeException('The URL did not return an HTML product page.');
        }

        if (trim($response->body()) === '') {
            throw new RuntimeException('The product page is empty.');
        }

        return $response;
    }

    /**
     * @return array{0: DOMDocument, 1: DOMXPath}
     */
    private function parseHtml(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return [$dom, new DOMXPath($dom)];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function metaTags(DOMXPath $xpath): array
    {
        $tags = [];

        foreach ($xpath->query('//meta') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }

            $content = $this->cleanText($node->getAttribute('content'));
            if ($content === '') {
                continue;
            }

            $keys = array_filter([
                strtolower(trim($node->getAttribute('property'))),
                strtolower(trim($node->getAttribute('name'))),
                strtolower(trim($node->getAttribute('itemprop'))),
            ]);

            foreach ($keys as $key) {
                $tags[$key][] = $content;
            }
        }

        return $tags;
    }

    /**
     * @return array<int, mixed>
     */
    private function jsonLdBlocks(DOMXPath $xpath): array
    {
        $blocks = [];

        foreach ($xpath->query('//script') as $script) {
            if (!$script instanceof DOMElement) {
                continue;
            }

            if (!str_contains(strtolower($script->getAttribute('type')), 'ld+json')) {
                continue;
            }

            $decoded = json_decode(trim($script->textContent), true);
            if (is_array($decoded)) {
                $blocks[] = $decoded;
            }
        }

        return $blocks;
    }

    private function findProductNode(array $blocks): ?array
    {
        foreach ($blocks as $block) {
            $found = $this->productNodeIn($block, 0);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function productNodeIn(mixed $value, int $depth): ?array
    {
        if (!is_array($value) || $depth > 8) {
            return null;
        }

        if (isset($value['@type']) && $this->typeContains($value['@type'], ['product', 'productgroup', 'individualproduct'])) {
            return $value;
        }

        foreach ($value as $child) {
            if (is_array($child)) {
                $found = $this->productNodeIn($child, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function findBreadcrumbs(array $blocks): array
    {
        $crumbs = [];

        foreach ($blocks as $block) {
            $this->collectBreadcrumbs($block, $crumbs, 0);
        }

        return array_values(array_unique($crumbs));
    }

    private function collectBreadcrumbs(mixed $value, array &$crumbs, int $depth): void
    {
        if (!is_array($value) || $depth > 8) {
            return;
        }

        if (isset($value['@type']) && $this->typeContains($value['@type'], ['breadcrumblist'])) {
            $items = $value['itemListElement'] ?? [];
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }

                    $name = $this->scalarText($item['name'] ?? ($item['item']['name'] ?? null));
                    if ($name !== '') {
                        $crumbs[] = $name;
                    }
                }
            }
        }

        foreach ($value as $child) {
            if (is_array($child)) {
                $this->collectBreadcrumbs($child, $crumbs, $depth + 1);
            }
        }
    }

    private function typeContains(mixed $type, array $needles): bool
    {
        foreach ((array) $type as $item) {
            if (!is_string($item)) {
                continue;
            }

            $normalized = strtolower(trim((string) preg_replace('/^https?:\/\/schema\.org\//i', '', $item)));
            if (in_array($normalized, $needles, true)) {
                return true;
            }
        }

        return false;
    }

    private function meta(array $tags, string $key): string
    {
        return (string) ($tags[strtolower($key)][0] ?? '');
    }

    private function firstNodeText(DOMXPath $xpath, string $query): string
    {
        foreach ($xpath->query($query) as $node) {
            $text = $this->cleanText($node->textContent);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function firstParagraphText(DOMXPath $xpath): string
    {
        foreach ($xpath->query('//p') as $node) {
            $text = $this->cleanText($node->textContent);
            if (mb_strlen($text) >= 30) {
                return $text;
            }
        }

        return '';
    }

    private function scalarText(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return $this->cleanText((string) $value);
        }

        if (!is_array($value)) {
            return '';
        }

        foreach (['name', 'value', '@value', 'text', 'url'] as $key) {
            if (array_key_exists($key, $value)) {
                $text = $this->scalarText($value[$key]);
                if ($text !== '') {
                    return $text;
                }
            }
        }

        foreach ($value as $item) {
            $text = $this->scalarText($item);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function cleanText(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private function firstNonEmpty(array $values): string
    {
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function barcode(array $product, array $meta): string
    {
        $raw = $this->firstNonEmpty([
            $this->scalarText($product['gtin13'] ?? null),
            $this->scalarText($product['gtin'] ?? null),
            $this->scalarText($product['gtin12'] ?? null),
            $this->scalarText($product['gtin14'] ?? null),
            $this->scalarText($product['gtin8'] ?? null),
            $this->scalarText($product['ean'] ?? null),
            $this->scalarText($product['upc'] ?? null),
            $this->meta($meta, 'product:gtin'),
            $this->meta($meta, 'product:barcode'),
            $this->meta($meta, 'gtin'),
        ]);

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (in_array(strlen($digits), [8, 12, 13, 14], true)) {
            return $digits;
        }

        return '';
    }

    private function category(
        array $product,
        array $meta,
        array $breadcrumbs,
        DOMXPath $xpath,
        string $productName,
        string $siteName,
        string $sku,
        string $url
    ): string {
        $categoryValues = [];
        foreach ([$product['category'] ?? null, $product['productCategory'] ?? null] as $value) {
            foreach ((array) $value as $item) {
                foreach ($this->splitCategory($this->scalarText($item)) as $part) {
                    $categoryValues[] = $part;
                }
            }
        }

        foreach (['product:category', 'og:category', 'category', 'article:section'] as $key) {
            foreach ($meta[$key] ?? [] as $value) {
                foreach ($this->splitCategory($value) as $part) {
                    $categoryValues[] = $part;
                }
            }
        }

        $fromCategory = $this->pickCategory($categoryValues, $productName, $siteName);
        if ($fromCategory !== '') {
            return $fromCategory;
        }

        $allCrumbs = array_merge($breadcrumbs, $this->htmlBreadcrumbs($xpath));
        $fromCrumbs = $this->pickCategory($allCrumbs, $productName, $siteName);
        if ($fromCrumbs !== '') {
            return $fromCrumbs;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn ($segment) => $segment !== ''));
        $productSlug = $this->slug($productName);
        $skuSlug = strtolower($sku);

        foreach (array_reverse($segments) as $segment) {
            $decoded = rawurldecode($segment);
            if (preg_match('/\.[a-z0-9]{2,5}$/i', $decoded) === 1) {
                continue;
            }
            if (in_array(strtolower($decoded), self::GENERIC_CATEGORY_NAMES, true) || is_numeric($decoded)) {
                continue;
            }

            $segmentSlug = $this->slug($decoded);
            if ($segmentSlug === '' || $segmentSlug === $productSlug || strtolower($decoded) === $skuSlug) {
                continue;
            }

            return ucwords(str_replace(['-', '_'], ' ', $decoded));
        }

        return '';
    }

    /**
     * @return array<int, string>
     */
    private function splitCategory(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }

        $parts = preg_split('/\s*(?:>|›|»|\|)\s*/u', $value) ?: [$value];

        return array_values(array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn ($part) => $part !== ''));
    }

    /**
     * @param  array<int, string>  $candidates
     */
    private function pickCategory(array $candidates, string $productName, string $siteName): string
    {
        $productLower = mb_strtolower(trim($productName));
        $productSlug = $this->slug($productName);
        $siteLower = mb_strtolower(trim($siteName));

        foreach (array_reverse($candidates) as $candidate) {
            $candidate = $this->cleanText($candidate);
            $lower = mb_strtolower($candidate);
            if ($candidate === '' || in_array($lower, self::GENERIC_CATEGORY_NAMES, true)) {
                continue;
            }
            if ($lower === $siteLower || ($productLower !== '' && $lower === $productLower)) {
                continue;
            }
            if ($productSlug !== '' && $this->slug($candidate) === $productSlug) {
                continue;
            }

            return $candidate;
        }

        return '';
    }

    /**
     * @return array<int, string>
     */
    private function htmlBreadcrumbs(DOMXPath $xpath): array
    {
        $crumbs = [];
        $query = '//*[contains(concat(" ", normalize-space(@class), " "), " breadcrumb ")'
            . ' or contains(concat(" ", normalize-space(@class), " "), " breadcrumbs ")'
            . ' or contains(@aria-label, "readcrumb")'
            . ' or contains(@aria-label, "Breadcrumb")'
            . ' or @itemtype="https://schema.org/BreadcrumbList"]//a';

        foreach ($xpath->query($query) as $node) {
            $text = $this->cleanText($node->textContent);
            if ($text !== '') {
                $crumbs[] = $text;
            }
        }

        return array_values(array_unique($crumbs));
    }

    private function slug(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^\pL\pN]+/u', '-', $value) ?? $value;

        return trim($value, '-');
    }

    private function price(array $product, array $meta): ?float
    {
        $price = $this->priceFrom($product['offers'] ?? null);
        if ($price === null) {
            $price = $this->priceFrom($product['price'] ?? null);
        }
        if ($price !== null) {
            return $price;
        }

        foreach (['product:price:amount', 'og:price:amount', 'product:sale_price:amount', 'price'] as $key) {
            $price = $this->priceFrom($this->meta($meta, $key));
            if ($price !== null) {
                return $price;
            }
        }

        return null;
    }

    private function priceFrom(mixed $value): ?float
    {
        if (is_array($value)) {
            foreach (['price', 'lowPrice', 'priceSpecification', 'priceComponent'] as $key) {
                if (array_key_exists($key, $value)) {
                    $price = $this->priceFrom($value[$key]);
                    if ($price !== null) {
                        return $price;
                    }
                }
            }

            if (array_is_list($value)) {
                foreach ($value as $item) {
                    $price = $this->priceFrom($item);
                    if ($price !== null) {
                        return $price;
                    }
                }
            }

            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value >= 0 ? round((float) $value, 2) : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $number = preg_replace('/[^0-9.,\-]/', '', $value) ?? '';
        if ($number === '' || $number === '-' || $number === '.' || $number === ',') {
            return null;
        }

        if (str_contains($number, ',') && str_contains($number, '.')) {
            if (strrpos($number, ',') > strrpos($number, '.')) {
                $number = str_replace('.', '', $number);
                $number = str_replace(',', '.', $number);
            } else {
                $number = str_replace(',', '', $number);
            }
        } elseif (str_contains($number, ',')) {
            $number = preg_match('/,\d{1,2}$/', $number) === 1
                ? str_replace(',', '.', $number)
                : str_replace(',', '', $number);
        }

        if (!is_numeric($number)) {
            return null;
        }

        $amount = (float) $number;

        return $amount >= 0 ? round($amount, 2) : null;
    }

    private function packInfo(array $product, array $meta): string
    {
        $size = $this->firstNonEmpty([
            $this->scalarText($product['size'] ?? null),
            $this->meta($meta, 'product:size'),
        ]);
        if ($size !== '') {
            return $size;
        }

        $weight = $product['weight'] ?? null;
        if (is_array($weight)) {
            $value = $this->scalarText($weight['value'] ?? null);
            $unit = $this->firstNonEmpty([
                $this->scalarText($weight['unitText'] ?? null),
                $this->scalarText($weight['unitCode'] ?? null),
            ]);
            $weight = trim($value . ($unit !== '' ? ' ' . $unit : ''));
        } else {
            $weight = $this->scalarText($weight);
        }

        return $weight;
    }

    /**
     * @return array<int, string>
     */
    private function images(array $product, array $meta, DOMXPath $xpath, string $baseUrl): array
    {
        $images = [];
        $this->addImageValues($images, $product['image'] ?? null, $baseUrl);
        $this->addImageValues($images, $product['thumbnailUrl'] ?? null, $baseUrl);

        foreach (['og:image', 'og:image:url', 'og:image:secure_url', 'twitter:image', 'twitter:image:src', 'image'] as $key) {
            foreach ($meta[$key] ?? [] as $url) {
                $this->addImage($images, $url, $baseUrl);
                if (count($images) >= self::MAX_IMAGES) {
                    return $images;
                }
            }
        }

        foreach ($this->domImageCandidates($xpath, $baseUrl) as $url) {
            $this->addImage($images, $url, $baseUrl);
            if (count($images) >= self::MAX_IMAGES) {
                return $images;
            }
        }

        return $images;
    }

    private function addImageValues(array &$images, mixed $value, string $baseUrl): void
    {
        if (is_array($value)) {
            foreach (['url', 'contentUrl', '@id'] as $key) {
                if (isset($value[$key]) && is_string($value[$key])) {
                    $this->addImage($images, $value[$key], $baseUrl);
                    return;
                }
            }

            foreach ($value as $item) {
                $this->addImageValues($images, $item, $baseUrl);
                if (count($images) >= self::MAX_IMAGES) {
                    return;
                }
            }

            return;
        }

        if (is_string($value)) {
            $this->addImage($images, $value, $baseUrl);
        }
    }

    private function addImage(array &$images, string $source, string $baseUrl): void
    {
        $source = trim(html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($source === '' || preg_match('/^data:image\/svg/i', $source) === 1) {
            return;
        }

        if (str_starts_with($source, '//')) {
            $source = $this->baseScheme($baseUrl) . ':' . $source;
        } elseif (!preg_match('/^https?:\/\//i', $source) && !preg_match('/^data:/i', $source)) {
            $source = $this->resolveRelative($baseUrl, $source);
        }

        if (!preg_match('/^https?:\/\//i', $source) && !preg_match('/^data:image\//i', $source)) {
            return;
        }

        $path = strtolower((string) parse_url($source, PHP_URL_PATH));
        if (preg_match('/\.(svg|ico)$/i', $path) === 1) {
            return;
        }
        if (preg_match('/(?:^|[\/._-])(logo|sprite|icon|avatar|placeholder|blank|spacer|pixel|badge)(?:[\/._-]|$)/i', $path) === 1) {
            return;
        }

        if (!in_array($source, $images, true) && count($images) < self::MAX_IMAGES) {
            $images[] = $source;
        }
    }

    /**
     * @return array<int, string>
     */
    private function domImageCandidates(DOMXPath $xpath, string $baseUrl): array
    {
        $candidates = [];

        foreach ($xpath->query('//img') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }

            $width = (int) preg_replace('/\D+/', '', $node->getAttribute('width'));
            $height = (int) preg_replace('/\D+/', '', $node->getAttribute('height'));
            if (($width > 0 && $width < 120) || ($height > 0 && $height < 120)) {
                continue;
            }

            $source = $this->firstNonEmpty([
                $node->getAttribute('src'),
                $node->getAttribute('data-src'),
                $node->getAttribute('data-original'),
                $node->getAttribute('data-lazy-src'),
                $node->getAttribute('data-url'),
            ]);
            if ($source === '') {
                $srcset = trim($node->getAttribute('srcset'));
                if ($srcset !== '') {
                    $source = trim((string) preg_split('/\s+/', $srcset)[0]);
                }
            }
            if ($source === '') {
                continue;
            }

            $context = strtolower(implode(' ', [
                $source,
                $node->getAttribute('class'),
                $node->getAttribute('id'),
                $node->getAttribute('alt'),
            ]));
            if (preg_match('/(logo|icon|sprite|avatar|placeholder|banner|payment|badge)/i', $context) === 1) {
                continue;
            }

            $score = 0;
            if (preg_match('/(product|gallery|zoom|featured|main[-_ ]?image|upload|wp-content|photo)/i', $context) === 1) {
                $score += 2;
            }
            if ($width >= 300 || $height >= 300) {
                $score += 2;
            }
            if (preg_match('/^https?:\/\//i', $source) === 1) {
                $score += 1;
            }

            $resolved = str_starts_with($source, '//')
                ? $this->baseScheme($baseUrl) . ':' . $source
                : (preg_match('/^https?:\/\//i', $source) === 1 ? $source : $this->resolveRelative($baseUrl, $source));

            $candidates[] = ['url' => $resolved, 'score' => $score];
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_values(array_unique(array_column($candidates, 'url')));
    }

    private function baseScheme(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $scheme : 'https';
    }

    private function resolveRelative(string $baseUrl, string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, '?')) {
            $base = preg_replace('/\?.*$/', '', $baseUrl) ?? $baseUrl;

            return $base . $path;
        }

        if (str_starts_with($path, '#')) {
            return '';
        }

        $scheme = $this->baseScheme($baseUrl);
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $origin = $scheme . '://' . $host . ($port ? ':' . $port : '');

        if ($host === '') {
            return '';
        }

        if (str_starts_with($path, '/')) {
            return $origin . $path;
        }

        $basePath = (string) parse_url($baseUrl, PHP_URL_PATH);
        $directory = rtrim(str_replace('\\', '/', dirname($basePath !== '' ? $basePath : '/')), '/');
        $combined = ($directory === '' ? '' : $directory) . '/' . $path;

        $normalized = [];
        foreach (explode('/', $combined) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($normalized);
                continue;
            }
            $normalized[] = $segment;
        }

        return $origin . '/' . implode('/', $normalized);
    }
}
