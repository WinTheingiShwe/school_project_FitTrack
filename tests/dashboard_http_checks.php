<?php
// Exercise real SQL and session isolation using fictional historical records.
function dashboardData(array $response): array {
    checkAuth($response['status'] === 200, 'Dashboard renders successfully');
    checkAuth(str_contains($response['headers'], 'Cache-Control: no-store'), 'Personal dashboard is not cached');
    checkAuth((bool) preg_match('/<script type="application\/json" id="dashboard-data">(.*?)<\/script>/s', $response['body'], $match), 'Dashboard contains chart data');
    return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
}
$guest = [];
checkAuth(requestAuth('/pages/dashboard.php', $guest)['status'] === 302, 'Dashboard requires authentication');
$pdo->exec("INSERT INTO daily_records (user_id, record_date, weight) VALUES
    (1, '2020-01-31', 80), (1, '2020-02-01', 78), (2, '2020-02-01', 120)");
$pdo->exec("INSERT INTO training_records (user_id, training_date, training, duration) VALUES
    (1, '2020-02-01', 'Demo A', 30), (1, '2020-02-01', 'Demo B', 60),
    (1, '2020-02-08', 'Demo C', NULL), (2, '2020-02-01', 'Private workout', 999)");
$pdo->exec("INSERT INTO nutrition_records (user_id, nutrition_date, food_name, calories, protein, source) VALUES
    (1, '2020-02-01', 'Demo A', 100, 10, 'manual'),
    (1, '2020-02-01', 'Demo B', 200, NULL, 'manual'),
    (1, '2020-02-02', 'Demo zero', 0, 0, 'manual'),
    (2, '2020-02-01', 'Private food', 999, 99, 'manual')");
$path = '/pages/dashboard.php?year=2020&month=2';
$page = requestAuth($path . '&user_id=2', $accounts['one']);
$data = dashboardData($page);
// Optional static preview of fictional fixtures for browser layout review.
$previewDir = getenv('FITTRACK_DASHBOARD_PREVIEW_DIR');
if ($previewDir !== false && is_dir($previewDir)) {
    file_put_contents($previewDir . '/dashboard.html', str_replace('../public/', '/public/', $page['body']));
}
checkAuth(count($data['labels']) === 29, 'Dashboard uses leap-month length');
checkAuth($data['weights'][0] == 78 && $data['movingAverage'][0] == 79, 'Session owner weight and preceding month average');
checkAuth($data['weights'][1] === null, 'Unmeasured days remain missing');
checkAuth($data['minutes'] === 90 && $data['timedSessions'] === 2 && $data['averageMinutes'] == 45, 'Unknown duration excluded from average');
checkAuth($data['gymWeekly'] === [1, 1, 0, 0, 0], 'Training days count distinct dates, not sessions');
checkAuth($data['calories'][0] == 300 && $data['protein'][0] === null, 'Incomplete protein day stays unknown');
checkAuth($data['protein'][1] == 0 && $data['protein'][1] !== null, 'Recorded zero remains zero');
checkAuth($data['loggedDays'] === 3 && $data['eligibleDays'] === 29, 'Coverage combines unique calendar dates');
checkAuth(str_contains($page['body'], 'daily source values'), 'Chart values also available in an HTML table');
$other = dashboardData(requestAuth($path, $accounts['two']));
checkAuth($other['weights'][0] == 120 && $other['minutes'] === 999 && $other['calories'][0] == 999, 'Second account sees only its own records');
$empty = dashboardData(requestAuth('/pages/dashboard.php?year=2020&month=3', $accounts['one']));
checkAuth($empty['loggedDays'] === 0 && $empty['averageMinutes'] === null, 'Empty month renders without fabricated averages');
foreach (['year[]=2020&month[]=2', 'year=bad&month=13'] as $query) {
    dashboardData(requestAuth('/pages/dashboard.php?' . $query, $accounts['one']));
}
