<?php
// Fixtures stay in the disposable HTTP test schema and are removed before account checks.
function groupChart(array $page, string $name): array {
    checkAuth($page['status'] === 200, 'Group analytics renders');
    checkAuth(str_contains($page['headers'], 'Cache-Control: no-store'), 'Group analytics is not cached');
    checkAuth((bool)preg_match('/const ' . $name . ' = (.*?);/', $page['body'], $match), 'Comparison payload exists');
    return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
}
$guest = [];
checkAuth(requestAuth('/pages/group_analytics.php', $guest)['status'] === 302, 'Group analytics requires login');
$groupIds = [1];
try {
    for ($i = 0; $i < 8; $i++) {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password) VALUES ('Hidden group name', :email, 'test-only') RETURNING id");
        $stmt->execute([':email' => "group{$i}@example.test"]);
        $groupIds[] = (int)$stmt->fetchColumn();
    }
    foreach ($groupIds as $id) {
        $pdo->exec("INSERT INTO daily_records (user_id, record_date, weight) VALUES ($id, '2020-04-01', 100), ($id, '2020-04-02', 90)");
        $pdo->exec("INSERT INTO nutrition_records (user_id, nutrition_date, food_name, calories, protein, source) VALUES ($id, '2020-04-01', 'Hidden food', 100, 0, 'manual')");
    }
    $pdo->exec("INSERT INTO training_records (user_id, training_date, training, duration) VALUES (1, '2020-04-01', 'Hidden training', 10), (1, '2020-04-01', 'Hidden training', 20)");
    $path = '/pages/group_analytics.php?year=2020&month=4';
    $nine = requestAuth($path, $accounts['one']);
    checkAuth(groupChart($nine, 'gymValues') === [] && groupChart($nine, 'weightValues') === [], 'Nine participants suppress group payloads');
    checkAuth(!str_contains($nine['body'], '0.0 g'), 'Nine protein users suppress protein average');
    checkAuth(str_contains($nine['body'], 'Group training comparisons require at least 10 active users.'), 'Low-participation notice describes the training threshold');
    $pdo->exec("INSERT INTO users (name, email, password) VALUES ('Hidden group name', 'group9@example.test', 'test-only')");
    $lastId = (int)$pdo->query("SELECT id FROM users WHERE email = 'group9@example.test'")->fetchColumn();
    $groupIds[] = $lastId;
    $pdo->exec("INSERT INTO daily_records (user_id, record_date, weight) VALUES ($lastId, '2020-04-01', 100), ($lastId, '2020-04-02', 90)");
    $pdo->exec("INSERT INTO nutrition_records (user_id, nutrition_date, food_name, calories, protein, source) VALUES ($lastId, '2020-04-01', 'Hidden food', 100, NULL, 'manual'), ($lastId, '2020-04-01', 'Hidden food', 100, 900, 'manual')");
    $ten = requestAuth($path . '&user_id=' . $lastId, $accounts['one']);
    checkAuth(groupChart($ten, 'gymValues') === [1, 0.1], 'Distinct training dates and active-user denominator; ignores submitted owner');
    checkAuth(groupChart($ten, 'weightValues') === [-10, -10], 'Ten valid weight users enable comparison');
    $pdo->exec("DELETE FROM daily_records WHERE user_id = $lastId AND record_date = '2020-04-02'");
    $oneWeight = requestAuth($path, $accounts['one']);
    checkAuth(groupChart($oneWeight, 'weightValues') === [] && groupChart($oneWeight, 'gymValues') === [1, 0.1], 'Weight eligibility is independent of active users; one measurement is insufficient');
    $pdo->exec("INSERT INTO daily_records (user_id, record_date, weight) VALUES ($lastId, '2020-04-02', 90)");
    checkAuth(str_contains($ten['body'], 'At least 10 users with complete protein days required'), 'Ten food users but nine protein users remain suppressed');
    $pdo->exec("INSERT INTO nutrition_records (user_id, nutrition_date, food_name, calories, protein, source) VALUES ($lastId, '2020-04-02', 'Hidden food', 100, 20, 'manual')");
    $complete = requestAuth($path, $accounts['one']);
    checkAuth(str_contains($complete['body'], '2.0 g'), 'Incomplete protein days excluded; recorded zero included; equal per-user weight');
    $pdo->exec("INSERT INTO nutrition_records (user_id, nutrition_date, food_name, calories, protein, source) VALUES ($lastId, '2020-04-03', 'Hidden food', 100, 40, 'manual')");
    $unequalDays = requestAuth($path, $accounts['one']);
    checkAuth(str_contains($unequalDays['body'], '3.0 g'), 'Average uses equal user weights despite unequal numbers of complete days');
    $noRecords = requestAuth($path, $accounts['two']);
    checkAuth(groupChart($noRecords, 'gymValues') === [null, 0.1] && groupChart($noRecords, 'weightValues') === [null, -10], 'Member without records sees missing personal values, not another member or a fabricated zero');
    foreach (['Hidden group name', 'group9@example.test', 'Hidden food', 'Hidden training'] as $privateValue) {
        checkAuth(!str_contains($complete['body'], $privateValue), 'No individual source details in HTML or scripts');
    }
    checkAuth(str_contains($complete['body'], '<caption>Comparison values') && str_contains($complete['body'], 'Chart unavailable.'), 'Numeric alternative and chart failure message exist');
    $previewDir = getenv('FITTRACK_GROUP_PREVIEW_DIR');
    if ($previewDir !== false && is_dir($previewDir)) file_put_contents($previewDir . '/group.html', $complete['body']);
    $empty = requestAuth('/pages/group_analytics.php?year=2020&month=5', $accounts['one']);
    checkAuth(groupChart($empty, 'gymValues') === [] && groupChart($empty, 'weightValues') === [], 'Empty month suppresses comparisons');
    $future = (new DateTimeImmutable('first day of next month'))->format('Y-m-d');
    $pdo->exec("INSERT INTO daily_records (user_id, record_date, weight) VALUES (1, '$future', 70)");
    $futurePage = requestAuth('/pages/group_analytics.php?year=' . substr($future, 0, 4) . '&month=' . substr($future, 5, 2), $accounts['one']);
    checkAuth(str_contains($futurePage['body'], '<small>0 / 10 active users</small>'), 'Future records excluded from participant count');
    $futureYear = (int)date('Y') + 1;
    $futureYearPage = requestAuth('/pages/group_analytics.php?year=' . $futureYear . '&month=1', $accounts['one']);
    checkAuth((bool)preg_match('/<option value="' . $futureYear . '"\\s+selected>/', $futureYearPage['body']), 'Year selector retains the actual requested future year');
    $pdo->exec("DELETE FROM daily_records WHERE user_id = 1 AND record_date = '$future'");
    foreach (['year[]=2020&month[]=4', 'year=bad&month=13'] as $filter) {
        checkAuth(requestAuth('/pages/group_analytics.php?' . $filter, $accounts['one'])['status'] === 200, 'Malformed filters handled');
    }
} finally {
    foreach (['daily_records' => 'record_date', 'training_records' => 'training_date', 'nutrition_records' => 'nutrition_date'] as $table => $dateColumn) {
        $pdo->exec("DELETE FROM $table WHERE user_id = 1 AND $dateColumn >= '2020-04-01' AND $dateColumn < '2020-05-01'");
    }
    foreach (array_slice($groupIds, 1) as $id) $pdo->exec("DELETE FROM users WHERE id = $id");
}
