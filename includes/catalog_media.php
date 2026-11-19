<?php
// Only official HTTPS media and product links are rendered. No server-side fetching.
function catalogUrl(?string $url, string $store, bool $image = false): ?string {
    if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['port'])) return null;
    $hosts = [
        'FamilyMart' => ['www.family.co.jp'],
        'LAWSON' => ['www.lawson.co.jp'],
        '7-Eleven' => $image ? ['img-afd.7api-01.dp1.sej.co.jp', 'www.sej.co.jp'] : ['www.sej.co.jp'],
    ];
    return in_array(strtolower($parts['host'] ?? ''), $hosts[$store] ?? [], true) ? $url : null;
}
