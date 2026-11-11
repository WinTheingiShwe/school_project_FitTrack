<?php
require_once __DIR__ . '/../includes/dashboard_analytics.php';

function check($condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$start = new DateTimeImmutable('2024-02-01');
$weights = [
    ['record_date' => '2024-01-26', 'weight' => '100'],
    ['record_date' => '2024-01-31', 'weight' => '80'],
    ['record_date' => '2024-02-01', 'weight' => '78'],
    ['record_date' => '2024-02-08', 'weight' => '77'],
];
$training = [
    ['training_date' => '2024-02-01', 'duration' => 30],
    ['training_date' => '2024-02-01', 'duration' => 60],
    ['training_date' => '2024-02-08', 'duration' => null],
    ['training_date' => '2024-02-29', 'duration' => 20],
];
$nutrition = [
    ['nutrition_date' => '2024-02-01', 'total_calories' => '1500', 'total_protein' => null],
    ['nutrition_date' => '2024-02-02', 'total_calories' => '0', 'total_protein' => '0'],
];
$data = buildDashboardAnalytics($weights, $training, $nutrition, $start, new DateTimeImmutable('2024-02-10'));
check(count($data['labels']) === 29, 'Leap February must have 29 days.');
check($data['movingAverage'][0] === 86.0, 'Rolling window includes the preceding six calendar days.');
check($data['movingAverage'][1] === 79.0, 'Measurements older than seven days must fall out of the window.');
check($data['movingAverage'][7] === null, 'One measurement is insufficient for an average.');
check($data['weights'][1] === null && $data['calories'][2] === null, 'Missing data must remain null.');
check($data['protein'][0] === null && $data['protein'][1] === 0.0, 'Unknown protein must differ from recorded zero.');
check($data['weeklyMinutes'] === [90, null, null, null, 20], 'Missing durations are not zero; the final day has its own bucket.');
check($data['averageMinutes'] === 36.7, 'Only timed sessions belong in the duration average.');
check($data['loggedDays'] === 3 && $data['eligibleDays'] === 10 && $data['coveragePercent'] === 30, 'Coverage counts unique elapsed days and excludes future records.');
check($data['coverage'][0]['count'] === 3, 'Multiple training sessions count as one category.');
check($data['weekLabels'][4] === '29–29', 'Final bucket must use the actual month length.');
$future = buildDashboardAnalytics([], [], [], new DateTimeImmutable('2024-03-01'), new DateTimeImmutable('2024-02-10'));
check($future['coveragePercent'] === null && $future['eligibleDays'] === 0, 'Future month must not divide by zero.');
$empty = buildDashboardAnalytics([], [], [], new DateTimeImmutable('2023-02-01'), new DateTimeImmutable('2024-02-10'));
check(count($empty['labels']) === 28 && count($empty['weekLabels']) === 4, 'Non-leap February has four seven-day buckets.');
check($empty['averageMinutes'] === null && $empty['coveragePercent'] === 0, 'Empty historical months have no duration average.');
echo "Dashboard analytics: all checks passed.\n";
