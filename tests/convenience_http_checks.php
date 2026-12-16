<?php
// Fictional fixtures in the disposable test schema; no real product data.
$guest = [];
$catalogPath = '/pages/convenience_store.php?store=FamilyMart&calorie_limit=300';
checkAuth(requestAuth($catalogPath, $guest)['status'] === 302, 'Catalog requires authentication');
$page = requestAuth($catalogPath, $accounts['one']);
checkAuth(str_contains($page['body'], 'No products found'), 'Empty catalog supports manual entry');
$pdo->exec("INSERT INTO convenience_products (store, product_name, calories, protein, price) VALUES
    ('FamilyMart', 'Demo food <b>A</b>', 300, NULL, '100円（税込108円）'),
    ('FamilyMart', 'Above limit', 300.01, 1, NULL),
    ('LAWSON', 'Other store food', 200, 2, NULL),
    ('FamilyMart', 'Unknown calories', NULL, NULL, NULL),
    ('FamilyMart', 'Negative calories', -1, 1, NULL),
    ('FamilyMart', 'Negative protein', 100, -1, NULL),
    ('FamilyMart', 'Recorded zero', 0, 0, NULL)");
// Eligible fictional products carry official-host photo/source metadata.
$pdo->exec("UPDATE convenience_products SET image_url='https://www.family.co.jp/content/dam/family/goods/demo.jpg', source_url='https://www.family.co.jp/goods/existing.html' WHERE id=1");
$pdo->exec("UPDATE convenience_products SET image_url='https://www.family.co.jp/content/dam/family/goods/demo.jpg', source_url='https://www.family.co.jp/goods/zero.html' WHERE id=7");
$page = requestAuth($catalogPath, $accounts['one']);
checkAuth(str_contains($page['body'], 'Demo food &lt;b&gt;A&lt;/b&gt;') && !str_contains($page['body'], 'Demo food <b>'), 'Product name escaped');
checkAuth(str_contains($page['body'], '100円（税込108円）'), 'Price text retains tax and currency');
foreach (['Above limit', 'Other store food', 'Unknown calories', 'Negative calories', 'Negative protein'] as $excluded) {
    checkAuth(!str_contains($page['body'], $excluded), 'Filter excludes ' . $excluded);
}
checkAuth(str_contains($page['body'], 'Recorded zero'), 'Zero calorie product remains selectable');
checkAuth(substr_count($page['body'], 'name="nutrition_date"') === 1
    && str_contains($page['body'], 'value="' . date('Y-m-d') . '" min="0001-01-01" max="' . date('Y-m-d') . '"')
    && substr_count($page['body'], 'form="add-meal-form"') === 2, 'Both products share one date picker defaulting to today');
$post = ['store' => 'FamilyMart', 'product_id' => '1', 'csrf_token' => tokenAuth($page), 'user_id' => '2', 'calories' => '999', 'protein' => '999'];
$before = (int) $pdo->query('SELECT COUNT(*) FROM nutrition_records')->fetchColumn();
$bad = $post; unset($bad['csrf_token']);
checkAuth(requestAuth('/pages/convenience_store.php', $accounts['one'], $bad)['status'] === 403, 'Product registration requires CSRF');
foreach (['3', '4', '5', '6', '99999', '-1', ['1']] as $invalidId) {
    $bad = $post; $bad['product_id'] = $invalidId;
    $response = requestAuth('/pages/convenience_store.php', $accounts['one'], $bad);
    checkAuth($response['status'] === 200 && str_contains($response['body'], 'role="alert"'), 'Invalid or mismatched product rejected');
}
foreach (['', '0000-01-01', '2025-02-29', '2024-1-2', '9999-12-31', ['2024-01-01']] as $invalidDate) {
    $response = requestAuth($catalogPath, $accounts['one'], $post + ['nutrition_date' => $invalidDate]);
    checkAuth(str_contains($response['body'], 'Choose a valid meal date') && str_contains($response['body'], 'Demo food'), 'Invalid meal date rejected without losing results');
}
checkAuth((int) $pdo->query('SELECT COUNT(*) FROM nutrition_records')->fetchColumn() === $before, 'Rejected products and dates do not create records');
$currentMeal = requestAuth('/pages/convenience_store.php', $accounts['one'], $post);
checkAuth($currentMeal['status'] === 302 && preg_match('/^Location: nutrition\.php\r?$/mi', $currentMeal['headers']), 'Today opens the nutrition overview');
$saved = $pdo->query("SELECT * FROM nutrition_records WHERE source='convenience_store' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
checkAuth((int) $saved['user_id'] === 1 && (float) $saved['calories'] === 300.0 && $saved['protein'] === null, 'Owner and nutrients come from session and catalog');
checkAuth($saved['nutrition_date'] === date('Y-m-d') && $saved['store'] === 'FamilyMart' && (int) $saved['product_id'] === 1, 'Product metadata and server date saved');
checkAuth(!str_contains(requestAuth('/pages/nutrition.php', $accounts['two'])['body'], 'Demo food'), 'Selected food private to its owner');
$past = requestAuth($catalogPath, $accounts['one'], $post + ['nutrition_date' => '2024-02-29']);
checkAuth(str_contains($past['headers'], 'Location: nutrition.php?month=2024-02#meal-2024-02-29'), 'Past catalog entry opens the saved month and day');
$pastHistory = requestAuth('/pages/nutrition.php?month=2024-02', $accounts['one']);
checkAuth(str_contains($pastHistory['body'], 'id="meal-2024-02-29"') && str_contains($pastHistory['body'], 'Demo food'), 'Saved day is a navigation target in the filtered history');
checkAuth($past['status'] === 302 && (int) $pdo->query("SELECT COUNT(*) FROM nutrition_records WHERE user_id=1 AND product_id=1 AND nutrition_date='2024-02-29'")->fetchColumn() === 1, 'Catalog meal saved on selected past date');
foreach (['store%5B%5D=FamilyMart', 'store=Unknown', 'store=FamilyMart&calorie_limit%5B%5D=300', 'store=FamilyMart&calorie_limit=301'] as $query) {
    $response = requestAuth('/pages/convenience_store.php?' . $query, $accounts['one']);
    checkAuth(!str_contains($response['body'], 'Demo food'), 'Malformed filters do not expose results');
}
